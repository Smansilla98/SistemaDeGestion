<?php

use App\Models\Event;
use App\Models\RadioOperator;
use App\Models\RadioProgram;
use App\Models\RadioSlot;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

require_once __DIR__.'/../Community/helpers.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.demo_entry' => false]);
    $this->org = communityOrg();
    $this->admin = orgUser($this->org);

    $this->ana = RadioOperator::create(['restaurant_id' => $this->org->id, 'name' => 'Ana', 'is_active' => true]);
    $this->luis = RadioOperator::create(['restaurant_id' => $this->org->id, 'name' => 'Luis', 'is_active' => true]);
    $this->programa = RadioProgram::create(['restaurant_id' => $this->org->id, 'name' => 'Vinilos del sur', 'duration_minutes' => 60,
        'operators_needed' => 1, 'requires_studio' => false, 'is_active' => true]);

    // Mañana, para que el mes del calendario tenga siempre la emisión y el evento.
    $this->dia = CarbonImmutable::now()->addDay()->startOfDay();
    $inicio = $this->dia->setTime(18, 0);
    $this->slot = RadioSlot::create(['restaurant_id' => $this->org->id, 'radio_program_id' => $this->programa->id,
        'starts_at' => $inicio, 'ends_at' => $inicio->addHour(), 'requires_studio' => false, 'status' => RadioSlot::PROGRAMADO]);
    $this->slot->operators()->sync([$this->ana->id]);

    Event::query()->create(['restaurant_id' => $this->org->id, 'name' => 'Peña del barrio', 'date' => $this->dia->toDateString(),
        'time' => '21:00', 'status' => Event::STATUS_PROGRAMADO, 'created_by' => $this->admin->id]);
});

it('el calendario mensual muestra las emisiones de radio', function () {
    $this->actingAs($this->admin)->get(route('radio.index', ['vista' => 'mes', 'desde' => $this->dia->toDateString()]))->assertOk()
        ->assertSee('radio-mes', false)
        ->assertSee('Conur TV · Vinilos del sur');
});

it('el calendario cruza la agenda general del espacio en el mismo día', function () {
    $this->actingAs($this->admin)->get(route('radio.index', ['vista' => 'mes', 'desde' => $this->dia->toDateString()]))->assertOk()
        ->assertSee('Peña del barrio');
});

it('con un operador elegido el calendario sólo muestra sus emisiones, sin la agenda general', function () {
    $this->actingAs($this->admin)->get(route('radio.index', ['vista' => 'mes', 'desde' => $this->dia->toDateString(), 'operador' => $this->ana->id]))->assertOk()
        ->assertSee('Conur TV · Vinilos del sur')
        ->assertDontSee('Peña del barrio');
});

it('la grilla semanal sigue siendo la vista por defecto y no trae el calendario', function () {
    $this->actingAs($this->admin)->get(route('radio.index', ['desde' => $this->dia->toDateString()]))->assertOk()
        ->assertDontSee('radio-mes', false)
        ->assertSee('Semana anterior');
});

it('el selector de vista lleva a la grilla y al calendario conservando el día', function () {
    $this->actingAs($this->admin)->get(route('radio.index', ['vista' => 'mes', 'desde' => $this->dia->toDateString()]))->assertOk()
        ->assertSee('vista=mes', false)
        ->assertSee('Mes siguiente');
});

it('una emisión cancelada queda tachada en la grilla, sin editar ni cancelar y sin contarse', function () {
    $this->slot->update(['status' => RadioSlot::CANCELADO]);

    $this->actingAs($this->admin)->get(route('radio.index', ['desde' => $this->dia->toDateString()]))->assertOk()
        ->assertSee('radio-slot--cancelada', false)
        ->assertSee('Cancelada')
        ->assertSee('0 emisiones · 1 cancelada')
        ->assertDontSee(route('radio.slots.edit', $this->slot))
        ->assertDontSee(route('radio.slots.cancel', $this->slot));

    $this->actingAs($this->admin)->get(route('radio.index', ['vista' => 'mes', 'desde' => $this->dia->toDateString()]))->assertOk()
        ->assertSee('is-cancelled', false);
});
