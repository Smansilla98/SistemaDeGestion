<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\Stock;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected Restaurant $restaurant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->restaurant = Restaurant::factory()->create();
        $this->user = User::factory()->create([
            'role' => UserRole::ADMIN->value,
            'restaurant_id' => $this->restaurant->id,
            'username' => 'adminstock',
        ]);
    }

    /**
     * Test: Usuario autorizado puede ver la lista de stock
     */
    public function test_authenticated_user_can_view_stock_index(): void
    {
        $response = $this->actingAs($this->user)->withSession(['entry_mode' => 'demo'])->get(route('stock.index'));

        $response->assertStatus(200);
        $response->assertViewIs('stock.index');
    }

    /**
     * Test: Registrar movimiento de stock (salida) actualiza el stock
     */
    public function test_stock_movement_updates_quantity(): void
    {
        $category = Category::create([
            'restaurant_id' => $this->restaurant->id,
            'name' => 'Insumos',
            'is_active' => true,
        ]);
        $product = Product::create([
            'restaurant_id' => $this->restaurant->id,
            'category_id' => $category->id,
            'name' => 'Producto con stock',
            'price' => 5.00,
            'type' => 'PRODUCT',
            'is_active' => true,
            'has_stock' => true,
            'stock_minimum' => 2,
        ]);
        Stock::create([
            'restaurant_id' => $this->restaurant->id,
            'product_id' => $product->id,
            'quantity' => 10,
        ]);

        $response = $this->actingAs($this->user)->withSession(['entry_mode' => 'demo'])->post(route('stock.store-movement'), [
            'product_id' => $product->id,
            'type' => 'SALIDA',
            'quantity' => 3,
            'reason' => 'Prueba test',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('stocks', [
            'restaurant_id' => $this->restaurant->id,
            'product_id' => $product->id,
            'quantity' => 7,
        ]);
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'type' => 'SALIDA',
            'new_stock' => 7,
        ]);
    }

    /**
     * Test: «Corregir conteo» deja el stock en la cantidad contada (puede ser 0)
     * y el movimiento queda registrado como lo que cambió.
     */
    public function test_correccion_de_conteo_deja_el_stock_en_lo_contado(): void
    {
        $category = Category::create([
            'restaurant_id' => $this->restaurant->id,
            'name' => 'Bebidas',
            'is_active' => true,
        ]);
        $product = Product::create([
            'restaurant_id' => $this->restaurant->id,
            'category_id' => $category->id,
            'name' => 'Aguas',
            'price' => 5.00,
            'type' => 'PRODUCT',
            'is_active' => true,
            'has_stock' => true,
            'stock_minimum' => 8,
        ]);
        Stock::create([
            'restaurant_id' => $this->restaurant->id,
            'product_id' => $product->id,
            'quantity' => 28,
        ]);

        $this->actingAs($this->user)->withSession(['entry_mode' => 'demo'])->post(route('stock.store-movement'), [
            'product_id' => $product->id,
            'type' => 'AJUSTE',
            'quantity' => 8,
        ])->assertRedirect();

        $this->assertDatabaseHas('stocks', ['product_id' => $product->id, 'quantity' => 8]);
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'type' => 'AJUSTE',
            'previous_stock' => 28,
            'new_stock' => 8,
            'quantity' => 20,
        ]);

        // Contado en cero: se acepta.
        $this->actingAs($this->user)->withSession(['entry_mode' => 'demo'])->post(route('stock.store-movement'), [
            'product_id' => $product->id,
            'type' => 'AJUSTE',
            'quantity' => 0,
        ])->assertRedirect();

        $this->assertDatabaseHas('stocks', ['product_id' => $product->id, 'quantity' => 0]);
    }
}
