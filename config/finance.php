<?php

/*
 * Payment provider configuration. Runtime values come from encrypted
 * database settings (Admin > Configuration > Payments) and fall back to
 * these env values. Sandbox defaults below are the providers' PUBLIC
 * test merchants — they only work against sandbox hosts and are refused
 * in production mode by the adapters.
 */
return [
    'providers' => [
        'esewa' => [
            'enabled' => env('ESEWA_ENABLED', false),
            'environment' => env('ESEWA_ENV', 'sandbox'),
            'product_code' => env('ESEWA_PRODUCT_CODE', 'EPAYTEST'),
            'secret_key' => env('ESEWA_SECRET_KEY', '8gBm/:&EnhH.1/q'), // public UAT secret, sandbox only
        ],
        'khalti' => [
            'enabled' => env('KHALTI_ENABLED', false),
            'environment' => env('KHALTI_ENV', 'sandbox'),
            'secret_key' => env('KHALTI_SECRET_KEY', ''),
        ],
        'fonepay' => [
            'enabled' => env('FONEPAY_ENABLED', false),
            'environment' => env('FONEPAY_ENV', 'sandbox'),
            'pid' => env('FONEPAY_PID', 'NBQM'),
            'secret_key' => env('FONEPAY_SECRET_KEY', 'a7e3512f5032480a83137793cb2021dc'), // public dev secret, sandbox only
            'username' => env('FONEPAY_USERNAME', ''),
            'password' => env('FONEPAY_PASSWORD', ''),
            'verification_url' => env('FONEPAY_VERIFICATION_URL', ''),
        ],
        'connectips' => [
            'enabled' => env('CONNECTIPS_ENABLED', false),
            'environment' => env('CONNECTIPS_ENV', 'sandbox'),
            'merchant_id' => env('CONNECTIPS_MERCHANT_ID', ''),
            'app_id' => env('CONNECTIPS_APP_ID', ''),
            'app_name' => env('CONNECTIPS_APP_NAME', 'ASK ASTRO'),
            'app_password' => env('CONNECTIPS_APP_PASSWORD', ''),
            'private_key_path' => env('CONNECTIPS_PRIVATE_KEY_PATH', ''), // .pfx/.pem on server, never in DB
            'private_key_password' => env('CONNECTIPS_PRIVATE_KEY_PASSWORD', ''),
        ],
        'manual' => [
            'enabled' => env('MANUAL_PAYMENT_ENABLED', true),
            'environment' => 'production',
            'bank_name' => env('MANUAL_BANK_NAME', ''),
            'account_name' => env('MANUAL_ACCOUNT_NAME', ''),
            'account_number' => env('MANUAL_ACCOUNT_NUMBER', ''),
            'instructions' => env('MANUAL_PAYMENT_INSTRUCTIONS', ''),
        ],
        'stripe' => [
            'enabled' => env('STRIPE_ENABLED', false),
            'environment' => env('STRIPE_ENV', 'sandbox'),
            'secret_key' => env('STRIPE_SECRET_KEY', ''),
            'webhook_secret' => env('STRIPE_WEBHOOK_SECRET', ''),
            'currency' => env('STRIPE_CURRENCY', 'USD'),
        ],
    ],
];
