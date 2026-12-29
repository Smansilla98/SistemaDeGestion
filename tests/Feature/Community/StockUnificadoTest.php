<?php

use App\Models\Category;
use App\Models\MarketProduct;
use App\Models\Product;
use App\Models\Stock;
use App\Models\StockMovement;
use App\Models\Workshop;
use App\Services\Market\MarketStockService;
use Illuminate\Foundation\Testing\RefreshDatabase;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.demo_entry' => false]);
    $this->org = communityOrg(true, 'ESPACIO_CULTURAL');
    $this->admin = orgUser($this->org);
    $this->categoria = Category::factory()->create(['restaurant_id' => $this->org->id]);
});

function productoBar(object $test, string $nombre, int $qty, ?int $minimo, string $tipo = 'PRODUCT'): Product
{
    $p = Product::factory()->create([
        'restaurant_id' => $test->org->id, 'category_id' => $test->categoria->id, 'name' => $nombre, 'type' => $tipo,
        'has_stock' => true, 'price' => 1000, 'is_active' => true, 'stock_minimum' => $minimo ?? 0,
    ]);
    Stock::query()->create(['restaurant_id' => $test->org->id, 'product_id' => $p->id, 'quantity' => $qty, 'minimum_stock' => $minimo ?? 0]);

    return $p;
}

it('el listado unificado muestra stock del espacio, del bar y de emprendedores juntos', function () {
    productoBar($this, 'Chipá del bar', 4, 5);
    $espacio = MarketProduct::query()->create(['restaurant_id' => $this->org->id, 'name' => 'Bolsón del espacio', 'unit' => 'bolsón', 'price_cents' => 100000, 'is_active' => true]);
    app(MarketStockService::class)->move($espacio, 'INGRESO', 6, $this->admin);

    $this->actingAs($this->admin)->get(route('market.products.index'))
        ->assertOk()
        ->assertSee('Chipá del bar')
        ->assertSee('Bolsón del espacio')
        ->assertSee('Bar')
        ->assertSee('Espacio')
        ->assertSee('1 producto está bajo mínimo', false);
});

it('filtra por origen: sólo el bar', function () {
    productoBar($this, 'Cerveza', 10, null);
    MarketProduct::query()->create(['restaurant_id' => $this->org->id, 'name' => 'Miel del espacio', 'unit' => 'frasco', 'price_cents' => 100000, 'is_active' => true]);

    $this->actingAs($this->admin)->get(route('market.products.index', ['origen' => 'bar']))
        ->assertOk()->assertSee('Cerveza')->assertDontSee('Miel del espacio');
});

it('carga un movimiento de stock del bar desde el listado', function () {
    $p = productoBar($this, 'Cerveza', 10, null);

    $this->actingAs($this->admin)->post(route('stock.espacio.movement'), [
        'product_id' => $p->id, 'type' => 'SALIDA', 'quantity' => 3, 'reason' => 'Venta manual',
    ])->assertSessionHasNoErrors();

    expect((int) Stock::query()->where('product_id', $p->id)->value('quantity'))->toBe(7);
    expect(StockMovement::query()->where('product_id', $p->id)->where('type', 'SALIDA')->exists())->toBeTrue();
});

it('no deja sacar más stock del bar del que hay', function () {
    $p = productoBar($this, 'Cerveza', 2, null);

    $this->actingAs($this->admin)->post(route('stock.espacio.movement'), [
        'product_id' => $p->id, 'type' => 'SALIDA', 'quantity' => 5,
    ])->assertSessionHasErrors('quantity');

    expect((int) Stock::query()->where('product_id', $p->id)->value('quantity'))->toBe(2);
});

it('edita el mínimo del bar y del espacio desde el listado', function () {
    $p = productoBar($this, 'Cerveza', 10, null);
    $espacio = MarketProduct::query()->create(['restaurant_id' => $this->org->id, 'name' => 'Chipá', 'unit' => 'docena', 'price_cents' => 1000, 'is_active' => true]);

    $this->actingAs($this->admin)->put(route('stock.espacio.minimo', $p), ['stock_minimum' => 4])->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->put(route('market.products.minimo', $espacio), ['min_stock' => '2.5'])->assertSessionHasNoErrors();

    expect($p->fresh()->stock_minimum)->toBe(4)
        ->and((int) Stock::query()->where('product_id', $p->id)->value('minimum_stock'))->toBe(4)
        ->and((float) $espacio->fresh()->min_stock)->toBe(2.5);
});

it('la pantalla de edición del producto del espacio carga y guarda', function () {
    $espacio = MarketProduct::query()->create(['restaurant_id' => $this->org->id, 'name' => 'Chipá', 'unit' => 'docena', 'price_cents' => 1000, 'is_active' => true]);

    $this->actingAs($this->admin)->get(route('market.products.edit', $espacio))->assertOk()->assertSee('Chipá');
    $this->actingAs($this->admin)->put(route('market.products.update', $espacio), [
        'name' => 'Chipá grande', 'unit' => 'docena', 'price' => '2500', 'min_stock' => '3', 'is_active' => '1',
    ])->assertSessionHasNoErrors();

    expect($espacio->fresh()->name)->toBe('Chipá grande')->and((float) $espacio->fresh()->min_stock)->toBe(3.0);
});

it('un taller consume del stock del bar y queda registrado con el taller', function () {
    $p = productoBar($this, 'Agua', 6, null);
    $taller = Workshop::query()->create(['restaurant_id' => $this->org->id, 'name' => 'Cerámica', 'status' => 'ABIERTO', 'fee_cents' => 0]);

    $this->actingAs($this->admin)->post(route('workshops.consumos.store', $taller), [
        'producto' => 'bar:'.$p->id, 'quantity' => 2, 'note' => 'Merienda',
    ])->assertSessionHasNoErrors();

    expect((int) Stock::query()->where('product_id', $p->id)->value('quantity'))->toBe(4);
    expect(StockMovement::query()->where('reference', 'taller:'.$taller->id)->where('type', 'SALIDA')->count())->toBe(1);
    $this->actingAs($this->admin)->get(route('workshops.show', $taller))->assertOk()->assertSee('Agua');
});
