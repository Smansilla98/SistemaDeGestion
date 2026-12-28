<?php

use App\Models\Order;
use App\Models\Restaurant;
use App\Models\User;
use App\Services\DashboardStatsService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.demo_entry' => false]);
    $this->r = Restaurant::factory()->create(['is_active' => true]);
    $this->admin = User::factory()->create(['restaurant_id' => $this->r->id, 'role' => 'ADMIN']);
});

function pedidoCerrado(Restaurant $r, float $total, Carbon $cuando): Order
{
    return Order::factory()->create([
        'restaurant_id' => $r->id, 'status' => 'CERRADO', 'subtotal' => $total, 'total' => $total,
        'closed_at' => $cuando, 'created_at' => $cuando,
    ]);
}

it('compara hoy con el mismo día de la semana pasada hasta la misma hora', function () {
    $ahora = Carbon::parse('2026-12-28 15:00:00');
    pedidoCerrado($this->r, 1000, $ahora->copy()->setTime(12, 0));
    pedidoCerrado($this->r, 3000, $ahora->copy()->setTime(14, 0));
    pedidoCerrado($this->r, 1000, $ahora->copy()->subWeek()->setTime(13, 0));
    // Después de esa hora la semana pasada: no entra en la comparación.
    pedidoCerrado($this->r, 9000, $ahora->copy()->subWeek()->setTime(20, 0));
    // Otra sucursal: no cuenta.
    pedidoCerrado(Restaurant::factory()->create(), 5000, $ahora->copy()->setTime(13, 0));

    $v = app(DashboardStatsService::class)->ventasComparadas($this->r->id, $ahora);

    expect($v['hoy'])->toBe(['total' => 4000.0, 'tickets' => 2, 'promedio' => 2000.0])
        ->and($v['semana_pasada'])->toBe(['total' => 1000.0, 'tickets' => 1, 'promedio' => 1000.0])
        ->and($v['variacion_total'])->toBe(300.0)
        ->and($v['variacion_promedio'])->toBe(100.0);
});

it('sin ventas la semana pasada no inventa un porcentaje', function () {
    $v = app(DashboardStatsService::class)->ventasComparadas($this->r->id, Carbon::parse('2026-12-28 15:00'));

    expect($v['variacion_total'])->toBeNull()->and($v['hoy']['promedio'])->toBe(0.0);
});

it('el inicio muestra el ticket promedio a quien ve reportes y se lo oculta al mozo', function () {
    $this->actingAs($this->admin)->get(route('dashboard'))->assertOk()
        ->assertSee('data-ventas-comparadas', false)->assertSee('Ticket promedio');

    $mozo = User::factory()->create(['restaurant_id' => $this->r->id, 'role' => 'MOZO']);
    $this->actingAs($mozo)->get(route('dashboard'))->assertOk()
        ->assertDontSee('data-ventas-comparadas', false);
});
