<?php

namespace App\Services\Pedidos;

use App\Models\Order;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;

/**
 * Listado de pedidos del restaurante con filtros por estado, mesa y búsqueda de texto.
 */
class ListadoPedidosService
{
    public function filtrar(int $restaurantId, Request $request): LengthAwarePaginator
    {
        $query = Order::where('restaurant_id', $restaurantId)
            ->with(['table', 'user', 'items.product.category']);

        // Filtros
        if ($request->has('status') && $request->status !== '') {
            $statusFilter = $request->status;
            $statusMap = [
                // "Se toma el pedido" (incluye intermedios para que el usuario no vea más estados)
                'ABIERTO' => ['ABIERTO', 'ENVIADO', 'EN_PREPARACION', 'LISTO'],
                'ENTREGADO' => ['ENTREGADO'],
                'CERRADO' => ['CERRADO'],
            ];

            if (isset($statusMap[$statusFilter])) {
                $query->whereIn('status', $statusMap[$statusFilter]);
            } else {
                // fallback por compatibilidad
                $query->where('status', $statusFilter);
            }
        }

        if ($request->has('table_id') && $request->table_id !== '') {
            $query->where('table_id', $request->table_id);
        }

        // Búsqueda por texto (número de pedido, nombre de cliente, número de mesa)
        if ($request->filled('search')) {
            $searchTerm = trim($request->search);
            $query->where(function ($q) use ($searchTerm) {
                $q->where('number', 'LIKE', '%'.$searchTerm.'%')
                    ->orWhere('customer_name', 'LIKE', '%'.$searchTerm.'%')
                    ->orWhereHas('table', function ($tableQuery) use ($searchTerm) {
                        $tableQuery->where('number', 'LIKE', '%'.$searchTerm.'%');
                    })
                    ->orWhereHas('user', function ($userQuery) use ($searchTerm) {
                        $userQuery->where('name', 'LIKE', '%'.$searchTerm.'%');
                    });
                // Si el término es numérico, coincidir también por la parte numérica del pedido (ej: "048" con "ORD-2026-048" o "48")
                if (preg_match('/^\d+$/', $searchTerm)) {
                    $numericValue = (int) $searchTerm;
                    $q->orWhereRaw("CAST(SUBSTRING_INDEX(number, '-', -1) AS UNSIGNED) = ?", [$numericValue])
                        ->orWhere('number', $searchTerm);
                }
            });
        }

        return $query->orderBy('created_at', 'desc')
            ->paginate(20)
            ->withQueryString();
    }
}
