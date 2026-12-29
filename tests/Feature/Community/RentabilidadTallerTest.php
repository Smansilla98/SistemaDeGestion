<?php

use App\Models\DistributionRule;
use App\Models\Entrepreneur;
use App\Models\FixedExpense;
use App\Models\MarketProduct;
use App\Models\MarketStockMovement;
use App\Models\Workshop;
use App\Models\WorkshopSchedule;
use App\Services\Finance\RentabilidadTallerService;
use App\Services\Market\MarketStockService;
use Illuminate\Foundation\Testing\RefreshDatabase;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.demo_entry' => false]);
    $this->org = communityOrg(true, 'ESPACIO_CULTURAL');
    $this->admin = orgUser($this->org);
    $this->regla = DistributionRule::query()->create(['restaurant_id' => $this->org->id, 'name' => 'Profe 70 / Espacio 30', 'base' => 'BRUTO',
        'parties' => [['label' => 'Profe', 'percent' => 70], ['label' => 'Espacio', 'percent' => 30]]]);
});

function talleres(object $test, array $filas): void
{
    foreach ($filas as $f) {
        $w = Workshop::query()->create(['restaurant_id' => $test->org->id, 'name' => $f['name'], 'status' => 'ABIERTO',
            'fee_cents' => $f['fee_cents'], 'min_students' => $f['min'] ?? null, 'distribution_rule_id' => $test->regla->id]);
        foreach ($f['horarios'] as [$dia, $desde, $hasta]) {
            WorkshopSchedule::query()->create(['workshop_id' => $w->id, 'weekday' => $dia, 'start_time' => $desde, 'end_time' => $hasta]);
        }
        for ($i = 0; $i < ($f['alumnos'] ?? 0); $i++) {
            test()->actingAs($test->admin)->post(route('workshops.enroll', $w), ['new_name' => $f['name'].' alumno '.$i])->assertSessionHasNoErrors();
        }
    }
}

it('calcula neto por taller: bruto − parte docente − fijos repartidos por horas', function () {
    FixedExpense::query()->create(['restaurant_id' => $this->org->id, 'name' => 'Luz y alquiler', 'type' => FixedExpense::TYPE_GASTO,
        'category' => FixedExpense::CATEGORY_OTROS ?? 'OTROS', 'amount' => 30000, 'frequency' => FixedExpense::FREQUENCY_MENSUAL,
        'start_date' => now()->subMonth()->toDateString(), 'is_active' => true]);

    talleres($this, [
        ['name' => 'Ajedrez', 'fee_cents' => 2000000, 'min' => 5, 'alumnos' => 5, 'horarios' => [[5, '19:00:00', '21:00:00']]],   // 2 h
        ['name' => 'Percusión', 'fee_cents' => 1000000, 'min' => 3, 'alumnos' => 0, 'horarios' => [[5, '20:00:00', '21:00:00']]], // 1 h
    ]);

    $datos = app(RentabilidadTallerService::class)->calcular($this->org->id, now());
    $ajedrez = collect($datos['talleres'])->firstWhere('nombre', 'Ajedrez');
    $percu = collect($datos['talleres'])->firstWhere('nombre', 'Percusión');

    expect($datos['costos_fijos_mes'])->toBe(3000000)
        ->and($ajedrez['bruto_mes_cents'])->toBe(10000000)
        ->and($ajedrez['docente_mes_cents'])->toBe(7000000)
        ->and($ajedrez['fijos_asignados_cents'])->toBe(2000000)   // 2 de 3 horas
        ->and($ajedrez['neto_mes_cents'])->toBe(1000000)
        ->and($ajedrez['estado'])->toBe('ok')
        ->and($ajedrez['equilibrio_alumnos'])->toBe(4)            // 2.000.000 / (20.000 × 30%) = 3,33 → 4
        ->and($percu['fijos_asignados_cents'])->toBe(1000000)
        ->and($percu['neto_mes_cents'])->toBe(-1000000)
        ->and($percu['estado'])->toBe('bajo_minimo');             // 0 alumnos, mínimo 3
});

it('marca los talleres sin parte de docente en el reparto', function () {
    $sinReparto = Workshop::query()->create(['restaurant_id' => $this->org->id, 'name' => 'Sin regla', 'status' => 'ABIERTO', 'fee_cents' => 100000]);
    WorkshopSchedule::query()->create(['workshop_id' => $sinReparto->id, 'weekday' => 2, 'start_time' => '18:00:00', 'end_time' => '19:00:00']);

    $fila = collect(app(RentabilidadTallerService::class)->calcular($this->org->id, now())['talleres'])->firstWhere('nombre', 'Sin regla');

    expect($fila['sin_reparto'])->toBeTrue()->and($fila['docente_mes_cents'])->toBe(0);
});

it('la página de rentabilidad responde para quien ve talleres', function () {
    talleres($this, [['name' => 'Ajedrez', 'fee_cents' => 2000000, 'min' => 5, 'alumnos' => 2, 'horarios' => [[5, '19:00:00', '21:00:00']]]]);

    $this->actingAs($this->admin)->get(route('workshops.rentabilidad'))
        ->assertOk()
        ->assertSee('Rentabilidad de talleres')
        ->assertSee('Ajedrez')
        ->assertSee('Bajo el mínimo');
});

it('guarda el mínimo de alumnos como campo fijo del taller', function () {
    $this->actingAs($this->admin)->post(route('workshops.store'), [
        'name' => 'Teatro', 'status' => 'ABIERTO', 'fee' => '15000', 'min_students' => '5',
    ])->assertSessionHasNoErrors();

    expect(Workshop::query()->where('name', 'Teatro')->value('min_students'))->toBe(5);
});

it('el consumo en un taller descuenta del stock del espacio y queda asociado al taller', function () {
    $producto = MarketProduct::query()->create(['restaurant_id' => $this->org->id, 'name' => 'Chipá', 'unit' => 'docena', 'price_cents' => 100000, 'min_stock' => 2, 'is_active' => true]);
    app(MarketStockService::class)->move($producto, 'INGRESO', 10, $this->admin, 'compra');
    $taller = Workshop::query()->create(['restaurant_id' => $this->org->id, 'name' => 'Cerámica', 'status' => 'ABIERTO', 'fee_cents' => 0]);

    $this->actingAs($this->admin)->post(route('workshops.consumos.store', $taller), [
        'producto' => 'market:'.$producto->id, 'quantity' => 3, 'note' => 'Merienda',
    ])->assertSessionHasNoErrors();

    expect((float) $producto->fresh()->stock_quantity)->toBe(7.0);
    $mov = MarketStockMovement::query()->where('workshop_id', $taller->id)->first();
    expect($mov->type)->toBe('CONSUMO_TALLER')->and((float) $mov->quantity)->toBe(-3.0);
});

it('no descuenta stock de un emprendedor desde un taller', function () {
    $ent = Entrepreneur::query()->create(['restaurant_id' => $this->org->id, 'business_name' => 'La Huerta']);
    $ajeno = MarketProduct::query()->create(['restaurant_id' => $this->org->id, 'entrepreneur_id' => $ent->id, 'name' => 'Miel', 'unit' => 'frasco', 'price_cents' => 500000, 'is_active' => true]);
    app(MarketStockService::class)->move($ajeno, 'INGRESO', 5, $this->admin);
    $taller = Workshop::query()->create(['restaurant_id' => $this->org->id, 'name' => 'Cerámica', 'status' => 'ABIERTO', 'fee_cents' => 0]);

    $this->actingAs($this->admin)->post(route('workshops.consumos.store', $taller), [
        'producto' => 'market:'.$ajeno->id, 'quantity' => 1,
    ])->assertSessionHasErrors('market_product_id');

    expect((float) $ajeno->fresh()->stock_quantity)->toBe(5.0);
});
