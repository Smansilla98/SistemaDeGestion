<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Core\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Middleware\ResolveActiveRestaurant;
use App\Services\JwtAuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Sesión web en JSON para las islas React. Devuelve exactamente el mismo payload que /api/auth/me
 * (JwtAuthService::me), así permisos, sucursales y módulos no se duplican entre web y API.
 */
final class SessionJsonController extends Controller
{
    public function __invoke(Request $request, JwtAuthService $auth): JsonResponse
    {
        $branchSelected = $request->session()->has(ResolveActiveRestaurant::SESSION_KEY);

        return ApiResponse::success($auth->me($request->user(), $branchSelected));
    }
}
