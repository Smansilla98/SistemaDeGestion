<?php

use App\Models\Category;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\Sector;
use App\Models\Table;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('abre nuevo pedido con varias mesas ocupadas', function () {
    config(['app.demo_entry' => false]);
    $r = Restaurant::factory()->create(['is_active' => true]);
    $admin = User::factory()->create(['restaurant_id' => $r->id, 'role' => 'ADMIN']);
    $sector = Sector::create(['restaurant_id' => $r->id, 'name' => 'Patio', 'is_active' => true]);
    foreach (['A1', 'A2'] as $numero) {
        Table::create(['restaurant_id' => $r->id, 'sector_id' => $sector->id, 'number' => $numero, 'capacity' => 4, 'status' => 'OCUPADA']);
    }

    $this->actingAs($admin)->get(route('orders.create'))
        ->assertOk()
        ->assertSee('Patio')
        ->assertSee('A2');
});

it('en nuevo pedido se toca la tarjeta del producto para agregarlo', function () {
    config(['app.demo_entry' => false]);
    $r = Restaurant::factory()->create(['is_active' => true]);
    $admin = User::factory()->create(['restaurant_id' => $r->id, 'role' => 'ADMIN']);
    $categoria = Category::create(['restaurant_id' => $r->id, 'name' => 'Minutas', 'is_active' => true]);
    Product::create(['restaurant_id' => $r->id, 'category_id' => $categoria->id, 'name' => 'Papas Fritas', 'description' => 'Solas', 'price' => 10000, 'is_active' => true]);

    $this->actingAs($admin)->get(route('orders.create'))
        ->assertOk()
        ->assertSee('class="pp-tile', false)
        ->assertSee('Solas')
        ->assertDontSee('pp-agregar', false);
});
