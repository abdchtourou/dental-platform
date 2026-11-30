<?php

$env = env('APP_ENV', 'production');

return [

    /*
    | Login throttling for /admin/login, /student/login and /patient/login.
    | Only FAILED logins (wrong email or password) are counted. A successful login
    | clears the email + IP counter. Over the limit: 429 too_many_attempts.
    */
    'login' => [
        'max_per_email_ip' => (int) env('LOGIN_MAX_PER_EMAIL_IP', 5),
        'max_per_ip' => (int) env('LOGIN_MAX_PER_IP', 20),
        'decay_seconds' => (int) env('LOGIN_DECAY_SECONDS', 60),
    ],

    /*
    | Bearer token lifetime (Sanctum personal access tokens get expires_at at creation).
    */
    'tokens' => [
        'admin_ttl_minutes' => (int) env('ADMIN_TOKEN_TTL_MINUTES', 12 * 60),
        'app_ttl_minutes' => (int) env('APP_TOKEN_TTL_MINUTES', 30 * 24 * 60),
    ],

    /*
    | Request limits (named rate limiters in AppServiceProvider). Over a limit:
    | 429 {code: too_many_requests, message, retry_after} + Retry-After header.
    */
    'rate_limits' => [
        'register_per_ip_per_hour' => (int) env('RATE_REGISTER_PER_IP_PER_HOUR', 20),
        'public_per_ip_per_minute' => (int) env('RATE_PUBLIC_PER_IP_PER_MINUTE', 60),
        'app_per_user_per_minute' => (int) env('RATE_APP_PER_USER_PER_MINUTE', 120),
        'admin_per_user_per_minute' => (int) env('RATE_ADMIN_PER_USER_PER_MINUTE', 300),
        'uploads_per_user_per_10_minutes' => (int) env('RATE_UPLOADS_PER_USER_PER_10_MINUTES', 30),
        'signed_links_per_ip_per_minute' => (int) env('RATE_SIGNED_LINKS_PER_IP_PER_MINUTE', 30),
        'password_change_per_user_per_15_minutes' => (int) env('RATE_PASSWORD_CHANGE_PER_USER_PER_15_MINUTES', 5),
    ],

    /*
    | HTTP hardening.
    | - cors_allowed_origins: comma-separated origins of the admin web panel. Empty in
    |   production = no browser origin allowed (the mobile apps don't use CORS). Locally
    |   empty means "*".
    | - trusted_proxies: null (none), "*" or a comma-separated list of proxy IPs/CIDRs.
    | - force_https: API requests over plain HTTP are refused (403 https_required).
    */
    'cors_allowed_origins' => array_values(array_filter(array_map('trim', explode(',', (string) env('CORS_ALLOWED_ORIGINS', ''))))),
    'trusted_proxies' => env('TRUSTED_PROXIES'),
    'force_https' => (bool) env('FORCE_HTTPS', $env === 'production'),
    'hsts' => (bool) env('HSTS_ENABLED', $env === 'production'),

];
