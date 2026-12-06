<?php

return [
    'payflex' => [
        'code' => 'payflex',
        'title' => 'PayFlex',
        'description' => 'Pay in 4 interest-free instalments with PayFlex',
        'class' => 'Webkul\PayFlex\Payment\PayFlex',
        'sandbox' => true,
        'active' => false,
        'product_widget' => true,
        'min_order_total' => 0,
        'max_order_total' => 0,
        'sort' => 9,
    ],
];
