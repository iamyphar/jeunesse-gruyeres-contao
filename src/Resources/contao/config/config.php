<?php

/**
 * Role: Register custom HTML and text tokens for the registration e-mails.
 * Author: Copilot
 * Date: 2026-12-28
 */

$registrationTokens = [
    'total_amount',
    'twint_instructions',
    'payment_iban',
    'payment_beneficiary',
    'payment_message',
    'contact_email',
    'price_adult',
    'price_child',
    'payment_pdf_available',
];

foreach (['email_text', 'email_html'] as $messageField) {
    $validTokens = (array) (
        $GLOBALS['NOTIFICATION_CENTER']['NOTIFICATION_TYPE']['contao']['core_form'][$messageField] ?? []
    );

    $GLOBALS['NOTIFICATION_CENTER']['NOTIFICATION_TYPE']['contao']['core_form'][$messageField] = array_values(
        array_unique(array_merge($validTokens, $registrationTokens))
    );
}
