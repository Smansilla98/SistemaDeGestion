<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Core\ApiResponse;
use App\Http\Controllers\Concerns\OrganizationContext;
use App\Models\RadioNotification;
use App\Models\RadioOperator;
use App\Models\RadioProgram;
use App\Models\RadioSlot;
use App\Services\Radio\RadioCatalogService;
use App\Services\Radio\RadioGridService;
use App\Services\Radio\RadioNotifier;
use App\Services\Radio\RadioSpaceOccupancy;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Administración de Conur TV desde la app: grilla semanal, emisiones, avisos de WhatsApp pendientes
 * y planilla de programas. Las reglas (cruces, avisos, normalización) viven en RadioGridService y
 * RadioCatalogService, las mismas que usa la web.
 */
final class RadioAdminOpsController extends ApiController
{
    use OrganizationContext;

    /** Semana (lunes a domingo) que contiene ?desde=YYYY-MM-DD; con ?operador=ID sólo sus emisiones y sin bloques del espacio. */
    public function grid(Request $request, RadioSpaceOccupancy $espacio, RadioNotifier $avisos): JsonResponse
    {
        $org = $this->org();
        $request->validate(['desde' => ['nullable', 'date'], 'operador' => ['nullable', 'integer']]);
        $desde = CarbonImmutable::parse($request->input('desde', today()->toDateString()))->startOfWeek();
        $hasta = $desde->addDays(6);

        $operador = $request->filled('operador')
            ? RadioOperator::query()->where('restaurant_id', $org)->find((int) $request->input('operador'))
            : null;

        $consulta = RadioSlot::query()->with(['program', 'operators'])->where('restaurant_id', $org)
            ->whereBetween('starts_at', [$desde->startOfDay(), $hasta->endOfDay()]);
        if ($operador) {
            $consulta->whereHas('operators', fn ($q) => $q->whereKey($operador->id));
        }
        $slots = $consulta->orderBy('starts_at')->get()->groupBy(fn (RadioSlot $s) => $s->starts_at->toDateString());
        $bloques = $operador ? collect() : $espacio->between($org, $desde, $hasta)->groupBy(fn ($b) => $b['start']->toDateString());

        $dias = [];
        for ($d = $desde; $d->lte($hasta); $d = $d->addDay()) {
            $fecha = $d->toDateString();
            $dias[] = [
                'date' => $fecha,
                'slots' => $slots->get($fecha, collect())->map(fn (RadioSlot $s) => self::slotRow($s))->values()->all(),
                'space' => $bloques->get($fecha, collect())->map(fn (array $b) => [
                    'start' => $b['start']->format('H:i'), 'end' => $b['end']->format('H:i'), 'label' => $b['label'],
                ])->values()->all(),
            ];
        }

        return ApiResponse::success([
            'from' => $desde->toDateString(), 'to' => $hasta->toDateString(),
            'previous' => $desde->subWeek()->toDateString(), 'next' => $desde->addWeek()->toDateString(),
            'operator_filter' => $operador ? ['id' => $operador->id, 'name' => $operador->name] : null,
            'days' => $dias,
            'programs' => RadioProgram::query()->where('restaurant_id', $org)->where('is_active', true)->orderBy('name')->get()
                ->map(fn (RadioProgram $p) => ['id' => $p->id, 'name' => $p->name, 'duration_minutes' => (int) $p->duration_minutes,
                    'requires_studio' => (bool) $p->requires_studio, 'color' => $p->color])->values()->all(),
            'operators' => RadioOperator::query()->where('restaurant_id', $org)->where('is_active', true)->orderBy('name')->get()
                ->map(fn (RadioOperator $o) => ['id' => $o->id, 'name' => $o->name])->values()->all(),
            'triggers' => $avisos->disparadoresDelLocal($org),
            'pending_whatsapp' => RadioNotification::query()->with('operator')->where('restaurant_id', $org)
                ->where('channel', 'whatsapp')->where('status', RadioNotification::PENDIENTE)
                ->orderBy('created_at')->limit(50)->get()
                ->map(fn (RadioNotification $n) => [
                    'id' => $n->id, 'operator' => $n->operator?->name, 'title' => $n->title, 'message' => $n->message,
                    'whatsapp_url' => $n->whatsapp_url, 'trigger' => $n->trigger, 'created_at' => $n->created_at?->toIso8601String(),
                ])->values()->all(),
            'can' => ['create' => $this->can('radio.create'), 'update' => $this->can('radio.update')],
        ]);
    }

    public function storeSlot(Request $request, RadioGridService $grilla): JsonResponse
    {
        $org = $this->org();
        $slot = $grilla->crear($org, $request->validate(RadioGridService::emisionRules($org)), (int) $this->user()->id);

        return ApiResponse::success(self::slotRow($slot->fresh(['program', 'operators'])), 201, 'Emisión agendada. Se avisó a los operadores.');
    }

    public function updateSlot(Request $request, RadioGridService $grilla, int $id): JsonResponse
    {
        $slot = RadioSlot::query()->where('restaurant_id', $this->org())->find($id);
        if ($slot === null) {
            return $this->notFound('Emisión no encontrada');
        }
        $grilla->asegurarEditable($slot);
        $slot = $grilla->actualizar($slot, $request->validate(RadioGridService::emisionRules($this->org())));

        return ApiResponse::success(self::slotRow($slot), 200, 'Emisión actualizada. Se avisó a los operadores que corresponde.');
    }

    public function cancelSlot(RadioGridService $grilla, int $id): JsonResponse
    {
        $slot = RadioSlot::query()->where('restaurant_id', $this->org())->find($id);
        if ($slot === null) {
            return $this->notFound('Emisión no encontrada');
        }
        $grilla->cancelar($slot);

        return ApiResponse::success(self::slotRow($slot->fresh(['program', 'operators'])), 200, 'Emisión cancelada. Su horario queda libre y se avisó a los operadores.');
    }

    public function markWhatsappSent(RadioGridService $grilla, int $id): JsonResponse
    {
        $aviso = RadioNotification::query()->where('restaurant_id', $this->org())->find($id);
        if ($aviso === null) {
            return $this->notFound('Aviso no encontrado');
        }
        $grilla->marcarWhatsappEnviado($aviso);

        return ApiResponse::success(['id' => $aviso->id, 'status' => $aviso->status, 'sent_at' => $aviso->sent_at?->toIso8601String()], 200, 'Aviso marcado como enviado.');
    }

    public function programs(): JsonResponse
    {
        $programas = RadioProgram::query()->with('operators')->where('restaurant_id', $this->org())->orderBy('name')->get();

        return ApiResponse::success([
            'programs' => $programas->map(fn (RadioProgram $p) => self::programRow($p))->values()->all(),
            'can' => ['create' => $this->can('radio.create'), 'update' => $this->can('radio.update'), 'delete' => $this->can('radio.delete')],
        ]);
    }

    public function program(int $id): JsonResponse
    {
        $programa = RadioProgram::query()->with('operators')->where('restaurant_id', $this->org())->find($id);

        return $programa === null ? $this->notFound('Programa no encontrado') : ApiResponse::success(self::programRow($programa));
    }

    public function storeProgram(Request $request, RadioCatalogService $catalogo): JsonResponse
    {
        $org = $this->org();
        $programa = $catalogo->guardarPrograma($org, null, $request->validate(RadioCatalogService::programRules($org)),
            $request->boolean('requires_studio'), $request->boolean('is_active'));

        return ApiResponse::success(self::programRow($programa->fresh('operators')), 201, "Programa «{$programa->name}» cargado en la planilla.");
    }

    public function updateProgram(Request $request, RadioCatalogService $catalogo, int $id): JsonResponse
    {
        $org = $this->org();
        $programa = RadioProgram::query()->where('restaurant_id', $org)->find($id);
        if ($programa === null) {
            return $this->notFound('Programa no encontrado');
        }
        $catalogo->guardarPrograma($org, $programa, $request->validate(RadioCatalogService::programRules($org)),
            $request->boolean('requires_studio'), $request->boolean('is_active'));

        return ApiResponse::success(self::programRow($programa->fresh('operators')), 200, 'Programa actualizado.');
    }

    public function destroyProgram(int $id): JsonResponse
    {
        $programa = RadioProgram::query()->where('restaurant_id', $this->org())->find($id);
        if ($programa === null) {
            return $this->notFound('Programa no encontrado');
        }
        $programa->delete();

        return ApiResponse::success(null, 200, 'Programa eliminado de la planilla.');
    }

    /** @return array<string, mixed> */
    public static function slotRow(RadioSlot $s): array
    {
        return [
            'id' => $s->id,
            'date' => $s->starts_at->toDateString(),
            'start' => $s->starts_at->format('H:i'),
            'end' => $s->ends_at->format('H:i'),
            'starts_at' => $s->starts_at->toIso8601String(),
            'ends_at' => $s->ends_at->toIso8601String(),
            'program' => $s->program ? ['id' => $s->program->id, 'name' => $s->program->name, 'host' => $s->program->host, 'color' => $s->program->color] : null,
            'operators' => $s->operators->map(fn (RadioOperator $o) => ['id' => $o->id, 'name' => $o->name])->values()->all(),
            'requires_studio' => (bool) $s->requires_studio,
            'status' => $s->status,
            'cancelled' => $s->status === RadioSlot::CANCELADO,
            'notes' => $s->notes,
            'triggers' => $s->triggers,
        ];
    }

    /** @return array<string, mixed> */
    public static function programRow(RadioProgram $p): array
    {
        return [
            'id' => $p->id,
            'name' => $p->name,
            'host' => $p->host,
            'description' => $p->description,
            'duration_minutes' => (int) $p->duration_minutes,
            'operators_needed' => (int) $p->operators_needed,
            'weekday' => $p->weekday !== null ? (int) $p->weekday : null,
            'weekday_label' => $p->weekday !== null ? (RadioProgram::DIAS[(int) $p->weekday] ?? null) : null,
            'preferred_start' => $p->preferred_start !== null ? substr((string) $p->preferred_start, 0, 5) : null,
            'requires_studio' => (bool) $p->requires_studio,
            'is_active' => (bool) $p->is_active,
            'color' => $p->color,
            'operators' => $p->operators->map(fn (RadioOperator $o) => ['id' => $o->id, 'name' => $o->name])->values()->all(),
        ];
    }

    private function notFound(string $message): JsonResponse
    {
        return ApiResponse::error($message, 404, 'NOT_FOUND');
    }
}
