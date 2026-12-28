<?php

use App\Models\Category;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductModifier;
use App\Models\Restaurant;
use App\Models\User;
use App\Services\AgrupadorVariantes;
use App\Support\PreciosVariantes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.demo_entry' => false]);
    PreciosVariantes::olvidar();
    $this->r = Restaurant::factory()->create(['is_active' => true]);
    $this->admin = User::factory()->create(['restaurant_id' => $this->r->id, 'role' => 'ADMIN']);
    $this->cat = Category::create(['restaurant_id' => $this->r->id, 'name' => 'Minutas', 'is_active' => true]);
    $this->pizzas = collect([['Pizza Muzarella', 18000], ['Pizza Napolitana', 22000], ['Pizza Jamón y Morrones', 24000]])
        ->map(fn ($p) => Product::factory()->create([
            'restaurant_id' => $this->r->id, 'category_id' => $this->cat->id, 'name' => $p[0], 'price' => $p[1],
            'type' => 'PRODUCT', 'has_stock' => false, 'is_active' => true,
        ]));
});

it('sugiere agrupar los productos que empiezan igual en la misma categoría', function () {
    Product::factory()->create(['restaurant_id' => $this->r->id, 'category_id' => $this->cat->id, 'name' => 'Milanesa', 'type' => 'PRODUCT', 'has_stock' => false]);

    $s = app(AgrupadorVariantes::class)->sugerencias($this->r->id);

    expect($s)->toHaveCount(1)
        ->and($s[0]['base'])->toBe('Pizza')
        ->and(collect($s[0]['productos'])->pluck('variante')->all())->toBe(['Muzarella', 'Napolitana', 'Jamón y Morrones']);
});

it('arma el nombre de la variante sin la base ni los conectores', function () {
    $a = app(AgrupadorVariantes::class);
    expect($a->nombreVariante('Empanada de carne', 'Empanada'))->toBe('Carne')
        ->and($a->nombreVariante('Empanadas de pollo', 'Empanada'))->toBe('Pollo')
        ->and($a->nombreVariante('Pizza sin tacc', 'Pizza'))->toBe('Sin tacc');
});

it('agrupa en un producto base con variantes y conserva el historial de los viejos', function () {
    $order = Order::factory()->create(['restaurant_id' => $this->r->id]);
    OrderItem::create(['order_id' => $order->id, 'product_id' => $this->pizzas[1]->id, 'quantity' => 2, 'unit_price' => 22000, 'subtotal' => 44000, 'status' => 'PENDIENTE']);

    $this->actingAs($this->admin)->post(route('products.agrupar-variantes.store'), [
        'base' => 'Pizza', 'ids' => $this->pizzas->pluck('id')->all(),
    ])->assertRedirect()->assertSessionHas('success');

    $base = Product::where('restaurant_id', $this->r->id)->where('name', 'Pizza')->firstOrFail();
    expect($base->is_active)->toBeTrue()
        ->and((float) $base->price)->toBe(18000.0)
        ->and($base->variants->pluck('price', 'name')->map(fn ($p) => (float) $p)->all())
        ->toBe(['Muzarella' => 18000.0, 'Napolitana' => 22000.0, 'Jamón y Morrones' => 24000.0]);

    // Los sueltos quedan inactivos, no borrados: el pedido viejo sigue apuntando a «Pizza Napolitana».
    expect($this->pizzas->every(fn ($p) => $p->fresh()->is_active === false))->toBeTrue()
        ->and(OrderItem::where('order_id', $order->id)->first()->product->name)->toBe('Pizza Napolitana');
});

it('no agrupa productos que llevan stock propio', function () {
    $this->pizzas[0]->update(['has_stock' => true]);

    expect(fn () => app(AgrupadorVariantes::class)->agrupar($this->r->id, $this->pizzas->pluck('id')->all(), 'Pizza'))
        ->toThrow(ValidationException::class);
    expect(Product::where('name', 'Pizza')->exists())->toBeFalse();
});

it('no toca productos de otra sucursal', function () {
    $otra = Restaurant::factory()->create();
    $ajena = Product::factory()->create(['restaurant_id' => $otra->id, 'name' => 'Pizza Ajena', 'type' => 'PRODUCT', 'has_stock' => false]);

    app(AgrupadorVariantes::class)->agrupar($this->r->id, [$this->pizzas[0]->id, $this->pizzas[1]->id, $ajena->id], 'Pizza');

    expect($ajena->fresh()->is_active)->toBeTrue();
});

it('el mozo no puede agrupar', function () {
    $mozo = User::factory()->create(['restaurant_id' => $this->r->id, 'role' => 'MOZO']);
    $this->actingAs($mozo)->post(route('products.agrupar-variantes.store'), ['base' => 'Pizza', 'ids' => $this->pizzas->pluck('id')->all()])
        ->assertForbidden();
});

it('la carta muestra el rango de precios de un producto con variantes', function () {
    $base = app(AgrupadorVariantes::class)->agrupar($this->r->id, $this->pizzas->pluck('id')->all(), 'Pizza');
    PreciosVariantes::olvidar();

    expect(PreciosVariantes::etiqueta($base, $this->r->id))->toBe('$18.000 – $24.000')
        ->and(PreciosVariantes::cantidad($base, $this->r->id))->toBe(3);

    ProductModifier::create(['product_id' => $base->id, 'name' => 'Fugazzeta', 'kind' => 'VARIANT', 'price' => 20000, 'price_modifier' => 0, 'is_active' => true]);
    PreciosVariantes::olvidar();
    expect(PreciosVariantes::etiqueta($base, $this->r->id))->toBe('Desde $18.000');
});
