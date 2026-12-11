<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Secreto de firma HMAC (HS256)
    |--------------------------------------------------------------------------
    |
    | Debe ser una cadena larga y aleatoria en producción. Si JWT_SECRET no está
    | definido, se usa APP_KEY como respaldo (menos ideal en producción).
    |
    */

    'secret' => env('JWT_SECRET'),

    /*
    |--------------------------------------------------------------------------
    | Tiempo de vida del access token (segundos)
    |--------------------------------------------------------------------------
    */

    'ttl' => (int) env('JWT_TTL', 3600),

    /*
    |--------------------------------------------------------------------------
    | Refresh token (segundos). Default 30 días.
    |--------------------------------------------------------------------------
    */

    'refresh_ttl' => (int) env('JWT_REFRESH_TTL', 60 * 60 * 24 * 30),

    /*
    |--------------------------------------------------------------------------
    | Emisor (iss)
    |--------------------------------------------------------------------------
    */

    'issuer' => env('JWT_ISSUER', env('APP_URL', 'http://localhost')),

    /*
    |--------------------------------------------------------------------------
    | Algoritmo
    |--------------------------------------------------------------------------
    */

    'algo' => 'HS256',

    /*
    |--------------------------------------------------------------------------
    | Alta pública por API (POST /api/auth/register)
    |--------------------------------------------------------------------------
    |
    | Apagada por defecto: creaba un MOZO activo en el primer local sin aprobación
    | (la web de Patuka exige aprobación para los roles de equipo). Las cuentas se
    | crean desde la web (registro con elección de rol) o la administración.
    |
    */

    'register_enabled' => (bool) env('API_REGISTER_ENABLED', false),

];
