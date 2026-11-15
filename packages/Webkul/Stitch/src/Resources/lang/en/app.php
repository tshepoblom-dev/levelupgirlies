<?php

return [
    'admin' => [
        'title' => 'Stitch (Pay by Bank)',
        'info' => 'Customers pay instantly from their bank account (instant EFT, Capitec Pay, Absa Pay, PayShap), and by card if enabled on your Stitch account. Only available in ZAR. Test or live mode depends on which client credentials you enter. Ask Stitch to allowlist your website domain for redirects, then run "php artisan stitch:register-webhook".',
        'client-id' => 'Client ID',
        'client-secret' => 'Client Secret',
        'webhook-secret' => 'Webhook signing secret',
        'webhook-secret-info' => 'Starts with "whsec_". Filled in by "php artisan stitch:register-webhook", or copy it from the Stitch webhook portal.',
        'merchant-id' => 'Merchant ID (optional)',
        'merchant-id-info' => 'Only if Stitch gave you one. Without it, the bank account below receives the payments.',
        'beneficiary-name' => 'Receiving account name',
        'beneficiary-info' => 'Max 20 characters. Only used when no Merchant ID is set.',
        'beneficiary-bank' => 'Receiving bank',
        'beneficiary-bank-info' => 'Stitch bank code, for example absa, fnb, standard_bank, nedbank, capitec.',
        'beneficiary-account-number' => 'Receiving account number',
        'statement-reference' => 'Customer statement reference',
        'statement-reference-info' => 'Shown on the customer\'s bank statement. Max 12 characters.',
        'enable-card' => 'Also offer card payments',
        'enable-card-info' => 'Only turn on if card payments are enabled on your Stitch account.',
        'expiry-minutes' => 'Payment link expiry (minutes)',
        'min-order-total' => 'Minimum order total (R)',
    ],

    'shop' => [
        'payment-cancelled' => 'Your Stitch payment was not completed. Your cart has been kept so you can try again.',
        'payment-error' => 'We could not start your Stitch payment. Please try again or choose another payment method.',
    ],

    'refund' => [
        'failed' => 'Stitch did not accept the refund: :reason. The refund was not saved.',
    ],

    'comments' => [
        'refund-completed' => 'Stitch refund :id completed.',
        'refund-error' => 'Stitch refund :id FAILED (:reason). The money was not returned to the customer. Please refund them another way.',
        'refund-paused' => 'Stitch refund :id is paused (:reason). Check the Stitch float account balance.',
    ],
];
