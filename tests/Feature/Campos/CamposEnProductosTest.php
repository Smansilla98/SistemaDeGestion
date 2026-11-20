<?php

use App\Models\Category;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\User;
use App\Services\Campos\CamposService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.demo_entry' => false]);
    $this->org = Restaurant::factory()->create(['is_active' => true]);
    $this->admin = User::factory()->create(['restaurant_id' => $this->org->id, 'role' => 'ADMIN', 'is_active' => true]);
    $this->categoria = Category::factory()->create(['restaurant_id' => $this->org->id]);
    $this->campos = app(CamposService::class);
    $this->campos->definir($this->org->id, CamposService::AMBITO_PLANTILLA, 'producto', [
        'clave' => 'talle', 'etiqueta' => 'Talle', 'tipo' => 'lista', 'opciones' => ['S', 'M', 'L'], 'reglas' => ['requerido' => true],
    ]);
    $this->campos->definir($this->org->id, CamposService::AMBITO_PLANTILLA, 'producto', [
        'clave' => 'color', 'etiqueta' => 'Color', 'tipo' => 'texto',
    ]);
    $this->campos->definir($this->org->id, CamposService::AMBITO_PLANTILLA, 'producto', [
        'clave' => 'nuevo', 'etiqueta' => 'Nuevo ingreso', 'tipo' => 'booleano',
    ]);
});

function payloadProducto(array $extra = []): array
{
    return $extra + [
        'type' => 'PRODUCT',
        'category_id' => test()->categoria->id,
        'name' => 'Corpiño de encaje',
        'price' => 4500,
        'has_stock' => 0,
        'is_active' => 1,
    ];
}

it('el alta de producto guarda los campos personalizados junto al producto', function () {
    $this->actingAs($this->admin)
        ->post(route('products.store'), payloadProducto(['campos' => ['talle' => 'M', 'color' => 'negro', 'nuevo' => '1']]))
        ->assertRedirect();

    $producto = Product::query()->where('name', 'Corpiño de encaje')->sole();
    expect($this->campos->valores('producto', $this->org->id, $producto->id))
        ->toMatchArray(['talle' => 'M', 'color' => 'negro', 'nuevo' => true]);
});

it('un valor inválido en un campo personalizado no crea el producto', function () {
    $this->actingAs($this->admin)
        ->post(route('products.store'), payloadProducto(['campos' => ['talle' => 'XXL']]))
        ->assertSessionHasErrors('talle');

    expect(Product::query()->where('name', 'Corpiño de encaje')->count())->toBe(0);
});

it('el campo requerido no puede faltar al crear', function () {
    $this->actingAs($this->admin)
        ->post(route('products.store'), payloadProducto(['campos' => ['color' => 'rojo']]))
        ->assertSessionHasErrors('talle');

    expect(Product::query()->where('name', 'Corpiño de encaje')->count())->toBe(0);
});

it('la edición actualiza sólo los campos que llegan y muestra los guardados', function () {
    $this->actingAs($this->admin)
        ->post(route('products.store'), payloadProducto(['campos' => ['talle' => 'S', 'color' => 'azul']]))
        ->assertRedirect();
    $producto = Product::query()->where('name', 'Corpiño de encaje')->sole();

    $this->actingAs($this->admin)
        ->put(route('products.update', $producto), payloadProducto(['name' => 'Corpiño de encaje', 'campos' => ['talle' => 'L', 'color' => 'azul']]))
        ->assertRedirect();

    expect($this->campos->valores('producto', $this->org->id, $producto->id))
        ->toMatchArray(['talle' => 'L', 'color' => 'azul']);

    $this->actingAs($this->admin)
        ->get(route('products.edit', $producto))
        ->assertOk()
        ->assertSee('name="campos[talle]"', false)
        ->assertSee('value="azul"', false);
});
