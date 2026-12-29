<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Concerns\OrganizationContext;
use App\Http\Controllers\Controller;
use App\Models\ActivityEntry;
use App\Models\Contact;
use App\Models\DistributionPayout;
use App\Models\DistributionRule;
use App\Models\Event;
use App\Models\Workshop;
use App\Services\Finance\ActivityFinanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Finanzas de talleres y eventos: reglas de reparto, libro de ingresos/gastos y pagos de repartos.
 */
class ActivityFinanceController extends Controller
{
    use OrganizationContext;

    public function __construct(private readonly ActivityFinanceService $service) {}

    public function index(): View
    {
        $this->requirePermission('finance.view');
        $rows = Workshop::query()->where('restaurant_id', $this->org())->with('distributionRule')->orderBy('name')->get()
            ->map(fn ($w) => ['kind' => 'Taller', 'model' => $w, 'url' => route('finance.activity', ['workshop', $w->id]), 's' => $this->service->settlement($w)])
            ->concat(Event::query()->where('restaurant_id', $this->org())->with('distributionRule')->latest('date')->limit(50)->get()
                ->map(fn ($e) => ['kind' => 'Evento', 'model' => $e, 'url' => route('finance.activity', ['event', $e->id]), 's' => $this->service->settlement($e)]));

        return view('finance.index', [
            'rows' => $rows,
            'rules' => DistributionRule::query()->where('restaurant_id', $this->org())->orderBy('name')->get(),
            'canCreate' => $this->can('finance.create'),
        ]);
    }

    public function storeRule(Request $request): RedirectResponse
    {
        $this->requirePermission('finance.create');
        $this->service->createRule($this->org(), $request->validate(ActivityFinanceService::ruleRules()));

        return back()->with('success', 'Regla de reparto creada.');
    }

    public function show(string $type, int $id): View
    {
        $this->requirePermission('finance.view');
        $activity = $this->activity($type, $id);

        return view('finance.activity', [
            'type' => $type, 'activity' => $activity,
            'settlement' => $this->service->settlement($activity),
            'entries' => $activity->entries()->with(['contact', 'stage'])->latest('date')->latest('id')->get(),
            'payouts' => $activity->payouts()->latest('paid_on')->get(),
            'enrollments' => $activity instanceof Workshop ? $activity->enrollments()->with('contact')->whereIn('status', ['ACTIVA', 'FINALIZADA'])->get() : collect(),
            'balances' => $activity instanceof Workshop ? $this->service->enrollmentBalances($activity) : [],
            'stages' => $activity instanceof Event ? $this->service->stagesSummary($activity) : null,
            'rules' => DistributionRule::query()->where('restaurant_id', $this->org())->orderBy('name')->get(),
            'contacts' => Contact::query()->where('restaurant_id', $this->org())->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'canCreate' => $this->can('finance.create'), 'canSettle' => $this->can('finance.settle'),
        ]);
    }

    public function setRule(Request $request, string $type, int $id): RedirectResponse
    {
        $this->requirePermission('finance.create');
        $activity = $this->activity($type, $id);
        $data = $request->validate(ActivityFinanceService::setRuleRules($this->org()));
        $this->service->assignRule($activity, isset($data['distribution_rule_id']) ? (int) $data['distribution_rule_id'] : null);

        return back()->with('success', 'Regla de reparto asignada.');
    }

    public function storeEntry(Request $request, string $type, int $id): RedirectResponse
    {
        $this->requirePermission('finance.create');
        $activity = $this->activity($type, $id);
        $data = $request->validate(ActivityFinanceService::entryRules($this->org()));
        $this->service->recordValidated($activity, $data, $this->user());

        return back()->with('success', ($data['type'] === 'INGRESO' ? 'Ingreso' : 'Gasto').' registrado.');
    }

    public function voidEntry(Request $request, ActivityEntry $entry): RedirectResponse
    {
        $this->ensureOrg($entry);
        $this->requirePermission('finance.settle');
        $data = $request->validate(ActivityFinanceService::voidRules());
        $this->service->void($entry, $data['reason']);

        return back()->with('success', 'Movimiento anulado (queda en el historial).');
    }

    public function storePayout(Request $request, string $type, int $id): RedirectResponse
    {
        $this->requirePermission('finance.settle');
        $activity = $this->activity($type, $id);
        $data = $request->validate(ActivityFinanceService::payoutRules());
        $this->service->payout($activity, $data['party'], ActivityFinanceService::toCents($data['amount']), $data['paid_on'], $this->user(), $data['note'] ?? null);

        return back()->with('success', "Pago a «{$data['party']}» registrado.");
    }

    /** Anula un pago de reparto cargado por error: vuelve a quedar pendiente para esa parte. */
    public function voidPayout(DistributionPayout $payout): RedirectResponse
    {
        $this->ensureOrg($payout);
        $this->requirePermission('finance.settle');
        $this->service->voidPayout($payout);

        return back()->with('success', "Pago a «{$payout->party}» anulado. El importe volvió a quedar pendiente.");
    }

    private function activity(string $type, int $id): Workshop|Event
    {
        $model = match ($type) {
            'workshop' => Workshop::query()->where('restaurant_id', $this->org())->findOrFail($id),
            'event' => Event::query()->where('restaurant_id', $this->org())->findOrFail($id),
            default => abort(404),
        };

        return $model;
    }
}
