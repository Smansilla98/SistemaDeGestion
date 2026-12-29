<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Core\ApiResponse;
use App\DTO\Pagination\PaginationQueryDto;
use App\Models\User;
use App\Requests\Api\StoreUserRequest;
use App\Requests\Api\UpdateUserRequest;
use App\Services\UserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * CRUD de usuarios del restaurante (JWT + rol ADMIN/GERENTE + permisos RBAC).
 */
final class UserController extends ApiController
{
    public function index(Request $request, UserService $users): JsonResponse
    {
        $restaurantId = $this->requireRestaurantId($request);
        if ($restaurantId instanceof JsonResponse) {
            return $restaurantId;
        }

        $pagination = PaginationQueryDto::fromRequest(
            $request->query('page') !== null ? (int) $request->query('page') : null,
            $request->query('per_page') !== null ? (int) $request->query('per_page') : null,
        );

        $hideSuperadmin = User::shouldHideSuperadminFrom($request->user());

        return ApiResponse::paginated($users->paginateForRestaurant($restaurantId, $pagination, $hideSuperadmin));
    }

    public function show(Request $request, int $id, UserService $users): JsonResponse
    {
        $restaurantId = $this->requireRestaurantId($request);
        if ($restaurantId instanceof JsonResponse) {
            return $restaurantId;
        }

        try {
            $row = $users->getById($id, $restaurantId, User::shouldHideSuperadminFrom($request->user()));
        } catch (InvalidArgumentException) {
            return ApiResponse::error('No encontrado', 404, 'NOT_FOUND');
        }

        return ApiResponse::success($row);
    }

    public function store(StoreUserRequest $request, UserService $users): JsonResponse
    {
        $restaurantId = $this->requireRestaurantId($request);
        if ($restaurantId instanceof JsonResponse) {
            return $restaurantId;
        }

        try {
            $row = $users->create($restaurantId, $request->validated());
        } catch (\Throwable $e) {
            return ApiResponse::fromException($e, 422, 'CREATE_ERROR');
        }

        return ApiResponse::success($row, 201);
    }

    public function update(UpdateUserRequest $request, int $id, UserService $users): JsonResponse
    {
        $restaurantId = $this->requireRestaurantId($request);
        if ($restaurantId instanceof JsonResponse) {
            return $restaurantId;
        }

        $target = User::query()->where('restaurant_id', $restaurantId)->find($id);
        if ($target !== null && ! $target->isSuperAdmin() && ! $request->user()->canManageAccount($target)) {
            return ApiResponse::error('Sólo la administración puede modificar esta cuenta', 403, 'FORBIDDEN');
        }

        try {
            $row = $users->update($id, $restaurantId, $request->validated(), $request->user()->isSuperAdmin());
        } catch (InvalidArgumentException $e) {
            return ApiResponse::error($e->getMessage(), 404, 'NOT_FOUND');
        } catch (\Throwable $e) {
            return ApiResponse::fromException($e, 422, 'UPDATE_ERROR');
        }

        return ApiResponse::success($row);
    }

    public function destroy(Request $request, int $id, UserService $users): JsonResponse
    {
        $restaurantId = $this->requireRestaurantId($request);
        if ($restaurantId instanceof JsonResponse) {
            return $restaurantId;
        }

        $target = User::query()->where('restaurant_id', $restaurantId)->find($id);
        if ($target !== null && ! $target->isSuperAdmin() && ! $request->user()->canManageAccount($target)) {
            return ApiResponse::error('Sólo la administración puede modificar esta cuenta', 403, 'FORBIDDEN');
        }

        try {
            $users->delete($id, $restaurantId, (int) $request->user()->id, $request->user()->isSuperAdmin());
        } catch (InvalidArgumentException $e) {
            $notFound = str_contains(strtolower($e->getMessage()), 'no encontrado');

            return ApiResponse::error($e->getMessage(), $notFound ? 404 : 422, $notFound ? 'NOT_FOUND' : 'DELETE_ERROR');
        }

        return ApiResponse::success(['deleted' => true], 200, 'Eliminado');
    }

    public function resetTemporaryPassword(Request $request, int $id, UserService $users): JsonResponse
    {
        $restaurantId = $this->requireRestaurantId($request);
        if ($restaurantId instanceof JsonResponse) {
            return $restaurantId;
        }

        $actor = $request->user();
        try {
            $result = $users->resetTemporaryPassword(
                $id,
                $restaurantId,
                (int) $actor->id,
                $actor->isSuperAdmin()
            );
        } catch (InvalidArgumentException $e) {
            $msg = $e->getMessage();
            $code = str_contains(strtolower($msg), 'no encontrado') ? 404 : 403;
            $key = $code === 404 ? 'NOT_FOUND' : 'FORBIDDEN';

            return ApiResponse::error($msg, $code, $key);
        } catch (\Throwable $e) {
            return ApiResponse::fromException($e, 422, 'RESET_ERROR');
        }

        return ApiResponse::success($result, 200, 'Contraseña temporal generada');
    }

    private function requireRestaurantId(Request $request): int|JsonResponse
    {
        $rid = $request->user()?->restaurant_id;
        if (! $rid) {
            return ApiResponse::error('Usuario sin restaurante asignado', 403, 'NO_RESTAURANT');
        }

        return (int) $rid;
    }
}
