<?php

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Printer;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\Sector;
use App\Models\SubsectorItem;
use App\Models\Table;
use App\Models\TableSession;
use App\Models\User;
use App\Services\PrintService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.demo_entry' => false]);
    $this->r = Restaurant::factory()->create(['is_active' => true]);
    $this->salon = Sector::factory()->create(['restaurant_id' => $this->r->id, 'type' => 'SECTOR', 'parent_id' => null]);
    $this->mozo = User::factory()->create(['restaurant_id' => $this->r->id, 'role' => 'MOZO']);
    $this->mesa = Table::factory()->create(['restaurant_id' => $this->r->id, 'sector_id' => $this->salon->id, 'number' => '8', 'status' => 'LIBRE']);
    $this->papas = Product::factory()->create(['restaurant_id' => $this->r->id, 'price' => 14000, 'has_stock' => false, 'is_active' => true]);
    $this->pedido = fn (string $clave, array $extra = []) => array_merge([
        'send_to_kitchen' => false, 'idempotency_key' => $clave,
        'items' => [['product_id' => $this->papas->id, 'quantity' => 2]],
    ], $extra);
    $this->enviar = fn (string $url, string $clave, array $extra = []) => $this->actingAs($this->mozo)
        ->postJson($url, ($this->pedido)($clave, $extra), ['Idempotency-Key' => $clave]);
});

it('reintentar el mismo envío no duplica el pedido de la mesa', function () {
    $url = route('tables.orders.store', $this->mesa);
    $primero = ($this->enviar)($url, str_repeat('a', 26))->assertOk()->json('order_id');
    ($this->enviar)($url, str_repeat('a', 26))->assertOk()->assertJson(['order_id' => $primero]);

    expect(Order::count())->toBe(1)->and((int) OrderItem::sum('quantity'))->toBe(2);

    // Otra ronda igual, con clave nueva, sí se suma; y su reintento no.
    ($this->enviar)($url, str_repeat('b', 26))->assertOk()->assertJson(['added_to_existing' => true]);
    ($this->enviar)($url, str_repeat('b', 26))->assertOk();
    expect(Order::count())->toBe(1)->and((int) OrderItem::sum('quantity'))->toBe(4);
});

it('si el servidor se cortó después de guardar, el reintento tampoco duplica', function () {
    $url = route('tables.orders.store', $this->mesa);
    ($this->enviar)($url, str_repeat('a', 26))->assertOk();
    DB::table('idempotency_keys')->delete();
    ($this->enviar)($url, str_repeat('a', 26))->assertOk();

    expect(Order::count())->toBe(1)->and((int) OrderItem::sum('quantity'))->toBe(2);
});

it('un asiento de barra carga cada producto una sola vez', function () {
    $barra = Sector::factory()->create(['restaurant_id' => $this->r->id, 'type' => 'SUBSECTOR', 'parent_id' => $this->salon->id]);
    $asiento = SubsectorItem::create(['subsector_id' => $barra->id, 'name' => 'B1', 'position' => 1, 'status' => 'OCUPADA']);
    $sesion = TableSession::create(['restaurant_id' => $this->r->id, 'table_id' => $this->mesa->id, 'started_at' => now(), 'status' => 'ABIERTA']);
    $asiento->update(['current_session_id' => $sesion->id]);
    $url = route('tables.subsector-items.orders.store', $asiento);
    ($this->enviar)($url, str_repeat('c', 26))->assertOk();
    ($this->enviar)($url, str_repeat('c', 26))->assertOk();

    expect(Order::count())->toBe(1)->and((int) OrderItem::sum('quantity'))->toBe(2);
});

it('si un producto falla al agregar a un pedido abierto, no queda cargada la mitad', function () {
    $url = route('tables.orders.store', $this->mesa);
    ($this->enviar)($url, str_repeat('a', 26))->assertOk();
    $inactivo = Product::factory()->create(['restaurant_id' => $this->r->id, 'price' => 1, 'has_stock' => false, 'is_active' => false]);
    ($this->enviar)($url, str_repeat('d', 26), ['items' => [
        ['product_id' => $this->papas->id, 'quantity' => 1], ['product_id' => $inactivo->id, 'quantity' => 1],
    ]])->assertStatus(422);

    expect((int) OrderItem::sum('quantity'))->toBe(2);
});

it('una impresora que falla no hace fallar el pedido', function () {
    $this->mock(PrintService::class, function ($m) {
        $m->shouldReceive('getPrinterForKitchenTicket')->andReturn(new Printer);
        $m->shouldReceive('printKitchenTicket')->andThrow(new Error('sin extensión'));
        $m->shouldReceive('printItemTicket')->once()->andThrow(new Error('sin extensión'));
    });
    $url = route('tables.orders.store', $this->mesa);
    ($this->enviar)($url, str_repeat('a', 26), ['send_to_kitchen' => true])->assertOk()->assertJson(['success' => true, 'print_ok' => false]);
    $dos = ['product_id' => $this->papas->id, 'quantity' => 1];
    // Con dos ítems, corta en la primera falla: no espera a la impresora una vez por ítem.
    ($this->enviar)($url, str_repeat('b', 26), ['send_to_kitchen' => true, 'items' => [$dos, $dos]])->assertOk()->assertJson(['print_ok' => false]);
});

it('la impresora de red inaccesible corta rápido con un error claro', function () {
    $m = new ReflectionMethod(PrintService::class, 'sendToNetworkPrinter');
    $archivo = tempnam(sys_get_temp_dir(), 'tk');
    file_put_contents($archivo, 'x');
    $inicio = microtime(true);
    expect(fn () => $m->invoke(app(PrintService::class), $archivo, new Printer(['ip_address' => '127.0.0.1', 'port' => 1])))
        ->toThrow(Exception::class, 'No se pudo conectar a 127.0.0.1:1');
    expect(microtime(true) - $inicio)->toBeLessThan(4)->and(file_exists($archivo))->toBeFalse();
});
