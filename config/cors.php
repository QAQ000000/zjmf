<?php

return [
    // /api/upgrade/* uses the web session, including the same-origin CORS policy.
    'paths' => [
        'api/host_server', 'api/host', 'api/host/*', 'api/ticket_reply', 'api/ticket_reply/*',
        'api/exec_module_func', 'api/oauth/*', 'api/product/*', 'sanctum/csrf-cookie',
        'openapi/*', 'v1/*', 'zjmf_api_login', 'document',
    ],
    'allowed_methods' => ['*'],
    'allowed_origins' => ['*'],
    'allowed_headers' => ['*'],
    'supports_credentials' => false,
];
