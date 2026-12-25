<?php

return [
    "trusted_proxies" => env("RSSPLUS_TRUSTED_PROXIES", ""),
    'admin' => [
        'enabled' => env('RSSPLUS_ADMIN_ENABLED', false),
        'username' => env('RSSPLUS_ADMIN_USERNAME', 'admin'),
        'password_hash' => env('RSSPLUS_ADMIN_PASSWORD_HASH', ''),
        "allow_http" => env("RSSPLUS_ADMIN_ALLOW_HTTP", false),
    ],
];
