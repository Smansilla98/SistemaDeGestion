<?php

namespace App\Support;

use App\Models\User;
use App\Services\ModuleLicenseService;
use App\Services\PermissionService;
use Illuminate\Support\Facades\Route;

/** Si una cuenta puede abrir una pantalla según su permiso, el módulo contratado y el rol que exige su ruta. */
final class AccesoPantalla
{
    public static function permite(User $user, string $ruta, ?string $permiso = null): bool
    {
        if ($permiso !== null && ! app(PermissionService::class)->allowed($user, $permiso)) {
            return false;
        }
        $licencias = app(ModuleLicenseService::class);
        $modulo = $licencias->moduleForWebRoute($ruta);
        if ($modulo !== null && ! $licencias->enabledForUser($user, $modulo)) {
            return false;
        }
        if ($user->isSuperAdmin()) {
            return true;
        }
        foreach (Route::getRoutes()->getByName($ruta)?->gatherMiddleware() ?? [] as $middleware) {
            if (is_string($middleware) && str_starts_with($middleware, 'role:')
                && ! in_array($user->role, explode(',', substr($middleware, 5)), true)) {
                return false;
            }
        }

        return true;
    }
}
