<?php

use App\Models\RadioOperator;
use App\Models\RadioOperatorAvailability;
use App\Models\RadioProgram;
use App\Models\RadioSlot;
use App\Models\RecurringActivity;
use App\Services\Radio\RadioScheduleService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

require_once __DIR__.'/../Community/helpers.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.demo_entry' => false]);
    $this->org = communityOrg();
    $this->admin = orgUser($this->org);
    $this->actingAs($this->admin);

    // Próximo miércoles a las 18:00, para que las pruebas sean estables.
    $this->miercoles = CarbonImmutable::now()->next(CarbonImmutable::WEDNESDAY)->setTime(0, 0);
    $this->ana = RadioOperator::create(['restaurant_id' => $this->org->id, 'name' => 'Ana', 'is_active' => true]);
    $this->luis = RadioOperator::create(['restaurant_id' => $this->org->id, 'name' => 'Luis', 'is_active' => true]);
    $this->programa = RadioProgram::create(['restaurant_id' => $this->org->id, 'name' => 'Vinilos', 'duration_minutes' => 60,
        'operators_needed' => 1, 'requires_studio' => true, 'is_active' => true, 'weekday' => 3, 'preferred_start' => '18:00:00']);
    $this->programa->operators()->sync([$this->ana->id, $this->luis->id]);
});

function slotPayload(array $extra = []): array
{
    return array_merge(['radio_program_id' => test()->programa->id, 'date' => test()->miercoles->toDateString(), 'time' => '18:00',
        'operator_ids' => [test()->ana->id]], $extra);
}

it('no agenda dos emisiones a la misma hora con el mismo operador', function () {
    $this->post(route('radio.slots.store'), slotPayload())->assertRedirect();
    $otro = RadioProgram::create(['restaurant_id' => $this->org->id, 'name' => 'Charla', 'duration_minutes' => 30,
        'operators_needed' => 1, 'requires_studio' => false, 'is_active' => true]);

    $this->post(route('radio.slots.store'), slotPayload(['radio_program_id' => $otro->id, 'time' => '18:30']))
        ->assertSessionHasErrors('conflictos');

    expect(RadioSlot::count())->toBe(1);
});

it('no usa el estudio si hay una actividad del espacio en ese horario', function () {
    RecurringActivity::create(['restaurant_id' => $this->org->id, 'name' => 'Taller de cerámica', 'day_of_week' => 'WEDNESDAY',
        'start_time' => '17:00', 'end_time' => '19:30', 'is_active' => true, 'expected_attendance' => 10, 'expected_revenue' => 0]);

    $motivos = app(RadioScheduleService::class)->conflictos($this->org->id,
        $this->miercoles->setTime(18, 0), $this->miercoles->setTime(19, 0), [$this->luis->id], true);

    expect(implode(' ', $motivos))->toContain('Taller de cerámica');
});

it('un programa que no usa el estudio puede emitir durante una actividad del espacio', function () {
    RecurringActivity::create(['restaurant_id' => $this->org->id, 'name' => 'Taller de cerámica', 'day_of_week' => 'WEDNESDAY',
        'start_time' => '17:00', 'end_time' => '19:30', 'is_active' => true, 'expected_attendance' => 10, 'expected_revenue' => 0]);

    $motivos = app(RadioScheduleService::class)->conflictos($this->org->id,
        $this->miercoles->setTime(18, 0), $this->miercoles->setTime(19, 0), [$this->luis->id], false);

    expect($motivos)->toBe([]);
});

it('respeta la disponibilidad semanal del operador', function () {
    RadioOperatorAvailability::create(['radio_operator_id' => $this->ana->id, 'weekday' => 1, 'starts_at' => '09:00', 'ends_at' => '12:00']);

    $motivos = app(RadioScheduleService::class)->conflictos($this->org->id,
        $this->miercoles->setTime(18, 0), $this->miercoles->setTime(19, 0), [$this->ana->id], false);

    expect(implode(' ', $motivos))->toContain('Ana no trabaja');
});

it('la generación corre el horario al hueco libre más cercano cuando el preferido está ocupado', function () {
    RecurringActivity::create(['restaurant_id' => $this->org->id, 'name' => 'Ensayo', 'day_of_week' => 'WEDNESDAY',
        'start_time' => '18:00', 'end_time' => '19:30', 'is_active' => true, 'expected_attendance' => 1, 'expected_revenue' => 0]);

    $desde = $this->miercoles;
    $hasta = $this->miercoles;
    $propuestas = app(RadioScheduleService::class)->plan($this->org->id, $desde, $hasta);

    expect($propuestas)->toHaveCount(1)
        ->and($propuestas[0]['status'])->toBe('desplazado')
        ->and($propuestas[0]['start']->format('H:i'))->toBe('17:00');
});

it('aplicar crea las emisiones y una segunda corrida no las duplica', function () {
    $service = app(RadioScheduleService::class);
    $desde = $this->miercoles;

    $creadas = $service->aplicar($this->org->id, $service->plan($this->org->id, $desde, $desde), $this->admin->id);
    expect($creadas)->toBe(['creadas' => 1, 'omitidas' => 0]);

    $segunda = $service->plan($this->org->id, $desde, $desde);
    expect($segunda[0]['status'])->toBe('ya_existe')
        ->and(RadioSlot::count())->toBe(1);
});

it('un programa sin operadores no se agenda y queda sin lugar con motivo', function () {
    $this->programa->operators()->sync([]);
    $propuestas = app(RadioScheduleService::class)->plan($this->org->id, $this->miercoles, $this->miercoles);

    expect($propuestas[0]['status'])->toBe('sin_lugar')
        ->and($propuestas[0]['motivo'])->toContain('operadores');
});

it('el tablero muestra la semana y el generador previsualiza sin escribir', function () {
    $this->get(route('radio.index'))->assertOk()->assertSee('Conur TV');

    $this->post(route('radio.generar.previsualizar'), ['desde' => $this->miercoles->toDateString(), 'hasta' => $this->miercoles->addDays(6)->toDateString()])
        ->assertOk();

    expect(RadioSlot::count())->toBe(0);
});

it('las pantallas de planilla, operadores y generador cargan con datos', function () {
    RadioOperatorAvailability::create(['radio_operator_id' => $this->ana->id, 'weekday' => 3, 'starts_at' => '17:00', 'ends_at' => '23:00']);
    RadioSlot::create(['restaurant_id' => $this->org->id, 'radio_program_id' => $this->programa->id,
        'starts_at' => $this->miercoles->setTime(18, 0), 'ends_at' => $this->miercoles->setTime(19, 0), 'requires_studio' => true, 'status' => 'PROGRAMADO'])
        ->operators()->sync([$this->ana->id]);

    $this->get(route('radio.programas.index'))->assertOk()->assertSee('Vinilos');
    $this->get(route('radio.programas.create'))->assertOk();
    $this->get(route('radio.programas.edit', $this->programa))->assertOk();
    $this->get(route('radio.operadores.index'))->assertOk()->assertSee('Ana');
    $this->get(route('radio.operadores.edit', $this->ana))->assertOk()->assertSee('Miércoles');
    $this->get(route('radio.generar'))->assertOk();
    $this->get(route('radio.index', ['desde' => $this->miercoles->toDateString()]))->assertOk()->assertSee('Vinilos');
});

it('la planilla guarda un programa con operadores y valida los datos', function () {
    $this->post(route('radio.programas.store'), [
        'name' => 'Rock Nacional', 'host' => 'Pablo', 'duration_minutes' => 90, 'operators_needed' => 1,
        'weekday' => 5, 'preferred_start' => '20:00', 'requires_studio' => '1', 'is_active' => '1',
        'operator_ids' => [$this->luis->id],
    ])->assertRedirect(route('radio.programas.index'));

    $nuevo = RadioProgram::where('name', 'Rock Nacional')->firstOrFail();
    expect($nuevo->duration_minutes)->toBe(90)
        ->and($nuevo->operators->pluck('id')->all())->toBe([$this->luis->id]);

    $this->post(route('radio.programas.store'), ['name' => 'Malo', 'duration_minutes' => 5, 'operators_needed' => 1])
        ->assertSessionHasErrors('duration_minutes');
});

it('un usuario sin permiso de radio no entra al módulo', function () {
    $cajero = orgUser($this->org, 'CAJERO');
    $this->actingAs($cajero)->get(route('radio.index'))->assertForbidden();
});
