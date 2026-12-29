<?php

use App\Models\Contact;
use App\Models\Order;
use App\Models\Workshop;
use App\Models\WorkshopEnrollment;
use App\Services\Community\WorkshopService;
use App\Services\Finance\ActivityFinanceService;
use App\Services\Finance\CuotasTaller;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

require_once __DIR__.'/Community/helpers.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.demo_entry' => false]);
    $this->org = communityOrg();
    $this->admin = orgUser($this->org, 'ADMIN');
});

/** @param  array<string, mixed>  $datos */
function tallerCon(object $test, array $datos): Workshop
{
    return Workshop::query()->create($datos + ['restaurant_id' => $test->org->id, 'name' => 'Teatro', 'status' => 'ABIERTO', 'fee_cents' => 100000])->refresh();
}

function inscripta(Workshop $taller, string $fecha): WorkshopEnrollment
{
    $persona = Contact::query()->create(['restaurant_id' => $taller->restaurant_id, 'name' => 'Ana', 'kind' => 'ALUMNO']);

    return WorkshopEnrollment::query()->create(['workshop_id' => $taller->id, 'contact_id' => $persona->id, 'status' => 'ACTIVA', 'enrolled_at' => $fecha])->refresh();
}

function cuotasAl(Workshop $taller, WorkshopEnrollment $e, string $dia): int
{
    return count(CuotasTaller::vencidas($taller, $e, CarbonImmutable::parse($dia)));
}

it('cuenta una cuota por mes y se detiene cuando termina el taller', function () {
    $dosMeses = tallerCon($this, ['starts_on' => '2026-03-15', 'ends_on' => '2026-05-14']);
    $ana = inscripta($dosMeses, '2026-03-01');

    expect(cuotasAl($dosMeses, $ana, '2026-03-02'))->toBe(1)      // se paga al anotarse
        ->and(cuotasAl($dosMeses, $ana, '2026-04-14'))->toBe(1)
        ->and(cuotasAl($dosMeses, $ana, '2026-04-15'))->toBe(2)
        ->and(cuotasAl($dosMeses, $ana, '2026-12-01'))->toBe(2)
        ->and($dosMeses->feeLabel())->toBe('$1.000,00 por mes (2 meses)');

    $anual = tallerCon($this, ['starts_on' => '2026-01-01', 'ends_on' => '2026-12-31']);
    expect(cuotasAl($anual, inscripta($anual, '2026-10-20'), '2027-02-01'))->toBe(3)
        ->and($anual->durationLabel())->toBe('anual');

    $unMes = tallerCon($this, ['starts_on' => '2026-01-31', 'ends_on' => '2026-02-27']);
    expect($unMes->months())->toBe(1)->and(cuotasAl($unMes, inscripta($unMes, '2026-01-31'), '2026-06-01'))->toBe(1);
});

it('con un solo pago se debe el arancel una vez y equivale a una parte por mes', function () {
    $taller = tallerCon($this, ['fee_type' => 'UNICO', 'fee_cents' => 400000, 'starts_on' => '2026-03-01', 'ends_on' => '2026-04-30']);

    expect(CuotasTaller::vencidas($taller, inscripta($taller, '2026-03-01'), CarbonImmutable::parse('2026-12-01')))->toBe([400000])
        ->and($taller->monthlyFeeCents())->toBe(200000)
        ->and($taller->feeLabel())->toBe('$4.000,00 por todo el taller (2 meses)');
});

it('el saldo descuenta los pagos y un aumento no cambia las cuotas viejas', function () {
    $this->travelTo('2026-03-10');
    $taller = tallerCon($this, ['starts_on' => '2026-03-01']);
    $ana = inscripta($taller, '2026-03-01');
    $finanzas = app(ActivityFinanceService::class);
    $finanzas->record($taller, 'INGRESO', 'Cuota', 100000, '2026-03-10', $this->admin, ['workshop_enrollment_id' => $ana->id]);

    $form = ['name' => 'Teatro', 'status' => 'ABIERTO', 'starts_on' => '2026-03-01', 'duration' => '', 'fee_type' => 'MENSUAL'];
    $this->travelTo('2026-04-20');
    $this->actingAs($this->admin)->put(route('workshops.update', $taller), $form + ['fee' => '1500'])->assertSessionHasNoErrors();

    $this->travelTo('2026-05-02');
    $saldo = $finanzas->enrollmentBalances($taller->fresh())[$ana->id];
    expect($saldo['fee_cents'])->toBe(100000 + 100000 + 150000)
        ->and($saldo['pending_cents'])->toBe(250000)
        ->and($saldo['installments_due'])->toBe(2);
    $this->get(route('workshops.show', $taller))->assertOk()->assertSee('Debe $2.500,00')->assertSee('2 cuotas');

    // Era un error de carga: corrige todas.
    $this->put(route('workshops.update', $taller), $form + ['fee' => '900', 'fee_fix' => '1'])->assertSessionHasNoErrors();
    expect($finanzas->enrollmentBalances($taller->fresh())[$ana->id]['fee_cents'])->toBe(270000);
});

it('no reclama cuotas anteriores a la fecha desde la que se lleva la cuenta', function () {
    $taller = tallerCon($this, ['billing_from' => '2026-12-01']);
    $ana = inscripta($taller, '2026-03-01');

    expect(cuotasAl($taller, $ana, '2026-12-29'))->toBe(1)->and(cuotasAl($taller, $ana, '2027-01-02'))->toBe(2);
});

it('dejan de correr cuotas cuando el taller se cierra o la persona termina', function () {
    $this->travelTo('2026-03-10');
    $taller = tallerCon($this, []);
    $ana = inscripta($taller, '2026-03-05');
    $otro = tallerCon($this, []);
    $beto = inscripta($otro, '2026-03-05');
    $taller->update(['status' => 'FINALIZADO']);
    app(WorkshopService::class)->correctEnrollment($otro, $beto, ['name' => 'Beto', 'status' => 'FINALIZADA']);

    expect(cuotasAl($taller->fresh(), $ana, '2026-08-01'))->toBe(1)->and(cuotasAl($otro, $beto->fresh(), '2026-08-01'))->toBe(1);
    $taller->update(['status' => 'EN_CURSO']);
    expect($taller->closed_on)->toBeNull();
});

it('la duración elegida calcula la fecha de fin y el pago único la exige', function () {
    $datos = ['name' => 'Danza', 'status' => 'ABIERTO', 'fee' => '3000'];
    $this->actingAs($this->admin)->post(route('workshops.store'), $datos + ['starts_on' => '2026-03-01', 'duration' => '12'])->assertSessionHasNoErrors();
    expect(Workshop::query()->where('name', 'Danza')->sole()->ends_on->toDateString())->toBe('2027-02-28');

    $this->post(route('workshops.store'), $datos + ['fee_type' => 'UNICO', 'duration' => ''])->assertSessionHasErrors('duration');
    $this->post(route('workshops.store'), $datos + ['duration' => '2'])->assertSessionHasErrors('starts_on');
    $this->get(route('workshops.create'))->assertOk()->assertSee('Cuánto dura')->assertSee('Cómo se cobra');
});

it('el mozo no cierra un pedido sin cobrarlo; el administrador sí', function () {
    $mozo = orgUser($this->org, 'MOZO');
    $pedido = fn (float $total) => Order::factory()->create(['restaurant_id' => $this->org->id, 'user_id' => $mozo->id, 'status' => 'ENTREGADO', 'subtotal' => $total, 'total' => $total]);
    $impago = $pedido(500);

    $this->actingAs($mozo)->post(route('orders.close', $impago))->assertSessionHas('error');
    expect($impago->fresh()->status)->toBe('ENTREGADO');
    $this->get(route('orders.show', $impago))->assertOk()->assertSee('Cobrar y cerrar')->assertDontSee('Cerrar pedido');

    $this->post(route('orders.close', $sinCargo = $pedido(0)));
    expect($sinCargo->fresh()->status)->toBe('CERRADO');

    $this->actingAs($this->admin)->post(route('orders.close', $impago));
    expect($impago->fresh()->status)->toBe('CERRADO');
});

it('sólo la administración puede borrar los datos operativos', function () {
    $gerente = orgUser($this->org, 'GERENTE');
    $pedido = Order::factory()->create(['restaurant_id' => $this->org->id, 'user_id' => $this->admin->id]);

    $this->actingAs($gerente)->get(route('configuration.index'))->assertOk()->assertDontSee('id="resetDatabaseForm"', false);
    $this->post(route('configuration.reset-database'), ['confirm_text' => 'RESETEAR'])->assertForbidden();
    expect($pedido->fresh())->not->toBeNull();

    $this->actingAs($this->admin)->get(route('configuration.index'))->assertSee('id="resetDatabaseForm"', false);
});

it('editar un taller sin mandar cómo se cobra ni la duración no cambia lo que ya tenía', function () {
    $taller = tallerCon($this, ['fee_type' => 'UNICO', 'fee_cents' => 400000, 'starts_on' => '2026-03-01', 'ends_on' => '2026-04-30']);

    app(WorkshopService::class)->save($taller, $this->org->id, ['name' => 'Teatro', 'status' => 'EN_CURSO', 'fee' => '4000'], []);

    expect($taller->fresh()->fee_type)->toBe('UNICO')->and($taller->fresh()->ends_on->toDateString())->toBe('2026-04-30')
        ->and($taller->fresh()->fee_history)->toBeNull();
});
