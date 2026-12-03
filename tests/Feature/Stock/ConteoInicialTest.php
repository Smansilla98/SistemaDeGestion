<?php

use App\Models\Category;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\Stock;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->restaurant = Restaurant::factory()->create();
    $this->admin = User::factory()->create(['restaurant_id' => $this->restaurant->id, 'role' => 'ADMIN']);
    Category::factory()->create(['restaurant_id' => $this->restaurant->id, 'name' => 'Bebidas Alcohólicas']);

    $this->sinControl = Product::factory()->create(['restaurant_id' => $this->restaurant->id, 'name' => 'Cinzano Blanco', 'type' => 'PRODUCT', 'has_stock' => false, 'price' => 8000]);
    $this->conControl = Product::factory()->create(['restaurant_id' => $this->restaurant->id, 'name' => 'Campari', 'type' => 'PRODUCT', 'has_stock' => true, 'price' => 10000]);
    Stock::create(['restaurant_id' => $this->restaurant->id, 'product_id' => $this->conControl->id, 'quantity' => 4]);

    $this->planilla = storage_path('app/test-conteo-inicial.json');
    file_put_contents($this->planilla, json_encode([
        'activar_control' => [$this->sinControl->id],
        'crear' => [
            ['clave' => 'trapiche-tinto', 'nombre' => 'Trapiche Tinto', 'tipo' => 'PRODUCT', 'categoria' => 'Bebidas Alcohólicas', 'precio' => 0, 'activo' => false, 'controla_stock' => true],
            ['clave' => 'pizzetas', 'nombre' => 'Pizzetas', 'tipo' => 'INSUMO', 'unidad' => 'unidad', 'precio' => 0, 'activo' => true, 'controla_stock' => true],
        ],
        'conteo' => [
            (string) $this->sinControl->id => 1,
            (string) $this->conControl->id => 37,
            'trapiche-tinto' => 3,
            'pizzetas' => 120,
        ],
    ]));
});

afterEach(function () {
    @unlink($this->planilla);
});

it('la simulación no cambia nada', function () {
    $this->artisan('stock:conteo-inicial', ['restaurant' => $this->restaurant->id, '--archivo' => $this->planilla])->assertSuccessful();

    expect($this->sinControl->fresh()->has_stock)->toBeFalse()
        ->and(Product::where('name', 'Trapiche Tinto')->exists())->toBeFalse()
        ->and(Stock::where('product_id', $this->conControl->id)->value('quantity'))->toBe(4);
});

it('con --ejecutar activa el control, crea los productos y registra el conteo', function () {
    $this->artisan('stock:conteo-inicial', ['restaurant' => $this->restaurant->id, '--archivo' => $this->planilla, '--ejecutar' => true])
        ->assertSuccessful();

    $trapiche = Product::where('name', 'Trapiche Tinto')->firstOrFail();
    $pizzetas = Product::where('name', 'Pizzetas')->firstOrFail();

    expect($this->sinControl->fresh()->has_stock)->toBeTrue()
        ->and(Stock::where('product_id', $this->sinControl->id)->value('quantity'))->toBe(1)
        ->and(Stock::where('product_id', $this->conControl->id)->value('quantity'))->toBe(37)
        ->and(Stock::where('product_id', $trapiche->id)->value('quantity'))->toBe(3)
        ->and($trapiche->is_active)->toBeFalse()
        ->and($trapiche->category->name)->toBe('Bebidas Alcohólicas')
        ->and($pizzetas->type)->toBe('INSUMO')
        ->and(Stock::where('product_id', $pizzetas->id)->value('quantity'))->toBe(120);
});

it('rechaza un ID que no pertenece al restaurante', function () {
    $ajeno = Product::factory()->create(['restaurant_id' => Restaurant::factory()->create()->id, 'name' => 'Ajeno', 'type' => 'PRODUCT']);
    file_put_contents($this->planilla, json_encode(['conteo' => [(string) $ajeno->id => 5]]));

    $this->artisan('stock:conteo-inicial', ['restaurant' => $this->restaurant->id, '--archivo' => $this->planilla, '--ejecutar' => true])
        ->assertFailed();

    expect(Stock::where('product_id', $ajeno->id)->exists())->toBeFalse();
});
