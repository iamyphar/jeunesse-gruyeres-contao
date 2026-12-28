<?php

/**
 * Role: Generate temporary Swiss QR-bill PDFs for registration emails.
 * Author: Copilot
 * Date: 2026-12-28
 */

declare(strict_types=1);

namespace App\BaladeGourmande;

use Fpdf\Fpdf;
use Psr\Log\LoggerInterface;
use Sprain\SwissQrBill\DataGroup\Element\AdditionalInformation;
use Sprain\SwissQrBill\DataGroup\Element\CreditorInformation;
use Sprain\SwissQrBill\DataGroup\Element\PaymentAmountInformation;
use Sprain\SwissQrBill\DataGroup\Element\PaymentReference;
use Sprain\SwissQrBill\DataGroup\Element\StructuredAddress;
use Sprain\SwissQrBill\PaymentPart\Output\FpdfOutput\FpdfOutput;
use Sprain\SwissQrBill\QrBill;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Throwable;
use UnexpectedValueException;

/**
 * Generates and cleans up QR-bill files used by Notification Center attachments.
 */
final class QrBillPdfService
{
    private const PLACEHOLDER = 'A_DEFINIR';
    private const CURRENCY = 'CHF';
    private const PDF_LANGUAGE = 'fr';
    private const PDF_TEMP_PREFIX = 'balade-qr-';

    private ?string $temporaryPdfPath = null;

    /**
     * Creates the QR-bill PDF service.
     *
     * @param ParameterBagInterface $parameters Container parameters.
     * @param RegistrationPaymentService $paymentService Payment details provider.
     * @param LoggerInterface $logger Contao application logger.
     */
    public function __construct(
        private ParameterBagInterface $parameters,
        private RegistrationPaymentService $paymentService,
        private LoggerInterface $logger
    ) {
    }

    /**
     * Creates a temporary QR-bill PDF; errors are logged and do not block email delivery.
     *
     * @param array<string, mixed> $tokens Notification Center tokens.
     *
     * @return string|null The PDF path, or null when generation fails.
     */
    public function createQrBillPdf(array $tokens): ?string
    {
        if ($this->temporaryPdfPath !== null && is_file($this->temporaryPdfPath)) {
            return $this->temporaryPdfPath;
        }

        try {
            $details = $this->paymentService->createPaymentDetails($tokens);
            $content = $this->renderQrBill($details);
            $this->temporaryPdfPath = $this->writeTemporaryPdf($content);
            $this->scheduleTemporaryPdfCleanup($this->temporaryPdfPath);

            return $this->temporaryPdfPath;
        } catch (Throwable $exception) {
            $this->logger->error('Impossible de générer le bulletin QR de la Balade gourmande.', [
                'exception' => $exception,
            ]);

            return null;
        }
    }

    /**
     * Builds and renders the QR bill.
     *
     * @param array{adults: int, children: int, amount: int, message: string} $details Payment details.
     *
     * @return string Generated PDF bytes.
     */
    private function renderQrBill(array $details): string
    {
        $bill = QrBill::create();
        $bill->setCreditor($this->createCreditorAddress());
        $bill->setCreditorInformation(
            CreditorInformation::create($this->getRequiredParameter('balade_gourmande.payee_iban'))
        );
        $bill->setPaymentAmountInformation(PaymentAmountInformation::create(
            self::CURRENCY,
            $details['amount']
        ));
        $bill->setPaymentReference(PaymentReference::create(PaymentReference::TYPE_NON));
        $bill->setAdditionalInformation(AdditionalInformation::create($details['message']));

        $pdf = new Fpdf('P', 'mm', 'A4');
        $pdf->AddPage();

        (new FpdfOutput($bill, self::PDF_LANGUAGE, $pdf))
            ->setPrintable(false)
            ->getPaymentPart();

        $content = $pdf->Output('S');

        if (!is_string($content) || !str_starts_with($content, '%PDF-')) {
            throw new UnexpectedValueException('La bibliothèque FPDF n’a pas produit un document PDF valide.');
        }

        return $content;
    }

    /**
     * Creates the structured creditor address required by a Swiss QR bill.
     *
     * @return StructuredAddress Configured creditor address.
     */
    private function createCreditorAddress(): StructuredAddress
    {
        return StructuredAddress::createWithStreet(
            $this->getRequiredParameter('balade_gourmande.payee_name'),
            $this->getRequiredParameter('balade_gourmande.payee_street'),
            $this->getRequiredParameter('balade_gourmande.payee_house_number'),
            $this->getRequiredParameter('balade_gourmande.payee_postal_code'),
            $this->getRequiredParameter('balade_gourmande.payee_locality'),
            $this->getRequiredParameter('balade_gourmande.payee_country')
        );
    }

    /**
     * Writes a PDF to an extension-preserving temporary file.
     *
     * @param string $content PDF bytes.
     *
     * @return string Temporary file path.
     */
    private function writeTemporaryPdf(string $content): string
    {
        $temporaryPath = tempnam(sys_get_temp_dir(), self::PDF_TEMP_PREFIX);

        if ($temporaryPath === false) {
            throw new UnexpectedValueException('Impossible de créer un fichier temporaire pour le bulletin QR.');
        }

        $path = $temporaryPath . '.pdf';

        if (!rename($temporaryPath, $path)) {
            $this->removeTemporaryPdf($temporaryPath);
            throw new UnexpectedValueException('Impossible de préparer le fichier PDF temporaire.');
        }

        if (file_put_contents($path, $content, LOCK_EX) !== strlen($content)) {
            $this->removeTemporaryPdf($path);
            throw new UnexpectedValueException('Impossible d’écrire le bulletin QR dans le fichier temporaire.');
        }

        return $path;
    }

    /**
     * Registers cleanup after synchronous Notification Center delivery.
     *
     * @param string $path Temporary PDF path.
     *
     * @return void
     */
    private function scheduleTemporaryPdfCleanup(string $path): void
    {
        $logger = $this->logger;

        register_shutdown_function(static function () use ($path, $logger): void {
            if (is_file($path) && !unlink($path)) {
                $logger->warning('Impossible de supprimer le bulletin QR temporaire.', ['path' => $path]);
            }
        });
    }

    /**
     * Removes a temporary file after a failed write.
     *
     * @param string $path Temporary PDF path.
     *
     * @return void
     */
    private function removeTemporaryPdf(string $path): void
    {
        if (is_file($path) && !unlink($path)) {
            $this->logger->warning('Impossible de supprimer le bulletin QR temporaire incomplet.', [
                'path' => $path,
            ]);
        }
    }

    /**
     * Reads a required QR-bill parameter and rejects placeholder values.
     *
     * @param string $name Container parameter name.
     *
     * @return string Configured value.
     */
    private function getRequiredParameter(string $name): string
    {
        $value = trim((string) $this->parameters->get($name));

        if ($value === '' || str_contains(strtoupper($value), self::PLACEHOLDER)) {
            throw new UnexpectedValueException(sprintf('Le paramètre %s doit être configuré.', $name));
        }

        return $value;
    }
}
