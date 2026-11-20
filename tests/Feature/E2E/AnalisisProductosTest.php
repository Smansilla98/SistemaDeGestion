<?php

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\User;
use Carbon\Carbon;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    config(['app.demo_entry' => false]);
    $this->restaurant = Restaurant::factory()->create(['is_active' => true]);
    $this->admin = User::factory()->create([
        'restaurant_id' => $this->restaurant->id,
        'role' => 'ADMIN',
        'is_active' => true,
    ]);
    $this->birra = Product::factory()->create(['restaurant_id' => $this->restaurant->id, 'name' => 'Birra']);
    $this->papas = Product::factory()->create(['restaurant_id' => $this->restaurant->id, 'name' => 'Papas']);
});

/** Pedido con líneas; el estado decide si entra al análisis (sólo CERRADO). */
function pedido(int $restaurantId, string $estado, array $lineas): Order
{
    $pedido = Order::factory()->create([
        'restaurant_id' => $restaurantId,
        'status' => $estado,
        'created_at' => now(),
    ]);

    foreach ($lineas as [$producto, $cantidad, $precio]) {
        OrderItem::create([
            'order_id' => $pedido->id,
            'product_id' => $producto->id,
            'product_name_snapshot' => $producto->name,
            'quantity' => $cantidad,
            'unit_price' => $precio,
            'subtotal' => $cantidad * $precio,
            'status' => 'ENTREGADO',
        ]);
    }

    return $pedido;
}

it('el ranking de productos suma cantidades e ingresos sólo de pedidos cerrados', function () {
    pedido($this->restaurant->id, Order::STATUS_CERRADO, [[$this->birra, 3, 500], [$this->papas, 1, 800]]);
    pedido($this->restaurant->id, Order::STATUS_CERRADO, [[$this->birra, 2, 500]]);
    pedido($this->restaurant->id, Order::STATUS_ABIERTO, [[$this->papas, 50, 800]]); // no cerrado: no cuenta

    $this->actingAs($this->admin)
        ->get(route('reports.products', [
            'date_from' => Carbon::today()->subDay()->toDateString(),
            'date_to' => Carbon::today()->toDateString(),
        ]))
        ->assertOk()
        ->assertViewHas('topProducts', function ($ranking) {
            $porNombre = collect($ranking)->keyBy('name');

            return $porNombre['Birra']->total_quantity == 5
                && (float) $porNombre['Birra']->total_revenue == 2500.0
                && $porNombre['Papas']->total_quantity == 1
                && (float) $porNombre['Papas']->total_revenue == 800.0
                && collect($ranking)->first()->name === 'Birra';
        });
});

it('el análisis no mezcla ventas de otro restaurante', function () {
    $otro = Restaurant::factory()->create(['is_active' => true]);
    $ajeno = Product::factory()->create(['restaurant_id' => $otro->id, 'name' => 'Vino ajeno']);
    pedido($otro->id, Order::STATUS_CERRADO, [[$ajeno, 99, 1000]]);
    pedido($this->restaurant->id, Order::STATUS_CERRADO, [[$this->birra, 1, 500]]);

    $this->actingAs($this->admin)
        ->get(route('reports.products', [
            'date_from' => Carbon::today()->subDay()->toDateString(),
            'date_to' => Carbon::today()->toDateString(),
        ]))
        ->assertViewHas('topProducts', function ($ranking) {
            return collect($ranking)->pluck('name')->doesntContain('Vino ajeno');
        });
});

it('un pedido fuera del rango de fechas no entra al análisis', function () {
    $viejo = pedido($this->restaurant->id, Order::STATUS_CERRADO, [[$this->birra, 7, 500]]);
    $viejo->forceFill(['created_at' => Carbon::today()->subDays(60)])->saveQuietly();

    $this->actingAs($this->admin)
        ->get(route('reports.products', [
            'date_from' => Carbon::today()->subDays(7)->toDateString(),
            'date_to' => Carbon::today()->toDateString(),
        ]))
        ->assertViewHas('topProducts', fn ($ranking) => collect($ranking)->isEmpty());
});
