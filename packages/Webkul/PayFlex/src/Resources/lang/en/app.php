<?php

return [
    'admin' => [
        'title' => 'PayFlex',
        'info' => 'Let customers pay in 4 interest-free instalments while you are paid upfront. Only available in ZAR. Get your Client ID and Secret from the PayFlex integrations team; nothing else needs setting up.',
        'client-id' => 'Client ID',
        'client-secret' => 'Client Secret',
        'min-order-total' => 'Minimum order total (R)',
        'max-order-total' => 'Maximum order total (R)',
        'limits-info' => 'Leave at 0 to use the limits PayFlex sets for your account. Only fill in to narrow them.',
        'product-widget' => 'Show PayFlex calculator on product pages',
        'product-widget-info' => 'Shows "4 interest-free payments of R…" with the PayFlex logo under the product price.',
    ],

    'shop' => [
        'payment-cancelled' => 'Your PayFlex payment was not completed. Your cart has been kept so you can try again.',
        'payment-error' => 'We could not start your PayFlex payment. Please try again or choose another payment method.',
    ],

    'refund' => [
        'failed' => 'PayFlex did not accept the refund: :reason. The refund was not saved.',
    ],
];
