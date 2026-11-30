<?php

return [
    'version' => '3.5.8',
    'admin_prefix' => env('ADMIN_PATH', 'admin'),
    'resource_pool_url' => env('ZJMF_RESOURCE_POOL_URL', ''),
    'outbound_tls_verify' => env('ZJMF_OUTBOUND_TLS_VERIFY', true),
    'jwt_key' => env('ZJMF_JWT_KEY'),
    // These defaults support the legacy browser password format and existing stored credentials.
    'aes' => [
        'key' => env('ZJMF_AES_KEY', 'idcsmart.finance'),
        'iv' => env('ZJMF_AES_IV', '9311019310287172'),
    ],
    'fee_type' => 'CNY',
    'default_upload_size' => 2097152,
    'default_upload_ext' => ['jpg', 'jpeg', 'png', 'gif'],
    'plugin_types' => ['gateways', 'addons', 'certification', 'sms', 'mail', 'oauth', 'servers', 'behavior'],
    'paths' => [
        'plugins' => public_path('plugins'),
        'themes' => public_path('themes'),
        'uploads' => public_path('upload'),
    ],
];
