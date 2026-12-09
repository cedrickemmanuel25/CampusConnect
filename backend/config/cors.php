<?php

/*
|--------------------------------------------------------------------------
| CORS — CAMPUS CONNECT
|--------------------------------------------------------------------------
| - Front Web (React/Vite) : origine explicite, cookies autorisés (Sanctum SPA :
|   session HTTP-only + CSRF, cahier des charges §11.2).
| - Application Flutter : appels natifs, non soumis au CORS (jeton Bearer).
| Ne jamais utiliser '*' avec supports_credentials = true.
*/

$origins = array_filter(array_map('trim', explode(',', (string) env('CORS_ALLOWED_ORIGINS', env('FRONTEND_URL', 'http://localhost:5173')))));

return [

    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],

    'allowed_origins' => array_values($origins),

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['Accept', 'Authorization', 'Content-Type', 'X-Requested-With', 'X-XSRF-TOKEN', 'X-Request-Id'],

    'exposed_headers' => ['X-Request-Id', 'Retry-After'],

    'max_age' => 600,

    'supports_credentials' => true,

];
