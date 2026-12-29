<?php

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductModifier;
use App\Models\Restaurant;
use App\Models\User;
use App\Services\EdicionMasivaProductos;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.demo_entry' => false]);
    $this->r = Restaurant::factory()->create(['is_active' => true]);
    $this->admin = User::factory()->create(['restaurant_id' => $this->r->id, 'role' => 'ADMIN']);
    $this->minutas = Category::create(['restaurant_id' => $this->r->id, 'name' => 'Minutas', 'is_active' => true]);
    $this->platos = Category::create(['restaurant_id' => $this->r->id, 'name' => 'Platos Principales', 'is_active' => true]);
    $this->nuevo = fn (string $nombre, float $precio = 24000, array $extra = []) => Product::factory()->create(array_merge([
        'restaurant_id' => $this->r->id, 'category_id' => $this->minutas->id, 'name' => $nombre, 'price' => $precio,
        'type' => 'PRODUCT', 'has_stock' => false, 'is_active' => true, 'description' => null,
    ], $extra));
    $this->fila = fn (Product $p, array $cambios = []) => array_merge([
        'version' => EdicionMasivaProductos::version($p->fresh('variants')),
        'name' => $p->name, 'category_id' => $p->category_id, 'price' => $p->price, 'is_active' => (int) $p->is_active,
    ], $cambios);
    $this->guardar = fn (array $items) => $this->actingAs($this->admin)->put(route('products.edicion-masiva.update'), ['items' => $items]);
});

it('ofrece editar juntos los resultados de una búsqueda', function () {
    ($this->nuevo)('Mila Capresse');
    ($this->nuevo)('Mila Carne');
    ($this->nuevo)('Flan');

    $this->actingAs($this->admin)->get(route('products.index', ['search' => 'mila']))->assertOk()->assertSee('Editar los 2 de esta búsqueda');
    $r = $this->get(route('products.edicion-masiva', ['search' => 'mila']))->assertOk();
    expect($r->viewData('productos')->pluck('name')->all())->toBe(['Mila Capresse', 'Mila Carne']);
});

it('sugiere los parecidos que quedaron afuera, también inactivos', function () {
    $mila = ($this->nuevo)('Mila Capresse');
    ($this->nuevo)('Milanesa Napolitana', 22000, ['is_active' => false]);
    ($this->nuevo)('Flan');

    $r = $this->actingAs($this->admin)->get(route('products.edicion-masiva', ['ids' => [$mila->id]]))->assertOk();
    expect($r->viewData('parecidos')->pluck('name')->all())->toBe(['Milanesa Napolitana']);
});

it('cambia nombre, categoría, precio y estado de varios y lo registra', function () {
    $a = ($this->nuevo)('Mila Capresse');
    $b = ($this->nuevo)('Mila Carne', 18000);

    ($this->guardar)([
        $a->id => ($this->fila)($a, ['name' => 'milanesa capresse', 'category_id' => $this->platos->id, 'price' => 26400]),
        $b->id => ($this->fila)($b, ['is_active' => 0]),
    ])->assertRedirect()->assertSessionHas('success', 'Listo: se actualizaron 2 productos.');

    expect($a->fresh())->name->toBe('Milanesa Capresse')->category_id->toBe($this->platos->id)->price->toBe('26400.00')->is_active->toBeTrue()
        ->and($b->fresh())->is_active->toBeFalse()->price->toBe('18000.00')
        ->and(AuditLog::where('model_type', Product::class)->count())->toBe(2);
});

it('no toca los productos sin cambios', function () {
    $a = ($this->nuevo)('Mila Capresse');
    ($this->guardar)([$a->id => ($this->fila)($a)])->assertSessionHas('success', 'No había cambios para guardar.');
    expect(AuditLog::count())->toBe(0);
});

it('actualiza el precio de las variantes y el «desde» del producto', function () {
    $p = ($this->nuevo)('Pizza', 18000);
    $v1 = ProductModifier::create(['product_id' => $p->id, 'name' => 'Muzarella', 'kind' => 'VARIANT', 'price' => 18000, 'price_modifier' => 0, 'is_active' => true]);
    $v2 = ProductModifier::create(['product_id' => $p->id, 'name' => 'Napolitana', 'kind' => 'VARIANT', 'price' => 22000, 'price_modifier' => 0, 'is_active' => true]);

    $this->actingAs($this->admin)->get(route('products.edicion-masiva', ['ids' => [$p->id]]))->assertOk()->assertSee('Según la variante');
    ($this->guardar)([$p->id => ($this->fila)($p, ['price' => null, 'variants' => [$v1->id => 20000, $v2->id => 24000]])])->assertSessionHasNoErrors();

    expect($v1->fresh()->price)->toBe('20000.00')->and($v2->fresh()->price)->toBe('24000.00')->and($p->fresh()->price)->toBe('20000.00');
});

it('no pisa un cambio ajeno y no guarda nada a medias', function () {
    $a = ($this->nuevo)('Mila Capresse');
    $b = ($this->nuevo)('Mila Carne', 18000);
    $items = [$a->id => ($this->fila)($a, ['price' => 30000]), $b->id => ($this->fila)($b, ['price' => 20000])];
    $b->update(['price' => 19000]);

    ($this->guardar)($items)->assertSessionHasErrors('items');
    expect($a->fresh()->price)->toBe('24000.00')->and($b->fresh()->price)->toBe('19000.00');
});

it('no permite tocar productos ni categorías de otro restaurante', function () {
    $otro = Restaurant::factory()->create(['is_active' => true]);
    $catAjena = Category::create(['restaurant_id' => $otro->id, 'name' => 'Ajena', 'is_active' => true]);
    $ajeno = ($this->nuevo)('Mila Ajena', 1000, ['restaurant_id' => $otro->id, 'category_id' => $catAjena->id]);
    $a = ($this->nuevo)('Mila Capresse');

    ($this->guardar)([$ajeno->id => ($this->fila)($ajeno, ['category_id' => null, 'price' => 1])])->assertSessionHasErrors('items');
    ($this->guardar)([$a->id => ($this->fila)($a, ['category_id' => $catAjena->id])])->assertSessionHasErrors();
    expect(Product::withoutGlobalScopes()->find($ajeno->id)->price)->toBe('1000.00')->and($a->fresh()->category_id)->toBe($this->minutas->id);
});

it('rechaza precios negativos y nombres vacíos', function () {
    $a = ($this->nuevo)('Mila Capresse');
    ($this->guardar)([$a->id => ($this->fila)($a, ['price' => -5, 'name' => ''])])->assertSessionHasErrors(["items.{$a->id}.price", "items.{$a->id}.name"]);
    $this->get(route('products.edicion-masiva', ['ids' => [$a->id]]))->assertOk()->assertSee('Los precios no pueden ser negativos.');
});

it('el mozo no puede editar en masa ni ve las casillas', function () {
    $a = ($this->nuevo)('Mila Capresse');
    $mozo = User::factory()->create(['restaurant_id' => $this->r->id, 'role' => 'MOZO']);
    $this->actingAs($mozo)->get(route('products.edicion-masiva', ['ids' => [$a->id]]))->assertForbidden();
    $this->put(route('products.edicion-masiva.update'), ['items' => [$a->id => ($this->fila)($a, ['price' => 1])]])->assertForbidden();
    expect($a->fresh()->price)->toBe('24000.00');
});
