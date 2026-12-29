<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Paridad;

use App\Core\Access\Capabilities;
use App\Core\ApiResponse;
use App\Http\Controllers\Api\ApiController;
use App\Models\ActivityEntry;
use App\Models\Contact;
use App\Models\DistributionPayout;
use App\Models\DistributionRule;
use App\Models\Event;
use App\Models\Workshop;
use App\Services\Finance\ActivityFinanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Finanzas de talleres y eventos desde la app: libro de ingresos/gastos, reglas de reparto y pagos
 * de repartos. Todo pasa por ActivityFinanceService (centavos, anulación sin borrar y pago con
 * lockForUpdate y tope de lo pendiente), igual que la web. Montos en centavos.
 */
final class FinanceOpsController extends ApiController
{
    public function __construct(private readonly ActivityFinanceService $service) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $rid = (int) $user->restaurant_id;
        $workshops = Workshop::query()->withoutGlobalScopes()->where('restaurant_id', $rid)->with('distributionRule')->orderBy('name')->get()
            ->map(fn (Workshop $w) => $this->activityRow('workshop', $w));
        $events = Event::query()->withoutGlobalScopes()->where('restaurant_id', $rid)->with('distributionRule')->latest('date')->limit(50)->get()
            ->map(fn (Event $e) => $this->activityRow('event', $e));

        return ApiResponse::success([
            'activities' => $workshops->concat($events)->values()->all(),
            'rules' => $this->rules($rid),
            'bases' => DistributionRule::BASES,
            'can_create' => Capabilities::allows($user, 'finance.write'),
            'can_settle' => Capabilities::allows($user, 'finance.settle'),
        ]);
    }

    public function storeRule(Request $request): JsonResponse
    {
        $rule = $this->service->createRule((int) $request->user()->restaurant_id, $request->validate(ActivityFinanceService::ruleRules()));

        return ApiResponse::success($this->ruleRow($rule), 201, 'Regla de reparto creada.');
    }

    public function show(Request $request, string $type, int $id): JsonResponse
    {
        $user = $request->user();
        $activity = $this->service->findActivity($type, $id, (int) $user->restaurant_id);
        if ($activity === null) {
            return $this->notFound();
        }
        $rid = (int) $activity->restaurant_id;
        $balances = $activity instanceof Workshop ? $this->service->enrollmentBalances($activity) : [];

        return ApiResponse::success($this->activityRow($type, $activity) + [
            'entries' => $activity->entries()->with(['contact', 'stage'])->latest('date')->latest('id')->get()
                ->map(fn (ActivityEntry $e) => $this->entryRow($e))->values()->all(),
            'payouts' => $activity->payouts()->latest('paid_on')->get()
                ->map(fn (DistributionPayout $p) => [
                    'id' => $p->id, 'party' => $p->party, 'amount_cents' => (int) $p->amount_cents,
                    'paid_on' => $p->paid_on?->toDateString(), 'note' => $p->note, 'voided' => $p->voided_at !== null,
                ])->values()->all(),
            'enrollments' => $activity instanceof Workshop
                ? $activity->enrollments()->with('contact')->whereIn('status', ['ACTIVA', 'FINALIZADA'])->get()
                    ->map(fn ($e) => ['id' => $e->id, 'contact_id' => $e->contact_id, 'name' => $e->contact?->name, 'status' => $e->status]
                        + ($balances[$e->id] ?? ['fee_cents' => (int) $activity->fee_cents, 'paid_cents' => 0, 'pending_cents' => (int) $activity->fee_cents]))
                    ->values()->all()
                : [],
            'stages' => $activity instanceof Event ? $this->service->stagesSummary($activity) : null,
            'rules' => $this->rules($rid),
            'contacts' => Contact::query()->withoutGlobalScopes()->where('restaurant_id', $rid)->where('is_active', true)->orderBy('name')->get(['id', 'name'])
                ->map(fn (Contact $c) => ['id' => $c->id, 'name' => $c->name])->values()->all(),
            'can_create' => Capabilities::allows($user, 'finance.write'),
            'can_settle' => Capabilities::allows($user, 'finance.settle'),
        ]);
    }

    public function setRule(Request $request, string $type, int $id): JsonResponse
    {
        $activity = $this->service->findActivity($type, $id, (int) $request->user()->restaurant_id);
        if ($activity === null) {
            return $this->notFound();
        }
        $data = $request->validate(ActivityFinanceService::setRuleRules((int) $activity->restaurant_id));
        $this->service->assignRule($activity, isset($data['distribution_rule_id']) ? (int) $data['distribution_rule_id'] : null);

        return ApiResponse::success($this->activityRow($type, $activity->fresh('distributionRule')), 200, 'Regla de reparto asignada.');
    }

    public function storeEntry(Request $request, string $type, int $id): JsonResponse
    {
        $activity = $this->service->findActivity($type, $id, (int) $request->user()->restaurant_id);
        if ($activity === null) {
            return $this->notFound();
        }
        $data = $request->validate(ActivityFinanceService::entryRules((int) $activity->restaurant_id));
        $entry = $this->service->recordValidated($activity, $data, $request->user());

        return ApiResponse::success($this->entryRow($entry->load(['contact', 'stage'])), 201,
            ($data['type'] === 'INGRESO' ? 'Ingreso' : 'Gasto').' registrado.');
    }

    /** Pago de un reparto. El servicio bloquea la actividad y no deja pagar más de lo pendiente. */
    public function storePayout(Request $request, string $type, int $id): JsonResponse
    {
        $activity = $this->service->findActivity($type, $id, (int) $request->user()->restaurant_id);
        if ($activity === null) {
            return $this->notFound();
        }
        $data = $request->validate(ActivityFinanceService::payoutRules());
        $payout = $this->service->payout($activity, $data['party'], ActivityFinanceService::toCents($data['amount']), $data['paid_on'],
            $request->user(), $data['note'] ?? null);

        return ApiResponse::success([
            'payout' => ['id' => $payout->id, 'party' => $payout->party, 'amount_cents' => (int) $payout->amount_cents,
                'paid_on' => $payout->paid_on?->toDateString(), 'note' => $payout->note],
            'settlement' => $this->settlementRow($activity->fresh('distributionRule')),
        ], 201, "Pago a «{$data['party']}» registrado.");
    }

    public function voidEntry(Request $request, int $id): JsonResponse
    {
        $entry = ActivityEntry::query()->withoutGlobalScopes()->where('restaurant_id', (int) $request->user()->restaurant_id)->find($id);
        if ($entry === null) {
            return ApiResponse::error('Movimiento no encontrado', 404, 'NOT_FOUND');
        }
        $data = $request->validate(ActivityFinanceService::voidRules());
        $this->service->void($entry, $data['reason']);

        return ApiResponse::success($this->entryRow($entry->fresh(['contact', 'stage'])), 200, 'Movimiento anulado (queda en el historial).');
    }

    private function notFound(): JsonResponse
    {
        return ApiResponse::error('Actividad no encontrada', 404, 'NOT_FOUND');
    }

    /** @return list<array<string, mixed>> */
    private function rules(int $rid): array
    {
        return DistributionRule::query()->withoutGlobalScopes()->where('restaurant_id', $rid)->orderBy('name')->get()
            ->map(fn (DistributionRule $r) => $this->ruleRow($r))->values()->all();
    }

    /** @return array<string, mixed> */
    private function ruleRow(DistributionRule $r): array
    {
        return ['id' => $r->id, 'name' => $r->name, 'base' => $r->base, 'parties' => $r->parties, 'summary' => $r->summary()];
    }

    /** @return array<string, mixed> */
    private function activityRow(string $type, Workshop|Event $a): array
    {
        return [
            'type' => $type,
            'id' => $a->id,
            'name' => $a->name,
            'date' => $a instanceof Event ? $a->date?->toDateString() : null,
            'status' => $a->status,
            'distribution_rule_id' => $a->distribution_rule_id,
            'settlement' => $this->settlementRow($a),
        ];
    }

    /** @return array<string, mixed> */
    private function settlementRow(Workshop|Event $a): array
    {
        $s = $this->service->settlement($a);

        return [
            'income_cents' => $s['income_cents'], 'expense_cents' => $s['expense_cents'], 'result_cents' => $s['result_cents'],
            'base_cents' => $s['base_cents'],
            'rule' => $s['rule'] ? ['id' => $s['rule']->id, 'name' => $s['rule']->name, 'summary' => $s['rule']->summary()] : null,
            'parties' => $s['parties'],
            'pending_cents' => array_sum(array_map(fn ($p) => max(0, $p['pending_cents']), $s['parties'])),
        ];
    }

    /** @return array<string, mixed> */
    private function entryRow(ActivityEntry $e): array
    {
        return [
            'id' => $e->id,
            'type' => $e->type,
            'concept' => $e->concept,
            'amount_cents' => (int) $e->amount_cents,
            'date' => $e->date?->toDateString(),
            'method' => $e->method,
            'contact' => $e->contact ? ['id' => $e->contact->id, 'name' => $e->contact->name] : null,
            'workshop_enrollment_id' => $e->workshop_enrollment_id,
            'event_stage' => $e->stage ? ['id' => $e->stage->id, 'name' => $e->stage->name] : null,
            'voided' => $e->voided_at !== null,
            'void_reason' => $e->void_reason,
        ];
    }
}
