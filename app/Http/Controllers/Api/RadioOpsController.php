<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Core\ApiResponse;
use App\Models\RadioNotification;
use App\Models\RadioOperator;
use App\Models\RadioSlot;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Conur TV para el operador desde la app: sus emisiones próximas y su bandeja de avisos.
 * Cada operador ve sólo lo suyo (el vínculo es RadioOperator.user_id).
 */
final class RadioOpsController extends ApiController
{
    public function agenda(Request $request): JsonResponse
    {
        $user = $request->user();
        $operador = $this->operadorDe($request);
        if ($operador === null) {
            return ApiResponse::success(['operador' => null, 'emisiones' => []]);
        }

        $desde = CarbonImmutable::now()->startOfDay();
        $hasta = $desde->addDays(30)->endOfDay();
        $emisiones = RadioSlot::query()->with(['program', 'operators'])
            ->where('restaurant_id', $user->restaurant_id)
            ->whereHas('operators', fn ($q) => $q->whereKey($operador->id))
            ->whereBetween('starts_at', [$desde, $hasta])
            ->orderBy('starts_at')->get()
            ->map(fn (RadioSlot $s) => [
                'id' => $s->id,
                'date' => $s->starts_at->toDateString(),
                'start' => $s->starts_at->format('H:i'),
                'end' => $s->ends_at->format('H:i'),
                'program' => $s->program->name,
                'host' => $s->program->host,
                'status' => $s->status,
                'cancelled' => $s->status === RadioSlot::CANCELADO,
                'operators' => $s->operators->pluck('name')->values()->all(),
                'notes' => $s->notes,
            ])->values()->all();

        return ApiResponse::success([
            'operador' => ['id' => $operador->id, 'name' => $operador->name],
            'emisiones' => $emisiones,
        ]);
    }

    public function avisos(Request $request): JsonResponse
    {
        $avisos = RadioNotification::query()
            ->where('user_id', $request->user()->id)
            ->where('channel', 'app')
            ->latest('id')->limit(50)->get()
            ->map(fn (RadioNotification $a) => [
                'id' => $a->id,
                'title' => $a->title,
                'message' => $a->message,
                'url' => $a->url,
                'trigger' => $a->trigger,
                'read' => $a->read_at !== null,
                'created_at' => $a->created_at?->toIso8601String(),
            ])->values()->all();

        return ApiResponse::success($avisos);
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

    private function operadorDe(Request $request): ?RadioOperator
    {
        return RadioOperator::query()
            ->where('restaurant_id', $request->user()->restaurant_id)
            ->where('user_id', $request->user()->id)
            ->where('is_active', true)
            ->first();
    }
}
