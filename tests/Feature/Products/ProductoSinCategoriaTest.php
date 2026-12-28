<?php

use App\Models\Product;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('muestra la ficha de un producto sin categoría sin error', function () {
    config(['app.demo_entry' => false]);
    $r = Restaurant::factory()->create(['is_active' => true]);
    $admin = User::factory()->create(['restaurant_id' => $r->id, 'role' => 'ADMIN']);
    $p = Product::factory()->create(['restaurant_id' => $r->id, 'category_id' => null, 'name' => 'Harina 000', 'type' => 'INSUMO']);

    $this->actingAs($admin)->get(route('products.show', $p))
        ->assertOk()
        ->assertSee('Harina 000')
        ->assertSee('Sin categoría');
});
