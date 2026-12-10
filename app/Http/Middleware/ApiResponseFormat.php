<?php

namespace App\Http\Middleware;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Formato uniforme opcional (header `X-Api-Format: 2`), para la app nueva sin romper la actual:
 * - fechas siempre ISO 8601 con zona del local (hoy conviven "…Z" en UTC, "-03:00" y "Y-m-d H:i:s" sin zona);
 * - booleanos `is_*` / `has_*` como true/false (las filas crudas los devuelven 0/1);
 * - `payment_breakdown` siempre objeto (vacío salía como lista []).
 * Sin el header la respuesta queda exactamente igual que antes.
 */
class ApiResponseFormat
{
    private const FECHA = '/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}(:\d{2}(\.\d+)?)?(Z|[+-]\d{2}:?\d{2})?$/';

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($request->header('X-Api-Format') !== '2' || ! $response instanceof JsonResponse) {
            return $response;
        }

        $response->setData($this->normalizar($response->getData(true)));
        $response->headers->set('X-Api-Format', '2');

        return $response;
    }

    private function normalizar(mixed $valor, ?string $clave = null): mixed
    {
        if (is_array($valor)) {
            if ($clave === 'payment_breakdown' && $valor === []) {
                return new \stdClass;
            }
            $salida = [];
            foreach ($valor as $k => $v) {
                $salida[$k] = $this->normalizar($v, is_string($k) ? $k : null);
            }

            return $salida;
        }

        if ($clave !== null && (str_starts_with($clave, 'is_') || str_starts_with($clave, 'has_')) && ($valor === 0 || $valor === 1 || $valor === '0' || $valor === '1')) {
            return (bool) (int) $valor;
        }

        if (is_string($valor) && strlen($valor) >= 16 && strlen($valor) <= 35 && preg_match(self::FECHA, $valor)) {
            try {
                // Sin zona = hora del local (config app.timezone); con zona se respeta y se pasa al local.
                return CarbonImmutable::parse($valor, config('app.timezone'))
                    ->setTimezone(config('app.timezone'))
                    ->toIso8601String();
            } catch (\Throwable) {
                return $valor;
            }
        }

        return $valor;
    }
}
