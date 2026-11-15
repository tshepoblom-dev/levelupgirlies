<?php

$field = fn (string $name, string $title, array $extra = []) => array_merge([
    'name' => $name,
    'title' => $title,
    'type' => 'text',
    'channel_based' => false,
    'locale_based' => false,
], $extra);

return [
    [
        'key' => 'sales.payment_methods.layup',
        'name' => 'layup::app.admin.title',
        'info' => 'layup::app.admin.info',
        'sort' => 7,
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
            $field('api_key', 'layup::app.admin.api-key', [
                'type' => 'password',
                'depends' => 'active:1',
                'validation' => 'required_if:active,1',
            ]),
            $field('webhook_secret', 'layup::app.admin.webhook-secret', [
                'info' => 'layup::app.admin.webhook-secret-info',
                'depends' => 'active:1',
                'validation' => 'required_if:active,1|nullable|alpha_num|min:16',
            ]),
            $field('production_api_url', 'layup::app.admin.production-api-url', [
                'info' => 'layup::app.admin.production-api-url-info',
                'validation' => 'nullable|url',
            ]),
            $field('deposit_type', 'layup::app.admin.deposit-type', [
                'type' => 'select',
                'options' => [
                    ['title' => 'layup::app.admin.deposit-types.percentage', 'value' => 'PERCENTAGE'],
                    ['title' => 'layup::app.admin.deposit-types.flat', 'value' => 'FLAT'],
                    ['title' => 'layup::app.admin.deposit-types.instalment', 'value' => 'INSTALMENT'],
                ],
            ]),
            $field('deposit_percentage', 'layup::app.admin.deposit-percentage', [
                'validation' => 'nullable|numeric|between:1,100',
            ]),
            $field('deposit_amount', 'layup::app.admin.deposit-amount', [
                'info' => 'layup::app.admin.deposit-amount-info',
                'validation' => 'nullable|numeric|min:0',
            ]),
            $field('min_months', 'layup::app.admin.min-months', [
                'validation' => 'nullable|integer|min:0',
            ]),
            $field('max_months', 'layup::app.admin.max-months', [
                'validation' => 'nullable|integer|min:1',
            ]),
            $field('expire_minutes', 'layup::app.admin.expire-minutes', [
                'info' => 'layup::app.admin.expire-minutes-info',
                'validation' => 'nullable|integer|min:10',
            ]),
            $field('min_order_total', 'layup::app.admin.min-order-total', [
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
                'name' => 'sort',
                'title' => 'admin::app.configuration.index.sales.payment-methods.sort-order',
                'type' => 'select',
                'options' => array_map(fn ($i) => ['title' => (string) $i, 'value' => $i], range(1, 8)),
            ],
        ],
    ],
];
