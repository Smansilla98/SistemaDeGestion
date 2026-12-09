<?php

use App\Models\RadioHour;
use App\Models\RadioOperator;
use App\Models\RadioPayment;
use App\Models\RadioProgram;
use App\Models\RadioSlot;
use App\Models\User;
use App\Services\PermissionService;
use App\Services\Radio\RadioHoursService;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/../Community/helpers.php';

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    config(['app.demo_entry' => false, 'radio.tarifa_hora' => 5000]);
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-03-28 12:00'));
    \Illuminate\Support\Carbon::setTestNow(\Illuminate\Support\Carbon::parse('2026-03-28 12:00'));

    $this->org = communityOrg();
    $this->admin = orgUser($this->org);
    $this->jefeUser = orgUser($this->org, 'JEFE_OPERADORES', ['username' => 'jefe_radio']);
    $this->opUser = orgUser($this->org, 'OPERADOR_RADIO', ['username' => 'ana_banco']);
    $this->ana = RadioOperator::create(['restaurant_id' => $this->org->id, 'user_id' => $this->opUser->id, 'name' => 'Ana', 'is_active' => true]);
    $this->luis = RadioOperator::create(['restaurant_id' => $this->org->id, 'name' => 'Luis', 'is_active' => true]);
    $this->programa = RadioProgram::create(['restaurant_id' => $this->org->id, 'name' => 'Línea de cinco', 'duration_minutes' => 60,
        'operators_needed' => 2, 'requires_studio' => false, 'is_active' => true]);

    // Emisión hecha (3/3 17:00–18:00) con Ana y Luis; otra futura que todavía no cuenta.
    $this->hecha = RadioSlot::create(['restaurant_id' => $this->org->id, 'radio_program_id' => $this->programa->id,
        'starts_at' => '2026-03-03 17:00', 'ends_at' => '2026-03-03 18:00', 'requires_studio' => false, 'status' => RadioSlot::PROGRAMADO]);
    $this->hecha->operators()->sync([$this->ana->id, $this->luis->id]);
    $this->futura = RadioSlot::create(['restaurant_id' => $this->org->id, 'radio_program_id' => $this->programa->id,
        'starts_at' => '2026-03-30 19:00', 'ends_at' => '2026-03-30 21:00', 'requires_studio' => false, 'status' => RadioSlot::PROGRAMADO]);
    $this->futura->operators()->sync([$this->ana->id]);
});

afterEach(function () {
    CarbonImmutable::setTestNow();
    \Illuminate\Support\Carbon::setTestNow();
});

it('el jefe de operadores tiene banco de horas, pagos y cuentas; el operador no', function () {
    $svc = app(PermissionService::class);

    foreach (['radio.view', 'radio.panel', 'radio.horas', 'radio.pagos', 'radio.cuentas', 'agenda.view'] as $p) {
        expect($svc->allowed($this->jefeUser, $p))->toBeTrue();
    }
    expect($svc->allowed($this->jefeUser, 'users.view'))->toBeFalse()
        ->and($svc->allowed($this->jefeUser, 'products.view'))->toBeFalse()
        ->and($svc->allowed($this->opUser, 'radio.horas'))->toBeFalse()
        ->and($svc->allowed($this->opUser, 'radio.pagos'))->toBeFalse()
        ->and($svc->allowed($this->opUser, 'radio.cuentas'))->toBeFalse();

    $this->actingAs($this->jefeUser)->get(route('dashboard'))->assertRedirect(route('radio.panel'));
    $this->actingAs($this->opUser)->get(route('radio.horas.index'))->assertForbidden();
    $this->actingAs($this->opUser)->get(route('radio.pagos.index'))->assertForbidden();
});

it('trae de la grilla sólo las emisiones hechas, a la tarifa del operador', function () {
    $this->ana->update(['hourly_rate' => 6000]);

    $this->actingAs($this->jefeUser)->post(route('radio.horas.importar'), ['mes' => '2026-03'])->assertRedirect();

    expect(RadioHour::query()->count())->toBe(2)
        ->and(RadioHour::query()->where('radio_slot_id', $this->futura->id)->exists())->toBeFalse()
        ->and((float) RadioHour::query()->where('radio_operator_id', $this->ana->id)->value('amount'))->toBe(6000.0)
        ->and((float) RadioHour::query()->where('radio_operator_id', $this->luis->id)->value('amount'))->toBe(5000.0);

    // Volver a traer no duplica.
    $this->actingAs($this->jefeUser)->post(route('radio.horas.importar'), ['mes' => '2026-03']);
    expect(RadioHour::query()->count())->toBe(2);
});

it('al resincronizar quita las horas no pagadas de emisiones canceladas y recalcula cambios de horario', function () {
    $svc = app(RadioHoursService::class);
    $desde = CarbonImmutable::parse('2026-03-01');
    $svc->traerDeLaGrilla($this->org->id, $desde, $desde->endOfMonth(), null);

    $this->hecha->update(['ends_at' => '2026-03-03 18:30']);
    $this->hecha->operators()->sync([$this->ana->id]);
    $r = $svc->traerDeLaGrilla($this->org->id, $desde, $desde->endOfMonth(), null);

    expect($r)->toMatchArray(['actualizadas' => 1, 'quitadas' => 1])
        ->and(RadioHour::query()->where('radio_operator_id', $this->ana->id)->value('minutes'))->toBe(90)
        ->and((float) RadioHour::query()->where('radio_operator_id', $this->ana->id)->value('amount'))->toBe(7500.0);
});

it('carga horas intermedias a mano y calcula el pago parcial como la planilla', function () {
    $this->actingAs($this->jefeUser)->post(route('radio.horas.store'), [
        'radio_operator_id' => $this->ana->id, 'task' => 'HORA_INTERMEDIA', 'date' => '2026-03-03',
        'starts_at' => '18:00', 'ends_at' => '19:00',
    ])->assertRedirect();
    $this->actingAs($this->jefeUser)->post(route('radio.horas.store'), [
        'radio_operator_id' => $this->ana->id, 'task' => 'FERIADO', 'date' => '2026-03-24',
        'starts_at' => '17:30', 'ends_at' => '19:00',
    ]);

    expect(RadioHour::query()->pluck('amount', 'task')->map(fn ($a) => (float) $a)->all())
        ->toBe(['HORA_INTERMEDIA' => 5000.0, 'FERIADO' => 7500.0]);
    expect(RadioHoursService::minutos('23:00', '01:00'))->toBe(120)
        ->and(RadioHoursService::horas(90))->toBe('1:30');

    $this->actingAs($this->jefeUser)->get(route('radio.horas.index', ['mes' => '2026-03', 'operador' => $this->ana->id]))
        ->assertOk()->assertSee('Hora intermedia')->assertSee('Feriado')->assertSee('2:30')->assertSee('$12.500');
});

it('liquida el mes con comprobante numerado y las horas quedan pagadas', function () {
    Storage::fake('local');
    app(RadioHoursService::class)->traerDeLaGrilla($this->org->id, CarbonImmutable::parse('2026-03-01'), CarbonImmutable::parse('2026-03-31 23:59'), null);

    $this->actingAs($this->jefeUser)->post(route('radio.horas.liquidar', $this->ana), [
        'mes' => '2026-03', 'paid_at' => '2026-03-31', 'method' => 'Transferencia', 'reference' => 'TR-1',
        'receipt' => UploadedFile::fake()->create('transferencia.pdf', 50, 'application/pdf'),
    ])->assertRedirect();

    $pago = RadioPayment::query()->firstOrFail();
    expect($pago->number)->toBe(1)
        ->and((float) $pago->amount)->toBe(5000.0)
        ->and($pago->kind)->toBe(RadioPayment::LIQUIDACION)
        ->and(RadioHour::query()->where('radio_operator_id', $this->ana->id)->value('radio_payment_id'))->toBe($pago->id)
        ->and(RadioHour::query()->where('radio_operator_id', $this->luis->id)->value('radio_payment_id'))->toBeNull();
    Storage::disk('local')->assertExists($pago->receipt_path);

    // Lo pagado no se toca: ni editar, ni volver a liquidar.
    $hora = RadioHour::query()->where('radio_operator_id', $this->ana->id)->first();
    $this->actingAs($this->jefeUser)->delete(route('radio.horas.destroy', $hora))->assertStatus(422);
    $this->actingAs($this->jefeUser)->post(route('radio.horas.liquidar', $this->ana), ['mes' => '2026-03', 'paid_at' => '2026-03-31'])
        ->assertSessionHasErrors('liquidar');

    $this->actingAs($this->jefeUser)->get(route('radio.pagos.show', $pago))->assertOk()->assertSee('000001')->assertSee('Línea de cinco');
    $this->actingAs($this->jefeUser)->get(route('radio.pagos.comprobante', $pago))->assertOk();
});

it('el operador ve sus horas y su comprobante, pero no el de otro', function () {
    Storage::fake('local');
    $svc = app(RadioHoursService::class);
    $svc->traerDeLaGrilla($this->org->id, CarbonImmutable::parse('2026-03-01'), CarbonImmutable::parse('2026-03-31 23:59'), null);
    $propio = $svc->liquidar($this->ana, CarbonImmutable::parse('2026-03-01'), CarbonImmutable::parse('2026-03-31'), ['paid_at' => '2026-03-31'], null, null);
    $ajeno = $svc->liquidar($this->luis, CarbonImmutable::parse('2026-03-01'), CarbonImmutable::parse('2026-03-31'), ['paid_at' => '2026-03-31'], null, null);

    $this->actingAs($this->opUser)->get(route('radio.panel'))->assertOk()
        ->assertSee('Mis horas')->assertSee('N.º '.$propio->numero());
    $this->actingAs($this->opUser)->get(route('radio.pagos.show', $propio))->assertOk();
    $this->actingAs($this->opUser)->get(route('radio.pagos.show', $ajeno))->assertForbidden();
    expect($ajeno->number)->toBe(2);
});

it('registra otros pagos y cobros ligados a programa y emisión, con totales por programa', function () {
    $this->actingAs($this->jefeUser)->post(route('radio.pagos.store'), [
        'direction' => 'INGRESO', 'concept' => 'Espacio de marzo', 'amount' => 20000, 'paid_at' => '2026-03-10',
        'radio_slot_id' => $this->hecha->id,
    ])->assertRedirect();

    $pago = RadioPayment::query()->firstOrFail();
    expect($pago->radio_program_id)->toBe($this->programa->id)->and($pago->kind)->toBe(RadioPayment::OTRO);

    app(RadioHoursService::class)->traerDeLaGrilla($this->org->id, CarbonImmutable::parse('2026-03-01'), CarbonImmutable::parse('2026-03-31 23:59'), null);
    $this->actingAs($this->jefeUser)->get(route('radio.pagos.index', ['mes' => '2026-03']))->assertOk()
        ->assertSee('Espacio de marzo')->assertSee('$20.000')->assertSee('$10.000');

    // Anular devuelve las horas a pendientes y borra el pago.
    $this->actingAs($this->jefeUser)->delete(route('radio.pagos.destroy', $pago))->assertRedirect();
    expect(RadioPayment::query()->count())->toBe(0);
});

it('el jefe crea cuentas de operador vinculadas, pero no de otros roles', function () {
    $this->actingAs($this->jefeUser)->post(route('radio.operadores.cuenta.store', $this->luis), [
        'username' => 'luis_radio', 'password' => 'secreta123', 'password_confirmation' => 'secreta123', 'role' => 'OPERADOR_RADIO',
    ])->assertRedirect()->assertSessionHasNoErrors();

    $luis = User::query()->where('username', 'luis_radio')->firstOrFail();
    expect($luis->role)->toBe('OPERADOR_RADIO')
        ->and($luis->restaurant_id)->toBe($this->org->id)
        ->and($this->luis->fresh()->user_id)->toBe($luis->id);

    $otro = RadioOperator::create(['restaurant_id' => $this->org->id, 'name' => 'Pepe', 'is_active' => true]);
    foreach (['ADMIN', 'JEFE_OPERADORES'] as $rol) {
        $this->actingAs($this->jefeUser)->post(route('radio.operadores.cuenta.store', $otro), [
            'username' => 'pepe_'.strtolower($rol), 'password' => 'secreta123', 'password_confirmation' => 'secreta123', 'role' => $rol,
        ])->assertSessionHasErrors('role');
    }

    // El admin sí puede crear un jefe; el operador común no crea cuentas.
    $this->actingAs($this->admin)->post(route('radio.operadores.cuenta.store', $otro), [
        'username' => 'pepe_jefe', 'password' => 'secreta123', 'password_confirmation' => 'secreta123', 'role' => 'JEFE_OPERADORES',
    ])->assertSessionHasNoErrors();
    $this->actingAs($this->opUser)->post(route('radio.operadores.cuenta.store', $this->luis), [
        'username' => 'x_radio', 'password' => 'secreta123', 'password_confirmation' => 'secreta123', 'role' => 'OPERADOR_RADIO',
    ])->assertForbidden();

    // El jefe puede operar: se vincula a sí mismo como operador y ve su panel.
    RadioOperator::create(['restaurant_id' => $this->org->id, 'user_id' => $this->jefeUser->id, 'name' => 'Jefe', 'is_active' => true]);
    $this->actingAs($this->jefeUser)->get(route('radio.panel'))->assertOk()->assertSee('Hola, Jefe');
});
