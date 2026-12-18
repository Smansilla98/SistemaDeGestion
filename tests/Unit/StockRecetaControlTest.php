<?php

namespace Tests\Unit;

use App\Exceptions\StockInsuficienteException;
use App\Models\Category;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\Stock;
use App\Models\User;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Un insumo de receta solo bloquea la venta si controla stock («Controla stock» tildado). */
class StockRecetaControlTest extends TestCase
{
    use RefreshDatabase;

    private function receta(bool $insumoControlaStock): array
    {
        $r = Restaurant::factory()->create();
        $cat = Category::factory()->create(['restaurant_id' => $r->id]);
        $insumo = Product::factory()->create(['restaurant_id' => $r->id, 'category_id' => $cat->id, 'name' => 'pizza', 'type' => 'INSUMO', 'has_stock' => $insumoControlaStock]);
        $plato = Product::factory()->create(['restaurant_id' => $r->id, 'category_id' => $cat->id, 'name' => 'Pizza muzza', 'type' => 'PRODUCT', 'has_stock' => false]);
        $plato->ingredients()->attach($insumo->id, ['quantity' => 1, 'unit' => 'unidad']);

        return [$r, $plato];
    }

    public function test_insumo_sin_control_de_stock_no_bloquea_la_venta(): void
    {
        [$r, $plato] = $this->receta(false);

        app(StockService::class)->ensureStockForSale($r->id, $plato->id, 1);

        $this->assertTrue(true);
    }

    public function test_insumo_sin_control_pero_con_stock_cargado_sigue_descontando(): void
    {
        [$r, $plato] = $this->receta(false);
        $insumo = $plato->ingredients()->first();
        Stock::query()->create(['restaurant_id' => $r->id, 'product_id' => $insumo->id, 'quantity' => 5, 'minimum_stock' => 0]);
        $this->actingAs(User::factory()->create(['restaurant_id' => $r->id]));

        app(StockService::class)->deductStockForSale($r->id, $plato->id, 2);

        $this->assertSame(3, (int) Stock::query()->where('product_id', $insumo->id)->value('quantity'));
    }

    public function test_insumo_sin_control_ni_stock_no_descuenta_ni_falla(): void
    {
        [$r, $plato] = $this->receta(false);
        $this->actingAs(User::factory()->create(['restaurant_id' => $r->id]));

        app(StockService::class)->deductStockForSale($r->id, $plato->id, 1);
        app(StockService::class)->restoreStockForSale($r->id, $plato->id, 1);

        $this->assertSame(0, Stock::query()->count());
    }

    public function test_insumo_con_control_de_stock_en_cero_bloquea(): void
    {
        [$r, $plato] = $this->receta(true);

        $this->expectException(StockInsuficienteException::class);
        $this->expectExceptionMessage('Stock insuficiente de');
        app(StockService::class)->ensureStockForSale($r->id, $plato->id, 1);
    }
}
