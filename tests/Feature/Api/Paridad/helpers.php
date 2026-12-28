<?php

use App\Models\Restaurant;
use App\Services\ModuleLicenseService;

require_once __DIR__.'/../../Community/helpers.php';

/** Headers con el JWT del usuario (contraseña de orgUser). Nombre único: las funciones de Pest son globales. */
function paridadAuth(string $username): array
{
    $token = test()->postJson('/api/auth/login', ['username' => $username, 'password' => 'password123'])->assertOk()->json('data.access_token');

    return ['Authorization' => 'Bearer '.$token];
}

/** Organización sin el módulo indicado (el resto habilitado). */
function paridadOrgSin(string $module): Restaurant
{
    $org = communityOrg();
    $licenses = app(ModuleLicenseService::class);
    $licenses->save($org, array_merge(array_fill_keys(array_keys($licenses->catalog()), true), [$module => false]));

    return $org->fresh();
}
