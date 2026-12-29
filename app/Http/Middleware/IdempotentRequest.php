<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Idempotencia para operaciones que mueven dinero. Con el header `Idempotency-Key`:
 * - primera vez: ejecuta y guarda la respuesta si fue exitosa (2xx);
 * - reintento con la misma clave: devuelve la respuesta guardada, sin ejecutar de nuevo;
 * - clave en curso: 409 (el cliente reintenta en unos segundos);
 * - rechazo (4xx/5xx o excepción): no guarda nada, así el cliente puede corregir y reintentar.
 */
class IdempotentRequest
{
    private const TABLE = 'idempotency_keys';

    /** Un registro "procesando" más viejo que esto se considera abandonado (corte de proceso). */
    private const STALE_SECONDS = 120;

    public function handle(Request $request, Closure $next): Response
    {
        $key = trim((string) $request->header('Idempotency-Key', ''));
        $user = $request->user();

        if ($key === '' || $user === null) {
            return $next($request);
        }

        if (strlen($key) > 64) {
            return response()->json(['success' => false, 'message' => 'Idempotency-Key demasiado larga', 'code' => 'IDEMPOTENCY_KEY_INVALID'], 422);
        }

        $scope = [
            'restaurant_id' => (int) $user->restaurant_id,
            'key' => $key,
            'route' => $request->method().' '.($request->route()?->uri() ?? $request->path()),
        ];

        if (! $this->reservar($scope, (int) $user->id)) {
            $previa = DB::table(self::TABLE)->where($scope)->first();

            if ($previa && $previa->status === 'done') {
                return response((string) $previa->response_body, (int) $previa->response_status)
                    ->header('Content-Type', 'application/json')
                    ->header('Idempotent-Replayed', 'true');
            }

            return response()->json([
                'success' => false,
                'message' => 'La operación ya se está procesando. Reintentá en unos segundos.',
                'code' => 'IDEMPOTENCY_IN_PROGRESS',
            ], 409);
        }

        try {
            $response = $next($request);
        } catch (\Throwable $e) {
            DB::table(self::TABLE)->where($scope)->delete();
            throw $e;
        }

        if ($response->isSuccessful()) {
            DB::table(self::TABLE)->where($scope)->update([
                'status' => 'done',
                'response_status' => $response->getStatusCode(),
                'response_body' => $response->getContent(),
                'updated_at' => now(),
            ]);
        } else {
            DB::table(self::TABLE)->where($scope)->delete();
        }

        return $response;
    }

    /** Reserva la clave. Devuelve false si ya existe (y no es un registro abandonado). */
    private function reservar(array $scope, int $userId): bool
    {
        try {
            DB::table(self::TABLE)->insert($scope + [
                'user_id' => $userId,
                'status' => 'processing',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return true;
        } catch (QueryException) {
            $previa = DB::table(self::TABLE)->where($scope)->first();
            $abandonada = $previa && $previa->status === 'processing'
                && now()->subSeconds(self::STALE_SECONDS)->greaterThan($previa->created_at);

            if (! $abandonada) {
                return false;
            }

            DB::table(self::TABLE)->where($scope)->delete();

            return $this->reservar($scope, $userId);
        }
    }
}
