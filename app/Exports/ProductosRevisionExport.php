<?php

namespace App\Exports;

use App\Models\Product;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

/**
 * Listado completo de productos e insumos del restaurante (activos e inactivos),
 * con lo que falta completar y una columna para marcar lo que hay que modificar.
 */
class ProductosRevisionExport implements FromCollection, WithHeadings, WithTitle
{
    public function __construct(protected int $restaurantId) {}

    public function title(): string
    {
        return 'Productos';
    }

    public function headings(): array
    {
        return [
            'ID',
            'Nombre',
            'Tipo',
            'Categoría',
            'Activo',
            'Precio de venta',
            'Costo',
            'Ganancia %',
            'Lleva stock',
            'Stock actual',
            'Stock mínimo',
            'Unidad',
            'Proveedor',
            'Observaciones',
            'A modificar (Sí/No)',
        ];
    }

    public function collection()
    {
        return Product::query()
            ->where('restaurant_id', $this->restaurantId)
            ->with(['category', 'supplier'])
            ->orderBy('type')
            ->orderBy('name')
            ->get()
            ->map(fn (Product $product) => $this->fila($product));
    }

    /** @return array<int, mixed> */
    protected function fila(Product $product): array
    {
        $esInsumo = $product->type === 'INSUMO';
        $precio = (float) $product->price;
        $costo = (float) ($esInsumo ? $product->unit_cost : $product->cost_price);

        $observaciones = [];
        if (! $product->is_active) {
            $observaciones[] = 'Inactivo';
        }
        if (! $product->category_id) {
            $observaciones[] = 'Sin categoría';
        }
        if (! $esInsumo && $precio <= 0) {
            $observaciones[] = 'Sin precio de venta';
        }
        if (! $esInsumo && ! $product->cost_price) {
            $observaciones[] = 'Sin costo';
        }
        if ($esInsumo && ! $product->unit) {
            $observaciones[] = 'Sin unidad';
        }
        if ($product->has_stock && $product->stock_minimum === null) {
            $observaciones[] = 'Stock sin mínimo';
        }

        $margen = (! $esInsumo && $precio > 0 && $costo > 0)
            ? round((($precio - $costo) / $precio) * 100, 1)
            : null;

        return [
            $product->id,
            $product->name,
            $esInsumo ? 'Insumo' : 'Producto',
            $product->category->name ?? '-',
            $product->is_active ? 'Sí' : 'No',
            $esInsumo ? null : $precio,
            $costo ?: null,
            $margen,
            $product->has_stock ? 'Sí' : 'No',
            $product->has_stock ? $product->getCurrentStock($this->restaurantId) : null,
            $product->has_stock ? $product->stock_minimum : null,
            $product->unit,
            $product->supplier->name ?? null,
            implode(' · ', $observaciones),
            '',
        ];
    }
}
