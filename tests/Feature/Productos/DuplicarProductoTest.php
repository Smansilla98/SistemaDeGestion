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
    $this->category = Category::factory()->create(['restaurant_id' => $this->restaurant->id]);
    $this->admin = User::factory()->create(['restaurant_id' => $this->restaurant->id, 'role' => 'ADMIN']);
    $this->actingAs($this->admin);

    $this->insumo = Product::factory()->create([
        'restaurant_id' => $this->restaurant->id,
        'name' => 'Fernet Branca',
        'type' => 'INSUMO',
        'unit' => 'ml',
        'price' => 0,
    ]);
    $this->jamon = Product::factory()->create([
        'restaurant_id' => $this->restaurant->id,
        'name' => 'Jamon',
        'type' => 'INSUMO',
        'unit' => 'g',
        'price' => 0,
    ]);

    $this->pizza = Product::factory()->withStock()->create([
        'restaurant_id' => $this->restaurant->id,
        'category_id' => $this->category->id,
        'name' => 'Pizza',
        'price' => 18000,
        'type' => 'PRODUCT',
        'serving_size' => null,
    ]);
    Stock::create(['restaurant_id' => $this->restaurant->id, 'product_id' => $this->pizza->id, 'quantity' => 10]);
    $this->pizza->ingredients()->attach($this->insumo->id, ['quantity' => 30, 'unit' => 'ml']);

    $jamonYQueso = $this->pizza->modifiers()->create(['name' => 'Jamón y queso', 'kind' => ProductModifier::KIND_VARIANT, 'price' => 22000, 'price_modifier' => 0]);
    $jamonYQueso->ingredients()->attach($this->jamon->id, ['quantity' => 80]);
    $this->pizza->modifiers()->create(['name' => 'Extra queso', 'kind' => ProductModifier::KIND_EXTRA, 'price_modifier' => 1500]);
});

it('duplica con receta, variantes, extras y sus insumos; el stock arranca en cero', function () {
    $respuesta = $this->post(route('products.duplicate', $this->pizza));

    $copia = Product::where('restaurant_id', $this->restaurant->id)->where('name', 'Pizza (Copia)')->firstOrFail();
    $respuesta->assertRedirect(route('products.edit', $copia));

    expect($copia->id)->not->toBe($this->pizza->id)
        ->and((float) $copia->price)->toBe(18000.0)
        ->and($copia->category_id)->toBe($this->category->id)
        ->and($copia->ingredients()->count())->toBe(1)
        ->and((int) $copia->ingredients()->first()->pivot->quantity)->toBe(30)
        ->and($copia->modifiers()->where('kind', ProductModifier::KIND_VARIANT)->count())->toBe(1)
        ->and($copia->modifiers()->where('kind', ProductModifier::KIND_EXTRA)->count())->toBe(1);

    $varianteCopia = $copia->modifiers()->where('kind', ProductModifier::KIND_VARIANT)->first();
    expect($varianteCopia->ingredients()->count())->toBe(1)
        ->and((int) $varianteCopia->ingredients()->first()->pivot->quantity)->toBe(80);

    // El original no cambia y el stock de la copia no hereda el de la pizza.
    expect($this->pizza->fresh()->name)->toBe('Pizza')
        ->and(Stock::where('product_id', $copia->id)->value('quantity'))->toBeNull();
});

it('numera la copia si ya existe "Pizza (Copia)"', function () {
    $this->post(route('products.duplicate', $this->pizza));
    $this->post(route('products.duplicate', $this->pizza));

    expect(Product::where('restaurant_id', $this->restaurant->id)->pluck('name')->all())
        ->toContain('Pizza (Copia)', 'Pizza (Copia 2)');
});

it('un usuario sin permiso de creación no puede duplicar', function () {
    $mozo = User::factory()->create(['restaurant_id' => $this->restaurant->id, 'role' => 'MOZO']);
    $this->actingAs($mozo);

    $this->post(route('products.duplicate', $this->pizza))->assertForbidden();

    expect(Product::where('restaurant_id', $this->restaurant->id)->count())->toBe(3);
});

it('no duplica productos de otro restaurante', function () {
    $otro = Restaurant::factory()->create();
    $ajeno = Product::factory()->create(['restaurant_id' => $otro->id, 'name' => 'Ajeno', 'type' => 'PRODUCT']);

    $this->post(route('products.duplicate', $ajeno))->assertNotFound();
});
