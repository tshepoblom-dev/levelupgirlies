<?php

return [
    [
        'key' => 'general.store_identity',
        'name' => 'shop::app.admin.store-identity.title',
        'info' => 'shop::app.admin.store-identity.info',
        'icon' => 'settings/store.svg',
        'sort' => 1,
    ], [
        'key' => 'general.store_identity.settings',
        'name' => 'shop::app.admin.store-identity.title',
        'info' => 'shop::app.admin.store-identity.settings-info',
        'sort' => 1,
        'fields' => [
            [
                'name' => 'brand_name',
                'title' => 'shop::app.admin.store-identity.brand-name',
                'type' => 'text',
                'default' => 'Level Up Girlies',
                'channel_based' => false,
                'locale_based' => false,
            ], [
                'name' => 'description',
                'title' => 'shop::app.admin.store-identity.description',
                'type' => 'textarea',
                'channel_based' => false,
                'locale_based' => false,
            ], [
                'name' => 'whatsapp_numbers',
                'title' => 'shop::app.admin.store-identity.whatsapp-numbers',
                'info' => 'shop::app.admin.store-identity.whatsapp-numbers-info',
                'type' => 'text',
                'channel_based' => false,
                'locale_based' => false,
            ], [
                'name' => 'social_links',
                'title' => 'shop::app.admin.store-identity.social-links',
                'info' => 'shop::app.admin.store-identity.social-links-info',
                'type' => 'textarea',
                'channel_based' => false,
                'locale_based' => false,
            ], [
                'name' => 'share_image',
                'title' => 'shop::app.admin.store-identity.share-image',
                'info' => 'shop::app.admin.store-identity.share-image-info',
                'type' => 'image',
                'channel_based' => false,
                'locale_based' => false,
                'validation' => 'mimes:jpeg,jpg,png,webp',
            ],
        ],
    ],
];
