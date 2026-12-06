<?php

$text = fn (string $name, string $title, array $extra = []) => array_merge([
    'name' => $name,
    'title' => $title,
    'type' => 'text',
    'channel_based' => false,
    'locale_based' => false,
], $extra);

return [
    [
        'key' => 'sales.payment_methods.payflex',
        'name' => 'payflex::app.admin.title',
        'info' => 'payflex::app.admin.info',
        'sort' => 9,
        'fields' => [
            [
                'name' => 'title',
                'title' => 'admin::app.configuration.index.sales.payment-methods.title',
                'type' => 'text',
                'depends' => 'active:1',
                'validation' => 'required_if:active,1',
                'channel_based' => true,
                'locale_based' => true,
            ], [
                'name' => 'description',
                'title' => 'admin::app.configuration.index.sales.payment-methods.description',
                'type' => 'textarea',
                'channel_based' => true,
                'locale_based' => true,
            ], [
                'name' => 'image',
                'title' => 'admin::app.configuration.index.sales.payment-methods.logo',
                'type' => 'image',
                'info' => 'admin::app.configuration.index.sales.payment-methods.logo-information',
                'channel_based' => false,
                'locale_based' => false,
                'validation' => 'mimes:bmp,jpeg,jpg,png,webp',
            ],
            $text('client_id', 'payflex::app.admin.client-id', [
                'depends' => 'active:1',
                'validation' => 'required_if:active,1',
            ]),
            $text('client_secret', 'payflex::app.admin.client-secret', [
                'type' => 'password',
                'depends' => 'active:1',
                'validation' => 'required_if:active,1',
            ]),
            $text('min_order_total', 'payflex::app.admin.min-order-total', [
                'info' => 'payflex::app.admin.limits-info',
                'validation' => 'nullable|numeric|min:0',
            ]),
            $text('max_order_total', 'payflex::app.admin.max-order-total', [
                'info' => 'payflex::app.admin.limits-info',
                'validation' => 'nullable|numeric|min:0',
            ]),
            [
                'name' => 'active',
                'title' => 'admin::app.configuration.index.sales.payment-methods.status',
                'type' => 'boolean',
                'channel_based' => true,
                'locale_based' => false,
            ], [
                'name' => 'sandbox',
                'title' => 'admin::app.configuration.index.sales.payment-methods.sandbox',
                'type' => 'boolean',
                'channel_based' => false,
                'locale_based' => false,
            ], [
                'name' => 'product_widget',
                'title' => 'payflex::app.admin.product-widget',
                'info' => 'payflex::app.admin.product-widget-info',
                'type' => 'boolean',
                'channel_based' => true,
                'locale_based' => false,
            ], [
                'name' => 'sort',
                'title' => 'admin::app.configuration.index.sales.payment-methods.sort-order',
                'type' => 'select',
                'options' => array_map(fn ($i) => ['title' => (string) $i, 'value' => $i], range(1, 9)),
            ],
        ],
    ],
];
