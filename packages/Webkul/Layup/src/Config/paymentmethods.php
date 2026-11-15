<?php

return [
    'layup' => [
        'code' => 'layup',
        'title' => 'Layup (lay-by)',
        'description' => 'Pay a deposit now and the rest in instalments. Your order ships once fully paid.',
        'class' => 'Webkul\Layup\Payment\Layup',
        'sandbox' => true,
        'active' => false,
        'production_api_url' => 'https://api.layup.co.za/v1',
        'deposit_type' => 'PERCENTAGE',
        'deposit_percentage' => 20,
        'deposit_amount' => 0,
        'min_months' => 1,
        'max_months' => 3,
        'expire_minutes' => 120,
        'min_order_total' => 0,
        'sort' => 7,
    ],
];
