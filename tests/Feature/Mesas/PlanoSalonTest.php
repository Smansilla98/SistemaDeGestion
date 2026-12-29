<?php

use App\Models\Order;
use App\Models\Restaurant;
use App\Models\Sector;
use App\Models\SubsectorItem;
use App\Models\Table;
use App\Models\TableSession;
use App\Models\User;
use App\Support\EtiquetaMesa;
use App\Support\PlanoSalon;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.demo_entry' => false]);
    $this->r = Restaurant::factory()->create(['is_active' => true]);
    $this->salon = Sector::factory()->create(['restaurant_id' => $this->r->id, 'name' => 'Salón', 'type' => 'SECTOR', 'parent_id' => null]);
    $this->mozo = User::factory()->create(['restaurant_id' => $this->r->id, 'role' => 'MOZO']);
    $this->mesa = fn (string $n, array $extra = []) => Table::factory()->create(array_merge([
        'restaurant_id' => $this->r->id, 'sector_id' => $this->salon->id, 'number' => $n, 'capacity' => 4, 'status' => 'LIBRE',
    ], $extra));
    $this->ocupar = function (Table $t) {
        $s = TableSession::create(['restaurant_id' => $this->r->id, 'table_id' => $t->id, 'waiter_id' => $this->mozo->id, 'started_at' => now()->subHour(), 'status' => 'ABIERTA']);
        $o = Order::factory()->create(['restaurant_id' => $this->r->id, 'table_id' => $t->id, 'user_id' => $this->mozo->id, 'status' => 'ABIERTO', 'table_session_id' => $s->id]);
        $t->update(['status' => 'OCUPADA', 'current_session_id' => $s->id, 'current_order_id' => $o->id]);

        return [$s, $o];
    };
});

it('unifica las etiquetas «bis» sin repetir ninguna', function () {
    $nombres = ['1', '1 biss', '3', '3 bisss', '3 bis', '6 Biss', '6 BISS', '8B', '8 BIS', 'Mesa 9', 'Barra 1'];
    $mesas = collect($nombres)->map(fn ($n) => ($this->mesa)($n));
    $mapa = EtiquetaMesa::mapa($mesas);

    expect($mesas->map(fn ($m) => $mapa[$m->id])->all())
        ->toBe(['1', '1B', '3', '3C', '3B', '6B', '6C', '8B', '8C', '9', 'Barra 1'])
        ->and($mesas[3]->fresh()->number)->toBe('3 bisss'); // El dato guardado no cambia.
});

it('nada se superpone aunque las posiciones guardadas se pisen', function () {
    foreach ([['4', 8], ['Barra', 4]] as $i => [$nombre, $asientos]) {
        $barra = Sector::factory()->create(['restaurant_id' => $this->r->id, 'name' => $nombre, 'type' => 'SUBSECTOR', 'parent_id' => $this->salon->id, 'layout_config' => ['x' => 24 + $i * 144, 'y' => 0]]);
        foreach (range(1, $asientos) as $n) {
            SubsectorItem::create(['subsector_id' => $barra->id, 'name' => "B{$n}", 'position' => $n, 'status' => 'LIBRE']);
        }
    }
    foreach (range(0, 21) as $i) {
        ($this->mesa)((string) ($i + 1), ['position_x' => 24 + ($i % 11) * 144, 'position_y' => 168 + intdiv($i, 11) * 144, 'capacity' => $i % 3 ? 4 : 8]);
    }
    ($this->mesa)('30', ['position_x' => 40, 'position_y' => 180]);
    ($this->mesa)('31', ['position_x' => null, 'position_y' => null]);

    $plano = $this->actingAs($this->mozo)->get(route('tables.layout'))->assertOk()->viewData('plano');
    expect($plano)->toBeInstanceOf(PlanoSalon::class)->and($plano->mesas)->toHaveCount(24);

    $cajas = [...array_values($plano->mesas), ...array_values($plano->barras), $plano->escenario];
    foreach ($cajas as $i => $a) {
        foreach (array_slice($cajas, $i + 1) as $b) {
            $pisa = $a['x'] < $b['x'] + $b['w'] && $b['x'] < $a['x'] + $a['w'] && $a['y'] < $b['y'] + $b['h'] && $b['y'] < $a['y'] + $a['h'];
            expect($pisa)->toBeFalse();
        }
        expect($a['x'] + $a['w'])->toBeLessThanOrEqual($plano->ancho)->and($a['y'] + $a['h'])->toBeLessThanOrEqual($plano->alto);
    }
    // Ver el plano no escribe posiciones.
    expect(Table::where('number', '1')->value('position_y'))->toBe(168);
});

it('una distribución sin choques queda como la guardaron', function () {
    $a = ($this->mesa)('1', ['position_x' => 48, 'position_y' => 240]);
    $b = ($this->mesa)('2', ['position_x' => 144, 'position_y' => 240]); // Pegadas a propósito.
    $plano = $this->actingAs($this->mozo)->get(route('tables.layout'))->viewData('plano');

    expect([$plano->mesas[$a->id]['x'], $plano->mesas[$b->id]['x'], $plano->mesas[$b->id]['y']])->toBe([48, 144, 240]);
});

it('mueve la cuenta a otra mesa libre desde la web', function () {
    $a = ($this->mesa)('1');
    $b = ($this->mesa)('2');
    [$sesion, $pedido] = ($this->ocupar)($a);

    $this->actingAs($this->mozo)->post(route('tables.transfer', $a), ['target_table_id' => $b->id, 'return_to' => '/tables/layout'])
        ->assertRedirect('/tables/layout')->assertSessionHas('success', 'Listo: la cuenta de Mesa 1 pasó a Mesa 2.');

    expect($a->fresh())->status->toBe('LIBRE')->current_session_id->toBeNull()->current_order_id->toBeNull()
        ->and($b->fresh())->status->toBe('OCUPADA')->current_session_id->toBe($sesion->id)->current_order_id->toBe($pedido->id)
        ->and($pedido->fresh()->table_id)->toBe($b->id)->and($sesion->fresh()->table_id)->toBe($b->id);
});

it('no mueve a una mesa ocupada, con cuenta colgada ni de otro local', function () {
    $a = ($this->mesa)('1');
    ($this->ocupar)($a);
    $ocupada = ($this->mesa)('2');
    ($this->ocupar)($ocupada);
    $colgada = ($this->mesa)('3');
    TableSession::create(['restaurant_id' => $this->r->id, 'table_id' => $colgada->id, 'started_at' => now(), 'status' => 'ABIERTA']);
    $otro = Restaurant::factory()->create(['is_active' => true]);
    $ajena = Table::factory()->create(['restaurant_id' => $otro->id, 'sector_id' => Sector::factory()->create(['restaurant_id' => $otro->id])->id, 'status' => 'LIBRE']);

    $mover = fn (Table $t) => $this->actingAs($this->mozo)->post(route('tables.transfer', $a), ['target_table_id' => $t->id]);
    $mover($ocupada)->assertSessionHas('error', 'La mesa destino debe estar libre');
    $mover($colgada)->assertSessionHas('error');
    $mover($ajena)->assertNotFound();
    $mover($a)->assertSessionHas('error');
    expect($a->fresh()->status)->toBe('OCUPADA');
});

it('la cocina no puede mover mesas', function () {
    $a = ($this->mesa)('1');
    ($this->ocupar)($a);
    $cocina = User::factory()->create(['restaurant_id' => $this->r->id, 'role' => 'COCINA']);
    $this->actingAs($cocina)->post(route('tables.transfer', $a), ['target_table_id' => ($this->mesa)('2')->id])->assertForbidden();
});
