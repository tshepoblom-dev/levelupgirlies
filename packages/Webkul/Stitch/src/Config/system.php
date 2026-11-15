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
        'key' => 'sales.payment_methods.stitch',
        'name' => 'stitch::app.admin.title',
        'info' => 'stitch::app.admin.info',
        'sort' => 8,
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
            $field('client_id', 'stitch::app.admin.client-id', [
                'depends' => 'active:1',
                'validation' => 'required_if:active,1',
            ]),
            $field('client_secret', 'stitch::app.admin.client-secret', [
                'type' => 'password',
                'depends' => 'active:1',
                'validation' => 'required_if:active,1',
            ]),
            $field('webhook_secret', 'stitch::app.admin.webhook-secret', [
                'type' => 'password',
                'info' => 'stitch::app.admin.webhook-secret-info',
            ]),
            $field('merchant_id', 'stitch::app.admin.merchant-id', [
                'info' => 'stitch::app.admin.merchant-id-info',
            ]),
            $field('beneficiary_name', 'stitch::app.admin.beneficiary-name', [
                'info' => 'stitch::app.admin.beneficiary-info',
                'validation' => 'nullable|max:20',
            ]),
            $field('beneficiary_bank', 'stitch::app.admin.beneficiary-bank', [
                'info' => 'stitch::app.admin.beneficiary-bank-info',
            ]),
            $field('beneficiary_account_number', 'stitch::app.admin.beneficiary-account-number'),
            $field('statement_reference', 'stitch::app.admin.statement-reference', [
                'info' => 'stitch::app.admin.statement-reference-info',
                'validation' => 'nullable|max:12',
            ]),
            $field('enable_card', 'stitch::app.admin.enable-card', [
                'type' => 'boolean',
                'info' => 'stitch::app.admin.enable-card-info',
            ]),
            $field('expiry_minutes', 'stitch::app.admin.expiry-minutes', [
                'validation' => 'nullable|integer|min:10',
            ]),
            $field('min_order_total', 'stitch::app.admin.min-order-total', [
                'validation' => 'nullable|numeric|min:1',
            ]),
            [
                'name' => 'active',
                'title' => 'admin::app.configuration.index.sales.payment-methods.status',
                'type' => 'boolean',
                'channel_based' => true,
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
