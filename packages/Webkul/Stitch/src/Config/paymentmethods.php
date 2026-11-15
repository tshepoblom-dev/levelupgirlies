<?php

return [
    'stitch' => [
        'code' => 'stitch',
        'title' => 'Pay by Bank (Stitch)',
        'description' => 'Pay instantly from your bank account: instant EFT, Capitec Pay, Absa Pay and more.',
        'class' => 'Webkul\Stitch\Payment\Stitch',
        'active' => false,
        'enable_card' => false,
        'expiry_minutes' => 60,
        'min_order_total' => 1,
        'sort' => 8,
    ],
];
