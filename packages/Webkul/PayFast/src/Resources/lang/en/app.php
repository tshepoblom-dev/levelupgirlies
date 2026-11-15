<?php

return [
    'admin' => [
        'title' => 'PayFast',
        'info' => 'PayFast lets South African customers pay by card, Instant EFT, SnapScan and more. Only available when the store currency is ZAR.',
        'merchant-id' => 'Merchant ID',
        'merchant-key' => 'Merchant Key',
        'passphrase' => 'Passphrase',
        'passphrase-info' => 'Must match the passphrase set in your PayFast dashboard (Settings > Security). Leave empty if you have not set one.',
        'validate-ip' => 'Verify PayFast server IP',
        'validate-ip-info' => 'Only accept payment notifications from PayFast IP addresses. Turn off if your site is behind a proxy that hides the real IP.',
    ],

    'shop' => [
        'redirecting' => 'Redirecting you to PayFast to complete your payment...',
        'continue' => 'Continue to PayFast',
        'payment-cancelled' => 'Your PayFast payment was cancelled. Your cart has been kept so you can try again.',
    ],
];
