<?php

use App\Http\Middleware\ResolveActiveRestaurant;
use App\Models\Order;
use App\Models\Restaurant;
use App\Models\Sector;
use App\Models\Table;
use App\Models\TableSession;
use App\Models\User;
use App\Services\Tables\MozoFloorService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->restaurant = Restaurant::factory()->create();
    $this->mozo = User::factory()->create(['role' => 'MOZO', 'restaurant_id' => $this->restaurant->id]);
    $this->sector = Sector::factory()->create(['restaurant_id' => $this->restaurant->id]);
    $this->sesion = fn () => ['restaurant_id' => $this->restaurant->id];
});

function mesaCon(array $datos): Table
{
    return Table::factory()->create($datos + ['restaurant_id' => test()->restaurant->id, 'sector_id' => test()->sector->id]);
}

function sesionEn(Table $mesa, array $datos = []): TableSession
{
    $sesion = TableSession::create($datos + [
        'restaurant_id' => $mesa->restaurant_id,
        'table_id' => $mesa->id,
        'waiter_id' => test()->mozo->id,
        'opened_by_user_id' => test()->mozo->id,
        'started_at' => now()->subMinutes(30),
        'status' => 'ABIERTA',
    ]);
    $mesa->update(['status' => 'OCUPADA', 'current_session_id' => $sesion->id]);

    return $sesion;
}

it('ordena las mesas por urgencia: listo, cuenta pedida, consumo más antiguo, reservada, libre', function () {
    $libre = mesaCon(['number' => '1', 'status' => 'LIBRE']);
    $reservada = mesaCon(['number' => '2', 'status' => 'RESERVADA']);
    $antigua = mesaCon(['number' => '3', 'status' => 'LIBRE']);
    sesionEn($antigua, ['started_at' => now()->subMinutes(90)]);
    $reciente = mesaCon(['number' => '4', 'status' => 'LIBRE']);
    sesionEn($reciente, ['started_at' => now()->subMinutes(5)]);
    $cuenta = mesaCon(['number' => '5', 'status' => 'LIBRE']);
    sesionEn($cuenta, ['bill_requested_at' => now()]);
    $listo = mesaCon(['number' => '6', 'status' => 'LIBRE']);
    $sesionListo = sesionEn($listo);
    Order::factory()->create(['restaurant_id' => $this->restaurant->id, 'table_id' => $listo->id, 'status' => Order::STATUS_LISTO]);
    $listo->update(['current_order_id' => Order::where('table_id', $listo->id)->value('id')]);

    $orden = app(MozoFloorService::class)->mesas($this->restaurant->id, $this->mozo->id)->pluck('numero')->all();

    expect($orden)->toBe(['6', '5', '3', '4', '2', '1']);
});

it('marcar y desmarcar la cuenta solo funciona con una mesa en consumo', function () {
    $mesaLibre = mesaCon(['number' => '7', 'status' => 'LIBRE']);
    $mesaOcupada = mesaCon(['number' => '8', 'status' => 'LIBRE']);
    $sesion = sesionEn($mesaOcupada);

    $this->actingAs($this->mozo)->withSession(['entry_mode' => 'demo', ResolveActiveRestaurant::SESSION_KEY => $this->restaurant->id])
        ->postJson(route('tables.bill-request', $mesaLibre))
        ->assertStatus(422);

    $this->actingAs($this->mozo)->withSession(['entry_mode' => 'demo', ResolveActiveRestaurant::SESSION_KEY => $this->restaurant->id])
        ->postJson(route('tables.bill-request', $mesaOcupada))
        ->assertOk()
        ->assertJson(['pidio_cuenta' => true]);
    expect($sesion->fresh()->bill_requested_at)->not->toBeNull();

    $this->actingAs($this->mozo)->withSession(['entry_mode' => 'demo', ResolveActiveRestaurant::SESSION_KEY => $this->restaurant->id])
        ->postJson(route('tables.bill-request', $mesaOcupada))
        ->assertOk()
        ->assertJson(['pidio_cuenta' => false]);
    expect($sesion->fresh()->bill_requested_at)->toBeNull();
});

it('la vista del mozo muestra las mesas con su estado y la marca de cuenta', function () {
    $mesa = mesaCon(['number' => '9', 'status' => 'LIBRE']);
    sesionEn($mesa, ['bill_requested_at' => now()]);

    $this->actingAs($this->mozo)->withSession(['entry_mode' => 'demo', ResolveActiveRestaurant::SESSION_KEY => $this->restaurant->id])
        ->get(route('tables.mozo'))
        ->assertOk()
        ->assertSee('Mis mesas')
        ->assertSee('Pidió la cuenta')
        ->assertSee('data-filtro="CUENTA"', false);
});

it('el plano del salón muestra la mesa con cuenta pedida', function () {
    $mesa = mesaCon(['number' => '10', 'status' => 'LIBRE']);
    sesionEn($mesa, ['bill_requested_at' => now()]);

    $this->actingAs($this->mozo)->withSession(['entry_mode' => 'demo', ResolveActiveRestaurant::SESSION_KEY => $this->restaurant->id])
        ->get(route('tables.layout', $this->sector->id))
        ->assertOk()
        ->assertSee('data-pidio-cuenta="1"', false)
        ->assertSee('<span class="s">Cuenta</span>', false);
});
