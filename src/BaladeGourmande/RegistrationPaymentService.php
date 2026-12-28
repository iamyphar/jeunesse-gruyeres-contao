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
    private const EMAIL_TOKEN = 'form_bg_email';
    private const PHONE_TOKEN = 'form_bg_phone';
    private const PAYMENT_METHOD_TOKEN = 'form_bg_payment_method';
    private const SLOT_TOKEN = 'form_bg_slot';
    private const PAYMENT_METHOD_TWINT = 'twint';
    private const PAYMENT_METHOD_BANK_TRANSFER = 'bank_transfer';
    private const PAYMENT_METHOD_TWINT_LABEL = 'Twint';
    private const PAYMENT_METHOD_BANK_TRANSFER_LABEL = 'Bulletin de versement';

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
        $paymentMethod = $this->getPaymentMethod($tokens);
        $adultPrice = $this->formatAmount(
            $this->getIntegerParameter('balade_gourmande.price_adult_chf')
        );
        $childPrice = $this->formatAmount(
            $this->getIntegerParameter('balade_gourmande.price_child_chf')
        );
        $senderEmail = $this->getParameterString('balade_gourmande.sender_email');
        $youthEmail = $this->getParameterString('balade_gourmande.youth_email');

        return [
            'form_payment_total' => $amount,
            'form_payment_message' => $message,
            'form_payment_instructions' => $this->buildPaymentInstructions($amount, $message, $paymentMethod),
            'form_sender_email' => $senderEmail,
            'form_youth_email' => $youthEmail,
            'form_firstname' => $this->escapeHtml($this->getRequiredToken($tokens, self::FIRST_NAME_TOKEN)),
            'form_lastname' => $this->escapeHtml($this->getRequiredToken($tokens, self::LAST_NAME_TOKEN)),
            'form_email' => $this->escapeHtml($this->getRequiredToken($tokens, self::EMAIL_TOKEN)),
            'form_phone' => $this->escapeHtml($this->getRequiredToken($tokens, self::PHONE_TOKEN)),
            'form_slot' => $this->escapeHtml($this->getRequiredToken($tokens, self::SLOT_TOKEN)),
            'form_adults' => (string) $details['adults'],
            'form_children' => (string) $details['children'],
            'form_payment_method' => $paymentMethod,
            'total_amount' => $amount,
            'twint_instructions' => $this->buildTwintHtmlInstructions($amount),
            'payment_iban' => $this->escapeHtml($this->getParameterString('balade_gourmande.payee_iban')),
            'payment_beneficiary' => $this->buildHtmlBeneficiary(),
            'payment_message' => $this->escapeHtml($message),
            'contact_email' => $this->escapeHtml($youthEmail),
            'price_adult' => $adultPrice,
            'price_child' => $childPrice,
        ];
    }

    /**
     * Builds payment instructions for the selected payment method.
     *
     * @param string $amount Formatted amount.
     * @param string $message Payment message.
     * @param string $paymentMethod Selected payment method.
     *
     * @return string Payment instructions.
     */
    private function buildPaymentInstructions(string $amount, string $message, string $paymentMethod): string
    {
        $adultPrice = $this->formatAmount(
            $this->getIntegerParameter('balade_gourmande.price_adult_chf')
        );
        $childPrice = $this->formatAmount(
            $this->getIntegerParameter('balade_gourmande.price_child_chf')
        );
        $childAgeLimit = $this->getIntegerParameter('balade_gourmande.child_age_limit');
        $tariffs = sprintf(
            'Tarifs : %s par adulte; %s pour les moins de %d ans.',
            $adultPrice,
            $childPrice,
            $childAgeLimit
        );

        if ($paymentMethod === self::PAYMENT_METHOD_TWINT) {
            return sprintf("%s\nMontant à payer : %s\n%s", $this->buildTwintInstructions($amount), $amount, $tariffs);
        }

        return sprintf(
            "Le bulletin QR est joint si sa génération a abouti.\n"
                . "Virement bancaire :\nIBAN : %s\nBénéficiaire : %s\nMontant : %s\nMessage : %s\n%s",
            $this->getParameterString('balade_gourmande.payee_iban'),
            $this->getParameterString('balade_gourmande.payee_name'),
            $amount,
            $message,
            $tariffs
        );
    }

    /**
     * Builds the configured Twint instruction for plain-text content.
     *
     * @param string $amount Formatted amount.
     *
     * @return string Twint instruction.
     */
    private function buildTwintInstructions(string $amount): string
    {
        $twintLink = $this->getParameterString('balade_gourmande.twint_link');

        if ($this->isPlaceholder($twintLink)) {
            return sprintf('Aucun lien ou QR Twint n’est configuré; saisissez manuellement %s dans Twint.', $amount);
        }

        return sprintf('Twint : %s — montant à payer : %s.', $twintLink, $amount);
    }

    /**
     * Builds Twint instructions as safe HTML for the participant template.
     *
     * @param string $amount Formatted amount.
     *
     * @return string Twint instruction markup.
     */
    private function buildTwintHtmlInstructions(string $amount): string
    {
        $twintLink = $this->getParameterString('balade_gourmande.twint_link');

        if ($this->isPlaceholder($twintLink)) {
            return $this->escapeHtml($this->buildTwintInstructions($amount));
        }

        return sprintf(
            '<a href="%s">Ouvrir Twint</a> — montant à payer : %s.',
            $this->escapeHtml($twintLink),
            $this->escapeHtml($amount)
        );
    }

    /**
     * Formats the configured beneficiary details as safe HTML.
     *
     * @return string Beneficiary name and postal address.
     */
    private function buildHtmlBeneficiary(): string
    {
        $street = trim(sprintf(
            '%s %s',
            $this->getParameterString('balade_gourmande.payee_street'),
            $this->getParameterString('balade_gourmande.payee_house_number')
        ));
        $locality = trim(sprintf(
            '%s %s',
            $this->getParameterString('balade_gourmande.payee_postal_code'),
            $this->getParameterString('balade_gourmande.payee_locality')
        ));

        return implode('<br>', array_map(
            fn (string $value): string => $this->escapeHtml($value),
            [
                $this->getParameterString('balade_gourmande.payee_name'),
                $street,
                $locality,
                $this->getParameterString('balade_gourmande.payee_country'),
            ]
        ));
    }

    /**
     * Reads and validates the selected payment method.
     *
     * @param array<string, mixed> $tokens Notification Center tokens.
     *
     * @return string Supported payment method.
     */
    private function getPaymentMethod(array $tokens): string
    {
        $paymentMethod = $this->getRequiredToken($tokens, self::PAYMENT_METHOD_TOKEN);

        if (in_array($paymentMethod, [self::PAYMENT_METHOD_TWINT, self::PAYMENT_METHOD_TWINT_LABEL], true)) {
            return self::PAYMENT_METHOD_TWINT;
        }

        if (in_array(
            $paymentMethod,
            [self::PAYMENT_METHOD_BANK_TRANSFER, self::PAYMENT_METHOD_BANK_TRANSFER_LABEL],
            true
        )) {
            return self::PAYMENT_METHOD_BANK_TRANSFER;
        }

        throw new InvalidArgumentException('Le mode de paiement sélectionné est invalide.');
    }

    /**
     * Escapes a value for insertion into HTML e-mail content.
     *
     * @param string $value Value to escape.
     *
     * @return string HTML-escaped value.
     */
    private function escapeHtml(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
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
