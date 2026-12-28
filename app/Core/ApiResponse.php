<?php

declare(strict_types=1);

namespace App\Core;

use App\Support\MensajeError;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;

/**
 * Respuestas JSON homogéneas para la API (portfolio / clientes móviles).
 */
final class ApiResponse
{
    /**
     * @param  array<array-key, mixed>|object|null  $data  objeto o lista: ambos son JSON válido
     */
    public static function success(mixed $data = null, int $status = 200, ?string $message = null): JsonResponse
    {
        $body = [
            'success' => true,
            'data' => $data,
        ];
        if ($message !== null) {
            $body['message'] = $message;
        }

        return response()->json($body, $status);
    }

    /**
     * @param  array<string, mixed>|null  $extra  metadatos adicionales junto a meta
     */
    public static function paginated(LengthAwarePaginator $paginator, ?string $message = null, ?array $extra = null): JsonResponse
    {
        $meta = [
            'current_page' => $paginator->currentPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
            'last_page' => $paginator->lastPage(),
            'from' => $paginator->firstItem(),
            'to' => $paginator->lastItem(),
        ];
        if ($extra !== null) {
            $meta = array_merge($meta, $extra);
        }

        $body = [
            'success' => true,
            'data' => $paginator->items(),
            'meta' => $meta,
        ];
        if ($message !== null) {
            $body['message'] = $message;
        }

        return response()->json($body, 200);
    }

    /**
     * @param  array<string, mixed>|null  $errors  errores de validación u otros datos para el cliente
     */
    public static function error(string $message, int $status = 400, ?string $code = null, ?array $errors = null): JsonResponse
    {
        $body = [
            'success' => false,
            'message' => $message,
        ];
        if ($code !== null) {
            $body['code'] = $code;
        }
        if ($errors !== null) {
            $body['errors'] = $errors;
        }

        return response()->json($body, $status);
    }

    /**
     * Error a partir de una excepción, sin filtrar detalles internos: los mensajes de reglas
     * de negocio se muestran; los de base de datos o errores de PHP se registran y se responde
     * un mensaje genérico (antes se devolvía el SQLSTATE al cliente).
     */
    public static function fromException(\Throwable $e, int $status = 422, ?string $code = null): JsonResponse
    {
        if (MensajeError::interno($e)) {
            return self::error(MensajeError::seguro($e), 500, $code);
        }

        return self::error($e->getMessage(), $status, $code);
    }
}
