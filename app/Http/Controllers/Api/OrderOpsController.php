<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Core\ApiResponse;
use App\Domain\Money\Money;
use App\Enums\OrderStatus;
use App\Models\AuditLog;
use App\Models\CashRegisterSession;
use App\Models\DiscountType;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PaymentMethodConfiguration;
use App\Models\Product;
use App\Services\CashRegisterService;
use App\Services\Kitchen\OrderReadyNotifier;
use App\Services\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

final class OrderOpsController extends ApiController
{
    public function sendToKitchen(Request $request, int $id, OrderService $orders): JsonResponse
    {
        $restaurantId = $this->requireRestaurantId($request);
        if ($restaurantId instanceof JsonResponse) {
            return $restaurantId;
        }

        $order = Order::query()->where('restaurant_id', $restaurantId)->find($id);
        if ($order === null) {
            return ApiResponse::error('Pedido no encontrado', 404, 'NOT_FOUND');
        }

        Gate::authorize('update', $order);

        try {
            $fresh = $orders->sendToKitchen($order);
        } catch (\Throwable $e) {
            return ApiResponse::fromException($e, 422, 'SEND_KITCHEN_ERROR');
        }

        return ApiResponse::success($fresh->load(['items.product', 'table'])->toArray(), 200, 'Enviado a cocina');
    }

    public function transition(Request $request, int $id, OrderService $orders): JsonResponse
    {
        $restaurantId = $this->requireRestaurantId($request);
        if ($restaurantId instanceof JsonResponse) {
            return $restaurantId;
        }

        $order = Order::query()->where('restaurant_id', $restaurantId)->find($id);
        if ($order === null) {
            return ApiResponse::error('Pedido no encontrado', 404, 'NOT_FOUND');
        }

        Gate::authorize('update', $order);

        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in(array_column(OrderStatus::cases(), 'value'))],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $target = OrderStatus::from($validated['status']);
            if ($target === OrderStatus::CANCELADO) {
                $orders->cancelOrder($order, $request->user(), $validated['note'] ?? null);
            } else {
                $order->transitionTo($target, $request->user(), $validated['note'] ?? null);
            }
        } catch (\Throwable $e) {
            return ApiResponse::fromException($e, 422, 'TRANSITION_ERROR');
        }

        if ($target === OrderStatus::LISTO) {
            app(OrderReadyNotifier::class)->notify($order, 'LISTO');
        }

        return ApiResponse::success($order->fresh(['items.product', 'table'])->toArray());
    }

    public function addItem(Request $request, int $id, OrderService $orders): JsonResponse
    {
        $restaurantId = $this->requireRestaurantId($request);
        if ($restaurantId instanceof JsonResponse) {
            return $restaurantId;
        }

        $order = Order::query()->where('restaurant_id', $restaurantId)->find($id);
        if ($order === null) {
            return ApiResponse::error('Pedido no encontrado', 404, 'NOT_FOUND');
        }

        Gate::authorize('update', $order);

        if (in_array($order->status, [Order::STATUS_CERRADO, Order::STATUS_CANCELADO], true)) {
            return ApiResponse::error('No se pueden agregar ítems a un pedido cerrado o cancelado', 422, 'ORDER_LOCKED');
        }

        $validated = $request->validate([
            'product_id' => 'required|exists:products,id',
            'variant_id' => 'nullable|integer',
            'quantity' => 'required|integer|min:1',
            'observations' => 'nullable|string|max:500',
        ]);

        try {
            $item = $orders->addItem($order, $validated);
        } catch (\Throwable $e) {
            return ApiResponse::fromException($e, 422, 'ADD_ITEM_ERROR');
        }

        return ApiResponse::success([
            'item' => $item->load('product')->toArray(),
            'order' => $order->fresh(['items.product', 'table'])->toArray(),
        ], 201, 'Ítem agregado');
    }

    public function removeItems(Request $request, int $id, OrderService $orders): JsonResponse
    {
        $restaurantId = $this->requireRestaurantId($request);
        if ($restaurantId instanceof JsonResponse) {
            return $restaurantId;
        }

        $order = Order::query()->where('restaurant_id', $restaurantId)->find($id);
        if ($order === null) {
            return ApiResponse::error('Pedido no encontrado', 404, 'NOT_FOUND');
        }

        Gate::authorize('update', $order);

        $validated = $request->validate([
            'item_ids' => 'required|array|min:1',
            'item_ids.*' => 'integer',
        ]);

        try {
            $orders->removeOrderItems($order, $validated['item_ids']);
        } catch (\Throwable $e) {
            return ApiResponse::fromException($e, 422, 'REMOVE_ITEM_ERROR');
        }

        return ApiResponse::success($order->fresh(['items.product', 'table'])->toArray(), 200, 'Ítems eliminados');
    }

    public function applyDiscount(Request $request, int $id): JsonResponse
    {
        $restaurantId = $this->requireRestaurantId($request);
        if ($restaurantId instanceof JsonResponse) {
            return $restaurantId;
        }

        $order = Order::query()->where('restaurant_id', $restaurantId)->find($id);
        if ($order === null) {
            return ApiResponse::error('Pedido no encontrado', 404, 'NOT_FOUND');
        }

        Gate::authorize('update', $order);

        $user = $request->user();
        $role = $user->role ?? '';
        $allowed = method_exists($user, 'canManageOrdersLikeAdmin') && $user->canManageOrdersLikeAdmin();
        if (! $allowed && ! in_array($role, ['ADMIN', 'SUPERADMIN', 'GERENTE', 'ENCARGADO'], true)) {
            return ApiResponse::error('No tenés permiso para aplicar descuentos', 403, 'FORBIDDEN');
        }

        if (in_array($order->status, [Order::STATUS_CERRADO, Order::STATUS_CANCELADO], true)) {
            return ApiResponse::error('No se puede descontar un pedido cerrado o anulado', 422, 'ORDER_LOCKED');
        }

        $validated = $request->validate([
            'discount_type_id' => 'nullable|exists:discount_types,id',
            'reason' => 'nullable|string|max:255',
        ]);

        $oldDiscount = (float) $order->discount;
        $newDiscount = 0.0;

        if (! empty($validated['discount_type_id'])) {
            $discountType = DiscountType::find($validated['discount_type_id']);
            if (! $discountType || (int) $discountType->restaurant_id !== $restaurantId) {
                return ApiResponse::error('Tipo de descuento inválido', 422, 'INVALID_DISCOUNT');
            }
            $newDiscount = (float) $discountType->calculateDiscount($order->subtotal);
        }

        $payload = [
            'discount' => $newDiscount,
            'total' => max(0, (float) $order->subtotal - $newDiscount),
        ];
        if (Schema::hasColumn('orders', 'discount_cents')) {
            $payload['discount_cents'] = Money::fromDecimal($newDiscount)->cents;
            $payload['subtotal_cents'] = Money::fromDecimal($order->subtotal)->cents;
            $payload['total_cents'] = max(0, $payload['subtotal_cents'] - $payload['discount_cents']);
        }

        $order->update($payload);

        AuditLog::record($order, 'discount.applied', [
            'discount' => $oldDiscount,
        ], [
            'discount' => $newDiscount,
            'discount_type_id' => $validated['discount_type_id'] ?? null,
        ], $validated['reason'] ?? 'Descuento API mobile');

        return ApiResponse::success($order->fresh(['items.product', 'table'])->toArray(), 200, 'Descuento aplicado');
    }

    public function cancel(Request $request, int $id, OrderService $orders): JsonResponse
    {
        $restaurantId = $this->requireRestaurantId($request);
        if ($restaurantId instanceof JsonResponse) {
            return $restaurantId;
        }

        $order = Order::query()->where('restaurant_id', $restaurantId)->find($id);
        if ($order === null) {
            return ApiResponse::error('Pedido no encontrado', 404, 'NOT_FOUND');
        }

        Gate::authorize('update', $order);

        $validated = $request->validate([
            'reason' => 'nullable|string|max:255',
            'hard_delete' => 'sometimes|boolean',
        ]);

        try {
            if ($validated['hard_delete'] ?? false) {
                $orders->deleteOrder($order, $validated['reason'] ?? null);

                return ApiResponse::success(null, 200, 'Pedido eliminado');
            }
            $orders->cancelOrder($order, $request->user(), $validated['reason'] ?? 'Anulado desde mobile');
        } catch (\Throwable $e) {
            return ApiResponse::fromException($e, 422, 'CANCEL_ERROR');
        }

        return ApiResponse::success($order->fresh()->toArray(), 200, 'Pedido anulado');
    }

    /**
     * Cobro de un pedido suelto (misma regla que la web: no supera el saldo y, al pagarse todo, cierra el pedido).
     * Bloquea el pedido mientras cobra para que dos cobros simultáneos no paguen dos veces el mismo saldo.
     */
    public function pay(Request $request, int $id, CashRegisterService $cash): JsonResponse
    {
        $restaurantId = $this->requireRestaurantId($request);
        if ($restaurantId instanceof JsonResponse) {
            return $restaurantId;
        }

        // El permiso de la ruta (cash.write) es el que habilita cobrar; acá sólo se verifica el restaurante.
        if (! Order::query()->where('restaurant_id', $restaurantId)->whereKey($id)->exists()) {
            return ApiResponse::error('Pedido no encontrado', 404, 'NOT_FOUND');
        }

        $validated = $request->validate([
            'payment_method' => ['required', 'string', Rule::in(PaymentMethodConfiguration::types())],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'reference' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $pedido = DB::transaction(function () use ($restaurantId, $id, $validated, $request, $cash) {
                $pedido = Order::query()->whereKey($id)->lockForUpdate()->firstOrFail();
                if (in_array($pedido->status, [Order::STATUS_CERRADO, Order::STATUS_CANCELADO], true)) {
                    throw new \DomainException('El pedido ya está cerrado o cancelado.');
                }

                $sesion = CashRegisterSession::query()->where('restaurant_id', $restaurantId)
                    ->where('status', CashRegisterSession::STATUS_ABIERTA)->orderByDesc('opened_at')->lockForUpdate()->first();
                if ($sesion === null) {
                    throw new \DomainException('Abrí la caja antes de cobrar.');
                }

                $pendiente = round((float) $pedido->total - (float) $pedido->payments()->sum('amount'), 2);
                if ((float) $validated['amount'] > $pendiente + 0.001) {
                    throw new \DomainException('El monto excede el pendiente del pedido ($'.number_format($pendiente, 2, ',', '.').').');
                }

                $cash->recordPayment([
                    'restaurant_id' => $restaurantId,
                    'order_id' => $pedido->id,
                    'cash_register_session_id' => $sesion->id,
                    'user_id' => (int) $request->user()->id,
                    'payment_method' => $validated['payment_method'],
                    'amount' => $validated['amount'],
                    'reference' => $validated['reference'] ?? null,
                ]);

                if ((float) $pedido->payments()->sum('amount') >= (float) $pedido->total) {
                    $pedido->update(['status' => Order::STATUS_CERRADO, 'closed_at' => now()]);
                }

                return $pedido->fresh(['payments']);
            });
        } catch (\DomainException $e) {
            return ApiResponse::error($e->getMessage(), 422, 'PAY_ERROR');
        }

        return ApiResponse::success([
            'order_id' => $pedido->id,
            'status' => $pedido->status,
            'total' => (float) $pedido->total,
            'paid' => (float) $pedido->payments->sum('amount'),
        ], 200, 'Pago registrado');
    }

    public function close(Request $request, int $id, OrderService $orders): JsonResponse
    {
        $restaurantId = $this->requireRestaurantId($request);
        if ($restaurantId instanceof JsonResponse) {
            return $restaurantId;
        }

        $order = Order::query()->where('restaurant_id', $restaurantId)->find($id);
        if ($order === null) {
            return ApiResponse::error('Pedido no encontrado', 404, 'NOT_FOUND');
        }

        Gate::authorize('update', $order);

        try {
            $fresh = $orders->closeOrder($order, true, $request->user());
        } catch (\Throwable $e) {
            return ApiResponse::fromException($e, 422, 'CLOSE_ERROR');
        }

        return ApiResponse::success($fresh->load(['items.product', 'table'])->toArray(), 200, 'Pedido cerrado');
    }

    /**
     * Reemplaza un ítem del pedido por otro producto (misma lógica que web replaceItemGroup, 1 ítem).
     */
    public function replaceItem(Request $request, int $id, OrderService $orders): JsonResponse
    {
        $restaurantId = $this->requireRestaurantId($request);
        if ($restaurantId instanceof JsonResponse) {
            return $restaurantId;
        }

        $order = Order::query()->where('restaurant_id', $restaurantId)->find($id);
        if ($order === null) {
            return ApiResponse::error('Pedido no encontrado', 404, 'NOT_FOUND');
        }

        Gate::authorize('update', $order);

        if (in_array($order->status, [Order::STATUS_CERRADO, Order::STATUS_CANCELADO], true)) {
            return ApiResponse::error('No se pueden reemplazar ítems en un pedido cerrado o cancelado', 422, 'ORDER_LOCKED');
        }

        $validated = $request->validate([
            'order_item_id' => 'required|integer',
            'product_id' => 'required|exists:products,id',
            'variant_id' => 'nullable|integer',
            'quantity' => 'nullable|integer|min:1',
            'observations' => 'nullable|string|max:1000',
        ]);

        $oldItem = OrderItem::query()
            ->where('order_id', $order->id)
            ->where('id', (int) $validated['order_item_id'])
            ->first();

        if ($oldItem === null) {
            return ApiResponse::error('El ítem no pertenece a este pedido', 422, 'INVALID_ITEM');
        }

        $product = Product::findOrFail((int) $validated['product_id']);
        if ((int) $product->restaurant_id !== $restaurantId) {
            return ApiResponse::error('El producto no pertenece a este restaurante', 422, 'INVALID_PRODUCT');
        }

        $qty = (int) ($validated['quantity'] ?? $oldItem->quantity);

        try {
            $newItem = DB::transaction(function () use ($orders, $order, $oldItem, $product, $qty, $validated) {
                $orders->removeOrderItems($order, [$oldItem->id]);

                return $orders->addItem($order, [
                    'product_id' => $product->id,
                    'variant_id' => $validated['variant_id'] ?? null,
                    'quantity' => $qty,
                    'observations' => $validated['observations'] ?? $oldItem->observations,
                ]);
            });
        } catch (\Throwable $e) {
            return ApiResponse::fromException($e, 422, 'REPLACE_ITEM_ERROR');
        }

        return ApiResponse::success([
            'item' => $newItem->load('product')->toArray(),
            'order' => $order->fresh(['items.product', 'table'])->toArray(),
        ], 200, 'Ítem reemplazado');
    }

    private function requireRestaurantId(Request $request): int|JsonResponse
    {
        $rid = $request->user()?->restaurant_id;
        if (! $rid) {
            return ApiResponse::error('Usuario sin restaurante asignado', 403, 'NO_RESTAURANT');
        }

        return (int) $rid;
    }
}
