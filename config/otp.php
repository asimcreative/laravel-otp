<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Code format
    |--------------------------------------------------------------------------
    |
    | type: "numeric" (digits only, best for SMS) or "alphanumeric" (upper-case
    | letters and digits without the look-alikes 0/O and 1/I/L).
    |
    */

    'length' => (int) env('OTP_LENGTH', 6),

    'type' => env('OTP_TYPE', 'numeric'),

    'expiry_minutes' => (int) env('OTP_EXPIRY_MINUTES', 10),

    /*
    |--------------------------------------------------------------------------
    | Storage
    |--------------------------------------------------------------------------
    |
    | Codes live in a database table, hashed with HMAC-SHA256. Only the hash
    | is ever stored. The key defaults to APP_KEY; set OTP_HASH_KEY to rotate
    | it independently (rotating invalidates outstanding codes).
    |
    */

    'connection' => env('OTP_DB_CONNECTION'),

    'table' => 'otp_codes',

    'hash_key' => env('OTP_HASH_KEY'),

    // Load the bundled migration automatically. Set to false after publishing it.
    'load_migrations' => true,

    /*
    |--------------------------------------------------------------------------
    | Wrong attempts and lockout
    |--------------------------------------------------------------------------
    |
    | After "max_attempts" wrong codes the code is burned and the identifier
    | is locked for that purpose for "lockout_minutes": verification fails and
    | no new code can be issued until the lock expires.
    |
    */

    'max_attempts' => (int) env('OTP_MAX_ATTEMPTS', 5),

    'lockout_minutes' => (int) env('OTP_LOCKOUT_MINUTES', 15),

    /*
    |--------------------------------------------------------------------------
    | Generation rate limit
    |--------------------------------------------------------------------------
    |
    | How many codes one identifier may request per purpose in the window,
    | and in any 24 hours. The daily cap stops guesses adding up window after
    | window. Set a limit to 0 to turn it off. Uses Laravel's RateLimiter on
    | the given cache store (null = default).
    |
    */

    'rate_limit' => [
        'max_codes' => (int) env('OTP_RATE_LIMIT_MAX', 3),
        'per_minutes' => (int) env('OTP_RATE_LIMIT_MINUTES', 10),
        'max_codes_per_day' => (int) env('OTP_RATE_LIMIT_DAILY_MAX', 10),
        'cache_store' => env('OTP_RATE_LIMIT_STORE'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Identifiers
    |--------------------------------------------------------------------------
    |
    | Trim and lower-case identifiers so "User@Example.com " and
    | "user@example.com" share codes, attempts and limits.
    |
    */

    'normalize_identifiers' => true,

];
