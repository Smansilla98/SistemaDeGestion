<?php

namespace App\Services;

use App\Domain\Money\Money;
use App\Domain\Numbering\SequenceGenerator;
use App\Enums\OrderStatus;
use App\Exceptions\InvalidOrderTransition;
use App\Models\AuditLog;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductModifier;
use App\Models\SubsectorItem;
use App\Models\Table;
use App\Models\TableSession;
use App\Models\User;
use App\Notifications\OrderCreatedNotification;
use App\Support\Concurrency;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class OrderService
{
    public function __construct(
        private StockService $stockService,
        private SequenceGenerator $sequences,
    ) {}

    /**
     * Crear pedido (número bajo lock + items atómicos + idempotencia).
     *
     * @param  array{
     *   restaurant_id:int,
     *   user_id:int,
     *   table_id?:?int,
     *   subsector_item_id?:?int,
     *   observations?:?string,
     *   customer_name?:?string,
     *   idempotency_key?:?string,
     *   items?:array,
     *   ensure_table_occupied?:bool
     * }  $data
     */
    public function createOrder(array $data): Order
    {
        if (! empty($data['idempotency_key'])) {
            $existing = Order::withoutGlobalScopes()
                ->where('restaurant_id', $data['restaurant_id'])
                ->where('idempotency_key', $data['idempotency_key'])
                ->first();
            if ($existing) {
                return $existing;
            }
        }

        try {
            return Concurrency::retryOnConflict(5, function () use ($data) {
                $orderNumber = $this->sequences->formatted(
                    (int) $data['restaurant_id'],
                    'ORD',
                    (int) date('Y')
                );

                $table = null;
                $subsectorItem = null;
                $tableSessionId = null;
                $ensureOccupied = (bool) ($data['ensure_table_occupied'] ?? true);

                if (! empty($data['table_id'])) {
                    $table = Table::lockForUpdate()->findOrFail($data['table_id']);

                    if ($ensureOccupied) {
                        $this->ensureTableReadyForOrder($table, (int) $data['user_id']);
                        $table->refresh();
                    }

                    if ($table->status === Table::STATUS_OCUPADA && ! $table->current_session_id) {
                        $session = $this->openTableSession($table, (int) $data['user_id']);
                        $table->update(['current_session_id' => $session->id]);
                        $tableSessionId = $session->id;
                    } else {
                        $tableSessionId = $table->current_session_id;
                    }
                } elseif (! empty($data['subsector_item_id'])) {
                    $subsectorItem = SubsectorItem::findOrFail($data['subsector_item_id']);

                    if (! $subsectorItem->current_session_id) {
                        $session = TableSession::create([
                            'restaurant_id' => $subsectorItem->subsector->restaurant_id,
                            'table_id' => null,
                            'started_at' => now(),
                            'status' => TableSession::STATUS_ABIERTA,
                            'waiter_id' => $data['user_id'],
                            'opened_by_user_id' => $data['user_id'],
                        ]);
                        $subsectorItem->update(['current_session_id' => $session->id]);
                        $tableSessionId = $session->id;
                    } else {
                        $tableSessionId = $subsectorItem->current_session_id;
                    }
                }

                $attrs = [
                    'restaurant_id' => $data['restaurant_id'],
                    'table_id' => $data['table_id'] ?? null,
                    'subsector_item_id' => $data['subsector_item_id'] ?? null,
                    'table_session_id' => $tableSessionId,
                    'user_id' => $data['user_id'],
                    'number' => $orderNumber,
                    'status' => OrderStatus::ABIERTO->value,
                    'observations' => $data['observations'] ?? null,
                    'customer_name' => $data['customer_name'] ?? null,
                ];

                if (! empty($data['idempotency_key']) && Schema::hasColumn('orders', 'idempotency_key')) {
                    $attrs['idempotency_key'] = $data['idempotency_key'];
                }

                $order = Order::create($attrs);

                if ($table) {
                    $table->update([
                        'status' => Table::STATUS_OCUPADA,
                        'current_order_id' => $order->id,
                    ]);
                } elseif ($subsectorItem) {
                    $subsectorItem->update([
                        'status' => SubsectorItem::STATUS_OCUPADA,
                        'current_order_id' => $order->id,
                    ]);
                }

                foreach ($data['items'] ?? [] as $itemData) {
                    $this->addItemWithinTransaction($order, $itemData);
                }

                $order->calculateTotal();

                User::where('restaurant_id', $order->restaurant_id)
                    ->where('is_active', true)
                    ->whereIn('role', ['COCINA', 'ADMIN'])
                    ->get()
                    ->each(fn ($u) => $u->notify(new OrderCreatedNotification($order)));

                return $order->fresh(['items']);
            });
        } catch (QueryException $e) {
            Log::error('Error SQL al crear pedido', [
                'restaurant_id' => $data['restaurant_id'] ?? null,
                'message' => $e->getMessage(),
            ]);

            throw new \RuntimeException(
                'No pudimos abrir el pedido. Reintentá en unos segundos.',
                0,
                $e
            );
        }
    }

    /**
     * Sentar mesa + abrir sesión si hace falta (1 toque desde el pedido).
     */
    public function ensureTableReadyForOrder(Table $table, int $userId): void
    {
        if ($table->status === Table::STATUS_OCUPADA && $table->current_session_id) {
            $session = TableSession::find($table->current_session_id);
            if ($session && $session->isOpen()) {
                return;
            }
        }

        if (! Schema::hasTable('table_sessions')) {
            throw new \RuntimeException('Faltan migraciones (table_sessions).');
        }

        DB::transaction(function () use ($table, $userId) {
            $session = $this->openTableSession($table, $userId);

            $table->update([
                'status' => Table::STATUS_OCUPADA,
                'current_session_id' => $session->id,
            ]);
        });
    }

    /**
     * Sesión ABIERTA de la mesa: reusa la que ya exista antes de crear otra.
     *
     * tables.status/current_session_id es un puntero cacheado que puede
     * desincronizarse (ej: la mesa se liberó sin cerrar bien la sesión)
     * mientras table_sessions, la fuente de verdad, todavía tiene una fila
     * ABIERTA huérfana para esa mesa. Sin este chequeo, el índice único
     * table_sessions_one_open_per_table rechaza el insert con un 500 crudo
     * en vez de dejar ocupar la mesa. lockForUpdate evita que dos toques de
     * "Ocupar mesa" simultáneos creen cada uno la suya y uno de los dos
     * reviente igual — requiere que el caller ya esté dentro de una
     * transacción (ambos call sites lo están).
     */
    private function openTableSession(Table $table, int $userId): TableSession
    {
        $existingOpenSession = TableSession::where('table_id', $table->id)
            ->where('status', TableSession::STATUS_ABIERTA)
            ->orderByDesc('started_at')
            ->lockForUpdate()
            ->first();

        if ($existingOpenSession) {
            Log::warning('Mesa desincronizada: reusando sesión ABIERTA huérfana en vez de crear otra', [
                'table_id' => $table->id,
                'session_id' => $existingOpenSession->id,
            ]);

            return $existingOpenSession;
        }

        return TableSession::create([
            'restaurant_id' => $table->restaurant_id,
            'table_id' => $table->id,
            'started_at' => now(),
            'status' => TableSession::STATUS_ABIERTA,
            'waiter_id' => $userId,
            'opened_by_user_id' => $userId,
        ]);
    }

    public function addItem(Order $order, array $itemData): OrderItem
    {
        return DB::transaction(function () use ($order, $itemData) {
            $this->bloquearEditable($order);

            return $this->addItemWithinTransaction($order, $itemData);
        });
    }

    /**
     * Bloquea el pedido antes de tocar ítems o stock: mientras alguien lo cobra o lo anula,
     * nadie le suma ni le saca productos. Siempre se bloquea primero el pedido y después el stock.
     */
    private function bloquearEditable(Order $order): void
    {
        $estado = Order::withoutGlobalScopes()->whereKey($order->id)->lockForUpdate()->value('status');

        if (in_array($estado, [Order::STATUS_CERRADO, Order::STATUS_CANCELADO], true)) {
            throw new \RuntimeException('El pedido ya está cerrado o anulado.');
        }
    }

    private function addItemWithinTransaction(Order $order, array $itemData): OrderItem
    {
        $product = Product::findOrFail($itemData['product_id']);

        if ($product->restaurant_id !== $order->restaurant_id) {
            throw new \RuntimeException("El producto '{$product->name}' no pertenece a este restaurante");
        }

        if (! $product->is_active) {
            throw new \RuntimeException("El producto '{$product->name}' no está activo");
        }

        $specialMenus = app(SpecialMenuService::class);
        $specialMenus->ensureSellable($product, (int) $order->restaurant_id);

        if (! isset($itemData['quantity']) || $itemData['quantity'] < 1) {
            throw new \RuntimeException('La cantidad debe ser mayor a 0');
        }

        $qty = (int) $itemData['quantity'];

        $variant = $this->resolveVariant($product, $itemData);
        $extras = $this->resolveExtras($product, $itemData);
        $modifierIds = array_merge($variant ? [$variant->id] : [], $extras->pluck('id')->all());

        $this->stockService->ensureStockForSale($order->restaurant_id, $product->id, $qty, $modifierIds);

        // La variante define el precio de la línea; sin variante vale el del producto
        // (o el del menú especial que rige hoy).
        $unit = Money::fromDecimal($variant->price ?? $specialMenus->priceFor($product, (int) $order->restaurant_id));
        $line = $unit->times($qty);

        $payload = [
            'order_id' => $order->id,
            'product_id' => $product->id,
            'quantity' => $qty,
            'unit_price' => $unit->toDecimal(),
            'subtotal' => $line->toDecimal(),
            'observations' => $itemData['observations'] ?? null,
            'status' => OrderItem::STATUS_EN_PREPARACION,
        ];

        if (Schema::hasColumn('order_items', 'product_name_snapshot')) {
            $payload['product_name_snapshot'] = $variant
                ? $product->name.' · '.$variant->name
                : $product->name;
        }
        if (Schema::hasColumn('order_items', 'unit_price_cents')) {
            $payload['unit_price_cents'] = $unit->cents;
        }
        if (Schema::hasColumn('order_items', 'line_total_cents')) {
            $payload['line_total_cents'] = $line->cents;
        }

        $orderItem = OrderItem::create($payload);

        // El precio de la variante ya está en unit_price: se guarda con delta 0
        // para que cocina y tickets la muestren sin volver a sumarla.
        if ($variant) {
            $orderItem->modifiers()->create([
                'product_modifier_id' => $variant->id,
                'name' => $variant->name,
                'price_modifier' => 0,
            ]);
        }

        foreach ($extras as $modifier) {
            $orderItem->modifiers()->create([
                'product_modifier_id' => $modifier->id,
                'name' => $modifier->name,
                'price_modifier' => $modifier->price_modifier,
            ]);
        }

        if ($extras->isNotEmpty()) {
            $orderItem->calculateSubtotal();
        }

        $this->stockService->deductStockForSale(
            $order->restaurant_id,
            $product->id,
            $qty,
            $order->id,
            $modifierIds
        );

        $order->calculateTotal();

        return $orderItem;
    }

    /**
     * Variante elegida para la línea. Si el producto tiene variantes activas, es obligatoria:
     * sin ella no hay precio (una pizza no se vende sin sabor).
     * Acepta variant_id o, por compatibilidad, el id de una variante dentro de modifiers[].
     */
    private function resolveVariant(Product $product, array $itemData): ?ProductModifier
    {
        $variants = $product->variants()->get();
        if ($variants->isEmpty()) {
            return null;
        }

        $candidates = array_map('intval', array_merge(
            ! empty($itemData['variant_id']) ? [$itemData['variant_id']] : [],
            is_array($itemData['modifiers'] ?? null) ? $itemData['modifiers'] : []
        ));

        $variant = $variants->first(fn (ProductModifier $v) => in_array((int) $v->id, $candidates, true));
        if ($variant === null) {
            throw new \RuntimeException("Elegí una variante para '{$product->name}'");
        }

        return $variant;
    }

    /**
     * Extras opcionales de la línea (suman su delta al precio).
     *
     * @return Collection<int, ProductModifier>
     */
    private function resolveExtras(Product $product, array $itemData): Collection
    {
        $ids = is_array($itemData['modifiers'] ?? null) ? array_map('intval', $itemData['modifiers']) : [];
        if ($ids === []) {
            return collect();
        }

        return $product->modifiers()
            ->whereIn('id', $ids)
            ->where('is_active', true)
            ->where('kind', '!=', ProductModifier::KIND_VARIANT)
            ->get();
    }

    public function sendToKitchen(Order $order): Order
    {
        return DB::transaction(function () use ($order) {
            $order->transitionTo(OrderStatus::ENVIADO, auth()->user(), 'Enviado a cocina');
            $order->forceFill(['sent_at' => now()])->saveQuietly();
            // Lo que cocina ya terminó no vuelve a la cola cuando se suma otra ronda.
            $order->items()
                ->whereNotIn('status', [OrderItem::STATUS_LISTO, OrderItem::STATUS_ENTREGADO])
                ->update(['status' => OrderItem::STATUS_EN_PREPARACION]);

            return $order->fresh();
        });
    }

    public function updateItemStatus(OrderItem $item, string $status): OrderItem
    {
        $validStatuses = ['EN_PREPARACION', 'LISTO', 'ENTREGADO'];
        if (! in_array($status, $validStatuses, true)) {
            throw new \RuntimeException('Estado inválido');
        }

        $item->update(['status' => $status]);

        $order = $item->order;
        $allReady = $order->items()->where('status', '!=', 'ENTREGADO')->count() === 0;
        if ($allReady && $order->status === OrderStatus::EN_PREPARACION->value) {
            $order->transitionTo(OrderStatus::LISTO, auth()->user(), 'Todos los ítems listos');
        }

        return $item->fresh();
    }

    public function removeOrderItems(Order $order, array $orderItemIds): void
    {
        DB::transaction(function () use ($order, $orderItemIds) {
            $this->bloquearEditable($order);
            $items = OrderItem::where('order_id', $order->id)
                ->whereIn('id', $orderItemIds)
                ->get();

            $this->reponerStock($order, $items);
            OrderItem::whereKey($items->modelKeys())->delete();

            $order->calculateTotal();

            AuditLog::record($order, 'item.voided', null, [
                'item_ids' => $orderItemIds,
            ], 'Ítems eliminados del pedido');
        });
    }

    /** @param  iterable<OrderItem>  $items */
    private function reponerStock(Order $order, iterable $items): void
    {
        foreach ($items as $item) {
            $this->stockService->restoreStockForSale(
                $order->restaurant_id,
                $item->product_id,
                (int) $item->quantity,
                $order->id,
                $item->productModifierIds()
            );
        }
    }

    /**
     * Anular un pedido: repone el stock que había descontado y lo desengancha de la mesa.
     * Con pagos registrados no se anula, porque la plata quedaría en caja sin su venta.
     */
    public function cancelOrder(Order $order, ?User $actor = null, ?string $reason = null, ?int $lockVersion = null): Order
    {
        return DB::transaction(function () use ($order, $actor, $reason, $lockVersion) {
            $actual = Order::withoutGlobalScopes()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $from = $actual->statusEnum() ?? OrderStatus::ABIERTO;

            if ($from === OrderStatus::CANCELADO) {
                return $actual;
            }
            if (! $from->canTransitionTo(OrderStatus::CANCELADO)) {
                throw new InvalidOrderTransition($from, OrderStatus::CANCELADO);
            }
            if ($actual->payments()->exists()) {
                throw new \RuntimeException('El pedido tiene pagos registrados: no se puede anular.');
            }

            if ($lockVersion !== null) {
                $actual->lock_version = $lockVersion;
                $actual->saveWithVersion(['status' => OrderStatus::CANCELADO->value]);
            } else {
                $actual->update(['status' => OrderStatus::CANCELADO->value]);
            }
            $actual->recordStatusChange($from, OrderStatus::CANCELADO, $actor, $reason);
            $this->reponerStock($actual, $actual->items()->get());
            Table::withoutGlobalScopes()->where('current_order_id', $actual->id)->update(['current_order_id' => null]);

            return $actual->fresh();
        });
    }

    /**
     * Eliminar pedido completo reponiendo stock.
     */
    public function deleteOrder(Order $order, ?string $reason = null): void
    {
        DB::transaction(function () use ($order, $reason) {
            $estado = Order::withoutGlobalScopes()->whereKey($order->id)->lockForUpdate()->value('status');
            // Un pedido anulado ya repuso su stock (o lo fijó el conteo de la puesta a punto).
            if ($estado !== Order::STATUS_CANCELADO) {
                $this->reponerStock($order, $order->items()->get());
            }
            $order->items()->delete();

            if ($order->table_id && $order->table) {
                $table = $order->table;
                if ((int) $table->current_order_id === (int) $order->id) {
                    $table->update(['current_order_id' => null]);
                }
            }

            AuditLog::record($order, 'order.deleted', [
                'number' => $order->number,
                'status' => $order->status,
            ], null, $reason ?? 'Pedido eliminado');

            $order->delete();
        });
    }

    /** El mozo sólo cierra pedidos cobrados; una cuenta sin saldo (total 0 o ya paga) la puede cerrar. */
    public function puedeCerrarSinCobrar(?User $user): bool
    {
        return $user === null || $user->role !== User::ROLE_MOZO;
    }

    public function saldoPendiente(Order $order): float
    {
        return round(max(0, (float) $order->total - (float) $order->payments()->sum('amount')), 2);
    }

    /**
     * @param  User|null  $closedBy  quien lo cierra a mano, sin pasar por el cobro (null = lo cierra el cobro)
     */
    public function closeOrder(Order $order, bool $freeTable = true, ?User $closedBy = null): Order
    {
        return DB::transaction(function () use ($order, $freeTable, $closedBy) {
            $order->setRawAttributes(Order::withoutGlobalScopes()->whereKey($order->id)->lockForUpdate()->firstOrFail()->getAttributes(), true);
            if ($order->isClosed()) {
                throw new \RuntimeException('El pedido ya está cerrado');
            }
            if (! $this->puedeCerrarSinCobrar($closedBy) && ($saldo = $this->saldoPendiente($order)) > 0) {
                throw new \DomainException('Primero hay que cobrar el pedido: quedan $'.number_format($saldo, 2, ',', '.').' sin pagar.');
            }

            $from = $order->statusEnum() ?? OrderStatus::ABIERTO;
            $order->forceFill([
                'status' => OrderStatus::CERRADO->value,
                'closed_at' => now(),
            ])->save();
            $order->recordStatusChange($from, OrderStatus::CERRADO, auth()->user(), 'Cierre de pedido');

            if ($freeTable) {
                $table = $order->table;
                if ($table) {
                    $table->update([
                        'status' => 'LIBRE',
                        'current_order_id' => null,
                    ]);
                }
            }

            AuditLog::record($order, 'order.closed', null, [
                'total' => $order->total,
            ], 'Pedido cerrado');

            return $order->fresh();
        });
    }
}
