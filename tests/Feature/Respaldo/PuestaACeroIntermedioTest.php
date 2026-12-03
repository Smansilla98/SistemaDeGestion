<?php

use App\Models\Order;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\Sector;
use App\Models\Stock;
use App\Models\Table;
use App\Models\User;
use App\Services\Respaldo\PuestaACeroRestaurante;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('local');
    $this->restaurant = Restaurant::factory()->create();

    $this->sector = Sector::factory()->create(['restaurant_id' => $this->restaurant->id]);
    $this->mesa = Table::factory()->create(['restaurant_id' => $this->restaurant->id, 'sector_id' => $this->sector->id, 'status' => 'OCUPADA']);
    $this->pedido = Order::factory()->create(['restaurant_id' => $this->restaurant->id, 'table_id' => $this->mesa->id]);
    $this->mesa->update(['current_order_id' => $this->pedido->id]);

    // Barra: subsector con una banqueta ocupada por el pedido.
    $this->barra = Sector::factory()->create(['restaurant_id' => $this->restaurant->id, 'type' => Sector::TYPE_SUBSECTOR, 'parent_id' => $this->sector->id]);
    DB::table('subsector_items')->insert([
        'subsector_id' => $this->barra->id,
        'name' => 'Banqueta 1',
        'position' => 1,
        'status' => 'OCUPADA',
        'current_order_id' => $this->pedido->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->producto = Product::factory()->create(['restaurant_id' => $this->restaurant->id, 'name' => 'Pizza']);
    $this->stock = Stock::factory()->create(['restaurant_id' => $this->restaurant->id, 'product_id' => $this->producto->id, 'quantity' => 12]);
    $this->usuario = User::factory()->create(['restaurant_id' => $this->restaurant->id]);
});

it('punto de partida intermedio: borra operación, conserva mesas, sectores y barras libres', function () {
    $this->artisan('restaurante:puesta-a-cero', [
        'restaurant' => $this->restaurant->id,
        '--conservar-abm' => true,
        '--ejecutar' => true,
        '--force' => true,
        '--sin-respaldo' => true,
    ])->assertSuccessful();

    expect(Order::where('restaurant_id', $this->restaurant->id)->count())->toBe(0)
        ->and(Table::where('restaurant_id', $this->restaurant->id)->count())->toBe(1)
        ->and(Table::find($this->mesa->id)->status)->toBe('LIBRE')
        ->and(Table::find($this->mesa->id)->current_order_id)->toBeNull()
        ->and(Sector::where('restaurant_id', $this->restaurant->id)->count())->toBe(2)
        ->and(DB::table('subsector_items')->value('status'))->toBe('LIBRE')
        ->and(DB::table('subsector_items')->value('current_order_id'))->toBeNull()
        ->and(Stock::find($this->stock->id)->quantity)->toBe(0)
        ->and(Product::find($this->producto->id))->not->toBeNull()
        ->and(User::find($this->usuario->id))->not->toBeNull();
});

it('el plan intermedio cuenta las mesas y banquetas que se liberan, sin tocar mesas ni sectores', function () {
    $plan = app(PuestaACeroRestaurante::class)->plan($this->restaurant->id, true);

    expect($plan['liberar'])->toBe(['tables' => 1, 'subsector_items' => 1])
        ->and($plan['borrar'])->not->toHaveKey('tables')
        ->and($plan['borrar'])->not->toHaveKey('sectors');
});

it('la puesta a cero completa sigue borrando mesas y sectores', function () {
    $plan = app(PuestaACeroRestaurante::class)->plan($this->restaurant->id);

    expect($plan['borrar'])->toHaveKey('tables')
        ->and($plan['borrar'])->toHaveKey('sectors')
        ->and($plan['liberar'])->toBe([]);
});

it('--una-vez: el arranque automático no vuelve a borrar un restaurante ya reseteado', function () {
    $args = [
        'restaurant' => $this->restaurant->id,
        '--conservar-abm' => true,
        '--ejecutar' => true,
        '--force' => true,
        '--sin-respaldo' => true,
        '--una-vez' => true,
    ];

    $this->artisan('restaurante:puesta-a-cero', $args)->assertSuccessful();
    expect(DB::table('puesta_a_cero_ejecuciones')->where('restaurant_id', $this->restaurant->id)->count())->toBe(1);

    // Se opera de nuevo después del reset (un reinicio con la variable todavía puesta).
    $nuevoPedido = Order::factory()->create(['restaurant_id' => $this->restaurant->id, 'table_id' => $this->mesa->id]);

    $this->artisan('restaurante:puesta-a-cero', $args)->assertSuccessful();

    expect(Order::find($nuevoPedido->id))->not->toBeNull()
        ->and(DB::table('puesta_a_cero_ejecuciones')->where('restaurant_id', $this->restaurant->id)->count())->toBe(1);
});
