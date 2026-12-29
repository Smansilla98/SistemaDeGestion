<?php

use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\CashRegisterSession;
use App\Models\Contact;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\Stock;
use App\Models\StockMovement;
use App\Models\Table;
use App\Models\TableSession;
use App\Models\User;
use App\Models\Workshop;
use App\Services\CashRegisterService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

require_once __DIR__.'/../Community/helpers.php';

/*
 * Backend de la app móvil v2 en Patuka: lo que no cubren los tests portados de Conurbania.
 * Permisos por config/rbac.php (Patuka no usa Capabilities), aislamiento por organización e
 * idempotencia en caja y stock.
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.demo_entry' => false]);
    $this->org = Restaurant::factory()->create(['is_active' => true]);
    foreach (['ADMIN' => 'admin_pk', 'MOZO' => 'mozo_pk', 'COCINA' => 'cocina_pk', 'SUPERVISOR' => 'super_pk', 'ALUMNO' => 'alumno_pk'] as $rol => $usuario) {
        User::factory()->create(['restaurant_id' => $this->org->id, 'role' => $rol, 'username' => $usuario,
            'password' => Hash::make('password123'), 'is_active' => true]);
    }
    $this->caja = CashRegister::factory()->create(['restaurant_id' => $this->org->id]);
    $this->producto = Product::factory()->create(['restaurant_id' => $this->org->id, 'price' => 1000, 'has_stock' => false, 'is_active' => true]);
});

function patukaToken(object $test, string $usuario): string
{
    return (string) $test->postJson('/api/auth/login', ['username' => $usuario, 'password' => 'password123'])->json('data.access_token');
}

function patukaApi(object $test, string $usuario, array $headers = []): object
{
    $test->flushHeaders();

    return $test->withHeaders(['Authorization' => 'Bearer '.patukaToken($test, $usuario)] + $headers);
}

function patukaCajaAbierta(object $test): CashRegisterSession
{
    return CashRegisterSession::create([
        'restaurant_id' => $test->org->id, 'cash_register_id' => $test->caja->id,
        'user_id' => User::where('username', 'admin_pk')->value('id'), 'initial_amount' => 1000, 'status' => 'ABIERTA', 'opened_at' => now(),
    ]);
}

it('auth/me informa los permisos nuevos de rbac.php para la app', function () {
    $mozo = patukaApi($this, 'mozo_pk')->getJson('/api/auth/me')->assertOk()->json('data.permissions');
    expect($mozo)->toContain('tables.pay')->toContain('cash.write')->not->toContain('stock.reset');

    $supervisor = patukaApi($this, 'super_pk')->getJson('/api/auth/me')->json('data.permissions');
    expect($supervisor)->toContain('tables.pay')->not->toContain('cash.write');

    $alumno = patukaApi($this, 'alumno_pk')->getJson('/api/auth/me')->json('data.permissions');
    expect($alumno)->not->toContain('tables.pay')->not->toContain('contacts.read')->not->toContain('workshops.write');
});

it('el mozo cobra una mesa desde la app (tables.pay) y el vuelto queda fuera de la caja', function () {
    $sesion = patukaCajaAbierta($this);
    $mozo = User::where('username', 'mozo_pk')->first();
    $mesa = Table::factory()->create(['restaurant_id' => $this->org->id, 'status' => 'OCUPADA']);
    $sesionMesa = TableSession::create(['restaurant_id' => $this->org->id, 'table_id' => $mesa->id,
        'waiter_id' => $mozo->id, 'started_at' => now(), 'status' => 'ABIERTA']);
    $mesa->update(['current_session_id' => $sesionMesa->id]);
    Order::factory()->create(['restaurant_id' => $this->org->id, 'table_id' => $mesa->id, 'table_session_id' => $sesionMesa->id,
        'user_id' => $mozo->id, 'subtotal' => 1500, 'discount' => 0, 'total' => 1500, 'status' => 'ENTREGADO']);

    patukaApi($this, 'mozo_pk', ['Idempotency-Key' => 'cobro-mesa-1'])->postJson("/api/tables/{$mesa->id}/pay", [
        'payments' => [['payment_method' => 'EFECTIVO', 'amount' => 2000]],
    ])->assertOk()->assertJsonPath('data.change', 500);

    expect((float) Payment::sole()->amount)->toBe(1500.0)
        ->and((float) Payment::sole()->tendered_amount)->toBe(2000.0)
        ->and(app(CashRegisterService::class)->calculateExpectedAmount($sesion->fresh()))->toBe(2500.0);
});

it('rechaza Mercado Pago: Patuka sólo acepta los medios configurables de la web', function () {
    patukaCajaAbierta($this);
    patukaApi($this, 'mozo_pk')->postJson('/api/quick-orders', [
        'customer_name' => 'Barra', 'items' => [['product_id' => $this->producto->id, 'quantity' => 1]],
        'payments' => [['payment_method' => 'MERCADOPAGO', 'amount' => 1000]],
    ])->assertStatus(422)->assertJsonValidationErrors('payments.0.payment_method');

    patukaApi($this, 'mozo_pk')->postJson('/api/quick-orders', [
        'customer_name' => 'Barra', 'items' => [['product_id' => $this->producto->id, 'quantity' => 1]],
        'payments' => [['payment_method' => 'QR', 'amount' => 1000]],
    ])->assertStatus(201);
});

it('la cocina no puede cobrar ni hacer ventas rápidas', function () {
    patukaCajaAbierta($this);
    patukaApi($this, 'cocina_pk')->postJson('/api/quick-orders', [
        'customer_name' => 'Barra', 'items' => [['product_id' => $this->producto->id, 'quantity' => 1]],
        'payments' => [['payment_method' => 'EFECTIVO', 'amount' => 1000]],
    ])->assertForbidden();

    $pedido = Order::factory()->create(['restaurant_id' => $this->org->id, 'table_id' => null, 'total' => 1000, 'status' => 'ENTREGADO']);
    patukaApi($this, 'cocina_pk')->postJson("/api/orders/{$pedido->id}/payments", ['payment_method' => 'EFECTIVO', 'amount' => 1000])->assertForbidden();
});

it('no se cobra un pedido de otra organización', function () {
    patukaCajaAbierta($this);
    $otra = Restaurant::factory()->create(['is_active' => true]);
    $ajeno = Order::factory()->create(['restaurant_id' => $otra->id, 'table_id' => null, 'total' => 1000, 'status' => 'ENTREGADO']);

    patukaApi($this, 'admin_pk')->postJson("/api/orders/{$ajeno->id}/payments", ['payment_method' => 'EFECTIVO', 'amount' => 1000])->assertNotFound();
    expect(Payment::count())->toBe(0);
});

it('la venta rápida va a la caja abierta del propio local, nunca a la de otro', function () {
    $otra = Restaurant::factory()->create(['is_active' => true]);
    $cajaAjena = CashRegisterSession::create([
        'restaurant_id' => $otra->id, 'cash_register_id' => CashRegister::factory()->create(['restaurant_id' => $otra->id])->id,
        'user_id' => User::where('username', 'admin_pk')->value('id'), 'initial_amount' => 0, 'status' => 'ABIERTA', 'opened_at' => now(),
    ]);

    patukaApi($this, 'mozo_pk')->postJson('/api/quick-orders', [
        'cash_register_session_id' => $cajaAjena->id,
        'customer_name' => 'Barra', 'items' => [['product_id' => $this->producto->id, 'quantity' => 1]],
        'payments' => [['payment_method' => 'EFECTIVO', 'amount' => 1000]],
    ])->assertStatus(422)->assertJsonPath('code', 'NO_OPEN_CASH');

    expect(Payment::count())->toBe(0);
});

it('abrir caja, movimientos de caja y de stock no se duplican con la misma Idempotency-Key', function () {
    $admin = fn (string $clave) => patukaApi($this, 'admin_pk', ['Idempotency-Key' => $clave]);

    $admin('abrir-1')->postJson("/api/cash/registers/{$this->caja->id}/open", ['initial_amount' => 500])->assertSuccessful();
    $admin('abrir-1')->postJson("/api/cash/registers/{$this->caja->id}/open", ['initial_amount' => 500])
        ->assertSuccessful()->assertHeader('Idempotent-Replayed', 'true');
    expect(CashRegisterSession::where('restaurant_id', $this->org->id)->count())->toBe(1);

    $mov = ['type' => 'EGRESO', 'amount' => 200, 'description' => 'Hielo', 'payment_method' => 'EFECTIVO'];
    $admin('mov-1')->postJson('/api/cash/movements', $mov)->assertSuccessful();
    $admin('mov-1')->postJson('/api/cash/movements', $mov)->assertSuccessful();
    expect(CashMovement::count())->toBe(1);

    $insumo = Product::factory()->create(['restaurant_id' => $this->org->id, 'type' => 'PRODUCT', 'has_stock' => true, 'is_active' => true]);
    Stock::create(['restaurant_id' => $this->org->id, 'product_id' => $insumo->id, 'quantity' => 5]);
    $stock = ['product_id' => $insumo->id, 'type' => 'ENTRADA', 'quantity' => 3, 'reason' => 'Compra'];
    $admin('stock-1')->postJson('/api/stock/movements', $stock)->assertSuccessful();
    $admin('stock-1')->postJson('/api/stock/movements', $stock)->assertSuccessful();
    expect(StockMovement::where('product_id', $insumo->id)->count())->toBe(1)
        ->and(Stock::where('product_id', $insumo->id)->value('quantity'))->toBe(8);
});

it('la misma Idempotency-Key en otra organización es otra operación', function () {
    $otra = Restaurant::factory()->create(['is_active' => true]);
    User::factory()->create(['restaurant_id' => $otra->id, 'role' => 'ADMIN', 'username' => 'admin_otra', 'password' => Hash::make('password123')]);
    CashRegisterSession::create(['restaurant_id' => $otra->id, 'cash_register_id' => CashRegister::factory()->create(['restaurant_id' => $otra->id])->id,
        'user_id' => User::where('username', 'admin_otra')->value('id'), 'initial_amount' => 0, 'status' => 'ABIERTA', 'opened_at' => now()]);
    patukaCajaAbierta($this);

    $mov = ['type' => 'INGRESO', 'amount' => 100, 'description' => 'Cambio'];
    patukaApi($this, 'admin_pk', ['Idempotency-Key' => 'misma'])->postJson('/api/cash/movements', $mov)->assertSuccessful();
    patukaApi($this, 'admin_otra', ['Idempotency-Key' => 'misma'])->postJson('/api/cash/movements', $mov)
        ->assertSuccessful()->assertHeaderMissing('Idempotent-Replayed');

    expect(CashMovement::count())->toBe(2)
        ->and(DB::table('idempotency_keys')->count())->toBe(2);
});

it('el conteo de stock no toca productos de otra organización', function () {
    $otra = Restaurant::factory()->create(['is_active' => true]);
    $ajeno = Product::factory()->create(['restaurant_id' => $otra->id, 'has_stock' => true, 'is_active' => true]);
    Stock::create(['restaurant_id' => $otra->id, 'product_id' => $ajeno->id, 'quantity' => 9]);

    patukaApi($this, 'admin_pk')->postJson('/api/stock/conteo', ['contados' => [$ajeno->id => 1]])->assertNotFound();
    expect(Stock::where('product_id', $ajeno->id)->value('quantity'))->toBe(9);

    patukaApi($this, 'admin_pk')->getJson('/api/stock/conteo')->assertOk()
        ->assertJsonMissing(['id' => $ajeno->id]);
});

it('marcar el último ítem listo desde la cocina avisa al salón', function () {
    $mozo = User::where('username', 'mozo_pk')->first();
    $pedido = Order::factory()->create(['restaurant_id' => $this->org->id, 'table_id' => null, 'user_id' => $mozo->id, 'status' => 'EN_PREPARACION']);
    $item = OrderItem::create(['order_id' => $pedido->id, 'product_id' => $this->producto->id, 'quantity' => 1,
        'unit_price' => 1000, 'subtotal' => 1000, 'status' => 'EN_PREPARACION']);

    patukaApi($this, 'cocina_pk')->postJson("/api/kitchen/items/{$item->id}/status", ['status' => 'LISTO'])->assertOk();

    expect($pedido->fresh()->status)->toBe('LISTO')
        ->and(DB::table('notifications')->where('notifiable_id', $mozo->id)->count())->toBeGreaterThan(0);
});

it('exporta pedidos a Excel para reportes; el mozo no puede', function () {
    patukaApi($this, 'admin_pk')->get('/api/reports/orders/export?from='.now()->subDay()->toDateString().'&to='.now()->toDateString())
        ->assertOk()->assertHeader('content-disposition');
    patukaApi($this, 'mozo_pk')->getJson('/api/reports/orders/export')->assertForbidden();
});

it('contactos: coordinación y marketing según rbac.php, con el módulo licenciado', function () {
    $org = communityOrg();
    orgUser($org, 'COORDINADOR', ['username' => 'coord_pk']);
    orgUser($org, 'PROFESOR', ['username' => 'profe_pk']);
    Contact::create(['restaurant_id' => $org->id, 'name' => 'Lucía', 'kind' => 'ALUMNO', 'is_active' => true]);

    patukaApi($this, 'coord_pk')->getJson('/api/contacts')->assertOk()->assertJsonPath('data.meta.total', 1);
    patukaApi($this, 'coord_pk')->deleteJson('/api/contacts/'.Contact::value('id'))->assertForbidden();
    patukaApi($this, 'profe_pk')->getJson('/api/contacts')->assertForbidden();

    // Sin el módulo licenciado, ni el admin entra.
    $sinModulo = communityOrg(false);
    orgUser($sinModulo, 'ADMIN', ['username' => 'admin_sin_contactos']);
    patukaApi($this, 'admin_sin_contactos')->getJson('/api/contacts')->assertForbidden();
});

it('inscripciones: la coordinación inscribe y el profesor no; nada cruza organizaciones', function () {
    $org = communityOrg();
    orgUser($org, 'COORDINADOR', ['username' => 'coord_tl']);
    orgUser($org, 'PROFESOR', ['username' => 'profe_tl']);
    $taller = Workshop::withoutGlobalScopes()->create(['restaurant_id' => $org->id, 'name' => 'Cerámica', 'capacity' => 1, 'status' => 'ABIERTO']);

    patukaApi($this, 'coord_tl')->postJson("/api/workshops/{$taller->id}/enrollments", ['new_name' => 'Ana'])->assertStatus(201);
    patukaApi($this, 'coord_tl')->postJson("/api/workshops/{$taller->id}/enrollments", ['new_name' => 'Beto'])
        ->assertStatus(201)->assertJsonPath('data.status', 'EN_ESPERA');
    patukaApi($this, 'profe_tl')->postJson("/api/workshops/{$taller->id}/enrollments", ['new_name' => 'Caro'])->assertForbidden();

    $otra = communityOrg();
    $ajeno = Workshop::withoutGlobalScopes()->create(['restaurant_id' => $otra->id, 'name' => 'Ajeno', 'status' => 'ABIERTO']);
    patukaApi($this, 'coord_tl')->getJson("/api/workshops/{$ajeno->id}/enrollments")->assertNotFound();
});

it('los GET de la API responden 304 con If-None-Match y el formato 2 es opcional', function () {
    $primera = patukaApi($this, 'admin_pk')->getJson('/api/products')->assertOk();
    $etag = $primera->headers->get('ETag');
    expect($etag)->not->toBeNull();

    patukaApi($this, 'admin_pk', ['If-None-Match' => $etag])->getJson('/api/products')->assertStatus(304);
    patukaApi($this, 'admin_pk', ['X-Api-Format' => '2'])->getJson('/api/products')->assertOk()->assertHeader('X-Api-Format', '2');
});
