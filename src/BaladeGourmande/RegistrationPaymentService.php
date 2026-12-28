<?php

/**
 * Role: Calculate registration prices and build payment instructions.
 * Author: Copilot
 * Date: 2026-12-28
 */

declare(strict_types=1);

namespace App\BaladeGourmande;

use InvalidArgumentException;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use UnexpectedValueException;

/**
 * Provides registration amounts, payment instructions and email tokens.
 */
final class RegistrationPaymentService
{
    private const PLACEHOLDER = 'A_DEFINIR';
    private const CURRENCY = 'CHF';
    private const MINIMUM_FIELD_COUNT = 0;
    private const MINIMUM_REGISTRATION_COUNT = 1;
    private const AMOUNT_DECIMAL_PLACES = 2;
    private const ADULTS_TOKEN = 'form_bg_adults';
    private const CHILDREN_TOKEN = 'form_bg_children';
    private const FIRST_NAME_TOKEN = 'form_bg_firstname';
    private const LAST_NAME_TOKEN = 'form_bg_lastname';
    private const SLOT_TOKEN = 'form_bg_slot';

    /**
     * Creates the payment service.
     *
     * @param ParameterBagInterface $parameters Container parameters.
     */
    public function __construct(private ParameterBagInterface $parameters)
    {
    }

    /**
     * Checks whether adult and child counts form a valid registration.
     *
     * @param mixed $adults Submitted adult count.
     * @param mixed $children Submitted child count.
     *
     * @return bool Whether the total is within the configured bounds.
     */
    public function isParticipantCountValid(mixed $adults, mixed $children): bool
    {
        $adultCount = $this->parseCount($adults);
        $childCount = $this->parseCount($children);

        if ($adultCount === null || $childCount === null) {
            return false;
        }

        $total = $adultCount + $childCount;

        return $total >= self::MINIMUM_REGISTRATION_COUNT
            && $total <= $this->getMaximumParticipants();
    }

    /**
     * Returns the validation message for invalid participant counts.
     *
     * @return string The user-facing validation message.
     */
    public function getParticipantCountError(): string
    {
        return sprintf(
            'Le nombre total de personnes doit être compris entre %d et %d.',
            self::MINIMUM_REGISTRATION_COUNT,
            $this->getMaximumParticipants()
        );
    }

    /**
     * Calculates the registration amount and the payment reconciliation message.
     *
     * @param array<string, mixed> $tokens Submitted Notification Center tokens.
     *
     * @return array{adults: int, children: int, amount: int, message: string}
     */
    public function createPaymentDetails(array $tokens): array
    {
        $adults = $this->getCountToken($tokens, self::ADULTS_TOKEN);
        $children = $this->getCountToken($tokens, self::CHILDREN_TOKEN);

        if (!$this->isParticipantCountValid($adults, $children)) {
            throw new InvalidArgumentException('Le nombre de participants est invalide.');
        }

        $lastName = $this->getRequiredToken($tokens, self::LAST_NAME_TOKEN);
        $firstName = $this->getRequiredToken($tokens, self::FIRST_NAME_TOKEN);
        $slot = $this->getRequiredToken($tokens, self::SLOT_TOKEN);
        $amount = ($adults * $this->getIntegerParameter('balade_gourmande.price_adult_chf'))
            + ($children * $this->getIntegerParameter('balade_gourmande.price_child_chf'));

        return [
            'adults' => $adults,
            'children' => $children,
            'amount' => $amount,
            'message' => sprintf('Balade gourmande - %s %s - %s', $lastName, $firstName, $slot),
        ];
    }

    /**
     * Builds Notification Center tokens for a valid registration.
     *
     * @param array<string, mixed> $tokens Submitted Notification Center tokens.
     *
     * @return array<string, string> Payment and address tokens.
     */
    public function createNotificationTokens(array $tokens): array
    {
        $details = $this->createPaymentDetails($tokens);
        $amount = $this->formatAmount($details['amount']);
        $message = $details['message'];

        return [
            'form_payment_total' => $amount,
            'form_payment_message' => $message,
            'form_payment_instructions' => $this->buildPaymentInstructions($amount, $message),
            'form_sender_email' => $this->getParameterString('balade_gourmande.sender_email'),
            'form_youth_email' => $this->getParameterString('balade_gourmande.youth_email'),
        ];
    }

    /**
     * Builds fallback Twint and bank-transfer instructions.
     *
     * @param string $amount Formatted amount.
     * @param string $message Payment message.
     *
     * @return string Payment instructions.
     */
    private function buildPaymentInstructions(string $amount, string $message): string
    {
        $twintLink = $this->getParameterString('balade_gourmande.twint_link');
        $adultPrice = $this->formatAmount(
            $this->getIntegerParameter('balade_gourmande.price_adult_chf')
        );
        $childPrice = $this->formatAmount(
            $this->getIntegerParameter('balade_gourmande.price_child_chf')
        );
        $childAgeLimit = $this->getIntegerParameter('balade_gourmande.child_age_limit');
        $twintInstructions = $this->isPlaceholder($twintLink)
            ? sprintf('Twint : aucun lien/QR configuré; saisissez manuellement %s dans Twint.', $amount)
            : sprintf('Twint : %s — montant à payer : %s.', $twintLink, $amount);

        return sprintf(
            "%s\nTotal : %s\nTarifs : %s par adulte; %s pour les moins de %d ans."
                . "\nVirement bancaire :\nIBAN : %s\nBénéficiaire : %s\nMontant : %s\nMessage : %s",
            $twintInstructions,
            $amount,
            $adultPrice,
            $childPrice,
            $childAgeLimit,
            $this->getParameterString('balade_gourmande.payee_iban'),
            $this->getParameterString('balade_gourmande.payee_name'),
            $amount,
            $message
        );
    }

    /**
     * Formats an integer CHF amount for email content.
     *
     * @param int $amount Amount in CHF.
     *
     * @return string Formatted amount.
     */
    private function formatAmount(int $amount): string
    {
        return number_format($amount, self::AMOUNT_DECIMAL_PLACES, '.', "'") . ' ' . self::CURRENCY;
    }

    /**
     * Parses a submitted participant count.
     *
     * @param mixed $value Submitted field value.
     *
     * @return int|null Parsed non-negative count.
     */
    private function parseCount(mixed $value): ?int
    {
        if (!is_scalar($value)) {
            return null;
        }

        $count = filter_var((string) $value, FILTER_VALIDATE_INT);

        if ($count === false || $count < self::MINIMUM_FIELD_COUNT) {
            return null;
        }

        return $count;
    }

    /**
     * Reads and validates a participant count token.
     *
     * @param array<string, mixed> $tokens Notification Center tokens.
     * @param string $token Token name.
     *
     * @return int Parsed count.
     */
    private function getCountToken(array $tokens, string $token): int
    {
        $count = $this->parseCount($tokens[$token] ?? null);

        if ($count === null) {
            throw new InvalidArgumentException(sprintf('Le token %s ne contient pas un nombre valide.', $token));
        }

        return $count;
    }

    /**
     * Reads a required scalar token.
     *
     * @param array<string, mixed> $tokens Notification Center tokens.
     * @param string $token Token name.
     *
     * @return string Non-empty token value.
     */
    private function getRequiredToken(array $tokens, string $token): string
    {
        $value = $tokens[$token] ?? null;

        if (!is_scalar($value) || trim((string) $value) === '') {
            throw new InvalidArgumentException(sprintf('Le token obligatoire %s est absent.', $token));
        }

        return trim((string) $value);
    }

    /**
     * Reads an integer container parameter.
     *
     * @param string $name Container parameter name.
     *
     * @return int Configured integer.
     */
    private function getIntegerParameter(string $name): int
    {
        $value = $this->parameters->get($name);
        $integer = filter_var($value, FILTER_VALIDATE_INT);

        if ($integer === false || $integer < self::MINIMUM_FIELD_COUNT) {
            throw new UnexpectedValueException(sprintf('Le paramètre %s doit être un entier positif ou nul.', $name));
        }

        return $integer;
    }

    /**
     * Reads the maximum allowed total registration size.
     *
     * @return int Maximum participant count.
     */
    private function getMaximumParticipants(): int
    {
        $maximum = $this->getIntegerParameter('balade_gourmande.max_participants');

        if ($maximum < self::MINIMUM_REGISTRATION_COUNT) {
            throw new UnexpectedValueException('Le nombre maximal de participants doit être positif.');
        }

        return $maximum;
    }

    /**
     * Reads a string container parameter.
     *
     * @param string $name Container parameter name.
     *
     * @return string Parameter value.
     */
    private function getParameterString(string $name): string
    {
        return trim((string) $this->parameters->get($name));
    }

    /**
     * Checks whether a configuration value is empty or still a placeholder.
     *
     * @param string $value Configuration value.
     *
     * @return bool Whether the value must be replaced.
     */
    private function isPlaceholder(string $value): bool
    {
        return $value === '' || str_contains(strtoupper($value), self::PLACEHOLDER);
    }
}
