<?php

namespace App\Support;

use App\Models\OrderItem;
use Illuminate\Support\Collection;

/**
 * Junta las líneas iguales de uno o varios pedidos (cocina, tickets, cuenta de la mesa).
 * Dos líneas son iguales si coinciden producto, sabor/extras y precio: una pizza de jamón y una
 * de rúcula se muestran por separado aunque sean el mismo producto.
 */
final class AgruparItems
{
    /**
     * @param  iterable<OrderItem>  $items  con product y modifiers cargados
     * @return Collection<int, covariant array<string, mixed>>
     */
    public static function agrupar(iterable $items): Collection
    {
        $lineas = [];

        foreach ($items as $item) {
            $extras = $item->modifiers->pluck('name')->sort()->implode('|');
            $clave = $item->product_id.'#'.$extras.'#'.$item->unit_price;

            if (! isset($lineas[$clave])) {
                $lineas[$clave] = [
                    'product_id' => $item->product_id,
                    'product' => $item->product,
                    // Nombre vendido, con el sabor: "Pizza · Rúcula".
                    'product_name' => $item->product_name_snapshot ?: ($item->product->name ?? 'Producto'),
                    'quantity' => 0,
                    'unit_price' => $item->unit_price,
                    'subtotal' => 0.0,
                    'modifiers' => $item->modifiers,
                    'notas' => [],
                    'order_item_ids' => [],
                ];
            }

            $lineas[$clave]['quantity'] += (int) $item->quantity;
            $lineas[$clave]['subtotal'] = round($lineas[$clave]['subtotal'] + (float) $item->subtotal, 2);
            $lineas[$clave]['order_item_ids'][] = $item->id;
            if (filled($item->observations)) {
                $lineas[$clave]['notas'][$item->observations] = true;
            }
        }

        $grupos = [];
        foreach ($lineas as $linea) {
            $notas = array_keys($linea['notas']);
            unset($linea['notas']);
            $grupos[] = $linea + ['observations' => implode('; ', $notas) ?: null];
        }

        return new Collection($grupos);
    }
}
