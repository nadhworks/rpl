<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS) Configuration
    |--------------------------------------------------------------------------
    |
    | Here you may configure your settings for cross-origin resource sharing
    | or "CORS". This determines what cross-origin operations may execute
    | in web browsers. You are free to adjust these settings as needed.
    |
    | To learn more: https://developer.mozilla.org/en-US/docs/Web/HTTP/CORS
    |
    */

    // URL path mana saja yang boleh diakses dari luar (Frontend)
    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    // Metode HTTP yang diizinkan (GET, POST, PUT, DELETE, dll)
    'allowed_methods' => ['*'],

    // Domain mana yang boleh mengakses API ini
    // Mengambil dari .env (FRONTEND_URL) atau default ke localhost:5173
    'allowed_origins' => [
        env('FRONTEND_URL', 'http://localhost:3000'),
    ],

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 0,

    // WAJIB TRUE agar cookie login/session bisa tersimpan di browser
    'supports_credentials' => true,

];