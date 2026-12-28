<?php

use App\Enums\UserRole;
use App\Exports\ProductosRevisionExport;
use App\Models\Category;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->restaurant = Restaurant::factory()->create();
    $this->admin = User::factory()->create([
        'role' => UserRole::ADMIN->value,
        'restaurant_id' => $this->restaurant->id,
    ]);
    $this->categoria = Category::factory()->create(['restaurant_id' => $this->restaurant->id]);
});

it('exporta todos los productos e insumos, activos e inactivos, con observaciones', function () {
    Product::factory()->create([
        'restaurant_id' => $this->restaurant->id,
        'category_id' => $this->categoria->id,
        'name' => 'Completo',
        'type' => 'PRODUCT',
        'price' => 1000,
        'cost_price' => 400,
        'is_active' => true,
    ]);
    Product::factory()->create([
        'restaurant_id' => $this->restaurant->id,
        'category_id' => null,
        'name' => 'Sin Precio',
        'type' => 'PRODUCT',
        'price' => 0,
        'cost_price' => 0,
        'is_active' => false,
    ]);
    Product::factory()->create([
        'restaurant_id' => $this->restaurant->id,
        'category_id' => $this->categoria->id,
        'name' => 'Harina',
        'type' => 'INSUMO',
        'unit' => 'kg',
        'unit_cost' => 50,
        'is_active' => true,
    ]);
    // Otro restaurante: no se exporta.
    Product::factory()->create(['restaurant_id' => Restaurant::factory()->create()->id, 'name' => 'Ajeno']);

    $filas = (new ProductosRevisionExport($this->restaurant->id))->collection();

    expect($filas)->toHaveCount(3);
    $porNombre = $filas->keyBy(fn ($fila) => $fila[1]);
    expect($porNombre['Completo'][7])->toBe(60.0)            // ganancia %
        ->and($porNombre['Completo'][13])->toBe('')           // sin observaciones
        ->and($porNombre['Sin Precio'][13])->toContain('Inactivo')
        ->and($porNombre['Sin Precio'][13])->toContain('Sin categoría')
        ->and($porNombre['Sin Precio'][13])->toContain('Sin precio de venta')
        ->and($porNombre['Harina'][2])->toBe('Insumo')
        ->and($porNombre['Harina'][6])->toBe(50.0);
});

it('la ruta de exportación responde un Excel para quien puede ver productos', function () {
    $response = $this->actingAs($this->admin)->withSession(['entry_mode' => 'demo'])
        ->get(route('products.export-revision'));

    $response->assertOk();
    expect($response->headers->get('content-disposition'))->toContain('productos-revision-');
});
