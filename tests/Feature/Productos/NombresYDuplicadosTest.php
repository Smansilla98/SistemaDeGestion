<?php

use App\Models\Category;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\User;
use App\Support\NombreProducto;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->restaurant = Restaurant::factory()->create(['is_active' => true]);
    $this->category = Category::factory()->create(['restaurant_id' => $this->restaurant->id]);
    $this->admin = User::factory()->create([
        'restaurant_id' => $this->restaurant->id,
        'role' => 'ADMIN',
        'username' => 'nombres_admin',
        'password' => Hash::make('password123'),
    ]);
    $this->actingAs($this->admin);
});

function producto(object $test, string $nombre, string $tipo = 'PRODUCT'): Product
{
    // Se crea con DB para dejar el nombre tal cual, sin pasar por el normalizador.
    $id = DB::table('products')->insertGetId([
        'restaurant_id' => $test->restaurant->id,
        'category_id' => $tipo === 'PRODUCT' ? $test->category->id : null,
        'name' => $nombre,
        'type' => $tipo,
        'price' => 1000,
        'has_stock' => false,
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return Product::withoutGlobalScopes()->find($id);
}

function altaProducto(object $test, array $extra = []): TestResponse
{
    return $test->post(route('products.store'), array_merge([
        'type' => 'PRODUCT',
        'category_id' => $test->category->id,
        'name' => 'Pizza',
        'price' => 18000,
        'has_stock' => 0,
        'is_active' => 1,
    ], $extra));
}

it('normaliza el formato: título, conectores en minúscula y siglas', function () {
    expect(NombreProducto::normalizar('corona porrón'))->toBe('Corona Porrón')
        ->and(NombreProducto::normalizar('  lata   ipa sin alcohol '))->toBe('Lata IPA sin Alcohol')
        ->and(NombreProducto::normalizar('combo mila'))->toBe('Combo Mila')
        ->and(NombreProducto::normalizar('VINO FOND DE CAVE'))->toBe('Vino Fond de Cave')
        ->and(NombreProducto::normalizar('de la casa'))->toBe('De la Casa')
        ->and(NombreProducto::normalizar('agua 500ml'))->toBe('Agua 500ml');
});

it('la normalización es idempotente', function () {
    $una = NombreProducto::normalizar('lata ipa sin alcohol');

    expect(NombreProducto::normalizar($una))->toBe($una);
});

it('el modelo guarda el nombre ya normalizado', function () {
    $producto = Product::create([
        'restaurant_id' => $this->restaurant->id,
        'category_id' => $this->category->id,
        'name' => 'vino rutini',
        'type' => 'PRODUCT',
        'price' => 1000,
        'has_stock' => false,
        'is_active' => true,
    ]);

    expect($producto->fresh()->name)->toBe('Vino Rutini');
});

it('detecta variantes de tipeo de pizza como parecidas', function () {
    foreach (['pisa', 'piza', 'picsa', 'pixa'] as $typo) {
        expect(NombreProducto::parecido('Pizza', $typo))->toBeGreaterThanOrEqual(NombreProducto::UMBRAL_PARECIDO);
    }

    expect(NombreProducto::parecido('Pizza', 'Pasta'))->toBeLessThan(NombreProducto::UMBRAL_PARECIDO)
        ->and(NombreProducto::parecido('Pizza', 'Pizzá'))->toBe(1.0);
});

it('alta: avisa de un parecido y no crea hasta confirmar', function () {
    producto($this, 'Pizza');

    $respuesta = altaProducto($this, ['name' => 'pisa']);

    $respuesta->assertRedirect()->assertSessionHas('similares');
    expect(Product::withoutGlobalScopes()->where('restaurant_id', $this->restaurant->id)->count())->toBe(1);
});

it('alta: con confirmación crea el producto con nombre prolijo', function () {
    producto($this, 'Pizza');

    altaProducto($this, ['name' => 'pisa', 'confirmar_similar' => 1])->assertRedirect(route('products.index', ['type' => 'PRODUCT']));

    expect(Product::withoutGlobalScopes()->where('name', 'Pisa')->exists())->toBeTrue();
});

it('alta sin parecidos crea directo', function () {
    producto($this, 'Pizza');

    altaProducto($this, ['name' => 'Fernet con coca'])->assertRedirect(route('products.index', ['type' => 'PRODUCT']));

    expect(Product::withoutGlobalScopes()->where('name', 'Fernet con Coca')->exists())->toBeTrue();
});

it('un insumo no se compara con un producto de otro tipo', function () {
    producto($this, 'Pizza', 'INSUMO');

    altaProducto($this, ['name' => 'pisa'])->assertRedirect(route('products.index', ['type' => 'PRODUCT']));
});

it('comando: sin --ejecutar no cambia nada, con --ejecutar normaliza', function () {
    $producto = producto($this, 'corona porrón');

    $this->artisan('productos:normalizar-nombres', ['--restaurant' => $this->restaurant->id])->assertSuccessful();
    expect(DB::table('products')->where('id', $producto->id)->value('name'))->toBe('corona porrón');

    $this->artisan('productos:normalizar-nombres', ['--restaurant' => $this->restaurant->id, '--ejecutar' => true])->assertSuccessful();
    expect(DB::table('products')->where('id', $producto->id)->value('name'))->toBe('Corona Porrón');
});

it('API: alta parecida responde 409 y con confirmar_similar crea', function () {
    producto($this, 'Pizza');
    $token = $this->postJson('/api/auth/login', ['username' => 'nombres_admin', 'password' => 'password123'])->json('data.access_token');
    $headers = ['Authorization' => 'Bearer '.$token];

    $payload = ['name' => 'piza', 'type' => 'PRODUCT', 'category_id' => $this->category->id, 'price' => 1000, 'has_stock' => false, 'is_active' => true];

    $this->withHeaders($headers)->postJson('/api/products', $payload)
        ->assertStatus(409)
        ->assertJsonPath('code', 'PRODUCT_SIMILAR')
        ->assertJsonPath('errors.similares.0.name', 'Pizza');

    $this->withHeaders($headers)->postJson('/api/products', $payload + ['confirmar_similar' => true])->assertStatus(201);
});

it('quita tildes también sin la extensión intl (contenedor de producción)', function () {
    expect(NombreProducto::quitarTildesManual('Pizzá Napolitána ñoquis'))->toBe('Pizza Napolitana noquis')
        ->and(NombreProducto::clave('Pizzá  Napolitana!'))->toBe('pizza napolitana')
        ->and(NombreProducto::parecido('Pizzá', 'Pizza'))->toBe(1.0);
});
