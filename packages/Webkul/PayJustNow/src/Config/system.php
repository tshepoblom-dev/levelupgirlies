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
        'key' => 'sales.payment_methods.payjustnow',
        'name' => 'payjustnow::app.admin.title',
        'info' => 'payjustnow::app.admin.info',
        'sort' => 6,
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
            $text('merchant_account_id', 'payjustnow::app.admin.merchant-account-id', [
                'depends' => 'active:1',
                'validation' => 'required_if:active,1',
            ]),
            $text('api_key', 'payjustnow::app.admin.api-key', [
                'type' => 'password',
                'depends' => 'active:1',
                'validation' => 'required_if:active,1',
            ]),
            $text('signing_key', 'payjustnow::app.admin.signing-key', [
                'type' => 'password',
                'info' => 'payjustnow::app.admin.signing-key-info',
            ]),
            $text('callback_failures_email', 'payjustnow::app.admin.callback-failures-email', [
                'validation' => 'nullable|email',
            ]),
            $text('min_order_total', 'payjustnow::app.admin.min-order-total', [
                'info' => 'payjustnow::app.admin.limits-info',
                'validation' => 'nullable|numeric|min:0',
            ]),
            $text('max_order_total', 'payjustnow::app.admin.max-order-total', [
                'info' => 'payjustnow::app.admin.limits-info',
                'validation' => 'nullable|numeric|min:0',
            ]),
            $text('order_expiry_minutes', 'payjustnow::app.admin.order-expiry-minutes', [
                'info' => 'payjustnow::app.admin.order-expiry-minutes-info',
                'validation' => 'nullable|integer|between:10,7200',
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
                'name' => 'sort',
                'title' => 'admin::app.configuration.index.sales.payment-methods.sort-order',
                'type' => 'select',
                'options' => array_map(fn ($i) => ['title' => (string) $i, 'value' => $i], range(1, 8)),
            ],
        ],
    ],
];
