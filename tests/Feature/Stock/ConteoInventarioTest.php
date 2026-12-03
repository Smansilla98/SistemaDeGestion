<?php

use App\Models\Category;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\Stock;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->restaurant = Restaurant::factory()->create();
    $this->admin = User::factory()->create(['role' => 'ADMIN', 'restaurant_id' => $this->restaurant->id]);
    $categoria = Category::factory()->create(['restaurant_id' => $this->restaurant->id]);

    $this->agua = Product::factory()->create(['restaurant_id' => $this->restaurant->id, 'category_id' => $categoria->id, 'name' => 'Agua', 'has_stock' => true]);
    $this->gaseosa = Product::factory()->create(['restaurant_id' => $this->restaurant->id, 'category_id' => $categoria->id, 'name' => 'Gaseosa', 'has_stock' => true]);
    Stock::create(['restaurant_id' => $this->restaurant->id, 'product_id' => $this->agua->id, 'quantity' => 10]);
    Stock::create(['restaurant_id' => $this->restaurant->id, 'product_id' => $this->gaseosa->id, 'quantity' => 6]);
});

it('ajusta solo los productos cuyo conteo difiere y deja el resto igual', function () {
    $this->actingAs($this->admin)->withSession(['entry_mode' => 'demo'])
        ->post(route('stock.conteo.store'), [
            'contados' => [
                $this->agua->id => 7,      // cambia: 10 -> 7
                $this->gaseosa->id => 6,   // coincide: sin movimiento
            ],
            'nota' => 'Cierre de mes',
        ])->assertRedirect(route('stock.conteo.index'));

    expect(Stock::where('product_id', $this->agua->id)->value('quantity'))->toBe(7)
        ->and(Stock::where('product_id', $this->gaseosa->id)->value('quantity'))->toBe(6);

    $movimientos = StockMovement::where('restaurant_id', $this->restaurant->id)->get();
    expect($movimientos)->toHaveCount(1)
        ->and($movimientos->first()->type)->toBe('AJUSTE')
        ->and($movimientos->first()->reason)->toBe('Conteo de inventario')
        ->and($movimientos->first()->previous_stock)->toBe(10)
        ->and($movimientos->first()->new_stock)->toBe(7);
});

it('un campo vacío no toca el stock del producto', function () {
    $this->actingAs($this->admin)->withSession(['entry_mode' => 'demo'])
        ->post(route('stock.conteo.store'), [
            'contados' => [$this->agua->id => '', $this->gaseosa->id => '0'],
        ])->assertRedirect();

    expect(Stock::where('product_id', $this->agua->id)->value('quantity'))->toBe(10)
        ->and(Stock::where('product_id', $this->gaseosa->id)->value('quantity'))->toBe(0);
});

it('el conteo es solo para ADMIN, GERENTE y ENCARGADO', function () {
    $cajero = User::factory()->create(['role' => 'CAJERO', 'restaurant_id' => $this->restaurant->id]);

    $this->actingAs($cajero)->withSession(['entry_mode' => 'demo'])
        ->get(route('stock.conteo.index'))
        ->assertForbidden();
});

it('la pantalla de conteo muestra los productos con stock controlado', function () {
    $this->actingAs($this->admin)->withSession(['entry_mode' => 'demo'])
        ->get(route('stock.conteo.index'))
        ->assertOk()
        ->assertSee('Conteo de inventario')
        ->assertSee('Agua')
        ->assertSee('Gaseosa');
});
