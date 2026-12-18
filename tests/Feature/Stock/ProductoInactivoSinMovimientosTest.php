<?php

use App\Models\Product;
use App\Models\Restaurant;
use App\Models\Stock;
use App\Models\User;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->restaurant = Restaurant::factory()->create(['is_active' => true]);
    $this->admin = User::factory()->create(['restaurant_id' => $this->restaurant->id, 'role' => 'ADMIN', 'username' => 'admin_inact', 'password' => Hash::make('password123')]);
    $this->token = $this->postJson('/api/auth/login', ['username' => 'admin_inact', 'password' => 'password123'])->json('data.access_token');
    $this->inactivo = Product::factory()->create(['restaurant_id' => $this->restaurant->id, 'name' => 'Pizza vieja', 'type' => 'PRODUCT', 'has_stock' => true, 'is_active' => false]);
    $this->insumoInactivo = Product::factory()->create(['restaurant_id' => $this->restaurant->id, 'name' => 'Harina vieja', 'type' => 'INSUMO', 'has_stock' => true, 'is_active' => false]);
    Stock::create(['restaurant_id' => $this->restaurant->id, 'product_id' => $this->inactivo->id, 'quantity' => 10]);
});

it('web: no registra ingreso ni egreso de un producto inactivo', function (string $tipo) {
    $this->actingAs($this->admin)->withSession(['entry_mode' => 'demo'])
        ->post(route('stock.store-movement'), ['product_id' => $this->inactivo->id, 'type' => $tipo, 'quantity' => 2])
        ->assertSessionHasErrors('product_id');

    expect(Stock::where('product_id', $this->inactivo->id)->value('quantity'))->toBe(10);
    $this->assertDatabaseMissing('stock_movements', ['product_id' => $this->inactivo->id]);
})->with(['ENTRADA', 'SALIDA', 'AJUSTE']);

it('web ajax: devuelve 422 con el motivo', function () {
    $this->actingAs($this->admin)->withSession(['entry_mode' => 'demo'])
        ->postJson(route('stock.store-movement'), ['product_id' => $this->inactivo->id, 'type' => 'ENTRADA', 'quantity' => 2])
        ->assertStatus(422)
        ->assertJsonPath('errors.product_id.0', Product::MENSAJE_INACTIVO_STOCK);
});

it('api: no registra movimientos de un producto inactivo', function () {
    $this->withHeaders(['Authorization' => 'Bearer '.$this->token])
        ->postJson('/api/stock/movements', ['product_id' => $this->inactivo->id, 'type' => 'SALIDA', 'quantity' => 1])
        ->assertStatus(422);

    $this->withHeaders(['Authorization' => 'Bearer '.$this->token])
        ->postJson('/api/stock/mozo-insumos', ['product_id' => $this->insumoInactivo->id, 'quantity' => 1])
        ->assertStatus(422);

    $this->assertDatabaseMissing('stock_movements', ['product_id' => $this->inactivo->id]);
    $this->assertDatabaseMissing('stock_movements', ['product_id' => $this->insumoInactivo->id]);
});

it('la venta y su reversión siguen funcionando aunque el producto se haya desactivado', function () {
    $this->actingAs($this->admin);
    $svc = app(StockService::class);
    $svc->deductStockForSale($this->restaurant->id, $this->inactivo->id, 3);
    $svc->restoreStockForSale($this->restaurant->id, $this->inactivo->id, 1);

    expect(Stock::where('product_id', $this->inactivo->id)->value('quantity'))->toBe(8);
});

it('el listado de stock muestra "Inactivo" en vez del botón de movimiento', function () {
    $this->actingAs($this->admin)->withSession(['entry_mode' => 'demo'])
        ->get(route('stock.index'))
        ->assertOk()
        ->assertSee(Product::MENSAJE_INACTIVO_STOCK, false);
});
