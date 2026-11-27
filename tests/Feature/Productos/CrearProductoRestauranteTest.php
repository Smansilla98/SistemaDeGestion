<?php

namespace Tests\Feature\Productos;

use App\Models\Category;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CrearProductoRestauranteTest extends TestCase
{
    use RefreshDatabase;

    private Restaurant $restaurante;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.demo_entry' => false]);
        $this->restaurante = Restaurant::factory()->create(['is_active' => true]);
        $this->admin = User::factory()->create(['restaurant_id' => $this->restaurante->id, 'role' => 'ADMIN', 'is_active' => true]);
    }

    public function test_crea_producto_con_categoria(): void
    {
        $categoria = Category::factory()->create(['restaurant_id' => $this->restaurante->id]);

        $this->actingAs($this->admin)->post(route('products.store'), [
            'type' => 'PRODUCT', 'category_id' => $categoria->id, 'name' => 'Cerveza', 'price' => '1500',
            'has_stock' => '0', 'is_active' => '1',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertDatabaseHas('products', ['name' => 'Cerveza', 'restaurant_id' => $this->restaurante->id]);
    }

    public function test_crea_insumo_sin_categoria(): void
    {
        $this->actingAs($this->admin)->post(route('products.store'), [
            'type' => 'INSUMO', 'name' => 'Harina', 'unit' => 'kg', 'unit_cost' => '900',
            'has_stock' => '1', 'stock_minimum' => '2', 'is_active' => '1',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertDatabaseHas('products', ['name' => 'Harina']);
    }

    public function test_el_formulario_de_creacion_carga(): void
    {
        $this->actingAs($this->admin)->get(route('products.create'))->assertOk();
    }
}
