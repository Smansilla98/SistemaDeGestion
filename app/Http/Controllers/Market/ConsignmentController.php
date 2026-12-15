<?php

namespace App\Http\Controllers\Market;

use App\Http\Controllers\Concerns\OrganizationContext;
use App\Http\Controllers\Controller;
use App\Models\Consignment;
use App\Models\ConsignmentItem;
use App\Models\Entrepreneur;
use App\Services\Finance\ActivityFinanceService;
use App\Services\Market\ConsignmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ConsignmentController extends Controller
{
    use OrganizationContext;

    public function __construct(private readonly ConsignmentService $service) {}

    public function index(Request $request): View
    {
        $this->requirePermission('market.view');
        $q = Consignment::query()->where('restaurant_id', $this->org())->with('entrepreneur')->latest('received_on');
        if (($own = $this->ownEntrepreneurId()) !== null) {
            $q->where('entrepreneur_id', $own);
        }
        $q->where('status', $request->input('estado', 'ABIERTA') === 'CERRADA' ? 'CERRADA' : 'ABIERTA');
        $rows = $q->get()->map(fn ($c) => ['c' => $c, 'b' => $this->service->balance($c)]);

        return view('market.consignments.index', [
            'rows' => $rows, 'status' => $request->input('estado', 'ABIERTA'),
            'totalOwed' => $rows->sum(fn ($r) => $r['b']['owed_cents']),
            'canCreate' => $this->can('market.create'),
        ]);
    }

    public function create(Request $request): View
    {
        $this->requirePermission('market.create');
        $entrepreneurs = Entrepreneur::query()->where('restaurant_id', $this->org())->where('is_active', true)
            ->with(['products' => fn ($p) => $p->where('is_active', true)->orderBy('name')])->orderBy('business_name')->get();

        return view('market.consignments.create', ['entrepreneurs' => $entrepreneurs, 'selected' => (int) $request->input('emprendedor')]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->requirePermission('market.create');
        $consignment = $this->service->receiveFromInput($this->org(), $request->validate(ConsignmentService::receiveRules($this->org())), $this->user());

        return redirect()->route('market.consignments.show', $consignment)->with('success', 'Consignación registrada y stock actualizado.');
    }

    public function show(Consignment $consignment): View
    {
        $this->ensureOrg($consignment);
        $this->requirePermission('market.view');
        $own = $this->ownEntrepreneurId();
        abort_if($own !== null && $own !== $consignment->entrepreneur_id, 403);

        return view('market.consignments.show', [
            'consignment' => $consignment->load(['entrepreneur', 'items.product', 'settlements']),
            'balance' => $this->service->balance($consignment),
            'canMove' => $this->can('market.update'),
            'canSettle' => $this->can('market.settle'),
        ]);
    }

    public function returnItem(Request $request, Consignment $consignment, ConsignmentItem $item): RedirectResponse
    {
        $this->ensureOrg($consignment);
        $this->requirePermission('market.update');
        abort_unless($item->consignment_id === $consignment->id, 404);
        $data = $request->validate(ConsignmentService::returnRules());
        $this->service->returnItem($consignment, $item, (float) $data['quantity'], $this->user(), $data['note'] ?? null);

        return back()->with('success', 'Devolución registrada.');
    }

    public function settle(Request $request, Consignment $consignment): RedirectResponse
    {
        $this->ensureOrg($consignment);
        $this->requirePermission('market.settle');
        $data = $request->validate(ConsignmentService::settleRules());
        $s = $this->service->settle($consignment, $data['paid_on'], $data['method'] ?? null, $data['note'] ?? null, $this->user());

        return back()->with('success', 'Liquidación registrada: '.ActivityFinanceService::money($s->paid_cents).'.');
    }
}
