<?php

namespace App\Http\Controllers\Market;

use App\Http\Controllers\Concerns\OrganizationContext;
use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Models\CycleOrder;
use App\Models\MarketProduct;
use App\Models\OrderCycle;
use App\Services\Finance\ActivityFinanceService;
use App\Services\Market\OrderCycleService;
use App\Support\OrdenPorLista;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CycleController extends Controller
{
    use OrganizationContext;

    public function __construct(private readonly OrderCycleService $service) {}

    public function index(): View
    {
        $this->requirePermission('market.view');

        return view('market.cycles.index', [
            'cycles' => OrderCycle::query()->where('restaurant_id', $this->org())->withCount(['orders as orders_count' => fn ($q) => $q->where('status', '!=', 'CANCELADO')])
                ->latest('delivery_on')->paginate(20),
            'canCreate' => $this->can('market.create'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->requirePermission('market.create');
        $cycle = $this->service->createCycle($this->org(), $request->validate(OrderCycleService::cycleRules()));

        return redirect()->route('market.cycles.show', $cycle)->with('success', 'Ciclo creado.');
    }

    public function show(OrderCycle $cycle): View
    {
        $this->ensureOrg($cycle);
        $this->requirePermission('market.view');
        // El emprendedor ve lo suyo: sus productos y cuánto le pidieron, no los pedidos ni los datos de cada vecino.
        $own = $this->ownEntrepreneurId();
        $canManage = $this->can('market.update');

        return view('market.cycles.show', [
            'cycle' => $cycle,
            'ownOnly' => $own !== null,
            'orders' => $own !== null ? collect() : $cycle->orders()->with(['contact', 'items.product'])->orderByRaw(OrdenPorLista::sql('status', ['PENDIENTE', 'ENTREGADO', 'CANCELADO']))->get(),
            'consolidated' => $this->service->consolidated($cycle)->when($own !== null, fn ($rows) => $rows->filter(fn ($r) => (int) $r['product']->entrepreneur_id === $own)->values()),
            'products' => $canManage ? MarketProduct::query()->where('restaurant_id', $this->org())->where('is_active', true)->with('entrepreneur')->orderBy('category')->orderBy('name')->get() : collect(),
            'contacts' => $canManage ? Contact::query()->where('restaurant_id', $this->org())->where('is_active', true)->orderBy('name')->get(['id', 'name']) : collect(),
            'canManage' => $canManage,
        ]);
    }

    public function updateStatus(Request $request, OrderCycle $cycle): RedirectResponse
    {
        $this->ensureOrg($cycle);
        $this->requirePermission('market.update');
        $data = $request->validate(OrderCycleService::statusRules());
        $cycle->update($data);

        return back()->with('success', 'Ciclo: '.OrderCycle::STATUSES[$data['status']].'.');
    }

    public function storeOrder(Request $request, OrderCycle $cycle): RedirectResponse
    {
        $this->ensureOrg($cycle);
        $this->requirePermission('market.update');
        $data = $request->validate(OrderCycleService::orderRules());
        $contact = $this->service->contactForOrder($cycle, $data);
        $order = $this->service->placeOrder($cycle, $contact, $data['qty'], true, $data['note'] ?? null);

        return back()->with('success', "Pedido de {$contact->name}: ".ActivityFinanceService::money($order->total_cents).'.');
    }

    public function deliver(Request $request, OrderCycle $cycle, CycleOrder $order): RedirectResponse
    {
        $this->ensureOrg($cycle);
        $this->requirePermission('market.update');
        abort_unless($order->order_cycle_id === $cycle->id, 404);
        $data = $request->validate(OrderCycleService::deliverRules());
        $this->service->deliver($order, $this->user(), filled($data['paid'] ?? null) ? ActivityFinanceService::toCents($data['paid']) : null);

        return back()->with('success', 'Pedido entregado y stock descontado.');
    }

    public function cancelOrder(OrderCycle $cycle, CycleOrder $order): RedirectResponse
    {
        $this->ensureOrg($cycle);
        $this->requirePermission('market.update');
        abort_unless($order->order_cycle_id === $cycle->id, 404);
        $this->service->cancel($order);

        return back()->with('success', 'Pedido cancelado.');
    }
}
