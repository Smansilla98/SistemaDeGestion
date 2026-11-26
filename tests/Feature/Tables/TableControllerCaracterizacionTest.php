<?php

namespace Tests\Feature\Tables;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\Sector;
use App\Models\SubsectorItem;
use App\Models\Table;
use App\Models\TableSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Caracterización de TableController: fija códigos HTTP, redirecciones, claves de
 * sesión, mensajes y formas JSON que deben sobrevivir a la partición del controlador.
 */
class TableControllerCaracterizacionTest extends TestCase
{
    use RefreshDatabase;

    private Restaurant $restaurant;

    private Sector $sector;

    private User $admin;

    private User $mozo;

    private User $cajero;

    private Table $mesa;

    private Product $cerveza;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.demo_entry' => false]);

        $this->restaurant = Restaurant::factory()->create(['is_active' => true]);
        $this->sector = Sector::create(['restaurant_id' => $this->restaurant->id, 'name' => 'Salón', 'type' => Sector::TYPE_SECTOR, 'parent_id' => null, 'is_active' => true]);
        $this->admin = User::factory()->create(['restaurant_id' => $this->restaurant->id, 'role' => 'ADMIN', 'is_active' => true]);
        $this->mozo = User::factory()->create(['restaurant_id' => $this->restaurant->id, 'role' => 'MOZO', 'is_active' => true]);
        $this->cajero = User::factory()->create(['restaurant_id' => $this->restaurant->id, 'role' => 'CAJERO', 'is_active' => true]);
        $this->mesa = Table::factory()->create([
            'restaurant_id' => $this->restaurant->id,
            'sector_id' => $this->sector->id,
            'number' => '7',
            'status' => Table::STATUS_LIBRE,
            'capacity' => 4,
        ]);

        $categoria = Category::factory()->create(['restaurant_id' => $this->restaurant->id]);
        $this->cerveza = Product::factory()->create([
            'restaurant_id' => $this->restaurant->id, 'category_id' => $categoria->id, 'name' => 'Cerveza', 'price' => 100, 'type' => 'PRODUCT', 'is_active' => true,
        ]);
    }

    private function ocuparMesa(): void
    {
        $this->actingAs($this->admin)->put(route('tables.update-status', $this->mesa), [
            'status' => 'OCUPADA', 'waiter_id' => $this->mozo->id,
        ])->assertRedirect();
        $this->mesa->refresh();
    }

    /* ---------- ABM de mesas ---------- */

    public function test_store_crea_la_mesa_para_admin_y_valida_el_sector(): void
    {
        $this->actingAs($this->admin)->post(route('tables.store'), [
            'sector_id' => $this->sector->id, 'number' => '99', 'capacity' => 2,
        ])->assertRedirect(route('tables.index'))
            ->assertSessionHas('success', 'Mesa creada exitosamente');

        $this->assertDatabaseHas('tables', ['restaurant_id' => $this->restaurant->id, 'number' => '99', 'status' => 'LIBRE']);

        $this->actingAs($this->admin)->post(route('tables.store'), ['number' => '1', 'capacity' => 2])
            ->assertSessionHasErrors('sector_id');
    }

    public function test_store_y_edit_respetan_la_policy(): void
    {
        $this->actingAs($this->mozo)->post(route('tables.store'), [
            'sector_id' => $this->sector->id, 'number' => '99', 'capacity' => 2,
        ])->assertForbidden();

        $this->actingAs($this->admin)->get(route('tables.edit', $this->mesa))->assertOk();
    }

    public function test_update_cambia_datos_de_la_mesa(): void
    {
        $this->actingAs($this->admin)->put(route('tables.update', $this->mesa), [
            'sector_id' => $this->sector->id, 'number' => '8', 'capacity' => 6, 'status' => 'LIBRE',
        ])->assertRedirect(route('tables.index'))
            ->assertSessionHas('success', 'Mesa actualizada exitosamente');

        $this->assertSame('8', $this->mesa->fresh()->number);
        $this->assertSame(6, $this->mesa->fresh()->capacity);
    }

    public function test_destroy_bloquea_mesa_con_sesion_abierta_y_elimina_mesa_libre(): void
    {
        $this->ocuparMesa();

        $this->actingAs($this->admin)->delete(route('tables.destroy', $this->mesa))
            ->assertSessionHas('error', 'No se puede eliminar una mesa con sesión abierta. Cerrá la sesión primero.');
        $this->assertNotNull(Table::find($this->mesa->id));

        $libre = Table::factory()->create(['restaurant_id' => $this->restaurant->id, 'sector_id' => $this->sector->id, 'status' => Table::STATUS_LIBRE]);
        $this->actingAs($this->admin)->delete(route('tables.destroy', $libre))
            ->assertRedirect(route('tables.index'))
            ->assertSessionHas('success', 'Mesa eliminada exitosamente');
        $this->assertNull(Table::find($libre->id));
    }

    /* ---------- Plano ---------- */

    public function test_update_layout_guarda_posiciones_y_fixtures(): void
    {
        $this->actingAs($this->admin)->postJson(route('tables.update-layout'), [
            'sector_id' => $this->sector->id,
            'tables' => [['id' => $this->mesa->id, 'position_x' => 10, 'position_y' => 20]],
            'fixtures' => [['id' => 'escenario', 'position_x' => 3, 'position_y' => 4]],
        ])->assertOk()
            ->assertExactJson(['success' => true, 'message' => 'Layout actualizado exitosamente']);

        $this->assertSame(10, $this->mesa->fresh()->position_x);
        $this->assertSame(['x' => 3, 'y' => 4], $this->sector->fresh()->layout_config['fixtures']['escenario']);
    }

    /* ---------- Estado de mesa ---------- */

    public function test_update_status_ocupada_exige_mozo_valido_y_abre_sesion(): void
    {
        $ajeno = User::factory()->create(['restaurant_id' => Restaurant::factory()->create()->id, 'role' => 'MOZO', 'is_active' => true]);

        $this->actingAs($this->admin)->put(route('tables.update-status', $this->mesa), [
            'status' => 'OCUPADA', 'waiter_id' => $ajeno->id,
        ])->assertRedirect(route('tables.index'))
            ->assertSessionHas('error', 'El mozo seleccionado no es válido o no pertenece a este restaurante.');

        $this->actingAs($this->admin)->put(route('tables.update-status', $this->mesa), [
            'status' => 'OCUPADA',
        ])->assertSessionHasErrors('waiter_id');

        $this->actingAs($this->admin)->put(route('tables.update-status', $this->mesa), [
            'status' => 'OCUPADA', 'waiter_id' => $this->mozo->id,
        ])->assertRedirect(route('tables.index'))
            ->assertSessionHas('success', 'Estado de mesa actualizado exitosamente');

        $this->mesa->refresh();
        $this->assertSame('OCUPADA', $this->mesa->status);
        $this->assertNotNull($this->mesa->current_session_id);
        $this->assertSame($this->mozo->id, TableSession::find($this->mesa->current_session_id)->waiter_id);
    }

    public function test_update_status_libre_cierra_la_sesion(): void
    {
        $this->ocuparMesa();
        $sesion = $this->mesa->current_session_id;

        $this->actingAs($this->admin)->put(route('tables.update-status', $this->mesa), ['status' => 'LIBRE'])
            ->assertSessionHas('success', 'Estado de mesa actualizado exitosamente');

        $this->mesa->refresh();
        $this->assertSame('LIBRE', $this->mesa->status);
        $this->assertNull($this->mesa->current_session_id);
        $this->assertSame('CERRADA', TableSession::find($sesion)->status);
    }

    /* ---------- Pedidos desde la mesa ---------- */

    public function test_store_order_rechaza_roles_sin_permiso_y_mesa_ajena(): void
    {
        $this->actingAs($this->cajero)->postJson(route('tables.orders.store', $this->mesa), [
            'items' => [['product_id' => $this->cerveza->id, 'quantity' => 1]],
        ])->assertForbidden();

        $ajena = Table::factory()->create(['restaurant_id' => Restaurant::factory()->create()->id, 'status' => Table::STATUS_LIBRE]);
        $this->actingAs($this->mozo)->postJson(route('tables.orders.store', $ajena), [
            'items' => [['product_id' => $this->cerveza->id, 'quantity' => 1]],
        ])->assertStatus(500); // ModelNotFoundException del binding (tabla de otro restaurante) se responde como 500 genérico en JSON (hallazgo)
    }

    public function test_store_order_crea_pedido_y_luego_agrega_items_al_mismo(): void
    {
        $this->actingAs($this->mozo)->postJson(route('tables.orders.store', $this->mesa), [
            'items' => [['product_id' => $this->cerveza->id, 'quantity' => 2]],
        ])->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Pedido creado. Ticket enviado a la impresora.')
            ->assertJsonPath('added_to_existing', false)
            ->assertJsonPath('print_ok', true)
            ->assertJsonStructure(['order_id', 'order_number', 'kitchen_ticket_url', 'comanda_url']);

        $pedido = Order::query()->sole();
        $this->assertSame('OCUPADA', $this->mesa->fresh()->status);

        $this->actingAs($this->mozo)->postJson(route('tables.orders.store', $this->mesa), [
            'items' => [['product_id' => $this->cerveza->id, 'quantity' => 1]],
        ])->assertOk()
            ->assertJsonPath('message', 'Ítem agregado. Se imprimió el ticket del nuevo ítem en cocina.')
            ->assertJsonPath('added_to_existing', true)
            ->assertJsonPath('order_id', $pedido->id)
            ->assertJsonPath('kitchen_ticket_url', null);

        $this->assertSame(1, Order::count());
    }

    public function test_store_order_desde_item_de_subsector_crea_el_pedido(): void
    {
        $subsector = Sector::create([
            'restaurant_id' => $this->restaurant->id, 'name' => 'Barra', 'type' => Sector::TYPE_SUBSECTOR, 'parent_id' => $this->sector->id, 'is_active' => true,
        ]);
        $item = SubsectorItem::create(['subsector_id' => $subsector->id, 'name' => 'Banco 1', 'position' => 1, 'status' => SubsectorItem::STATUS_LIBRE]);

        // Hallazgo fijado: el alta desde un item de subsector falla hoy (500) porque OrderService intenta
        // abrir una sesión de mesa con table_id nulo. Se caracteriza el estado actual, no el deseado.
        $this->actingAs($this->mozo)->postJson(route('tables.subsector-items.orders.store', $item), [
            'items' => [['product_id' => $this->cerveza->id, 'quantity' => 1]],
        ])->assertStatus(500)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'No pudimos abrir el pedido. Reintentá en unos segundos.');

        $this->assertSame(0, Order::count());
    }

    public function test_table_orders_muestra_la_sesion_actual(): void
    {
        $this->ocuparMesa();

        $this->actingAs($this->mozo)->get(route('tables.orders', $this->mesa))
            ->assertOk()
            ->assertViewHas('orders', fn ($orders) => $orders->count() === 0);
    }

    /* ---------- Cobro y cierre ---------- */

    public function test_show_close_table_redirige_si_la_mesa_no_esta_ocupada(): void
    {
        $this->actingAs($this->mozo)->get(route('tables.show-close', $this->mesa))
            ->assertRedirect()
            ->assertSessionHas('error', 'La mesa no está ocupada');
    }

    public function test_show_close_table_muestra_el_cobro_con_pedidos_abiertos(): void
    {
        $this->ocuparMesa();
        $this->actingAs($this->mozo)->postJson(route('tables.orders.store', $this->mesa), [
            'items' => [['product_id' => $this->cerveza->id, 'quantity' => 2]],
        ])->assertOk();

        $this->actingAs($this->mozo)->get(route('tables.show-close', $this->mesa))
            ->assertOk()
            ->assertViewIs('tables.close-payment')
            ->assertViewHas('totalAmount', fn ($v) => (float) $v === 200.0)
            ->assertViewHas('activeOrders', fn ($orders) => $orders->count() === 1);
    }

    public function test_process_payment_json_sin_mesa_ocupada_responde_422(): void
    {
        $this->actingAs($this->mozo)->postJson(route('tables.process-payment', $this->mesa), [
            'payments' => [['payment_method' => 'EFECTIVO', 'amount' => 10]],
        ])->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'La mesa no está ocupada');
    }

    public function test_process_payment_json_valida_pagos(): void
    {
        $this->ocuparMesa();

        $this->actingAs($this->mozo)->postJson(route('tables.process-payment', $this->mesa), [])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Error de validación')
            ->assertJsonStructure(['errors' => ['payments']]);
    }

    public function test_close_table_redirige_al_flujo_de_cobro(): void
    {
        $this->actingAs($this->mozo)->post(route('tables.close', $this->mesa))
            ->assertRedirect(route('tables.show-close', $this->mesa));
    }

    public function test_close_summary_y_recibo_consolidado_responden_ok(): void
    {
        $this->actingAs($this->mozo)->get(route('tables.close-summary', $this->mesa))
            ->assertOk()
            ->assertViewIs('tables.close-summary');

        $this->actingAs($this->mozo)->get(route('tables.consolidated-receipt', $this->mesa))
            ->assertOk()
            ->assertViewIs('tables.consolidated-receipt')
            ->assertViewHas('totalAmount', 0);
    }

    public function test_recibos_imprimibles_responden_pdf_y_vista_automatica(): void
    {
        $this->actingAs($this->mozo)->get(route('tables.print-consolidated-receipt', $this->mesa))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->actingAs($this->mozo)->get(route('tables.print-consolidated-receipt-auto', $this->mesa))
            ->assertOk()
            ->assertViewIs('tables.print-consolidated-receipt-auto');
    }
}
