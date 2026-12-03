<?php

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductModifier;
use App\Models\Restaurant;
use App\Services\ProductoConsolidador;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->restaurant = Restaurant::factory()->create();
    $this->category = Category::factory()->create(['restaurant_id' => $this->restaurant->id, 'name' => 'Minutas']);
    $this->queso = Product::factory()->create(['restaurant_id' => $this->restaurant->id, 'name' => 'Queso', 'type' => 'INSUMO', 'unit' => 'g', 'price' => 0]);

    $this->capresse = pizza($this, 'Pizza Capresse', 22000);
    $this->napolitana = pizza($this, 'Pizza Napolitana', 22000);
    $this->sinTacc = pizza($this, 'Pizza sin tacc', 10000);
    $this->capresse->ingredients()->attach($this->queso->id, ['quantity' => 120]);
});

function pizza(object $test, string $nombre, float $precio): Product
{
    return Product::factory()->create([
        'restaurant_id' => $test->restaurant->id,
        'category_id' => $test->category->id,
        'name' => $nombre,
        'type' => 'PRODUCT',
        'price' => $precio,
        'is_active' => true,
    ]);
}

function ids(object $test): array
{
    return [$test->capresse->id, $test->napolitana->id, $test->sinTacc->id];
}

it('la simulación no cambia nada', function () {
    $this->artisan('productos:consolidar', ['restaurant' => $this->restaurant->id, '--base' => 'Pizza', '--ids' => ids($this)])
        ->assertSuccessful();

    expect(Product::where('name', 'Pizza')->exists())->toBeFalse()
        ->and($this->capresse->fresh()->is_active)->toBeTrue();
});

it('une en un producto con sabores y precios, copia la receta y deja los originales inactivos', function () {
    $this->artisan('productos:consolidar', ['restaurant' => $this->restaurant->id, '--base' => 'Pizza', '--ids' => ids($this), '--ejecutar' => true])
        ->assertSuccessful();

    $pizza = Product::where('restaurant_id', $this->restaurant->id)->where('name', 'Pizza')->firstOrFail();
    $variantes = $pizza->modifiers()->where('kind', ProductModifier::KIND_VARIANT)->orderBy('name')->get();

    expect($variantes->pluck('name')->all())->toBe(['Capresse', 'Napolitana', 'Sin Tacc'])
        ->and((float) $variantes->firstWhere('name', 'Capresse')->price)->toBe(22000.0)
        ->and((float) $variantes->firstWhere('name', 'Sin Tacc')->price)->toBe(10000.0)
        ->and((float) $pizza->price)->toBe(10000.0)
        ->and($variantes->firstWhere('name', 'Capresse')->ingredients()->count())->toBe(1)
        ->and($this->capresse->fresh()->is_active)->toBeFalse();
});

it('rechaza sabores repetidos', function () {
    $otra = pizza($this, 'Pizza capresse', 23000);

    expect(fn () => app(ProductoConsolidador::class)->plan($this->restaurant->id, Product::whereIn('id', [$this->capresse->id, $otra->id])->get(), 'Pizza'))
        ->toThrow(InvalidArgumentException::class, 'sabores repetidos');
});

it('rechaza un nombre base que ya existe', function () {
    pizza($this, 'Pizza', 1000);

    expect(fn () => app(ProductoConsolidador::class)->plan($this->restaurant->id, Product::whereIn('id', ids($this))->get(), 'Pizza'))
        ->toThrow(InvalidArgumentException::class, 'Ya existe');
});

it('dos productos nombrados como el mismo sabor se unen en una variante y ambos quedan inactivos', function () {
    $muzza = pizza($this, 'Pizza muzza', 18000);
    $muzarella = pizza($this, 'Pizza Muzarella', 18000);
    $muzarella->update(['is_active' => false]);

    $this->artisan('productos:consolidar', [
        'restaurant' => $this->restaurant->id,
        '--base' => 'Pizza',
        '--ids' => [$muzza->id, $muzarella->id],
        '--sabor' => [$muzza->id.':Muzzarella', $muzarella->id.':Muzzarella'],
        '--ejecutar' => true,
    ])->assertSuccessful();

    $pizza = Product::where('name', 'Pizza')->firstOrFail();
    $sabores = $pizza->modifiers()->where('kind', ProductModifier::KIND_VARIANT)->get();

    expect($sabores->pluck('name')->all())->toBe(['Muzzarella'])
        ->and((float) $sabores->first()->price)->toBe(18000.0)
        ->and($sabores->first()->is_active)->toBeTrue()
        ->and($muzza->fresh()->is_active)->toBeFalse()
        ->and($muzarella->fresh()->is_active)->toBeFalse();
});

it('el comando rechaza un --sabor con formato inválido', function () {
    $this->artisan('productos:consolidar', [
        'restaurant' => $this->restaurant->id,
        '--base' => 'Pizza',
        '--ids' => ids($this),
        '--sabor' => ['sin-id'],
    ])->assertFailed();
});
