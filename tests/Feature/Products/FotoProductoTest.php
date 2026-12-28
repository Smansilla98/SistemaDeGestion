<?php

use App\Models\Category;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.demo_entry' => false]);
    Storage::fake('public');
    $this->r = Restaurant::factory()->create(['is_active' => true]);
    $this->admin = User::factory()->create(['restaurant_id' => $this->r->id, 'role' => 'ADMIN']);
    $this->cat = Category::create(['restaurant_id' => $this->r->id, 'name' => 'Platos', 'is_active' => true]);
});

function datosProducto(Category $cat, array $extra = []): array
{
    return array_merge([
        'type' => 'PRODUCT', 'category_id' => $cat->id, 'name' => 'Milanesa napolitana', 'price' => 9500,
        'is_active' => '1',
    ], $extra);
}

it('guarda la foto al crear y la muestra en el pedido rápido', function () {
    $this->actingAs($this->admin)->post(route('products.store'), datosProducto($this->cat, [
        'image' => UploadedFile::fake()->image('mila.jpg', 800, 600),
    ]))->assertRedirect();

    $p = Product::where('restaurant_id', $this->r->id)->firstOrFail();
    expect($p->image)->toStartWith('productos/'.$this->r->id.'/');
    Storage::disk('public')->assertExists($p->image);
});

it('reemplaza y quita la foto al editar', function () {
    $p = Product::factory()->create(['restaurant_id' => $this->r->id, 'category_id' => $this->cat->id, 'name' => 'Milanesa napolitana', 'type' => 'PRODUCT']);

    $this->actingAs($this->admin)->put(route('products.update', $p), datosProducto($this->cat, ['image' => UploadedFile::fake()->image('a.png')]))->assertRedirect();
    $vieja = $p->fresh()->image;
    $this->actingAs($this->admin)->put(route('products.update', $p), datosProducto($this->cat, ['image' => UploadedFile::fake()->image('b.png')]))->assertRedirect();
    Storage::disk('public')->assertMissing($vieja);

    $this->actingAs($this->admin)->put(route('products.update', $p), datosProducto($this->cat, ['remove_image' => '1']))->assertRedirect();
    expect($p->fresh()->image)->toBeNull();
});

it('rechaza archivos que no son imagen', function () {
    $this->actingAs($this->admin)->post(route('products.store'), datosProducto($this->cat, [
        'image' => UploadedFile::fake()->create('virus.php', 10, 'application/x-php'),
    ]))->assertSessionHasErrors('image');
});
