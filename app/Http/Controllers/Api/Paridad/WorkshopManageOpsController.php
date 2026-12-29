<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Paridad;

use App\Core\ApiResponse;
use App\Http\Controllers\Api\ApiController;
use App\Models\ActivityCategory;
use App\Models\Contact;
use App\Models\DistributionRule;
use App\Models\Workshop;
use App\Models\WorkshopSchedule;
use App\Services\Community\WorkshopService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Alta, edición y baja de talleres desde la app. Validación, horarios, clases próximas y regla
 * de borrado viven en WorkshopService (los mismos que la web). El profe es un contacto
 * (teacher_contact_id), como en la web.
 */
final class WorkshopManageOpsController extends ApiController
{
    public function __construct(private readonly WorkshopService $service) {}

    public function teachers(Request $request): JsonResponse
    {
        return ApiResponse::success($this->teacherRows((int) $request->user()->restaurant_id));
    }

    /** Todo lo que el formulario necesita: profes, reglas de reparto, categorías, estados y días. */
    public function formOptions(Request $request): JsonResponse
    {
        $rid = (int) $request->user()->restaurant_id;

        return ApiResponse::success([
            'teachers' => $this->teacherRows($rid),
            'distribution_rules' => DistributionRule::query()->withoutGlobalScopes()->where('restaurant_id', $rid)->orderBy('name')->get()
                ->map(fn (DistributionRule $r) => ['id' => $r->id, 'name' => $r->name, 'summary' => $r->summary()])->values()->all(),
            'categories' => ActivityCategory::query()->withoutGlobalScopes()->where('restaurant_id', $rid)->orderBy('name')->get()
                ->map(fn (ActivityCategory $c) => ['id' => $c->id, 'name' => $c->name, 'color' => $c->color])->values()->all(),
            'statuses' => Workshop::STATUSES,
            'weekdays' => [1 => 'Lunes', 2 => 'Martes', 3 => 'Miércoles', 4 => 'Jueves', 5 => 'Viernes', 6 => 'Sábado', 7 => 'Domingo'],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $rid = (int) $request->user()->restaurant_id;
        [$workshop, $created] = $this->service->save(null, $rid, $request->validate(WorkshopService::rules($rid)), (array) $request->input('schedules', []));

        return ApiResponse::success($this->row($workshop->fresh()) + ['sessions_created' => $created], 201,
            'Taller creado.'.$this->service->sessionsNote($workshop, $created));
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $workshop = $this->find($request, $id);
        if ($workshop === null) {
            return $this->notFound();
        }
        $rid = (int) $workshop->restaurant_id;
        [$workshop, $created] = $this->service->save($workshop, $rid, $request->validate(WorkshopService::rules($rid)), (array) $request->input('schedules', []));
        $this->service->promoteWaitlist($workshop);

        return ApiResponse::success($this->row($workshop->fresh()) + ['sessions_created' => $created], 200,
            'Taller actualizado.'.$this->service->sessionsNote($workshop, $created));
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $workshop = $this->find($request, $id);
        if ($workshop === null) {
            return $this->notFound();
        }
        if ($this->service->deleteBlocked($workshop)) {
            return ApiResponse::error(WorkshopService::DELETE_BLOCKED, 422, 'HAS_HISTORY');
        }
        $name = $workshop->name;
        $workshop->delete();

        return ApiResponse::success(null, 200, "Taller «{$name}» eliminado.");
    }

    private function find(Request $request, int $id): ?Workshop
    {
        return Workshop::query()->withoutGlobalScopes()->where('restaurant_id', (int) $request->user()->restaurant_id)->find($id);
    }

    private function notFound(): JsonResponse
    {
        return ApiResponse::error('Taller no encontrado', 404, 'NOT_FOUND');
    }

    /** @return list<array{id: int, name: string, kind: string, kind_label: string}> */
    private function teacherRows(int $rid): array
    {
        return $this->service->teacherOptions($rid)
            ->map(fn (Contact $c) => ['id' => (int) $c->id, 'name' => (string) $c->name, 'kind' => (string) $c->kind,
                'kind_label' => Contact::KINDS[$c->kind] ?? (string) $c->kind])
            ->values()->all();
    }

    /** @return array<string, mixed> */
    private function row(Workshop $w): array
    {
        $w->load(['schedules', 'teacher' => fn ($q) => $q->withoutGlobalScopes()]);

        return [
            'id' => $w->id,
            'name' => $w->name,
            'description' => $w->description,
            'status' => $w->status,
            'status_label' => Workshop::STATUSES[$w->status] ?? $w->status,
            'room' => $w->room,
            'capacity' => $w->capacity,
            'fee_cents' => (int) $w->fee_cents,
            'fee_type' => $w->fee_type,
            'fee_label' => $w->feeLabel(),
            'billing_from' => $w->billing_from?->toDateString(),
            'months' => $w->months(),
            'starts_on' => $w->starts_on?->toDateString(),
            'ends_on' => $w->ends_on?->toDateString(),
            'teacher_contact_id' => $w->teacher_contact_id,
            'teacher' => $w->teacher?->alias ?: $w->teacher?->name,
            'distribution_rule_id' => $w->distribution_rule_id,
            'activity_category_id' => $w->getAttribute('activity_category_id'),
            'schedules' => $w->schedules->map(fn (WorkshopSchedule $s) => [
                'id' => $s->id, 'weekday' => (int) $s->weekday,
                'start_time' => substr((string) $s->start_time, 0, 5), 'end_time' => substr((string) $s->end_time, 0, 5),
                'label' => $s->label(),
            ])->values()->all(),
        ];
    }
}
