<?php

return [
    'admin' => [
        'title' => 'Layup (lay-by)',
        'info' => 'Customers pay a deposit and then instalments. Orders stay Pending until fully paid, then move to Processing. Only available in ZAR. Give Layup this webhook URL: https://your-site/layup/webhook/{your webhook secret}.',
        'api-key' => 'API Key',
        'webhook-secret' => 'Webhook secret',
        'webhook-secret-info' => 'A long random string (letters and numbers, 16+ characters). It is part of the webhook URL you give Layup.',
        'production-api-url' => 'Production API URL',
        'production-api-url-info' => 'Confirm with Layup before going live. Not used in sandbox mode.',
        'deposit-type' => 'Deposit type',
        'deposit-types' => [
            'percentage' => 'Percentage of order',
            'flat' => 'Fixed amount',
            'instalment' => 'First instalment',
        ],
        'deposit-percentage' => 'Deposit percentage (%)',
        'deposit-amount' => 'Fixed deposit (R)',
        'deposit-amount-info' => 'Only used when the deposit type is "Fixed amount".',
        'min-months' => 'Shortest lay-by (months)',
        'max-months' => 'Longest lay-by (months)',
        'expire-minutes' => 'Deposit deadline (minutes)',
        'expire-minutes-info' => 'If the deposit is not paid in time, Layup expires the order and the store cancels it.',
        'min-order-total' => 'Minimum order total (R)',
    ],

    'shop' => [
        'payment-error' => 'We could not start your Layup lay-by. Please try again or choose another payment method.',
    ],

    'comments' => [
        'deposit-paid' => 'Layup deposit paid. Lay-by is active: hold stock and ship only once the order is fully paid (Processing).',
        'suspended' => 'Layup suspended this lay-by (payments paused). Do not ship.',
    ],
];
