<?php

namespace App\Http\Controllers\Print;

use App\Http\Controllers\Controller;
use App\Services\PrintBridge;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Cola de impresión para la web abierta en el equipo de la impresora (sesión web del local).
 */
class PrintJobController extends Controller
{
    public function __construct(private PrintBridge $bridge) {}

    public function pendientes(Request $request): JsonResponse
    {
        return response()->json(['jobs' => $this->bridge->pendientes((int) $request->user()->restaurant_id)]);
    }

    public function reclamar(Request $request, int $job): JsonResponse
    {
        $url = $this->bridge->reclamar($job, (int) $request->user()->restaurant_id, (int) $request->user()->id);

        if ($url === null) {
            return response()->json(['ok' => false, 'message' => 'Ya lo tomó otro equipo'], 409);
        }

        return response()->json(['ok' => true, 'url' => $url]);
    }

    public function impresa(Request $request, int $job): JsonResponse
    {
        $ok = $this->bridge->marcarImpresa($job, (int) $request->user()->restaurant_id);

        return response()->json(['ok' => $ok], $ok ? 200 : 409);
    }
}
