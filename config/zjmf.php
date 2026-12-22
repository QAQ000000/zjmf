<?php

return [
    'credential_key' => env('ZJMF_CREDENTIAL_KEY'),
    'version' => '3.5.8',
    'admin_prefix' => env('ADMIN_PATH', 'admin'),
    'agent_origin' => env('ZJMF_AGENT_ORIGIN'),
    'resource_pool_url' => env('ZJMF_RESOURCE_POOL_URL', ''),
    'outbound_tls_verify' => env('ZJMF_OUTBOUND_TLS_VERIFY', true),
    // ClientJwt also retires the published legacy default at runtime, including cached configuration.
    'jwt_key' => env('ZJMF_JWT_KEY') ?: env('APP_KEY'),
    // Must match the key and IV hardcoded in the theme's public.js, which encrypts
    // the login password before submission. A site that copies .env.example without
    // setting these would otherwise decrypt with a different key and reject every
    // login, so the fallback is kept in step with the shipped scripts.
    'aes' => [
        'key' => env('ZJMF_AES_KEY', 'BibrIyAiQ8kd1EsK'),
        'iv' => env('ZJMF_AES_IV', 'cd4b8b5f1c4305f1'),
    ],
    'fee_type' => 'CNY',
    'default_upload_size' => 2097152,
    'default_upload_ext' => ['jpg', 'jpeg', 'png', 'gif'],
    'plugin_types' => ['gateways', 'certification', 'sms', 'mail', 'oauth', 'servers'],
    'paths' => [
        'plugins' => public_path('plugins'),
        'themes' => public_path('themes'),
        'uploads' => public_path('upload'),
    ],
];
