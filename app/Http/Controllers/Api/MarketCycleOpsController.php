<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Core\ApiResponse;
use App\Http\Controllers\Concerns\OrganizationContext;
use App\Models\Contact;
use App\Models\CycleOrder;
use App\Models\CycleOrderItem;
use App\Models\MarketProduct;
use App\Models\OrderCycle;
use App\Services\Finance\ActivityFinanceService;
use App\Services\Market\OrderCycleService;
use App\Support\OrdenPorLista;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Ciclos de pedidos del mercado desde la app: alta, estado, pedidos, entrega (descuenta stock) y cancelación.
 * Toda regla de negocio vive en OrderCycleService (la misma que usa la web).
 */
final class MarketCycleOpsController extends ApiController
{
    use OrganizationContext;

    public function __construct(private readonly OrderCycleService $service) {}

    public function index(): JsonResponse
    {
        $page = OrderCycle::query()->where('restaurant_id', $this->org())
            ->withCount(['orders as orders_count' => fn ($q) => $q->where('status', '!=', 'CANCELADO')])
            ->latest('delivery_on')->paginate(20)
            ->through(fn (OrderCycle $c) => $this->cycleRow($c) + ['orders_count' => (int) $c->orders_count]);

        return ApiResponse::paginated($page);
    }

    public function store(Request $request): JsonResponse
    {
        $cycle = $this->service->createCycle($this->org(), $request->validate(OrderCycleService::cycleRules()));

        return ApiResponse::success($this->cycleRow($cycle->fresh()), 201, 'Ciclo creado.');
    }

    public function show(int $id): JsonResponse
    {
        $cycle = $this->cycle($id);
        if ($cycle === null) {
            return $this->notFound('Ciclo no encontrado');
        }

        return ApiResponse::success($this->detail($cycle));
    }

    public function updateStatus(Request $request, int $id): JsonResponse
    {
        $cycle = $this->cycle($id);
        if ($cycle === null) {
            return $this->notFound('Ciclo no encontrado');
        }
        $cycle->update($request->validate(OrderCycleService::statusRules()));

        return ApiResponse::success($this->cycleRow($cycle), 200, 'Ciclo: '.OrderCycle::STATUSES[$cycle->status].'.');
    }

    public function storeOrder(Request $request, int $id): JsonResponse
    {
        $cycle = $this->cycle($id);
        if ($cycle === null) {
            return $this->notFound('Ciclo no encontrado');
        }
        $data = $request->validate(OrderCycleService::orderRules());
        $contact = $this->service->contactForOrder($cycle, $data);
        $order = $this->service->placeOrder($cycle, $contact, $data['qty'], true, $data['note'] ?? null);

        return ApiResponse::success($this->orderRow($order->load(['contact', 'items.product'])), 201,
            "Pedido de {$contact->name}: ".ActivityFinanceService::money((int) $order->total_cents).'.');
    }

    public function deliver(Request $request, int $id, int $order): JsonResponse
    {
        [$cycle, $model] = $this->order($id, $order);
        if ($model === null) {
            return $this->notFound('Pedido no encontrado');
        }
        $data = $request->validate(OrderCycleService::deliverRules());
        $delivered = $this->service->deliver($model, $this->user(), filled($data['paid'] ?? null) ? ActivityFinanceService::toCents($data['paid']) : null);

        return ApiResponse::success($this->orderRow($delivered->load(['contact', 'items.product'])), 200, 'Pedido entregado y stock descontado.');
    }

    public function cancelOrder(int $id, int $order): JsonResponse
    {
        [, $model] = $this->order($id, $order);
        if ($model === null) {
            return $this->notFound('Pedido no encontrado');
        }
        $this->service->cancel($model);

        return ApiResponse::success($this->orderRow($model->fresh(['contact', 'items.product'])), 200, 'Pedido cancelado.');
    }

    private function cycle(int $id): ?OrderCycle
    {
        return OrderCycle::query()->where('restaurant_id', $this->org())->find($id);
    }

    /** @return array{0: OrderCycle|null, 1: CycleOrder|null} */
    private function order(int $id, int $order): array
    {
        $cycle = $this->cycle($id);
        $model = $cycle?->orders()->whereKey($order)->first();

        return [$cycle, $model instanceof CycleOrder ? $model : null];
    }

    /** @return array<string, mixed> */
    private function cycleRow(OrderCycle $c): array
    {
        return [
            'id' => $c->id,
            'name' => $c->name,
            'opens_at' => $c->opens_at?->toIso8601String(),
            'closes_at' => $c->closes_at?->toIso8601String(),
            'delivery_on' => $c->delivery_on?->toDateString(),
            'status' => $c->status,
            'status_label' => OrderCycle::STATUSES[$c->status] ?? $c->status,
            'accepts_orders' => $c->acceptsOrders(),
            'notes' => $c->notes,
        ];
    }

    /** @return array<string, mixed> */
    private function detail(OrderCycle $cycle): array
    {
        $orders = $cycle->orders()->with(['contact', 'items.product'])->orderByRaw(OrdenPorLista::sql('status', ['PENDIENTE', 'ENTREGADO', 'CANCELADO']))->get();

        return $this->cycleRow($cycle) + [
            'orders' => $orders->map(fn (CycleOrder $o) => $this->orderRow($o))->values()->all(),
            'consolidated' => $this->service->consolidated($cycle)->map(fn (array $r) => [
                'product' => MarketOpsController::productRow($r['product']),
                'quantity' => $r['quantity'], 'total_cents' => $r['total_cents'], 'stock' => $r['stock'],
            ])->values()->all(),
            'products' => MarketProduct::query()->where('restaurant_id', $this->org())->where('is_active', true)->with('entrepreneur')
                ->orderBy('category')->orderBy('name')->get()->map(fn (MarketProduct $p) => MarketOpsController::productRow($p))->values()->all(),
            'contacts' => Contact::query()->where('restaurant_id', $this->org())->where('is_active', true)->orderBy('name')->get(['id', 'name'])
                ->map(fn (Contact $c) => ['id' => $c->id, 'name' => $c->name])->values()->all(),
            'can' => ['manage' => $this->can('market.update')],
        ];
    }

    /** @return array<string, mixed> */
    private function orderRow(CycleOrder $o): array
    {
        return [
            'id' => $o->id,
            'contact' => $o->contact ? ['id' => $o->contact->id, 'name' => $o->contact->name, 'phone' => $o->contact->phone] : null,
            'status' => $o->status,
            'status_label' => CycleOrder::LABELS[$o->status] ?? $o->status,
            'total_cents' => (int) $o->total_cents,
            'paid_cents' => $o->paid_cents !== null ? (int) $o->paid_cents : null,
            'delivered_at' => $o->delivered_at?->toIso8601String(),
            'note' => $o->note,
            'items' => $o->items->map(fn (CycleOrderItem $i) => [
                'id' => $i->id, 'market_product_id' => $i->market_product_id, 'name' => $i->product?->name, 'unit' => $i->product?->unit,
                'quantity' => (float) $i->quantity, 'unit_price_cents' => (int) $i->unit_price_cents, 'line_cents' => (int) $i->line_cents,
            ])->values()->all(),
        ];
    }

    private function notFound(string $message): JsonResponse
    {
        return ApiResponse::error($message, 404, 'NOT_FOUND');
    }
}
