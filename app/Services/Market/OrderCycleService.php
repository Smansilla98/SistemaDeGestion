<?php

declare(strict_types=1);

namespace App\Services\Market;

use App\Models\Contact;
use App\Models\CycleOrder;
use App\Models\MarketProduct;
use App\Models\OrderCycle;
use App\Models\User;
use App\Services\Community\OrganizationDirectory;
use App\Services\Finance\ActivityFinanceService;
use App\Services\Notifier;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Ciclos de pedidos de un nodo o mercado: se toman pedidos mientras está abierto, al cerrar
 * se consolida qué pedir a cada productor y al entregar se descuenta el stock.
 */
final class OrderCycleService
{
    public function __construct(
        private readonly MarketStockService $stock,
        private readonly Notifier $notifier,
        private readonly OrganizationDirectory $directory,
    ) {}

    /** Aviso a la gestión de un pedido que llegó desde la web pública. */
    public function notifyNewPublicOrder(OrderCycle $cycle, CycleOrder $order, string $name): void
    {
        $this->notifier->sendMany($this->directory->managers((int) $cycle->restaurant_id), 'pedidos', "Pedido nuevo en el nodo: {$name}",
            "Ciclo «{$cycle->name}» · ".ActivityFinanceService::money((int) $order->total_cents).' · desde la web',
            route('market.cycles.show', $cycle), "public-cycle-order:{$order->id}", (int) $cycle->restaurant_id);
    }

    /**
     * @param  array<int|string, float|int|string|null>  $quantities  market_product_id => cantidad
     */
    public function placeOrder(OrderCycle $cycle, Contact $contact, array $quantities, bool $manager = false, ?string $note = null): CycleOrder
    {
        if (! $cycle->acceptsOrders() && ! ($manager && $cycle->status !== 'ENTREGADO')) {
            throw ValidationException::withMessages(['cycle' => 'El ciclo no está tomando pedidos.']);
        }
        if ((int) $contact->restaurant_id !== (int) $cycle->restaurant_id) {
            throw ValidationException::withMessages(['contact_id' => 'El contacto no es de esta organización.']);
        }
        if (! $cycle->offer()->exists()) {
            throw ValidationException::withMessages(['items' => 'Cargá primero los productos que ofrece este ciclo.']);
        }
        $lines = collect($quantities)->map(fn ($q) => round((float) $q, 3))->filter(fn ($q) => $q > 0);
        if ($lines->isEmpty()) {
            throw ValidationException::withMessages(['items' => 'El pedido está vacío.']);
        }

        return DB::transaction(function () use ($cycle, $contact, $lines, $note) {
            $order = CycleOrder::query()->firstOrNew(['order_cycle_id' => $cycle->id, 'contact_id' => $contact->id]);
            // Un pedido cancelado se puede volver a cargar en el mismo ciclo; uno entregado no se toca.
            if ($order->exists && $order->status === 'ENTREGADO') {
                throw ValidationException::withMessages(['items' => 'Ese pedido ya fue '.mb_strtolower(CycleOrder::LABELS[$order->status] ?? $order->status).'.']);
            }
            $order->fill(['status' => 'PENDIENTE', 'note' => $note])->save();
            $order->items()->delete();

            $offer = $cycle->offer()->with('product')->get()->keyBy('market_product_id');
            $taken = $this->takenQuantities($cycle, $order->id);
            $total = 0;
            foreach ($lines as $productId => $qty) {
                $item = $offer->get((int) $productId);
                if (! $item || ! $item->product?->is_active) {
                    throw ValidationException::withMessages(['items' => 'Hay un producto que no está en la oferta de este ciclo.']);
                }
                if ($item->max_quantity !== null && $qty + ($taken[$item->market_product_id] ?? 0) > $item->max_quantity + 0.0005) {
                    $left = max(0, $item->max_quantity - ($taken[$item->market_product_id] ?? 0));
                    throw ValidationException::withMessages(['items' => "De {$item->product->name} quedan ".MarketStockService::qty($left)." {$item->product->unit} en este ciclo."]);
                }
                $line = (int) round($qty * $item->price_cents);
                $order->items()->create(['market_product_id' => $item->market_product_id, 'quantity' => $qty, 'unit_price_cents' => $item->price_cents, 'line_cents' => $line]);
                $total += $line;
            }
            $order->update(['total_cents' => $total]);

            return $order->fresh('items');
        });
    }

    /**
     * Reemplaza la oferta del ciclo. Los productos con pedidos no se pueden quitar.
     *
     * @param  array<int|string, array{price?: int|null, max?: float|null}>  $items  market_product_id => precio en centavos y cupo
     */
    public function saveOffer(OrderCycle $cycle, array $items): void
    {
        $products = MarketProduct::query()->where('restaurant_id', $cycle->restaurant_id)
            ->whereIn('id', array_map('intval', array_keys($items)))->get()->keyBy('id');
        $ordered = array_keys($this->takenQuantities($cycle));
        $missing = array_diff($ordered, $products->keys()->all());
        if ($missing !== []) {
            $names = MarketProduct::query()->whereIn('id', $missing)->pluck('name')->implode(', ');
            throw ValidationException::withMessages(['offer' => "No se puede sacar de la oferta lo que ya tiene pedidos: {$names}."]);
        }

        DB::transaction(function () use ($cycle, $items, $products) {
            $cycle->offer()->whereNotIn('market_product_id', $products->keys())->delete();
            foreach ($products as $id => $product) {
                $row = $items[$id] ?? $items[(string) $id] ?? [];
                $max = isset($row['max']) ? round((float) $row['max'], 3) : null;
                $cycle->offer()->updateOrCreate(['market_product_id' => $id], [
                    'price_cents' => isset($row['price']) ? (int) $row['price'] : (int) $product->price_cents,
                    'max_quantity' => $max !== null && $max > 0 ? $max : null,
                ]);
            }
        });
    }

    /** Copia la oferta de otro ciclo (productos activos, con sus precios y cupos). */
    public function copyOffer(OrderCycle $from, OrderCycle $to): int
    {
        $items = [];
        foreach ($from->offer()->with('product')->get() as $o) {
            if ($o->product?->is_active) {
                $items[$o->market_product_id] = ['price' => $o->price_cents, 'max' => $o->max_quantity];
            }
        }
        $this->saveOffer($to, $items);

        return count($items);
    }

    /**
     * Cantidad pedida por producto en el ciclo (pedidos no cancelados), sin contar un pedido.
     *
     * @return array<int, float>
     */
    public function takenQuantities(OrderCycle $cycle, ?int $exceptOrderId = null): array
    {
        return DB::table('cycle_order_items')
            ->join('cycle_orders', 'cycle_orders.id', '=', 'cycle_order_items.cycle_order_id')
            ->where('cycle_orders.order_cycle_id', $cycle->id)->where('cycle_orders.status', '!=', 'CANCELADO')
            ->when($exceptOrderId, fn ($q) => $q->where('cycle_orders.id', '!=', $exceptOrderId))
            ->groupBy('cycle_order_items.market_product_id')
            ->selectRaw('cycle_order_items.market_product_id as pid, SUM(cycle_order_items.quantity) as qty')
            ->pluck('qty', 'pid')->map(fn ($q) => (float) $q)->all();
    }

    public function deliver(CycleOrder $order, User $by, ?int $paidCents = null): CycleOrder
    {
        if ($order->status !== 'PENDIENTE') {
            throw ValidationException::withMessages(['order' => 'El pedido no está pendiente.']);
        }

        DB::transaction(function () use ($order, $by, $paidCents) {
            foreach ($order->items()->with('product')->get() as $item) {
                $this->stock->sell($item->product, (float) $item->quantity, $by, "Pedido ciclo #{$order->order_cycle_id}", $order->id);
            }
            $order->update(['status' => 'ENTREGADO', 'delivered_at' => now(), 'paid_cents' => $paidCents ?? $order->total_cents]);
        });

        $user = $order->contact?->user;
        if ($user) {
            $this->notifier->send($user, 'pedidos', 'Tu pedido fue entregado', 'Pedido del ciclo «'.$order->cycle->name.'».', null,
                "cycle-order-delivered:{$order->id}", (int) $order->cycle->restaurant_id);
        }

        return $order->refresh();
    }

    public function cancel(CycleOrder $order): void
    {
        if ($order->status !== 'PENDIENTE') {
            throw ValidationException::withMessages(['order' => 'Sólo se cancelan pedidos pendientes.']);
        }
        $order->update(['status' => 'CANCELADO']);
    }

    /**
     * Total a pedir por producto (agrupado por emprendedor) de los pedidos no cancelados.
     *
     * @return Collection<int, array{product: MarketProduct, quantity: float, total_cents: int, stock: float}>
     */
    public function consolidated(OrderCycle $cycle): Collection
    {
        $rows = DB::table('cycle_order_items')
            ->join('cycle_orders', 'cycle_orders.id', '=', 'cycle_order_items.cycle_order_id')
            ->where('cycle_orders.order_cycle_id', $cycle->id)->where('cycle_orders.status', '!=', 'CANCELADO')
            ->groupBy('cycle_order_items.market_product_id')
            ->selectRaw('cycle_order_items.market_product_id as pid, SUM(cycle_order_items.quantity) as qty, SUM(cycle_order_items.line_cents) as cents')
            ->get();
        $products = MarketProduct::query()->with('entrepreneur')->whereIn('id', $rows->pluck('pid'))->get()->keyBy('id');

        $out = collect();
        foreach ($rows as $r) {
            $product = $products->get($r->pid);
            if ($product instanceof MarketProduct) {
                $out->push(['product' => $product, 'quantity' => round((float) $r->qty, 3),
                    'total_cents' => (int) $r->cents, 'stock' => (float) $product->stock_quantity]);
            }
        }

        return $out->sortBy(fn ($r) => ($r['product']->entrepreneur->business_name ?? '').$r['product']->name)->values();
    }
}
