<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Core\ApiResponse;
use App\Core\Access\Capabilities;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Permisos de la API: usa las mismas capacidades que la web (App\Core\Access\Capabilities).
 */
final class EnsurePermission
{
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $user = $request->user();
        if ($user === null) {
            return ApiResponse::error('No autenticado', 401, 'UNAUTHENTICATED');
        }

        // Misma regla que la web: basta con que el usuario tenga una de las claves.
        if (! collect($permissions)->contains(fn (string $p) => Capabilities::allows($user, $p))) {
            return ApiResponse::error('No tenés permiso para esta acción', 403, 'FORBIDDEN');
        }

        return $next($request);
    }
}
