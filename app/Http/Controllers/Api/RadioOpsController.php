<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Core\ApiResponse;
use App\Models\RadioNotification;
use App\Services\Radio\RadioPanelService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Panel de Conur TV para el operador desde la app: sus emisiones, equipo, disponibilidad, programas
 * y avisos. Cada operador ve sólo lo suyo (el vínculo es RadioOperator.user_id).
 */
final class RadioOpsController extends ApiController
{
    public function agenda(Request $request, RadioPanelService $panel): JsonResponse
    {
        $operador = $panel->operadorDe($request->user());
        if ($operador === null) {
            return ApiResponse::success(['operador' => null, 'emisiones' => [], 'disponibilidad' => [], 'programas' => [], 'banco' => null]);
        }

        return ApiResponse::success([
            'operador' => ['id' => $operador->id, 'name' => $operador->name],
            'emisiones' => $panel->emisiones($operador),
            'disponibilidad' => $panel->disponibilidad($operador),
            'programas' => $panel->programas($operador),
            // Banco de horas del mes y últimos pagos (igual que el panel web).
            'banco' => $panel->banco($operador),
        ]);
    }

    public function avisos(Request $request, RadioPanelService $panel): JsonResponse
    {
        return ApiResponse::success($panel->avisos($request->user()));
    }

    public function leerAviso(Request $request, int $id): JsonResponse
    {
        $aviso = RadioNotification::query()->where('user_id', $request->user()->id)->whereKey($id)->first();
        if ($aviso === null) {
            return ApiResponse::error('Aviso no encontrado', 404, 'NOT_FOUND');
        }
        $aviso->update(['read_at' => $aviso->read_at ?? now()]);

        return ApiResponse::success(null, 200, 'Aviso leído.');
    }
}
