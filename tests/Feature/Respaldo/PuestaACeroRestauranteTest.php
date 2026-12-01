<?php

use App\Exports\RespaldoRestauranteExport;
use App\Http\Middleware\ResolveActiveRestaurant;
use App\Models\Order;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\Sector;
use App\Models\Stock;
use App\Models\Table;
use App\Models\User;
use App\Services\Respaldo\PuestaACeroRestaurante;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('local');
    $this->restaurant = Restaurant::factory()->create();
    $this->otro = Restaurant::factory()->create();

    $this->sector = Sector::factory()->create(['restaurant_id' => $this->restaurant->id]);
    $this->mesa = Table::factory()->create(['restaurant_id' => $this->restaurant->id, 'sector_id' => $this->sector->id, 'status' => 'OCUPADA']);
    $this->pedido = Order::factory()->create(['restaurant_id' => $this->restaurant->id, 'table_id' => $this->mesa->id]);

    $this->producto = Product::factory()->create(['restaurant_id' => $this->restaurant->id, 'name' => 'Pizza']);
    $this->stock = Stock::factory()->create(['restaurant_id' => $this->restaurant->id, 'product_id' => $this->producto->id, 'quantity' => 12]);

    // Datos de otro restaurante: no deben tocarse.
    $sectorOtro = Sector::factory()->create(['restaurant_id' => $this->otro->id]);
    $mesaOtra = Table::factory()->create(['restaurant_id' => $this->otro->id, 'sector_id' => $sectorOtro->id]);
    Order::factory()->create(['restaurant_id' => $this->otro->id, 'table_id' => $mesaOtra->id]);
});

it('en simulación no borra nada', function () {
    $this->artisan('restaurante:puesta-a-cero', ['restaurant' => $this->restaurant->id])->assertSuccessful();

    expect(Order::where('restaurant_id', $this->restaurant->id)->count())->toBe(1)
        ->and(Table::where('restaurant_id', $this->restaurant->id)->count())->toBe(1);
});

it('con --ejecutar borra operación y distribución, pone stock en 0 y conserva el catálogo y otros restaurantes', function () {
    $this->artisan('restaurante:puesta-a-cero', ['restaurant' => $this->restaurant->id, '--ejecutar' => true, '--force' => true])
        ->assertSuccessful();

    expect(Order::where('restaurant_id', $this->restaurant->id)->count())->toBe(0)
        ->and(Table::where('restaurant_id', $this->restaurant->id)->count())->toBe(0)
        ->and(Sector::where('restaurant_id', $this->restaurant->id)->count())->toBe(0)
        ->and(Stock::find($this->stock->id)->quantity)->toBe(0)
        ->and(Product::find($this->producto->id))->not->toBeNull()
        ->and(Order::where('restaurant_id', $this->otro->id)->count())->toBe(1)
        ->and(Table::where('restaurant_id', $this->otro->id)->count())->toBe(1);
});

it('si el restaurante no existe, no borra nada', function () {
    $this->artisan('restaurante:puesta-a-cero', ['restaurant' => 999999, '--ejecutar' => true, '--force' => true])
        ->assertFailed();

    expect(Order::where('restaurant_id', $this->restaurant->id)->count())->toBe(1);
});

it('el respaldo exporta una hoja por tabla con los datos del restaurante', function () {
    $this->artisan('restaurante:respaldo', ['restaurant' => $this->restaurant->id])->assertSuccessful();

    $archivos = Storage::disk('local')->allFiles('respaldos');
    expect($archivos)->toHaveCount(1)
        ->and($archivos[0])->toEndWith('.xlsx');

    $hojas = (new RespaldoRestauranteExport($this->restaurant->id))->sheets();
    $titulos = collect($hojas)->map(fn ($hoja) => $hoja->title());
    expect($titulos)->toContain('orders', 'products', 'stocks', 'tables')
        ->and(PuestaACeroRestaurante::CADENA)->toHaveKey('order_items');
});

it('el administrador descarga el respaldo completo en Excel', function () {
    $admin = User::factory()->create(['role' => 'ADMIN', 'restaurant_id' => $this->restaurant->id]);

    $this->actingAs($admin)->withSession(['entry_mode' => 'demo'])
        ->get(route('configuration.respaldo-excel'))
        ->assertOk()
        ->assertHeader('content-disposition');
});

it('el respaldo en Excel es solo para ADMIN y SUPERADMIN', function () {
    $gerente = User::factory()->create(['role' => 'GERENTE', 'restaurant_id' => $this->restaurant->id]);
    $superadmin = User::factory()->create(['role' => 'SUPERADMIN', 'restaurant_id' => $this->restaurant->id]);

    $this->actingAs($gerente)->withSession(['entry_mode' => 'demo'])
        ->get(route('configuration.respaldo-excel'))
        ->assertForbidden();

    $this->actingAs($superadmin)->withSession(['entry_mode' => 'demo', ResolveActiveRestaurant::SESSION_KEY => $this->restaurant->id])
        ->get(route('configuration.respaldo-excel'))
        ->assertOk();
});
