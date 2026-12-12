<?php

return [
    'paths' => ['api/*'],
    'allowed_methods' => ['*'],
    // Native clients do not require CORS. Explicitly allow any future trusted web origins.
    'allowed_origins' => array_values(array_filter(array_map('trim', explode(',', (string) env('TABO_CORS_ORIGINS', ''))), fn (string $origin): bool => $origin !== '' && $origin !== '*')),
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['*'],
    'exposed_headers' => [],
    'max_age' => 0,
    'supports_credentials' => false,
];
