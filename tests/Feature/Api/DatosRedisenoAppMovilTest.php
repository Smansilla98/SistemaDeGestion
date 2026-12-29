<?php

use App\Models\Order;
use App\Models\Restaurant;
use App\Models\Table;
use App\Models\TableSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

/*
 * Datos que pide el rediseño de la app móvil: estado de cada mesa (ocupada desde, pide la cuenta,
 * lo consumido), pedidos cobrados y ticket promedio del día, y filtros de fecha y varios estados.
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->restaurant = Restaurant::factory()->create(['is_active' => true]);
    $this->otro = Restaurant::factory()->create(['is_active' => true]);
    User::factory()->create(['restaurant_id' => $this->restaurant->id, 'role' => 'ADMIN',
        'username' => 'admin_redis', 'password' => Hash::make('password123')]);
    $this->token = $this->postJson('/api/auth/login', ['username' => 'admin_redis', 'password' => 'password123'])
        ->json('data.access_token');
    $this->api = fn () => $this->withHeaders(['Authorization' => 'Bearer '.$this->token]);
});

function pedidoDe(Table $mesa, array $datos): Order
{
    return Order::factory()->create(['table_id' => $mesa->id, 'restaurant_id' => $mesa->restaurant_id] + $datos);
}

it('cada mesa trae desde cuándo está ocupada, si pidió la cuenta y lo que lleva consumido', function () {
    $ocupada = Table::factory()->create(['restaurant_id' => $this->restaurant->id, 'status' => 'OCUPADA']);
    $libre = Table::factory()->create(['restaurant_id' => $this->restaurant->id, 'status' => 'LIBRE']);
    $sesion = TableSession::create([
        'restaurant_id' => $this->restaurant->id, 'table_id' => $ocupada->id, 'status' => TableSession::STATUS_OPEN,
        'started_at' => now()->subMinutes(45), 'bill_requested_at' => now()->subMinutes(2),
    ]);
    $ocupada->forceFill(['current_session_id' => $sesion->id])->save();
    pedidoDe($ocupada, ['table_session_id' => $sesion->id, 'status' => 'ABIERTO', 'total' => 1500]);
    pedidoDe($ocupada, ['table_session_id' => $sesion->id, 'status' => 'ENTREGADO', 'total' => 2500.5]);
    // Ya cobrado o cancelado: no suma a lo que falta cobrar.
    pedidoDe($ocupada, ['table_session_id' => $sesion->id, 'status' => 'CERRADO', 'total' => 9000]);
    pedidoDe($ocupada, ['table_session_id' => $sesion->id, 'status' => 'CANCELADO', 'total' => 700]);

    $mesas = collect(($this->api)()->getJson('/api/tables')->assertOk()->json('data'))->keyBy('id');

    expect($mesas[$ocupada->id]['occupied_since'])->toBe($sesion->fresh()->started_at->toIso8601String())
        ->and($mesas[$ocupada->id]['bill_requested_at'])->toBe($sesion->fresh()->bill_requested_at->toIso8601String())
        ->and((float) $mesas[$ocupada->id]['open_total'])->toBe(4000.5)
        ->and($mesas[$libre->id]['occupied_since'])->toBeNull()
        ->and($mesas[$libre->id]['bill_requested_at'])->toBeNull()
        ->and($mesas[$libre->id]['open_total'])->toBeNull()
        // Los campos de siempre siguen.
        ->and($mesas[$ocupada->id])->toHaveKeys(['number', 'status', 'sector', 'waiter', 'current_order_id']);
});

it('el resumen trae los pedidos cobrados y el ticket promedio del día, con el mismo criterio que lo vendido', function () {
    $mesa = Table::factory()->create(['restaurant_id' => $this->restaurant->id]);
    pedidoDe($mesa, ['status' => 'CERRADO', 'total' => 1000]);
    pedidoDe($mesa, ['status' => 'CERRADO', 'total' => 2001]);
    pedidoDe($mesa, ['status' => 'ABIERTO', 'total' => 5000]);
    pedidoDe($mesa, ['status' => 'CERRADO', 'total' => 8000, 'created_at' => now()->subDay()]);

    $gestion = ($this->api)()->getJson('/api/dashboard')->assertOk()->json('data.management');

    expect((float) $gestion['ventas_hoy'])->toBe(3001.0)
        ->and($gestion['pedidos_cobrados_hoy'])->toBe(2)
        ->and((float) $gestion['ticket_promedio_hoy'])->toBe(1500.5);
});

it('sin cobros en el día el ticket promedio es cero', function () {
    $gestion = ($this->api)()->getJson('/api/dashboard')->assertOk()->json('data.management');

    expect($gestion['pedidos_cobrados_hoy'])->toBe(0)
        ->and((float) $gestion['ticket_promedio_hoy'])->toBe(0.0);
});

it('los pedidos se filtran por día y por varios estados a la vez', function () {
    $mesa = Table::factory()->create(['restaurant_id' => $this->restaurant->id]);
    $abierto = pedidoDe($mesa, ['status' => 'ABIERTO']);
    $enviado = pedidoDe($mesa, ['status' => 'ENVIADO']);
    pedidoDe($mesa, ['status' => 'CERRADO']);
    pedidoDe($mesa, ['status' => 'ABIERTO', 'created_at' => now()->subDay()]);
    pedidoDe(Table::factory()->create(['restaurant_id' => $this->otro->id]), ['status' => 'ABIERTO']);

    $ids = collect(($this->api)()->getJson('/api/orders?status=ABIERTO,ENVIADO&date='.now()->toDateString())
        ->assertOk()->json('data'))->pluck('id')->sort()->values()->all();

    expect($ids)->toBe(collect([$abierto->id, $enviado->id])->sort()->values()->all());
});

it('un estado solo sigue funcionando como antes', function () {
    $mesa = Table::factory()->create(['restaurant_id' => $this->restaurant->id]);
    $cerrado = pedidoDe($mesa, ['status' => 'CERRADO']);
    pedidoDe($mesa, ['status' => 'ABIERTO']);

    $ids = collect(($this->api)()->getJson('/api/orders?status=CERRADO')->assertOk()->json('data'))->pluck('id')->all();

    expect($ids)->toBe([$cerrado->id]);
});

it('una fecha o un estado mal formados dan 422', function (string $query) {
    ($this->api)()->getJson('/api/orders?'.$query)->assertStatus(422);
})->with([
    'fecha' => 'date=29-12-2026',
    'estado' => 'status=abierto;DROP',
]);

it('el listado de pedidos dice de qué mesa es y quién lo tomó', function () {
    $mesa = Table::factory()->create(['restaurant_id' => $this->restaurant->id, 'number' => 'Patio 7']);
    $mozo = User::factory()->create(['restaurant_id' => $this->restaurant->id, 'role' => 'MOZO', 'name' => 'Ana Ruiz']);
    $conMesa = pedidoDe($mesa, ['user_id' => $mozo->id, 'status' => 'ABIERTO']);
    $sinMesa = pedidoDe($mesa, ['user_id' => $mozo->id, 'status' => 'ABIERTO']);
    $sinMesa->forceFill(['table_id' => null])->save();

    $lista = collect(($this->api)()->getJson('/api/orders')->assertOk()->json('data'))->keyBy('id');

    expect($lista[$conMesa->id]['table'])->toBe('Patio 7')
        ->and($lista[$conMesa->id]['user'])->toBe('Ana Ruiz')
        ->and($lista[$sinMesa->id]['table'])->toBeNull();
});
