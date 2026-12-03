<?php

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductModifier;
use App\Models\Restaurant;
use App\Models\Stock;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->restaurant = Restaurant::factory()->create();
    $categoria = Category::factory()->create(['restaurant_id' => $this->restaurant->id, 'name' => 'Minutas']);
    $this->pizza = Product::factory()->create([
        'restaurant_id' => $this->restaurant->id,
        'category_id' => $categoria->id,
        'name' => 'Pizza',
        'type' => 'PRODUCT',
        'price' => 18000,
        'cost_price' => 5000,
    ]);
    $this->pizza->modifiers()->create(['name' => 'Muzzarella', 'kind' => ProductModifier::KIND_VARIANT, 'price' => 18000, 'price_modifier' => 0]);
    Stock::create(['restaurant_id' => $this->restaurant->id, 'product_id' => $this->pizza->id, 'quantity' => 7]);
    // Otro restaurante: no debe aparecer.
    Product::factory()->create(['restaurant_id' => Restaurant::factory()->create()->id, 'name' => 'Ajena']);
});

it('descarga un JSON con productos, stock actual y sabores del restaurante', function () {
    $admin = User::factory()->create(['restaurant_id' => $this->restaurant->id, 'role' => 'ADMIN']);

    $respuesta = $this->actingAs($admin)->get(route('products.export-json'));

    $respuesta->assertOk()->assertHeader('Content-Disposition');
    $datos = $respuesta->json();
    $pizza = collect($datos['productos'])->firstWhere('nombre', 'Pizza');

    expect($datos['total'])->toBe(1)
        ->and($pizza['categoria'])->toBe('Minutas')
        ->and($pizza['stock_actual'])->toEqual(7)
        ->and($pizza['sabores'][0]['nombre'])->toBe('Muzzarella')
        ->and($pizza['costo'])->toEqual(5000);
});

it('sin permiso de precios de costo, el JSON no los incluye', function () {
    $mozo = User::factory()->create(['restaurant_id' => $this->restaurant->id, 'role' => 'MOZO']);

    $datos = $this->actingAs($mozo)->get(route('products.export-json'))->json();

    expect($datos['productos'][0])->not->toHaveKey('costo');
});
