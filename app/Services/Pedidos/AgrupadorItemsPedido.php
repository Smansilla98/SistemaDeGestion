<?php

namespace App\Services\Pedidos;

use Illuminate\Support\Collection;

/**
 * Agrupa los items de un pedido por producto (sumando cantidades y subtotales)
 * para mostrar una sola línea por producto en las vistas de pedido.
 */
class AgrupadorItemsPedido
{
    public function agrupar($items): Collection
    {
        $groupedItems = collect();

        foreach ($items as $item) {
            // Buscar si ya existe un item con el mismo product_id
            $existingItemIndex = $groupedItems->search(function ($i) use ($item) {
                return $i['product_id'] === $item->product_id;
            });

            if ($existingItemIndex !== false) {
                // Si existe, sumar cantidad y subtotal
                $existingItem = $groupedItems[$existingItemIndex];
                $existingItem['quantity'] += $item->quantity;
                $existingItem['subtotal'] += $item->subtotal;
                $existingItem['order_item_ids'][] = $item->id;
                // Mantener el precio unitario del primer item (no promediar)
                // Si hay observaciones diferentes, combinarlas
                if ($item->observations && $existingItem['observations'] !== $item->observations) {
                    $existingItem['observations'] = ($existingItem['observations'] ? $existingItem['observations'].'; ' : '').$item->observations;
                }
                $groupedItems[$existingItemIndex] = $existingItem;
            } else {
                // Si no existe, agregarlo
                $groupedItems->push([
                    'product_id' => $item->product_id,
                    'product' => $item->product,
                    'quantity' => $item->quantity,
                    'unit_price' => $item->unit_price,
                    'subtotal' => $item->subtotal,
                    'modifiers' => $item->modifiers,
                    'observations' => $item->observations,
                    'order_item_ids' => [$item->id],
                ]);
            }
        }

        return $groupedItems;
    }
}
