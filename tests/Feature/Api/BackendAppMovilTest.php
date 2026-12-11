<?php

use App\Models\CashRegister;
use App\Models\CashRegisterSession;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\Table;
use App\Models\TableSession;
use App\Models\User;
use App\Services\Cash\PaymentChange;
use App\Services\CashRegisterService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/*
 * Cambios de backend para la app móvil (Patuka): límite por usuario, alta cerrada,
 * pedidos sin duplicados, vuelto sólo en efectivo, aviso "listo", ETag y formato v2.
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->restaurant = Restaurant::factory()->create(['is_active' => true]);
    $this->mozo = User::factory()->create(['restaurant_id' => $this->restaurant->id, 'role' => 'MOZO',
        'username' => 'mozo_app', 'password' => Hash::make('password123')]);
    $this->admin = User::factory()->create(['restaurant_id' => $this->restaurant->id, 'role' => 'ADMIN',
        'username' => 'admin_app', 'password' => Hash::make('password123')]);
    $this->sesion = CashRegisterSession::create([
        'restaurant_id' => $this->restaurant->id, 'cash_register_id' => CashRegister::factory()->create(['restaurant_id' => $this->restaurant->id])->id,
        'user_id' => $this->admin->id, 'initial_amount' => 5000, 'status' => 'ABIERTA', 'opened_at' => now(),
    ]);
    $this->producto = Product::factory()->create(['restaurant_id' => $this->restaurant->id, 'price' => 500, 'has_stock' => false]);
});

function movilToken(object $test, string $usuario = 'mozo_app'): string
{
    return $test->postJson('/api/auth/login', ['username' => $usuario, 'password' => 'password123'])->json('data.access_token');
}

function movilConToken(object $test, string $token, array $extra = []): object
{
    return $test->withHeaders(['Authorization' => 'Bearer '.$token] + $extra);
}

it('el límite de pedidos es por usuario: varios dispositivos del mismo Wi-Fi no se bloquean entre sí', function () {
    $mozo = movilToken($this);
    $admin = movilToken($this, 'admin_app');

    // Antes, 60 pedidos por minuto por IP para todo el local.
    for ($i = 0; $i < 70; $i++) {
        movilConToken($this, $mozo)->getJson('/api/auth/me')->assertOk();
    }
    movilConToken($this, $admin)->getJson('/api/auth/me')->assertOk();
});

it('al pasarse del límite responde 429 con Retry-After', function () {
    $mozo = movilToken($this);
    $respuesta = null;
    for ($i = 0; $i < 125; $i++) {
        $respuesta = movilConToken($this, $mozo)->getJson('/api/auth/me');
        if ($respuesta->status() === 429) {
            break;
        }
    }

    $respuesta->assertStatus(429)->assertJsonPath('code', 'TOO_MANY_REQUESTS');
    expect($respuesta->headers->get('Retry-After'))->not->toBeNull();
});

it('el alta pública por API está bloqueada', function () {
    $this->postJson('/api/auth/register', [
        'name' => 'Intruso', 'username' => 'intruso', 'password' => 'password123', 'password_confirmation' => 'password123',
    ])->assertStatus(403)->assertJsonPath('code', 'REGISTER_DISABLED');

    expect(User::where('username', 'intruso')->exists())->toBeFalse();
});

it('crear un pedido con la misma Idempotency-Key no lo duplica, aunque sea una UUID', function () {
    $token = movilToken($this);
    $clave = '6f1c2d3e-4b5a-4c7d-8e9f-0a1b2c3d4e5f';
    $cuerpo = ['customer_name' => 'Barra', 'items' => [['product_id' => $this->producto->id, 'quantity' => 1]]];

    $primera = movilConToken($this, $token, ['Idempotency-Key' => $clave])->postJson('/api/orders', $cuerpo);
    $segunda = movilConToken($this, $token, ['Idempotency-Key' => $clave])->postJson('/api/orders', $cuerpo);

    $primera->assertSuccessful();
    $segunda->assertSuccessful();
    expect($segunda->headers->get('Idempotent-Replayed'))->toBe('true')
        ->and(Order::where('restaurant_id', $this->restaurant->id)->count())->toBe(1);

    // La app vieja manda la clave en el cuerpo: una UUID ya no rompe (antes, 422).
    $this->flushHeaders();
    movilConToken($this, $token)->postJson('/api/orders', $cuerpo + ['idempotency_key' => 'otra-'.$clave])->assertSuccessful();
    movilConToken($this, $token)->postJson('/api/orders', $cuerpo + ['idempotency_key' => 'otra-'.$clave])->assertSuccessful();
    expect(Order::where('restaurant_id', $this->restaurant->id)->count())->toBe(2);
});

it('el vuelto sale del efectivo: en caja queda lo cobrado y el comprobante conserva lo entregado', function () {
    $mesa = Table::factory()->create(['restaurant_id' => $this->restaurant->id, 'status' => 'OCUPADA']);
    $sesionMesa = TableSession::create(['restaurant_id' => $this->restaurant->id, 'table_id' => $mesa->id,
        'waiter_id' => $this->mozo->id, 'started_at' => now(), 'status' => 'ABIERTA']);
    $mesa->update(['current_session_id' => $sesionMesa->id]);
    Order::factory()->create(['restaurant_id' => $this->restaurant->id, 'table_id' => $mesa->id, 'table_session_id' => $sesionMesa->id,
        'user_id' => $this->mozo->id, 'subtotal' => 16500, 'discount' => 0, 'total' => 16500, 'status' => 'ENTREGADO']);

    movilConToken($this, movilToken($this))->postJson("/api/tables/{$mesa->id}/pay", [
        'payments' => [
            ['payment_method' => 'TRANSFERENCIA', 'amount' => 6500, 'operation_number' => 'MP-123'],
            ['payment_method' => 'EFECTIVO', 'amount' => 12000],
        ],
    ])->assertOk()->assertJsonPath('data.change', 2000);

    $efectivo = Payment::where('payment_method', 'EFECTIVO')->sole();
    $mp = Payment::where('payment_method', 'TRANSFERENCIA')->sole();
    expect((float) $efectivo->amount)->toBe(10000.0)
        ->and((float) $efectivo->tendered_amount)->toBe(12000.0)
        ->and($efectivo->entregado)->toBe(12000.0)
        ->and($mp->operation_number)->toBe('MP-123')
        ->and($mp->tendered_amount)->toBeNull();

    // Esperado por medio: el efectivo es fondo + lo que quedó (sin el vuelto); la transferencia aparte.
    $esperados = app(CashRegisterService::class)->esperadosPorMedio($this->sesion->fresh());
    expect($esperados['EFECTIVO'])->toBe(15000.0)
        ->and($esperados['TRANSFERENCIA'])->toBe(6500.0);
});

it('no da vuelto de pagos con tarjeta, transferencia o Mercado Pago', function () {
    expect(fn () => PaymentChange::aplicar([
        ['payment_method' => 'DEBITO', 'amount' => 1200],
    ], 1000))->toThrow(DomainException::class);

    $r = PaymentChange::aplicar([
        ['payment_method' => 'EFECTIVO', 'amount' => 300],
        ['payment_method' => 'CREDITO', 'amount' => 1000],
    ], 1000);
    // El efectivo se devuelve entero: no queda registrado; la tarjeta cubre el total.
    expect($r['change'])->toBe(300.0)
        ->and($r['payments'])->toHaveCount(1)
        ->and($r['payments'][0]['payment_method'])->toBe('CREDITO');
});

it('la venta rápida por API también guarda lo aplicado y no infla la caja', function () {
    movilConToken($this, movilToken($this))->postJson('/api/quick-orders', [
        'customer_name' => 'Juan', 'items' => [['product_id' => $this->producto->id, 'quantity' => 2]],
        'payments' => [['payment_method' => 'EFECTIVO', 'amount' => 1500]],
    ], )->assertStatus(201)->assertJsonPath('data.change', 500);

    $pago = Payment::sole();
    expect((float) $pago->amount)->toBe(1000.0)->and((float) $pago->tendered_amount)->toBe(1500.0);
});

it('marcar un pedido LISTO desde la API avisa al salón', function () {
    $pedido = Order::factory()->create(['restaurant_id' => $this->restaurant->id, 'table_id' => null,
        'user_id' => $this->mozo->id, 'status' => 'EN_PREPARACION']);

    movilConToken($this, movilToken($this, 'admin_app'))->postJson("/api/orders/{$pedido->id}/transition", ['status' => 'LISTO'])->assertOk();

    expect(DB::table('notifications')->where('notifiable_id', $this->mozo->id)->count())->toBeGreaterThan(0);
});

it('los GET devuelven ETag y 304 cuando nada cambió', function () {
    $token = movilToken($this);
    $primera = movilConToken($this, $token)->getJson('/api/auth/me')->assertOk();
    $etag = $primera->headers->get('ETag');
    expect($etag)->not->toBeNull();

    movilConToken($this, $token, ['If-None-Match' => $etag])->getJson('/api/auth/me')->assertStatus(304);
});

it('con X-Api-Format: 2 las fechas salen en ISO con zona y payment_breakdown siempre es objeto', function () {
    $token = movilToken($this, 'admin_app');

    $v1 = movilConToken($this, $token)->getJson('/api/cash/summary')->assertOk();
    $v2 = movilConToken($this, $token, ['X-Api-Format' => '2'])->getJson('/api/cash/summary')->assertOk();

    expect($v2->headers->get('X-Api-Format'))->toBe('2')
        ->and($v2->getContent())->toContain('"payment_breakdown":{}')
        ->and($v1->getContent())->not->toContain('"payment_breakdown":{}');

    preg_match_all('/"(\d{4}-\d{2}-\d{2}[ T][^"]+)"/', $v2->getContent(), $fechas);
    foreach ($fechas[1] as $fecha) {
        expect($fecha)->toMatch('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/');
    }
});
