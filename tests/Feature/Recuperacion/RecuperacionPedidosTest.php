<?php

use App\Http\Middleware\ResolveActiveRestaurant;
use App\Models\AuditLog;
use App\Models\Order;
use App\Models\OrderStatusChange;
use App\Models\Payment;
use App\Models\Restaurant;
use App\Models\Table;
use App\Models\User;
use App\Services\Recuperacion\RecuperacionPedidosService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->restaurant = Restaurant::factory()->create(['is_active' => true]);
    $this->superadmin = User::factory()->create(['restaurant_id' => $this->restaurant->id, 'role' => User::ROLE_SUPERADMIN]);
    $this->servicio = app(RecuperacionPedidosService::class);
});

afterEach(function () {
    Carbon::setTestNow();
});

/**
 * Historia: 10:00 se abre; 10:30 pasa a ENTREGADO; 11:05 una puesta a punto lo cancela.
 * Hora de referencia: 11:00 (estaba ENTREGADO, hoy está CANCELADO).
 */
function pedidoCanceladoPorPuesta(object $test, array $extra = []): Order
{
    Carbon::setTestNow('2026-12-07 10:00:00');
    $p = Order::factory()->create($extra + ['restaurant_id' => $test->restaurant->id, 'status' => 'ABIERTO', 'table_id' => null, 'customer_name' => 'Ana']);

    Carbon::setTestNow('2026-12-07 10:30:00');
    $p->forceFill(['status' => 'ENTREGADO'])->save();
    OrderStatusChange::query()->create(['order_id' => $p->id, 'from_status' => 'ABIERTO', 'to_status' => 'ENTREGADO', 'created_at' => '2026-12-07 10:30:00']);

    Carbon::setTestNow('2026-12-07 11:05:00');
    $p->forceFill(['status' => 'CANCELADO', 'closed_at' => now()])->save();
    OrderStatusChange::query()->create(['order_id' => $p->id, 'from_status' => 'ENTREGADO', 'to_status' => 'CANCELADO',
        'reason' => 'Puesta a punto #1', 'created_at' => '2026-12-07 11:05:00']);

    return $p->fresh();
}

it('reconstruye el estado que tenía el pedido a la hora elegida', function () {
    $p = pedidoCanceladoPorPuesta($this);

    $filas = $this->servicio->recuperables($this->restaurant->id, Carbon::parse('2026-12-07 11:00:00'));

    expect($filas)->toHaveCount(1)
        ->and($filas[0]['id'])->toBe($p->id)
        ->and($filas[0]['en_t'])->toBe('ENTREGADO')
        ->and($filas[0]['hoy'])->toBe('CANCELADO')
        ->and($filas[0]['motivo'])->toBe('Puesta a punto #1')
        ->and($filas[0]['recuperable'])->toBeTrue();
});

it('no muestra lo que ya estaba cerrado antes de la hora elegida', function () {
    pedidoCanceladoPorPuesta($this);

    // A las 10:45 seguía abierto y ENTREGADO; a las 09:00 todavía no existía.
    expect($this->servicio->recuperables($this->restaurant->id, Carbon::parse('2026-12-07 09:00:00')))->toBeEmpty();
});

it('restaura el pedido al estado de ese momento y deja registro en la historia y en auditoría', function () {
    $p = pedidoCanceladoPorPuesta($this);

    $r = $this->servicio->restaurar($this->restaurant->id, [$p->id], Carbon::parse('2026-12-07 11:00:00'), $this->superadmin);

    expect($r['restaurados'])->toBe([$p->id])->and($r['omitidos'])->toBe([]);
    expect($p->fresh()->status)->toBe('ENTREGADO')->and($p->fresh()->closed_at)->toBeNull();
    expect(OrderStatusChange::query()->where('order_id', $p->id)->where('reason', 'like', 'Recuperación:%')->count())->toBe(1);
    expect(AuditLog::query()->where('auditable_id', $p->id)->where('event', 'order.recuperado')->exists())->toBeTrue();
});

it('no restaura un pedido con pagos registrados', function () {
    $p = pedidoCanceladoPorPuesta($this);
    Payment::query()->create(['restaurant_id' => $this->restaurant->id, 'order_id' => $p->id, 'user_id' => $this->superadmin->id,
        'payment_method' => 'EFECTIVO', 'amount' => 500]);

    $filas = $this->servicio->recuperables($this->restaurant->id, Carbon::parse('2026-12-07 11:00:00'));
    expect($filas[0]['recuperable'])->toBeFalse();

    $r = $this->servicio->restaurar($this->restaurant->id, [$p->id], Carbon::parse('2026-12-07 11:00:00'), $this->superadmin);
    expect($r['restaurados'])->toBe([])->and($r['omitidos'][0]['motivo'])->toContain('pagos');
    expect($p->fresh()->status)->toBe('CANCELADO');
});

it('no pisa una mesa que ya tiene otro pedido abierto', function () {
    $mesa = Table::factory()->create(['restaurant_id' => $this->restaurant->id]);
    $p = pedidoCanceladoPorPuesta($this, ['table_id' => $mesa->id]);
    Order::factory()->create(['restaurant_id' => $this->restaurant->id, 'table_id' => $mesa->id, 'status' => 'ABIERTO']);

    $r = $this->servicio->restaurar($this->restaurant->id, [$p->id], Carbon::parse('2026-12-07 11:00:00'), $this->superadmin);
    expect($r['restaurados'])->toBe([])->and($r['omitidos'][0]['motivo'])->toContain('mesa');
    expect($p->fresh()->status)->toBe('CANCELADO');
});

it('no restaura un id que no figura como recuperable para esa hora', function () {
    $ajeno = Order::factory()->create(['restaurant_id' => $this->restaurant->id, 'status' => 'ABIERTO']);

    $r = $this->servicio->restaurar($this->restaurant->id, [$ajeno->id], Carbon::parse('2026-12-07 11:00:00'), $this->superadmin);
    expect($r['restaurados'])->toBe([])->and($ajeno->fresh()->status)->toBe('ABIERTO');
});

it('sólo el superadmin ve la pantalla de recuperación', function () {
    $admin = User::factory()->create(['restaurant_id' => $this->restaurant->id, 'role' => User::ROLE_ADMIN]);

    $this->actingAs($admin)->get(route('recuperacion.index'))->assertForbidden();
    // El superadmin ve varias sucursales: como en la web, elige una antes de entrar.
    $this->actingAs($this->superadmin)
        ->withSession([ResolveActiveRestaurant::SESSION_KEY => $this->restaurant->id])
        ->get(route('recuperacion.index', ['restaurant_id' => $this->restaurant->id, 'at' => '2026-12-07T11:00']))
        ->assertOk()->assertSee('Recuperar pedidos a un momento');
});
