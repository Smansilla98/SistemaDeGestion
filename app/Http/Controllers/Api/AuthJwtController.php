<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Core\ApiResponse;
use App\DTO\Auth\LoginCredentialsDto;
use App\DTO\Auth\RegisterUserDto;
use App\Exceptions\ApiException;
use App\Services\JwtAuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Autenticación stateless con JWT + refresh (web SPA / mobile nativo).
 */
final class AuthJwtController extends ApiController
{
    public function login(Request $request, JwtAuthService $auth): JsonResponse
    {
        $validated = $request->validate([
            'username' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
        ]);

        try {
            $payload = $auth->login(LoginCredentialsDto::fromArray($validated), $request);
        } catch (ApiException $e) {
            return ApiResponse::error(
                $e->getMessage(),
                $e->getStatusCode(),
                $e->getErrorCode(),
                $e->getErrors()
            );
        }

        return ApiResponse::success($payload->toArray());
    }

    public function register(Request $request, JwtAuthService $auth): JsonResponse
    {
        if (! config('jwt.register_enabled')) {
            return ApiResponse::error('El alta de cuentas desde la app está deshabilitada. Pedile una cuenta a la administración.', 403, 'REGISTER_DISABLED');
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        try {
            $payload = $auth->register(RegisterUserDto::fromArray($validated), $request);
        } catch (ApiException $e) {
            return ApiResponse::error(
                $e->getMessage(),
                $e->getStatusCode(),
                $e->getErrorCode(),
                $e->getErrors()
            );
        }

        return ApiResponse::success($payload->toArray(), 201);
    }

    public function refresh(Request $request, JwtAuthService $auth): JsonResponse
    {
        $validated = $request->validate([
            'refresh_token' => ['required', 'string', 'min:32'],
        ]);

        try {
            $payload = $auth->refresh($validated['refresh_token'], $request);
        } catch (ApiException $e) {
            return ApiResponse::error(
                $e->getMessage(),
                $e->getStatusCode(),
                $e->getErrorCode(),
                $e->getErrors()
            );
        }

        return ApiResponse::success($payload->toArray());
    }

    public function logout(Request $request, JwtAuthService $auth): JsonResponse
    {
        $validated = $request->validate([
            'refresh_token' => ['nullable', 'string'],
        ]);

        $auth->logout($validated['refresh_token'] ?? null);

        return ApiResponse::success(['revoked' => true], 200, 'Sesión cerrada');
    }

    public function me(Request $request, JwtAuthService $auth): JsonResponse
    {
        $user = $request->user();
        if ($user === null) {
            return ApiResponse::error('No autenticado', 401, 'UNAUTHENTICATED');
        }

        return ApiResponse::success($auth->me($user, (bool) $request->attributes->get('branch_selected', false)));
    }

    public function selectBranch(Request $request, JwtAuthService $auth): JsonResponse
    {
        $validated = $request->validate([
            'restaurant_id' => ['required', 'integer'],
            'refresh_token' => ['nullable', 'string'],
        ]);

        $user = $request->user();
        if ($user === null) {
            return ApiResponse::error('No autenticado', 401, 'UNAUTHENTICATED');
        }

        try {
            $payload = $auth->selectBranch(
                $user,
                (int) $validated['restaurant_id'],
                $validated['refresh_token'] ?? null,
                $request
            );
        } catch (ApiException $e) {
            return ApiResponse::error(
                $e->getMessage(),
                $e->getStatusCode(),
                $e->getErrorCode(),
                $e->getErrors()
            );
        }

        return ApiResponse::success($payload->toArray());
    }
}
