<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Core\ApiResponse;
use App\Models\OrderItemModifier;
use App\Models\Product;
use App\Models\ProductModifier;
use App\Services\ProductoDuplicador;
use App\Services\ProductPricingService;
use App\Services\RecipeService;
use App\Traits\Auditable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Acciones de productos que la web tiene y la API no: duplicar, matriz de precios,
 * variantes y recetas. Reutiliza los mismos servicios que la web.
 */
final class ProductExtrasOpsController extends ApiController
{
    use Auditable;

    public function duplicate(Request $request, int $id, ProductoDuplicador $duplicador): JsonResponse
    {
        $product = $this->producto($request, $id);
        if ($product instanceof JsonResponse) {
            return $product;
        }
        Gate::authorize('create', Product::class);

        $copia = $duplicador->duplicar($product);

        return ApiResponse::success($copia->fresh()->toArray(), 201, "Copia creada: {$copia->name}. Revisá el nombre y el precio antes de usarla.");
    }

    /** Matriz de precios: productos vendibles con costo, precio y margen. */
    public function bulkPricingIndex(Request $request): JsonResponse
    {
        $rid = $this->requireRestaurantId($request);
        if ($rid instanceof JsonResponse) {
            return $rid;
        }

        $rows = Product::query()->where('restaurant_id', $rid)->where('type', 'PRODUCT')
            ->with('category:id,name')->orderBy('name')->get()
            ->map(fn (Product $p) => [
                'id' => $p->id, 'name' => $p->name, 'category' => $p->category?->name,
                'cost_price' => $p->cost_price !== null ? (float) $p->cost_price : null,
                'price' => (float) $p->price,
                'profit_margin' => $p->profit_margin !== null ? (float) $p->profit_margin : null,
            ]);

        return ApiResponse::success(['rows' => $rows->values()->all()]);
    }

    public function bulkPricingUpdate(Request $request, ProductPricingService $pricing): JsonResponse
    {
        $rid = $this->requireRestaurantId($request);
        if ($rid instanceof JsonResponse) {
            return $rid;
        }
        Gate::authorize('managePricing', Product::class);

        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.id' => ['required', 'integer'],
            'items.*.cost_price' => ['nullable', 'numeric', 'min:0.01'],
            'items.*.price' => ['required', 'numeric', 'min:0'],
            'items.*.profit_margin' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'items.*.pricing_source' => ['nullable', 'in:sale,margin'],
        ]);

        $actualizados = 0;
        foreach ($validated['items'] as $item) {
            $product = Product::query()->where('restaurant_id', $rid)->where('type', 'PRODUCT')->find($item['id']);
            if ($product === null) {
                continue; // de otra organización o no vendible: se ignora, igual que la web
            }

            $payload = ['cost_price' => $item['cost_price'] ?? null, 'price' => $item['price'], 'profit_margin' => $item['profit_margin'] ?? null];
            if (($item['pricing_source'] ?? 'sale') === 'margin') {
                $payload = $pricing->apply($payload, $product->getAttributes());
            }
            unset($payload['profit_margin']);

            $anterior = $product->getAttributes();
            $product->update($payload);
            $this->auditUpdate($product, $anterior, $payload);
            $actualizados++;
        }

        return ApiResponse::success(['updated' => $actualizados], 200, "Se actualizaron {$actualizados} productos.");
    }

    public function storeVariant(Request $request, int $id): JsonResponse
    {
        $product = $this->producto($request, $id);
        if ($product instanceof JsonResponse) {
            return $product;
        }
        Gate::authorize('update', $product);

        if ($product->type !== 'PRODUCT') {
            return ApiResponse::error('Solo los productos vendibles pueden tener variantes.', 422, 'NOT_SELLABLE');
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'kind' => ['required', 'in:VARIANT,EXTRA'],
            'price' => ['required', 'numeric', 'min:0', 'max:99999999'],
        ]);
        $esVariante = $validated['kind'] === ProductModifier::KIND_VARIANT;

        $modifier = $product->modifiers()->create([
            'name' => $validated['name'], 'kind' => $validated['kind'],
            'price' => $esVariante ? $validated['price'] : null,
            'price_modifier' => $esVariante ? 0 : $validated['price'],
            'is_active' => true,
            'sort_order' => (int) $product->modifiers()->max('sort_order') + 1,
        ]);

        return ApiResponse::success($modifier->toArray(), 201, 'Variante agregada');
    }

    public function destroyVariant(Request $request, int $id, int $modifier): JsonResponse
    {
        $product = $this->producto($request, $id);
        if ($product instanceof JsonResponse) {
            return $product;
        }
        Gate::authorize('update', $product);

        $variante = ProductModifier::query()->where('product_id', $product->id)->find($modifier);
        if ($variante === null) {
            return ApiResponse::error('Variante no encontrada', 404, 'NOT_FOUND');
        }

        if (OrderItemModifier::where('product_modifier_id', $variante->id)->exists()) {
            $variante->update(['is_active' => false]);

            return ApiResponse::success(null, 200, 'La variante ya tiene ventas: quedó desactivada y no se ofrece más.');
        }
        $variante->delete();

        return ApiResponse::success(null, 200, 'Variante eliminada');
    }

    public function storeIngredient(Request $request, int $id, RecipeService $recetas): JsonResponse
    {
        $product = $this->producto($request, $id);
        if ($product instanceof JsonResponse) {
            return $product;
        }
        Gate::authorize('update', $product);

        $validated = $request->validate([
            'ingredient_id' => ['required', 'integer'],
            'mode' => ['nullable', 'in:quantity,percentage'],
            'quantity' => ['required_unless:mode,percentage', 'nullable', 'numeric', 'min:0.001'],
            'percentage' => ['required_if:mode,percentage', 'nullable', 'numeric', 'min:0.01', 'max:100'],
        ]);

        $insumo = Product::query()->where('restaurant_id', $product->restaurant_id)->find($validated['ingredient_id']);
        if ($insumo === null) {
            return ApiResponse::error('Insumo no encontrado', 404, 'NOT_FOUND');
        }

        $porPorcentaje = ($validated['mode'] ?? 'quantity') === 'percentage';
        try {
            $recetas->addIngredient($product, $insumo,
                $porPorcentaje ? null : (int) round((float) $validated['quantity']),
                $porPorcentaje ? (float) $validated['percentage'] : null);
        } catch (\InvalidArgumentException $e) {
            return ApiResponse::error($e->getMessage(), 422, 'RECIPE_ERROR');
        }

        return ApiResponse::success(null, 201, 'Insumo agregado a la receta');
    }

    public function destroyIngredient(Request $request, int $id, int $ingredient): JsonResponse
    {
        $product = $this->producto($request, $id);
        if ($product instanceof JsonResponse) {
            return $product;
        }
        Gate::authorize('update', $product);

        if (! $product->ingredients()->where('ingredient_id', $ingredient)->exists()) {
            return ApiResponse::error('El insumo no está en la receta.', 422, 'NOT_IN_RECIPE');
        }
        $product->ingredients()->detach($ingredient);

        return ApiResponse::success(null, 200, 'Insumo quitado de la receta');
    }

    /** @return Product|JsonResponse */
    private function producto(Request $request, int $id)
    {
        $rid = $this->requireRestaurantId($request);
        if ($rid instanceof JsonResponse) {
            return $rid;
        }

        return Product::query()->where('restaurant_id', $rid)->find($id) ?? ApiResponse::error('Producto no encontrado', 404, 'NOT_FOUND');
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
