<?php

namespace App\Exports;

use App\Models\Product;
use App\Models\Stock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

class ProductsExport implements FromQuery, WithHeadings, WithMapping
{
    /** @var Collection<int, int>|null stock actual por producto, leído una sola vez */
    private ?Collection $stock = null;

    public function __construct(
        protected int $restaurantId,
        protected ?string $type = 'PRODUCT'
    ) {}

    /** @return Builder<Product> */
    public function query()
    {
        return Product::where('restaurant_id', $this->restaurantId)
            ->when($this->type, fn ($q) => $q->where('type', $this->type))
            ->with('category')
            ->orderBy('name');
    }

    public function headings(): array
    {
        return ['Nombre', 'Categoría', 'Costo', 'Valor de venta', 'Ganancia %', 'Tipo', 'Activo', 'Stock', 'Mínimo'];
    }

    public function map($product): array
    {
        $stockQty = $product->has_stock ? (($this->stock ??= Stock::cantidades($this->restaurantId))[$product->id] ?? 0) : null;

        return [
            $product->name,
            $product->category->name ?? '-',
            $product->cost_price,
            $product->price,
            $product->profit_margin,
            $product->type ?? 'PRODUCT',
            $product->is_active ? 'Sí' : 'No',
            $product->has_stock ? $stockQty : '-',
            $product->has_stock ? ($product->stock_minimum ?? 0) : '-',
        ];
    }
}
