<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Logger;
use App\DTO\Pagination\PaginationQueryDto;
use App\Models\Order;
use App\Models\Table;
use App\Models\User;
use App\Repositories\OrderRepository;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use InvalidArgumentException;

/**
 * API REST de pedidos: lecturas con PDO; escrituras con OrderService / Eloquent
 * para conservar notificaciones, observers y reglas de negocio existentes.
 */
final class OrderRestService
{
    public function __construct(
        private readonly OrderRepository $orders,
        private readonly OrderService $orderService,
        private readonly Logger $logger
    ) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function listForRestaurant(int $restaurantId, array $filters = []): array
    {
        return $this->orders->findAllByRestaurant($restaurantId, $filters);
    }

    public function paginateForRestaurant(int $restaurantId, array $filters, PaginationQueryDto $pagination): LengthAwarePaginator
    {
        $total = $this->orders->countByRestaurant($restaurantId, $filters);
        $items = $this->conMesaYMozo($this->orders->findPageByRestaurant($restaurantId, $filters, $pagination->page, $pagination->perPage));

        return new LengthAwarePaginator(
            $items,
            $total,
            $pagination->perPage,
            $pagination->page,
            [
                'path' => Paginator::resolveCurrentPath(),
                'pageName' => 'page',
            ]
        );
    }

    /**
     * Suma el número de mesa (`table`) y el nombre de quien lo tomó (`user`): el listado los muestra.
     *
     * @param  list<array<string, mixed>>  $pedidos
     * @return list<array<string, mixed>>
     */
    private function conMesaYMozo(array $pedidos): array
    {
        $mesas = Table::query()->whereIn('id', array_filter(array_column($pedidos, 'table_id')))->pluck('number', 'id');
        $personas = User::query()->whereIn('id', array_filter(array_column($pedidos, 'user_id')))->pluck('name', 'id');

        return array_map(fn (array $p): array => $p + [
            'table' => isset($p['table_id']) ? $mesas->get($p['table_id']) : null,
            'user' => isset($p['user_id']) ? $personas->get($p['user_id']) : null,
        ], $pedidos);
    }

    /**
     * @return array<string, mixed>
     */
    public function getById(int $id, int $restaurantId): array
    {
        $order = Order::with(['table', 'user', 'items.product', 'items.modifiers'])
            ->where('restaurant_id', $restaurantId)
            ->find($id);

        if ($order === null) {
            throw new InvalidArgumentException('Pedido no encontrado');
        }

        return [
            'order' => $order->toArray() + ['paid' => (float) $order->payments()->sum('amount')],
            'items' => $order->items->map->toArray()->values()->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function create(int $restaurantId, int $userId, array $input): Order
    {
        $payload = [
            'restaurant_id' => $restaurantId,
            'user_id' => $userId,
            'table_id' => $input['table_id'] ?? null,
            'subsector_item_id' => $input['subsector_item_id'] ?? null,
            'observations' => isset($input['observations']) ? strip_tags((string) $input['observations']) : null,
            'customer_name' => isset($input['customer_name']) ? strip_tags((string) $input['customer_name']) : null,
            'idempotency_key' => $input['idempotency_key'] ?? null,
            'ensure_table_occupied' => (bool) ($input['ensure_table_occupied'] ?? true),
            'items' => $input['items'] ?? [],
        ];

        try {
            $order = $this->orderService->createOrder($payload);
            if (! empty($input['send_to_kitchen'])) {
                try {
                    $order = $this->orderService->sendToKitchen($order);
                } catch (\Throwable $e) {
                    // El pedido ya está creado: vuelve ABIERTO y la app avisa que falta enviarlo.
                    $this->logger->error('El pedido se creó pero no se pudo enviar a cocina', ['order_id' => $order->id], $e);
                }
            }

            return $order;
        } catch (\Throwable $e) {
            $this->logger->error('Error al crear pedido vía API', [], $e);
            throw $e;
        }
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function update(int $id, int $restaurantId, array $input): Order
    {
        $order = Order::where('restaurant_id', $restaurantId)->find($id);
        if ($order === null) {
            throw new InvalidArgumentException('Pedido no encontrado');
        }

        $allowed = array_intersect_key($input, array_flip([
            'observations', 'customer_name',
        ]));

        if (isset($allowed['observations'])) {
            $allowed['observations'] = strip_tags((string) $allowed['observations']);
        }
        if (isset($allowed['customer_name'])) {
            $allowed['customer_name'] = strip_tags((string) $allowed['customer_name']);
        }

        // Con lock_version la escritura sólo aplica si nadie cambió el pedido desde que lo leyó.
        if (array_key_exists('lock_version', $input) && $input['lock_version'] !== null) {
            $order->lock_version = (int) $input['lock_version'];
            $order->saveWithVersion($allowed);
        } elseif ($allowed !== []) {
            $order->update($allowed);
        }

        return $order->fresh(['table', 'user', 'items.product']);
    }

    public function delete(int $id, int $restaurantId): void
    {
        $order = Order::where('restaurant_id', $restaurantId)->find($id);
        if ($order === null) {
            throw new InvalidArgumentException('Pedido no encontrado');
        }

        $user = auth()->user();
        $isAdmin = $user && $user->canManageOrdersLikeAdmin();

        if (! $isAdmin) {
            if (! in_array($order->status, ['ABIERTO', 'EN_PREPARACION', 'CANCELADO'], true)) {
                throw new InvalidArgumentException('Solo se pueden eliminar pedidos ABIERTO, EN_PREPARACION o CANCELADO');
            }
            if ($order->payments()->count() > 0) {
                throw new InvalidArgumentException('No se puede eliminar un pedido con pagos asociados');
            }
        }

        $this->orderService->deleteOrder($order, 'Eliminado desde la app');
    }
}
