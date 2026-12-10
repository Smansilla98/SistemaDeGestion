<?php

use App\Models\Product;
use App\Models\ProductModifier;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->restaurant = Restaurant::factory()->create(['is_active' => true]);
    $this->otro = Restaurant::factory()->create(['is_active' => true]);
    User::factory()->create(['restaurant_id' => $this->restaurant->id, 'role' => 'ADMIN', 'username' => 'admin_prod', 'password' => Hash::make('password123')]);
    User::factory()->create(['restaurant_id' => $this->restaurant->id, 'role' => 'MOZO', 'username' => 'mozo_prod', 'password' => Hash::make('password123')]);
    $this->token = $this->postJson('/api/auth/login', ['username' => 'admin_prod', 'password' => 'password123'])->json('data.access_token');
    $this->mozo = $this->postJson('/api/auth/login', ['username' => 'mozo_prod', 'password' => 'password123'])->json('data.access_token');
    $this->birra = Product::factory()->create(['restaurant_id' => $this->restaurant->id, 'name' => 'Birra', 'type' => 'PRODUCT', 'price' => 3000, 'cost_price' => 1000]);
    $this->lata = Product::factory()->create(['restaurant_id' => $this->restaurant->id, 'name' => 'Lata', 'type' => 'INSUMO', 'price' => 0]);
});

function conToken(object $t, string $method, string $uri, array $body = [], ?string $token = null)
{
    return $t->withHeaders(['Authorization' => 'Bearer '.($token ?? $t->token)])->json($method, "/api/{$uri}", $body);
}

it('lista la matriz de precios y la actualiza', function () {
    conToken($this, 'GET', 'products/bulk-pricing')->assertOk()->assertJsonPath('data.rows.0.name', 'Birra');

    conToken($this, 'PUT', 'products/bulk-pricing', ['items' => [['id' => $this->birra->id, 'price' => 4500, 'cost_price' => 1500]]])
        ->assertOk()->assertJsonPath('data.updated', 1);
    expect((float) $this->birra->fresh()->price)->toBe(4500.0);
});

it('no actualiza productos de otra organización', function () {
    $ajeno = Product::factory()->create(['restaurant_id' => $this->otro->id, 'name' => 'Ajena', 'type' => 'PRODUCT', 'price' => 100]);
    conToken($this, 'PUT', 'products/bulk-pricing', ['items' => [['id' => $ajeno->id, 'price' => 999]]])->assertOk()->assertJsonPath('data.updated', 0);
    expect((float) $ajeno->fresh()->price)->toBe(100.0);
});

it('duplica, agrega variante y receta, y las quita', function () {
    $r = conToken($this, 'POST', "products/{$this->birra->id}/duplicate")->assertStatus(201);
    expect(Product::where('restaurant_id', $this->restaurant->id)->where('id', $r->json('data.id'))->exists())->toBeTrue();

    conToken($this, 'POST', "products/{$this->birra->id}/variants", ['name' => 'Grande', 'kind' => 'VARIANT', 'price' => 1000])->assertStatus(201);
    $variante = ProductModifier::where('product_id', $this->birra->id)->firstOrFail();
    conToken($this, 'DELETE', "products/{$this->birra->id}/variants/{$variante->id}")->assertOk();
    expect(ProductModifier::where('product_id', $this->birra->id)->exists())->toBeFalse();

    conToken($this, 'POST', "products/{$this->birra->id}/ingredients", ['ingredient_id' => $this->lata->id, 'quantity' => 1])->assertStatus(201);
    expect($this->birra->fresh()->ingredients()->count())->toBe(1);
    conToken($this, 'DELETE', "products/{$this->birra->id}/ingredients/{$this->lata->id}")->assertOk();
    expect($this->birra->fresh()->ingredients()->count())->toBe(0);
});

it('un mozo no puede tocar precios ni duplicar', function () {
    conToken($this, 'PUT', 'products/bulk-pricing', ['items' => [['id' => $this->birra->id, 'price' => 1]]], $this->mozo)->assertForbidden();
    conToken($this, 'POST', "products/{$this->birra->id}/duplicate", [], $this->mozo)->assertForbidden();
});

it('el detalle trae los extras activos aparte de las variantes', function () {
    conToken($this, 'POST', "products/{$this->birra->id}/variants", ['name' => 'Pinta', 'kind' => 'VARIANT', 'price' => 4000])->assertCreated();
    conToken($this, 'POST', "products/{$this->birra->id}/variants", ['name' => 'Con limón', 'kind' => 'EXTRA', 'price' => 300])->assertCreated();
    ProductModifier::create(['product_id' => $this->birra->id, 'name' => 'Viejo', 'kind' => 'EXTRA', 'price_modifier' => 100, 'is_active' => false]);

    conToken($this, 'GET', "products/{$this->birra->id}")->assertOk()
        ->assertJsonCount(1, 'data.variants')
        ->assertJsonPath('data.variants.0.name', 'Pinta')
        ->assertJsonCount(1, 'data.extras')
        ->assertJsonPath('data.extras.0.name', 'Con limón')
        ->assertJsonPath('data.extras.0.price', 300);
});
