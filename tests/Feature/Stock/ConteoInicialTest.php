<?php

use App\Models\Category;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\Stock;
use App\Models\User;
use App\Services\StockService;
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

it('lo que no está en la planilla queda en 0', function () {
    $fuera = Product::factory()->create(['restaurant_id' => $this->restaurant->id, 'name' => 'Fernet', 'type' => 'PRODUCT', 'has_stock' => true, 'price' => 9000]);
    Stock::create(['restaurant_id' => $this->restaurant->id, 'product_id' => $fuera->id, 'quantity' => 7]);

    $this->artisan('stock:conteo-inicial', ['restaurant' => $this->restaurant->id, '--archivo' => $this->planilla, '--ejecutar' => true])
        ->assertSuccessful();

    expect(Stock::where('product_id', $fuera->id)->value('quantity'))->toBe(0)
        ->and(Stock::where('product_id', $this->conControl->id)->value('quantity'))->toBe(37);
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

it('desactiva el control sin conteo, vincula recetas y es idempotente al repetirse', function () {
    $empanada = Product::factory()->create(['restaurant_id' => $this->restaurant->id, 'name' => 'Empanadas Carne', 'type' => 'PRODUCT', 'has_stock' => true, 'price' => 3500]);
    file_put_contents($this->planilla, json_encode([
        'desactivar_control' => [$empanada->id],
        'crear' => [
            ['clave' => 'empanadas-de-carne', 'nombre' => 'Empanadas de Carne', 'tipo' => 'INSUMO', 'unidad' => 'unidad', 'precio' => 0, 'activo' => true, 'controla_stock' => true],
        ],
        'recetas' => [(string) $empanada->id => ['empanadas-de-carne']],
        'conteo' => ['empanadas-de-carne' => 57],
    ]));

    $this->artisan('stock:conteo-inicial', ['restaurant' => $this->restaurant->id, '--archivo' => $this->planilla, '--ejecutar' => true])->assertSuccessful();
    $this->artisan('stock:conteo-inicial', ['restaurant' => $this->restaurant->id, '--archivo' => $this->planilla, '--ejecutar' => true])->assertSuccessful();

    $insumo = Product::where('name', 'Empanadas de Carne')->get();
    expect($empanada->fresh()->has_stock)->toBeFalse()
        ->and($insumo)->toHaveCount(1)
        ->and(Stock::where('product_id', $insumo->first()->id)->value('quantity'))->toBe(57)
        ->and($empanada->fresh()->ingredients()->count())->toBe(1);

    // Vender una empanada descuenta el insumo, no el producto.
    $this->actingAs($this->admin);
    app(StockService::class)->deductStockForSale($this->restaurant->id, $empanada->id, 2);
    expect(Stock::where('product_id', $insumo->first()->id)->value('quantity'))->toBe(55);
});

it('--una-vez: un reinicio no vuelve a pisar el stock ya vendido', function () {
    $args = ['restaurant' => $this->restaurant->id, '--archivo' => $this->planilla, '--ejecutar' => true, '--una-vez' => true];

    $this->artisan('stock:conteo-inicial', $args)->assertSuccessful();
    // Se vende después del conteo: el stock baja.
    Stock::where('product_id', $this->conControl->id)->update(['quantity' => 30]);

    $this->artisan('stock:conteo-inicial', $args)->assertSuccessful();

    expect(Stock::where('product_id', $this->conControl->id)->value('quantity'))->toBe(30);
});
