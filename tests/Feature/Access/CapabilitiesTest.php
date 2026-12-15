<?php

use App\Core\Access\Capabilities;
use App\Models\Order;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\Stock;
use App\Models\Table;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

const ROLES_PARIDAD = ['SUPERADMIN', 'ADMIN', 'GERENTE', 'ENCARGADO', 'MOZO', 'CAJERO', 'COCINA', 'SUPERVISOR'];

beforeEach(function () {
    $this->restaurant = Restaurant::factory()->create(['is_active' => true]);
});

function usuarioConRol(object $test, string $rol): User
{
    return User::factory()->create([
        'restaurant_id' => $test->restaurant->id,
        'role' => $rol,
    ]);
}

it('las capacidades de la API coinciden con las policies de la web, por rol', function (string $rol) {
    $u = usuarioConRol($this, $rol);
    $producto = Product::factory()->create(['restaurant_id' => $this->restaurant->id]);
    $mesa = Table::factory()->create(['restaurant_id' => $this->restaurant->id]);
    $pedido = Order::factory()->create(['restaurant_id' => $this->restaurant->id, 'table_id' => $mesa->id]);
    $stock = Stock::factory()->create(['restaurant_id' => $this->restaurant->id, 'product_id' => $producto->id]);

    $gate = Gate::forUser($u);

    expect(Capabilities::allows($u, 'products.read'))->toBe($gate->allows('viewAny', Product::class))
        ->and(Capabilities::allows($u, 'products.write'))->toBe($gate->allows('create', Product::class))
        ->and(Capabilities::allows($u, 'orders.read'))->toBe($gate->allows('viewAny', Order::class))
        ->and(Capabilities::allows($u, 'orders.write'))->toBe($gate->allows('create', Order::class) || in_array($rol, ['CAJERO', 'COCINA'], true))
        ->and(Capabilities::allows($u, 'tables.read'))->toBe($gate->allows('viewAny', Table::class))
        ->and(Capabilities::allows($u, 'tables.pay'))->toBe($gate->allows('update', $mesa))
        ->and(Capabilities::allows($u, 'stock.read'))->toBe($gate->allows('viewAny', Stock::class))
        ->and(Capabilities::allows($u, 'stock.write'))->toBe($gate->allows('create', Stock::class))
        ->and($pedido)->not->toBeNull();
})->with(ROLES_PARIDAD);

it('casos fijos de la web: cada rol ve y puede lo que su ruta permite', function () {
    $mozo = usuarioConRol($this, 'MOZO');
    $cocina = usuarioConRol($this, 'COCINA');
    $cajero = usuarioConRol($this, 'CAJERO');
    $gerente = usuarioConRol($this, 'GERENTE');
    $admin = usuarioConRol($this, 'ADMIN');

    // Mozo: mesas y cobro de mesa, caja (la ruta de caja lo admite), no cocina ni catálogo.
    expect(Capabilities::allows($mozo, 'tables.pay'))->toBeTrue()
        ->and(Capabilities::allows($mozo, 'cash.read'))->toBeTrue()
        ->and(Capabilities::allows($mozo, 'kitchen.read'))->toBeFalse()
        ->and(Capabilities::allows($mozo, 'catalog.read'))->toBeFalse()
        ->and(Capabilities::allows($mozo, 'products.write'))->toBeFalse()
        ->and(Capabilities::allows($mozo, 'stock_mozo.create'))->toBeTrue();

    // Cocina: solo cocina y lectura de pedidos y productos.
    expect(Capabilities::allows($cocina, 'kitchen.write'))->toBeTrue()
        ->and(Capabilities::allows($cocina, 'orders.write'))->toBeTrue()
        ->and(Capabilities::allows($cocina, 'cash.read'))->toBeFalse();

    expect(Capabilities::allows($cajero, 'cash.write'))->toBeTrue()
        ->and(Capabilities::allows($cajero, 'products.write'))->toBeFalse()
        ->and(Capabilities::allows($cajero, 'reports.read'))->toBeTrue()
        ->and(Capabilities::allows($gerente, 'products.write'))->toBeTrue()
        ->and(Capabilities::allows($gerente, 'catalog.write'))->toBeFalse()
        ->and(Capabilities::allows($gerente, 'users.read'))->toBeTrue()
        ->and(Capabilities::allows($admin, 'catalog.write'))->toBeTrue()
        ->and(Capabilities::allows($admin, 'devices.write'))->toBeTrue();
});

it('la lista de permisos de /auth/me sale de las mismas capacidades', function () {
    $mozo = usuarioConRol($this, 'MOZO');

    $claves = Capabilities::keysFor($mozo);

    expect($claves)->toContain('tables.pay', 'auth.me')
        ->and($claves)->not->toContain('kitchen.read', 'catalog.write');
});

it('la API rechaza con 403 lo que el rol no puede (ej. mozo sobre usuarios)', function () {
    $mozo = usuarioConRol($this, 'MOZO');
    $mozo->update(['username' => 'mozo_cap', 'password' => Hash::make('password123')]);

    $token = $this->postJson('/api/auth/login', ['username' => 'mozo_cap', 'password' => 'password123'])->json('data.access_token');

    $this->withHeaders(['Authorization' => 'Bearer '.$token])->getJson('/api/users')->assertStatus(403);
    $this->withHeaders(['Authorization' => 'Bearer '.$token])->getJson('/api/auth/me')
        ->assertOk()
        ->assertJsonPath('data.permissions', fn ($p) => in_array('tables.pay', $p, true) && ! in_array('users.read', $p, true));
});
