<?php

use App\Exceptions\StockInsuficienteException;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\Stock;
use App\Models\User;
use App\Services\StockService;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    $this->restaurant = Restaurant::factory()->create(['is_active' => true]);
    $this->usuario = User::factory()->create([
        'restaurant_id' => $this->restaurant->id,
        'role' => 'ADMIN',
        'is_active' => true,
    ]);
    $this->producto = Product::factory()->withStock(3)->create([
        'restaurant_id' => $this->restaurant->id,
        'name' => 'Hamburguesa',
    ]);
    Stock::create([
        'restaurant_id' => $this->restaurant->id,
        'product_id' => $this->producto->id,
        'quantity' => 10,
        'minimum_stock' => 3,
    ]);
    $this->stock = app(StockService::class);
});

function movimiento(StockService $stock, array $datos): void
{
    $stock->recordMovement($datos + [
        'restaurant_id' => test()->restaurant->id,
        'product_id' => test()->producto->id,
        'user_id' => test()->usuario->id,
    ]);
}

function cantidadEnStock(int $restaurantId, int $productId): int
{
    return (int) Stock::query()->where('restaurant_id', $restaurantId)->where('product_id', $productId)->value('quantity');
}

it('una entrada suma, una salida resta y un ajuste fija el conteo real', function () {
    movimiento($this->stock, ['type' => 'ENTRADA', 'quantity' => 5]);
    expect(cantidadEnStock($this->restaurant->id, $this->producto->id))->toBe(15);

    movimiento($this->stock, ['type' => 'SALIDA', 'quantity' => 4, 'reason' => 'merma']);
    expect(cantidadEnStock($this->restaurant->id, $this->producto->id))->toBe(11);

    movimiento($this->stock, ['type' => 'AJUSTE', 'quantity' => 9, 'reason' => 'conteo']);
    expect(cantidadEnStock($this->restaurant->id, $this->producto->id))->toBe(9);
});

it('una salida mayor al stock se rechaza y no mueve la cantidad', function () {
    expect(fn () => movimiento($this->stock, ['type' => 'SALIDA', 'quantity' => 50]))
        ->toThrow(StockInsuficienteException::class);

    expect(cantidadEnStock($this->restaurant->id, $this->producto->id))->toBe(10);
});

it('una venta descuenta stock y su anulación lo devuelve', function () {
    $this->stock->deductStockForSale($this->restaurant->id, $this->producto->id, 4, null, [], $this->usuario->id);
    expect(cantidadEnStock($this->restaurant->id, $this->producto->id))->toBe(6);

    $this->stock->restoreStockForSale($this->restaurant->id, $this->producto->id, 4, null, [], $this->usuario->id);
    expect(cantidadEnStock($this->restaurant->id, $this->producto->id))->toBe(10);
});

it('no se puede vender más de lo que hay en stock', function () {
    expect(fn () => $this->stock->ensureStockForSale($this->restaurant->id, $this->producto->id, 11))
        ->toThrow(StockInsuficienteException::class);

    $this->stock->ensureStockForSale($this->restaurant->id, $this->producto->id, 10);
    expect(cantidadEnStock($this->restaurant->id, $this->producto->id))->toBe(10);
});

it('al bajar del mínimo el producto aparece en la lista de stock bajo', function () {
    expect($this->stock->checkLowStock($this->restaurant->id))->toBeArray()->toHaveCount(0);

    movimiento($this->stock, ['type' => 'SALIDA', 'quantity' => 8]);

    $bajos = $this->stock->checkLowStock($this->restaurant->id);
    expect(collect($bajos)->pluck('product_id')->all())->toContain($this->producto->id);
});

it('el stock de un restaurante no afecta al de otro', function () {
    $otro = Restaurant::factory()->create(['is_active' => true]);
    Stock::create([
        'restaurant_id' => $otro->id,
        'product_id' => $this->producto->id,
        'quantity' => 2,
        'minimum_stock' => 1,
    ]);

    movimiento($this->stock, ['type' => 'SALIDA', 'quantity' => 10]);

    expect(cantidadEnStock($this->restaurant->id, $this->producto->id))->toBe(0)
        ->and(cantidadEnStock($otro->id, $this->producto->id))->toBe(2);
});
