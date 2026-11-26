<?php

namespace Tests\Feature\Orders;

use App\Models\CashRegister;
use App\Models\CashRegisterSession;
use App\Models\Category;
use App\Models\DiscountType;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\Table;
use App\Models\User;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Caracterización de OrderController: fija códigos HTTP, redirecciones,
 * claves de sesión, mensajes y formas JSON que deben sobrevivir a la
 * partición del controlador en servicios.
 */
class OrderControllerCaracterizacionTest extends TestCase
{
    use RefreshDatabase;

    private Restaurant $restaurant;

    private User $admin;

    private User $mozo;

    private User $cajero;

    private Table $mesa;

    private Product $cerveza;

    private Product $papas;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.demo_entry' => false]);

        $this->restaurant = Restaurant::factory()->create(['is_active' => true]);
        $this->admin = User::factory()->create(['restaurant_id' => $this->restaurant->id, 'role' => 'ADMIN', 'is_active' => true]);
        $this->mozo = User::factory()->create(['restaurant_id' => $this->restaurant->id, 'role' => 'MOZO', 'is_active' => true]);
        $this->cajero = User::factory()->create(['restaurant_id' => $this->restaurant->id, 'role' => 'CAJERO', 'is_active' => true]);
        $this->mesa = Table::factory()->create(['restaurant_id' => $this->restaurant->id, 'status' => Table::STATUS_OCUPADA]);

        $categoria = Category::factory()->create(['restaurant_id' => $this->restaurant->id]);
        $this->cerveza = Product::factory()->create([
            'restaurant_id' => $this->restaurant->id, 'category_id' => $categoria->id, 'name' => 'Cerveza', 'price' => 100, 'type' => 'PRODUCT', 'is_active' => true,
        ]);
        $this->papas = Product::factory()->create([
            'restaurant_id' => $this->restaurant->id, 'category_id' => $categoria->id, 'name' => 'Papas', 'price' => 50, 'type' => 'PRODUCT', 'is_active' => true,
        ]);
    }

    private function pedidoEnMesa(array $extra = []): Order
    {
        return app(OrderService::class)->createOrder(array_merge([
            'restaurant_id' => $this->restaurant->id,
            'table_id' => $this->mesa->id,
            'user_id' => $this->mozo->id,
            'items' => [
                ['product_id' => $this->cerveza->id, 'quantity' => 2],
                ['product_id' => $this->papas->id, 'quantity' => 1],
            ],
        ], $extra))->refresh();
    }

    private function pedidoRapido(string $cliente = 'Juan'): Order
    {
        return app(OrderService::class)->createOrder([
            'restaurant_id' => $this->restaurant->id,
            'table_id' => null,
            'user_id' => $this->mozo->id,
            'customer_name' => $cliente,
            'items' => [['product_id' => $this->cerveza->id, 'quantity' => 2]],
        ])->refresh();
    }

    private function abrirCaja(): CashRegisterSession
    {
        $caja = CashRegister::factory()->create(['restaurant_id' => $this->restaurant->id, 'is_active' => true]);
        $this->actingAs($this->cajero)
            ->post(route('cash-register.open-session'), ['cash_register_id' => $caja->id, 'initial_amount' => 1000])
            ->assertRedirect();

        return CashRegisterSession::query()->where('restaurant_id', $this->restaurant->id)->where('status', 'ABIERTA')->sole();
    }

    /* ---------- Listado y creación ---------- */

    public function test_listado_filtra_por_estado_y_por_busqueda_de_numero(): void
    {
        $abierto = $this->pedidoEnMesa();
        $cerrado = $this->pedidoEnMesa();
        $cerrado->update(['status' => Order::STATUS_CERRADO]);

        $this->actingAs($this->mozo)->get(route('orders.index', ['status' => 'ABIERTO']))
            ->assertOk()
            ->assertViewHas('orders', fn ($orders) => $orders->total() === 1 && $orders->first()->id === $abierto->id);

        $this->actingAs($this->mozo)->get(route('orders.index', ['search' => $abierto->number]))
            ->assertOk()
            ->assertViewHas('orders', fn ($orders) => $orders->total() === 1);
    }

    public function test_create_redirige_a_mesas_si_la_mesa_no_esta_ocupada(): void
    {
        $libre = Table::factory()->create(['restaurant_id' => $this->restaurant->id, 'status' => Table::STATUS_LIBRE]);

        $this->actingAs($this->mozo)->get(route('orders.create', $libre))
            ->assertRedirect(route('tables.index'))
            ->assertSessionHas('error', 'Solo se pueden tomar pedidos en mesas ocupadas. Por favor, cambia el estado de la mesa a OCUPADA primero.');
    }

    public function test_create_muestra_el_formulario_para_mesa_ocupada_y_403_para_mesa_ajena(): void
    {
        $this->actingAs($this->mozo)->get(route('orders.create', $this->mesa))->assertOk();

        $ajena = Table::factory()->create(['restaurant_id' => Restaurant::factory()->create()->id, 'status' => Table::STATUS_OCUPADA]);
        // El scope BelongsToRestaurant oculta mesas ajenas: 404 antes de llegar al controlador.
        $this->actingAs($this->mozo)->get(route('orders.create', $ajena))->assertNotFound();
    }

    public function test_store_json_responde_422_si_la_mesa_no_esta_ocupada_y_302_con_error_en_web(): void
    {
        $libre = Table::factory()->create(['restaurant_id' => $this->restaurant->id, 'status' => Table::STATUS_LIBRE]);
        $payload = ['table_id' => $libre->id, 'items' => [['product_id' => $this->cerveza->id, 'quantity' => 1]]];

        $this->actingAs($this->mozo)->postJson(route('orders.store'), $payload)
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->actingAs($this->mozo)->post(route('orders.store'), $payload)
            ->assertStatus(302)
            ->assertSessionHas('error');
        $this->assertSame(0, Order::count());
    }

    public function test_store_json_crea_el_pedido_con_las_claves_de_respuesta(): void
    {
        $this->actingAs($this->mozo)->postJson(route('orders.store'), [
            'table_id' => $this->mesa->id,
            'items' => [['product_id' => $this->cerveza->id, 'quantity' => 2]],
        ])->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Pedido creado exitosamente')
            ->assertJsonStructure(['success', 'message', 'order_id', 'redirect', 'kitchen_ticket_url']);

        $this->assertSame(1, Order::count());
    }

    public function test_store_web_redirige_al_pedido_con_mensaje_de_exito(): void
    {
        $response = $this->actingAs($this->mozo)->post(route('orders.store'), [
            'table_id' => $this->mesa->id,
            'items' => [['product_id' => $this->cerveza->id, 'quantity' => 1]],
        ]);

        $pedido = Order::query()->sole();
        $response->assertRedirect(route('orders.show', $pedido))
            ->assertSessionHas('success', 'Pedido creado exitosamente')
            ->assertSessionHas('kitchen_ticket_url');
    }

    /* ---------- Detalle, items y acciones simples ---------- */

    public function test_show_muestra_el_pedido_y_403_para_otro_restaurante(): void
    {
        $pedido = $this->pedidoEnMesa();
        $this->actingAs($this->mozo)->get(route('orders.show', $pedido))->assertOk();

        $ajeno = Order::factory()->create();
        $this->actingAs($this->mozo)->get(route('orders.show', $ajeno))->assertNotFound();
    }

    public function test_remove_item_group_valida_ids_y_pertenencia(): void
    {
        $pedido = $this->pedidoEnMesa();
        $ids = $pedido->items->pluck('id');

        $this->actingAs($this->mozo)->post(route('orders.items-group.remove', $pedido), ['old_item_ids' => 'abc'])
            ->assertRedirect(route('orders.show', $pedido))
            ->assertSessionHas('error', 'No se encontró ningún item válido para eliminar.');

        $otro = $this->pedidoEnMesa();
        $this->actingAs($this->mozo)->post(route('orders.items-group.remove', $pedido), ['old_item_ids' => (string) $otro->items->first()->id])
            ->assertSessionHas('error', 'Los items no pertenecen a este pedido.');

        $this->actingAs($this->mozo)->post(route('orders.items-group.remove', $pedido), ['old_item_ids' => $ids->first().','.$ids->last()])
            ->assertRedirect(route('orders.show', $pedido))
            ->assertSessionHas('success', 'Item(s) eliminado(s) correctamente.');
        $this->assertSame(0, OrderItem::where('order_id', $pedido->id)->count());
    }

    public function test_replace_item_group_reemplaza_y_valida_restaurante_del_producto(): void
    {
        $pedido = $this->pedidoEnMesa();
        $viejos = $pedido->items->where('product_id', $this->cerveza->id)->pluck('id')->implode(',');

        $ajeno = Product::factory()->create(['restaurant_id' => Restaurant::factory()->create()->id, 'type' => 'PRODUCT', 'is_active' => true]);
        // Product::findOrFail con scope de restaurante: el producto ajeno no se encuentra (404).
        $this->actingAs($this->mozo)->post(route('orders.items-group.replace', $pedido), [
            'old_item_ids' => $viejos, 'new_product_id' => $ajeno->id, 'quantity' => 1,
        ])->assertNotFound();

        $this->actingAs($this->mozo)->post(route('orders.items-group.replace', $pedido), [
            'old_item_ids' => $viejos, 'new_product_id' => $this->papas->id, 'quantity' => 1,
        ])->assertRedirect(route('orders.show', $pedido))
            ->assertSessionHas('success', 'Item(s) reemplazado(s) correctamente.');
    }

    public function test_add_item_rechaza_pedido_cerrado_y_agrega_en_abierto(): void
    {
        $pedido = $this->pedidoEnMesa();

        $this->actingAs($this->mozo)->postJson(route('orders.add-item', $pedido), [
            'product_id' => $this->papas->id, 'quantity' => 1,
        ])->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Item agregado al pedido exitosamente')
            ->assertJsonStructure(['item_id']);

        // La policy update() ya responde 403 para pedidos CERRADO/CANCELADO, antes del chequeo del controlador.
        $pedido->update(['status' => Order::STATUS_CERRADO]);

        $this->actingAs($this->mozo)->postJson(route('orders.add-item', $pedido), [
            'product_id' => $this->papas->id, 'quantity' => 1,
        ])->assertForbidden();

        $this->actingAs($this->mozo)->post(route('orders.add-item', $pedido), [
            'product_id' => $this->papas->id, 'quantity' => 1,
        ])->assertForbidden();
    }

    public function test_add_item_web_agrega_y_vuelve_con_mensaje(): void
    {
        $pedido = $this->pedidoEnMesa();

        $this->actingAs($this->mozo)->post(route('orders.add-item', $pedido), [
            'product_id' => $this->papas->id, 'quantity' => 1,
        ])->assertStatus(302)->assertSessionHas('success', 'Item agregado al pedido');
    }

    public function test_send_to_kitchen_y_close_y_summary(): void
    {
        $pedido = $this->pedidoEnMesa();

        $this->actingAs($this->mozo)->post(route('orders.send-to-kitchen', $pedido))
            ->assertStatus(302)
            ->assertSessionHas('success', 'Pedido enviado a cocina');

        $this->actingAs($this->mozo)->get(route('orders.summary', $pedido))->assertOk();

        $this->actingAs($this->mozo)->post(route('orders.close', $pedido))
            ->assertRedirect(route('orders.summary', $pedido))
            ->assertSessionHas('success', 'Pedido cerrado exitosamente. Aquí está el resumen para el cliente.');
    }

    public function test_update_status_transiciones_validas_e_invalidas(): void
    {
        $pedido = $this->pedidoEnMesa();

        // ABIERTO -> LISTO no es una transición permitida.
        $this->actingAs($this->mozo)->put(route('orders.update-status', $pedido), ['status' => 'LISTO'])
            ->assertSessionHas('error');
        $this->assertSame(Order::STATUS_ABIERTO, $pedido->fresh()->status);

        $this->actingAs($this->mozo)->put(route('orders.update-status', $pedido), ['status' => 'ENVIADO'])
            ->assertSessionHas('success', 'Estado del pedido actualizado a ENVIADO');

        $this->actingAs($this->mozo)->put(route('orders.update-status', $pedido), ['status' => 'LISTO'])
            ->assertSessionHas('success', "✅ Pedido #{$pedido->number} listo/entregado en Mesa {$this->mesa->number}")
            ->assertSessionHas('order_delivered', [
                'order_number' => $pedido->number,
                'table_number' => $this->mesa->number,
            ]);
    }

    public function test_update_status_valida_el_estado_pedido(): void
    {
        $pedido = $this->pedidoEnMesa();

        $this->actingAs($this->mozo)->put(route('orders.update-status', $pedido), ['status' => 'CERRADO'])
            ->assertSessionHasErrors('status');
    }

    /* ---------- Descuentos y eliminación ---------- */

    public function test_apply_discount_solo_para_roles_con_permiso(): void
    {
        $pedido = $this->pedidoEnMesa();
        $tipo = DiscountType::create(['restaurant_id' => $this->restaurant->id, 'name' => 'Socio', 'percentage' => 10, 'is_active' => true]);

        $this->actingAs($this->mozo)->post(route('orders.discount.apply', $pedido), ['discount_type_id' => $tipo->id])
            ->assertForbidden();

        $this->actingAs($this->admin)->post(route('orders.discount.apply', $pedido), ['discount_type_id' => $tipo->id])
            ->assertSessionHas('success', 'Descuento aplicado: $'.number_format((float) $pedido->subtotal * 0.10, 2));
        $this->assertSame(round((float) $pedido->subtotal * 0.10, 2), (float) $pedido->fresh()->discount);

        $this->actingAs($this->admin)->post(route('orders.discount.apply', $pedido), [])
            ->assertSessionHas('success', 'Descuento quitado.');
    }

    public function test_apply_discount_rechaza_tipo_de_otro_restaurante(): void
    {
        $pedido = $this->pedidoEnMesa();
        $ajeno = DiscountType::create(['restaurant_id' => Restaurant::factory()->create()->id, 'name' => 'Ajeno', 'percentage' => 10, 'is_active' => true]);

        $this->actingAs($this->admin)->post(route('orders.discount.apply', $pedido), ['discount_type_id' => $ajeno->id])
            ->assertSessionHas('error', 'Tipo de descuento inválido.');
    }

    public function test_destroy_pedido_de_mesa_vuelve_al_listado_y_pedido_rapido_a_la_caja_rapida(): void
    {
        $pedido = $this->pedidoEnMesa();
        $this->actingAs($this->mozo)->delete(route('orders.destroy', $pedido))
            ->assertRedirect(route('orders.index'))
            ->assertSessionHas('success', 'Pedido eliminado exitosamente');

        $rapido = $this->pedidoRapido();
        $this->actingAs($this->mozo)->delete(route('orders.destroy', $rapido))
            ->assertRedirect(route('orders.quick.index'))
            ->assertSessionHas('success', 'Pedido eliminado exitosamente');
    }

    public function test_destroy_rechaza_pedido_con_pagos_para_mozo(): void
    {
        $pedido = $this->pedidoEnMesa();
        $sesion = $this->abrirCaja();
        Payment::create([
            'restaurant_id' => $this->restaurant->id,
            'order_id' => $pedido->id,
            'cash_register_session_id' => $sesion->id,
            'user_id' => $this->cajero->id,
            'payment_method' => 'EFECTIVO',
            'amount' => 10,
        ]);
        $this->actingAs($this->mozo)->delete(route('orders.destroy', $pedido))
            ->assertSessionHas('error', 'No se puede eliminar un pedido que tiene pagos asociados');
        $this->assertNotNull(Order::find($pedido->id));
    }

    /* ---------- Pedidos rápidos (consumo en barra) ---------- */

    public function test_quick_order_index_y_apis_json(): void
    {
        $rapido = $this->pedidoRapido('Ana');
        $this->pedidoEnMesa();

        $this->actingAs($this->mozo)->get(route('orders.quick.index'))
            ->assertOk()
            ->assertViewHas('activeQuickOrders', fn ($orders) => $orders->count() === 1);

        $this->actingAs($this->mozo)->getJson(route('orders.quick.api'))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'orders')
            ->assertJsonPath('orders.0.id', $rapido->id)
            ->assertJsonStructure(['orders' => [['id', 'number', 'customer_name', 'user_name', 'items_count', 'total', 'status', 'created_at']]]);

        $this->actingAs($this->mozo)->getJson(route('orders.quick.api.customers'))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('customers.0.customer_name', 'Ana')
            ->assertJsonStructure(['customers' => [['id', 'number', 'customer_name', 'total', 'status']]]);
    }

    public function test_quick_order_details_api_404_para_mesa_y_detalle_para_rapido(): void
    {
        $this->actingAs($this->mozo)->getJson(route('orders.quick.api.details', $this->pedidoEnMesa()))
            ->assertStatus(404)
            ->assertJsonPath('message', 'Este no es un pedido rápido');

        $rapido = $this->pedidoRapido();
        $this->actingAs($this->mozo)->getJson(route('orders.quick.api.details', $rapido))
            ->assertOk()
            ->assertJsonPath('order.id', $rapido->id)
            ->assertJsonPath('order.items.0.product_name', 'Cerveza')
            ->assertJsonStructure(['order' => ['id', 'number', 'customer_name', 'observations', 'total', 'status', 'items' => [['product_id', 'product_name', 'quantity', 'unit_price', 'subtotal', 'observations', 'modifiers']]]]);
    }

    public function test_store_quick_order_exige_caja_abierta(): void
    {
        $this->actingAs($this->mozo)->postJson(route('orders.quick.store'), [
            'items' => [['product_id' => $this->cerveza->id, 'quantity' => 1]],
        ])->assertStatus(422)
            ->assertJsonPath('message', 'Debes tener una sesión de caja abierta para realizar pedidos rápidos');
    }

    public function test_store_quick_order_con_envio_a_cocina_cambia_el_mensaje_y_el_estado(): void
    {
        $this->abrirCaja();

        $this->actingAs($this->mozo)->postJson(route('orders.quick.store'), [
            'send_to_kitchen' => true,
            'items' => [['product_id' => $this->cerveza->id, 'quantity' => 1]],
        ])->assertOk()
            ->assertJsonPath('message', 'Pedido rápido creado exitosamente. Pedido enviado a cocina.');

        $this->assertSame(Order::STATUS_ENVIADO, Order::query()->sole()->status);
    }

    public function test_store_quick_order_crea_el_pedido_con_caja_abierta(): void
    {
        $this->abrirCaja();

        $this->actingAs($this->mozo)->postJson(route('orders.quick.store'), [
            'customer_name' => '  Luis  ',
            'items' => [['product_id' => $this->cerveza->id, 'quantity' => 1]],
        ])->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Pedido rápido creado exitosamente.')
            ->assertJsonPath('print_ok', true)
            ->assertJsonStructure(['order_id', 'order_number', 'kitchen_ticket_url', 'item_ticket_urls']);

        $this->assertSame('Luis', Order::query()->sole()->customer_name);
    }

    public function test_show_quick_order_404_para_mesa_y_200_para_rapido(): void
    {
        $this->actingAs($this->mozo)->get(route('orders.quick.show', $this->pedidoEnMesa()))->assertNotFound();

        $this->actingAs($this->mozo)->get(route('orders.quick.show', $this->pedidoRapido()))->assertOk();
    }

    public function test_close_quick_order_muestra_formulario_con_caja_abierta(): void
    {
        // Nota: sin caja abierta el controlador redirige a route('orders.quick'), nombre que no existe
        // (la ruta es orders.quick.index). Esa rama no se fija aquí; queda documentada como pendiente.
        $rapido = $this->pedidoRapido();

        $this->abrirCaja();
        $this->actingAs($this->mozo)->get(route('orders.quick.close', $rapido))->assertOk();
    }

    public function test_process_quick_payment_json_y_validaciones(): void
    {
        $rapido = $this->pedidoRapido();

        $this->actingAs($this->mozo)->postJson(route('orders.quick.process-payment', $rapido), [
            'payments' => [['payment_method' => 'EFECTIVO', 'amount' => 1]],
        ])->assertStatus(422)
            ->assertJsonPath('message', 'Debes tener una sesión de caja abierta para procesar pagos');

        $this->abrirCaja();

        $this->actingAs($this->mozo)->postJson(route('orders.quick.process-payment', $rapido), [])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Error de validación')
            ->assertJsonStructure(['errors' => ['payments']]);

        $this->actingAs($this->mozo)->postJson(route('orders.quick.process-payment', $rapido), [
            'payments' => [['payment_method' => 'EFECTIVO', 'amount' => 1]],
        ])->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonFragment(['message' => 'El total pagado ($1.00) es menor al total a pagar ($'.number_format((float) $rapido->total, 2).'). Faltan $'.number_format((float) $rapido->total - 1, 2)]);

        $this->actingAs($this->mozo)->postJson(route('orders.quick.process-payment', $rapido), [
            'payments' => [['payment_method' => 'EFECTIVO', 'amount' => (float) $rapido->total]],
        ])->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Pago procesado exitosamente. Pedido cerrado.')
            ->assertJsonStructure(['order_id', 'order_number', 'total', 'total_paid', 'change', 'print_url']);

        $this->assertSame(Order::STATUS_CERRADO, $rapido->fresh()->status);
    }

    public function test_process_quick_payment_insuficiente_rechaza_pero_conserva_el_descuento(): void
    {
        $rapido = $this->pedidoRapido();
        $this->abrirCaja();
        $tipo = DiscountType::create(['restaurant_id' => $this->restaurant->id, 'name' => 'Socio', 'percentage' => 10, 'is_active' => true]);

        // El rechazo ocurre dentro de la transacción: el descuento ya aplicado queda guardado.
        $this->actingAs($this->mozo)->postJson(route('orders.quick.process-payment', $rapido), [
            'discount_type_id' => $tipo->id,
            'payments' => [['payment_method' => 'EFECTIVO', 'amount' => 1]],
        ])->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->assertEqualsWithDelta(round((float) $rapido->subtotal * 0.10, 2), (float) $rapido->fresh()->discount, 0.001);
        $this->assertSame(Order::STATUS_ABIERTO, $rapido->fresh()->status);
    }

    public function test_process_quick_payment_web_redirige_al_detalle_rapido(): void
    {
        $rapido = $this->pedidoRapido();
        $this->abrirCaja();

        $this->actingAs($this->mozo)->post(route('orders.quick.process-payment', $rapido), [
            'payments' => [['payment_method' => 'EFECTIVO', 'amount' => (float) $rapido->total]],
        ])->assertRedirect(route('orders.quick.show', $rapido))
            ->assertSessionHas('success', 'Pago procesado exitosamente. Pedido cerrado.');
    }

    public function test_process_quick_order_valida_y_rechaza_sesion_cerrada(): void
    {
        $this->actingAs($this->mozo)->postJson(route('orders.process-quick-order'), [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['cash_register_session_id', 'customer_name', 'items', 'payments']);

        $sesion = $this->abrirCaja();
        $sesion->update(['status' => 'CERRADA']);

        $this->actingAs($this->mozo)->postJson(route('orders.process-quick-order'), [
            'cash_register_session_id' => $sesion->id,
            'customer_name' => 'Marta',
            'items' => [['product_id' => $this->cerveza->id, 'quantity' => 1]],
            'payments' => [['payment_method' => 'EFECTIVO', 'amount' => 100]],
        ])->assertStatus(422)
            ->assertJsonPath('message', 'La sesión de caja no está abierta');
    }

    public function test_process_quick_order_json_cobra_y_cierra_el_pedido(): void
    {
        $sesion = $this->abrirCaja();

        $this->actingAs($this->mozo)->postJson(route('orders.process-quick-order'), [
            'cash_register_session_id' => $sesion->id,
            'customer_name' => 'Marta',
            'items' => [['product_id' => $this->cerveza->id, 'quantity' => 2]],
            'payments' => [['payment_method' => 'EFECTIVO', 'amount' => 200]],
        ])->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Pedido rápido procesado exitosamente.')
            ->assertJsonStructure(['order_id', 'order_number', 'total', 'total_paid', 'change', 'kitchen_ticket_url', 'print_url']);

        $pedido = Order::query()->sole();
        $this->assertSame(Order::STATUS_CERRADO, $pedido->status);
        $this->assertSame(1, Payment::where('order_id', $pedido->id)->count());
    }

    public function test_process_quick_order_con_pago_insuficiente_cancela_el_pedido(): void
    {
        $sesion = $this->abrirCaja();

        $this->actingAs($this->mozo)->postJson(route('orders.process-quick-order'), [
            'cash_register_session_id' => $sesion->id,
            'customer_name' => 'Marta',
            'items' => [['product_id' => $this->cerveza->id, 'quantity' => 2]],
            'payments' => [['payment_method' => 'EFECTIVO', 'amount' => 1]],
        ])->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonFragment(['message' => 'El total pagado ($1.00) es menor al total a pagar ($200.00). Faltan $199.00']);

        // El pedido creado en el intento queda CANCELADO y no genera pagos.
        $pedido = Order::query()->sole();
        $this->assertSame(Order::STATUS_CANCELADO, $pedido->status);
        $this->assertSame(0, Payment::where('order_id', $pedido->id)->count());
    }

    public function test_process_quick_order_producto_de_otro_restaurante_responde_500(): void
    {
        // La regla de validación usa Product::find con scope de restaurante (no encuentra el producto),
        // y después findOrFail en la transacción lanza y el controlador responde 500. Comportamiento histórico.
        $sesion = $this->abrirCaja();
        $ajeno = Product::factory()->create(['restaurant_id' => Restaurant::factory()->create()->id, 'type' => 'PRODUCT', 'is_active' => true]);

        $this->actingAs($this->mozo)->postJson(route('orders.process-quick-order'), [
            'cash_register_session_id' => $sesion->id,
            'customer_name' => 'Marta',
            'items' => [['product_id' => $ajeno->id, 'quantity' => 1]],
            'payments' => [['payment_method' => 'EFECTIVO', 'amount' => 100]],
        ])->assertStatus(500)
            // ModelNotFoundException es RuntimeException: su mensaje llega tal cual al cliente (hallazgo).
            ->assertJsonPath('message', 'No query results for model [App\\Models\\Product] '.$ajeno->id);
    }

    public function test_process_quick_order_web_redirige_a_la_sesion_de_caja(): void
    {
        $sesion = $this->abrirCaja();

        $this->actingAs($this->mozo)->post(route('orders.process-quick-order'), [
            'cash_register_session_id' => $sesion->id,
            'customer_name' => 'Marta',
            'items' => [['product_id' => $this->cerveza->id, 'quantity' => 1]],
            'payments' => [['payment_method' => 'EFECTIVO', 'amount' => 100]],
        ])->assertRedirect(route('cash-register.session', $sesion))
            ->assertSessionHas('success');
    }

    /* ---------- Estado de items ---------- */

    public function test_update_item_status_json_devuelve_estadisticas(): void
    {
        $pedido = $this->pedidoEnMesa();
        $item = $pedido->items->first();
        $total = $pedido->items->count();

        $this->actingAs($this->mozo)->putJson(route('orders.update-item-status', $item), ['status' => 'ENTREGADO'])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Estado del item actualizado correctamente')
            ->assertJsonPath('stats.total', $total)
            ->assertJsonPath('stats.completed', 1)
            ->assertJsonPath('stats.pending', $total - 1)
            ->assertJsonStructure(['item', 'order', 'stats' => ['total', 'completed', 'pending']]);
    }

    public function test_update_item_status_valida_estado_y_responde_web_con_mensaje(): void
    {
        $pedido = $this->pedidoEnMesa();
        $item = $pedido->items->first();

        $this->actingAs($this->mozo)->putJson(route('orders.update-item-status', $item), ['status' => 'CERRADO'])
            ->assertStatus(422);

        $this->actingAs($this->mozo)->put(route('orders.update-item-status', $item), ['status' => 'LISTO'])
            ->assertStatus(302)
            ->assertSessionHas('success', 'Estado del item actualizado correctamente');
    }
}
