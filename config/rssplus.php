<?php

return [
    "trusted_proxies" => env("RSSPLUS_TRUSTED_PROXIES", ""),
    'reader' => [
        'storage_bytes' => max(0, (int) env('RSSPLUS_READING_STORAGE_BYTES', 134217728)),
        'enabled' => filter_var(env('RSSPLUS_READER_ENABLED', false), FILTER_VALIDATE_BOOL),
        'public' => filter_var(env('RSSPLUS_PUBLIC_READER_ENABLED', true), FILTER_VALIDATE_BOOL),
        'allow_http' => filter_var(env('RSSPLUS_READER_ALLOW_HTTP', false), FILTER_VALIDATE_BOOL),
    ],
    'admin' => [
        'enabled' => env('RSSPLUS_ADMIN_ENABLED', false),
        'username' => env('RSSPLUS_ADMIN_USERNAME', 'admin'),
        'password_hash' => env('RSSPLUS_ADMIN_PASSWORD_HASH', ''),
        "allow_http" => env("RSSPLUS_ADMIN_ALLOW_HTTP", false),
    ],
];
