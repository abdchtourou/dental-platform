<?php

$origins = array_values(array_filter(array_map('trim', explode(',', (string) env('CORS_ALLOWED_ORIGINS', '')))));

return [
    'paths' => ['api/*'],
    'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],
    // Never a wildcard outside local: list the admin panel origin(s) in CORS_ALLOWED_ORIGINS.
    'allowed_origins' => $origins ?: (env('APP_ENV') === 'local' ? ['*'] : []),
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['Accept', 'Authorization', 'Content-Type', 'Idempotency-Key', 'X-Requested-With'],
    'exposed_headers' => ['Retry-After', 'Idempotent-Replayed'],
    'max_age' => 600,
    'supports_credentials' => false, // bearer tokens, no cookies
];
