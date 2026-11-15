<?php

return [
    'payfast' => [
        'code' => 'payfast',
        'title' => 'PayFast',
        'description' => 'Pay securely with card, Instant EFT and more via PayFast',
        'class' => 'Webkul\PayFast\Payment\PayFast',
        'sandbox' => true,
        'validate_ip' => true,
        'active' => false,
        'sort' => 5,
    ],
];
