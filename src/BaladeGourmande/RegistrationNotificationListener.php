<?php

/**
 * Role: Validate participant counts and enrich Notification Center emails.
 * Author: Copilot
 * Date: 2026-12-28
 */

declare(strict_types=1);

namespace App\BaladeGourmande;

use Contao\CoreBundle\DependencyInjection\Attribute\AsHook;
use Contao\Form;
use Contao\Input;
use Contao\Widget;
use InvalidArgumentException;
use NotificationCenter\Model\Gateway;
use NotificationCenter\Model\Message;
use Psr\Log\LoggerInterface;

/**
 * Connects the registration form and payment service to Contao and Notification Center hooks.
 */
final class RegistrationNotificationListener
{
    private const ADULTS_FIELD = 'bg_adults';
    private const CHILDREN_FIELD = 'bg_children';
    private const ADULTS_TOKEN = 'form_bg_adults';
    private const CHILDREN_TOKEN = 'form_bg_children';
    private const QR_BILL_TOKEN = 'form_qr_bill_pdf';
    private const PDF_AVAILABLE_TOKEN = 'payment_pdf_available';

    /**
     * Creates the hook listener.
     *
     * @param RegistrationPaymentService $paymentService Registration payment service.
     * @param QrBillPdfService $qrBillPdfService QR-bill PDF generator.
     * @param LoggerInterface $logger Contao application logger.
     */
    public function __construct(
        private RegistrationPaymentService $paymentService,
        private QrBillPdfService $qrBillPdfService,
        private LoggerInterface $logger
    ) {
    }

    /**
     * Validates the sum of adults and children when the child select is processed.
     *
     * @param Widget $widget Current Contao form widget.
     * @param mixed $formId Contao form identifier.
     * @param array<string, mixed> $data Form data.
     * @param Form $form Contao form.
     *
     * @return Widget The validated widget.
     */
    #[AsHook('validateFormField')]
    public function validateParticipantCounts(Widget $widget, $formId, array $data, Form $form): Widget
    {
        if ($widget->name !== self::CHILDREN_FIELD) {
            return $widget;
        }

        $adults = Input::post(self::ADULTS_FIELD);

        if (!$this->paymentService->isParticipantCountValid($adults, $widget->value)) {
            $widget->addError($this->paymentService->getParticipantCountError());
            $this->logger->warning('Inscription refusée : nombre total de personnes invalide.', [
                'adults' => $adults,
                'children' => $widget->value,
            ]);
        }

        return $widget;
    }

    /**
     * Adds payment tokens and a QR-bill attachment path before each message is sent.
     *
     * @param Message $message Notification Center message.
     * @param array<string, mixed> $tokens Notification Center tokens, enriched by reference.
     * @param string $language Notification language, enriched by reference.
     * @param Gateway $gateway Notification Center gateway model.
     *
     * @return bool Whether Notification Center should continue sending the message.
     */
    #[AsHook('sendNotificationMessage')]
    public function addPaymentTokens(
        Message $message,
        array &$tokens,
        string &$language,
        Gateway $gateway
    ): bool {
        if (!array_key_exists(self::ADULTS_TOKEN, $tokens) && !array_key_exists(self::CHILDREN_TOKEN, $tokens)) {
            return true;
        }

        try {
            $tokens = array_merge($tokens, $this->paymentService->createNotificationTokens($tokens));
        } catch (InvalidArgumentException $exception) {
            $this->logger->error('Impossible de calculer le paiement de l’inscription.', [
                'exception' => $exception,
            ]);

            return false;
        }

        $pdfPath = $this->qrBillPdfService->createQrBillPdf($tokens);
        $tokens[self::QR_BILL_TOKEN] = $pdfPath ?? '';
        $tokens[self::PDF_AVAILABLE_TOKEN] = $pdfPath !== null;

        return true;
    }
}
