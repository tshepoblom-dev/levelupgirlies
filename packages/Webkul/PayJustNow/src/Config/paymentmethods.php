<?php

return [
    'payjustnow' => [
        'code' => 'payjustnow',
        'title' => 'PayJustNow',
        'description' => 'Pay in 3 interest-free instalments with PayJustNow',
        'class' => 'Webkul\PayJustNow\Payment\PayJustNow',
        'sandbox' => true,
        'active' => false,
        'order_expiry_minutes' => 60,
        'min_order_total' => 0,
        'max_order_total' => 0,
        'sort' => 6,
    ],
];
