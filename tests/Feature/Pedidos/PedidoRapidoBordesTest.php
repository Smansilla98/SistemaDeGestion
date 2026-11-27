<?php

namespace Tests\Feature\Pedidos;

use App\Models\CashRegisterSession;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Bordes de pedidos rápidos: cierre sin caja y productos de otro restaurante. */
class PedidoRapidoBordesTest extends TestCase
{
    use RefreshDatabase;

    private Restaurant $restaurante;

    private User $cajero;

    private Product $ajeno;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.demo_entry' => false]);

        $this->restaurante = Restaurant::factory()->create(['is_active' => true]);
        $this->cajero = User::factory()->create(['restaurant_id' => $this->restaurante->id, 'role' => 'ADMIN', 'is_active' => true]);

        $otro = Restaurant::factory()->create(['is_active' => true]);
        $categoriaAjena = Category::factory()->create(['restaurant_id' => $otro->id]);
        $this->ajeno = Product::factory()->create([
            'restaurant_id' => $otro->id, 'category_id' => $categoriaAjena->id, 'name' => 'Ajeno', 'price' => 10, 'type' => 'PRODUCT', 'is_active' => true,
        ]);
    }

    public function test_cerrar_pedido_rapido_sin_caja_abierta_redirige_en_vez_de_500(): void
    {
        $pedido = Order::factory()->create([
            'restaurant_id' => $this->restaurante->id,
            'user_id' => $this->cajero->id,
            'table_id' => null,
            'subsector_item_id' => null,
        ]);

        $this->actingAs($this->cajero)
            ->get(route('orders.quick.close', $pedido))
            ->assertRedirect(route('orders.quick.index'))
            ->assertSessionHas('error');
    }

    public function test_alta_de_pedido_rapido_con_producto_de_otro_restaurante_responde_422(): void
    {
        CashRegisterSession::factory()->create(['restaurant_id' => $this->restaurante->id, 'user_id' => $this->cajero->id]);

        $this->actingAs($this->cajero)
            ->postJson(route('orders.quick.store'), [
                'items' => [['product_id' => $this->ajeno->id, 'quantity' => 1]],
            ])
            ->assertStatus(422);
    }

    public function test_cobro_de_consumo_inmediato_con_producto_de_otro_restaurante_responde_422(): void
    {
        $sesion = CashRegisterSession::factory()->create(['restaurant_id' => $this->restaurante->id, 'user_id' => $this->cajero->id]);

        $this->actingAs($this->cajero)
            ->postJson(route('orders.process-quick-order'), [
                'cash_register_session_id' => $sesion->id,
                'customer_name' => 'Cliente',
                'items' => [['product_id' => $this->ajeno->id, 'quantity' => 1]],
                'payments' => [['payment_method' => 'EFECTIVO', 'amount' => 10]],
            ])
            ->assertStatus(422);
    }
}
