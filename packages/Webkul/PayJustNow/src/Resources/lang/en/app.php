<?php

return [
    'admin' => [
        'title' => 'PayJustNow',
        'info' => 'Let customers pay in 3 interest-free instalments while you are paid upfront. Only available in ZAR. After saving the credentials, run "php artisan payjustnow:install" once to register the callback URL and get the signing key.',
        'merchant-account-id' => 'Merchant Account ID',
        'api-key' => 'Merchant Account API Key',
        'signing-key' => 'Secret Signing Key',
        'signing-key-info' => 'Filled in automatically by "php artisan payjustnow:install". Only change it if PayJustNow gives you a new key.',
        'callback-failures-email' => 'Callback failure alert email',
        'min-order-total' => 'Minimum order total (R)',
        'max-order-total' => 'Maximum order total (R)',
        'limits-info' => 'Must match the limits agreed with PayJustNow. 0 means no limit.',
        'order-expiry-minutes' => 'Checkout expiry (minutes)',
        'order-expiry-minutes-info' => 'How long the customer has to complete payment, between 10 and 7200 minutes.',
    ],

    'shop' => [
        'payment-cancelled' => 'Your PayJustNow payment was cancelled. Your cart has been kept so you can try again.',
        'payment-error' => 'We could not start your PayJustNow payment. Please try again or choose another payment method.',
    ],

    'refund' => [
        'failed' => 'PayJustNow did not accept the refund: :reason. The refund was not saved.',
    ],
];
