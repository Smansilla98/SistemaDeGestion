<?php

use App\Core\Access\Capabilities;
use App\Models\RadioNotification;
use App\Models\RadioOperator;
use App\Models\RadioOperatorAvailability;
use App\Models\RadioProgram;
use App\Models\RadioSlot;
use App\Services\PermissionService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

require_once __DIR__.'/../Community/helpers.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.demo_entry' => false]);
    $this->org = communityOrg();
    $this->admin = orgUser($this->org);

    // Ana tiene cuenta de la app (sólo panel); Luis es compañero de turno con su teléfono.
    $this->anaUser = orgUser($this->org, 'OPERADOR_RADIO', ['username' => 'ana_panel']);
    $this->ana = RadioOperator::create(['restaurant_id' => $this->org->id, 'user_id' => $this->anaUser->id, 'name' => 'Ana',
        'phone' => '11 5555-4444', 'is_active' => true]);
    $this->luis = RadioOperator::create(['restaurant_id' => $this->org->id, 'name' => 'Luis', 'phone' => '+54 9 11 6666-7777', 'is_active' => true]);
    RadioOperatorAvailability::create(['radio_operator_id' => $this->ana->id, 'weekday' => 1, 'starts_at' => '09:00', 'ends_at' => '12:00']);

    $this->programa = RadioProgram::create(['restaurant_id' => $this->org->id, 'name' => 'Vinilos del sur', 'host' => 'Marta',
        'duration_minutes' => 60, 'operators_needed' => 2, 'requires_studio' => false, 'is_active' => true]);
    $this->programa->operators()->sync([$this->ana->id, $this->luis->id]);

    $manana = CarbonImmutable::now()->addDay()->setTime(18, 0);
    $this->slot = RadioSlot::create(['restaurant_id' => $this->org->id, 'radio_program_id' => $this->programa->id,
        'starts_at' => $manana, 'ends_at' => $manana->addHour(), 'requires_studio' => false, 'status' => RadioSlot::PROGRAMADO]);
    $this->slot->operators()->sync([$this->ana->id, $this->luis->id]);

    $this->aviso = RadioNotification::create(['restaurant_id' => $this->org->id, 'radio_slot_id' => $this->slot->id,
        'radio_operator_id' => $this->ana->id, 'user_id' => $this->anaUser->id, 'trigger' => 'ASIGNACION', 'channel' => 'app',
        'title' => 'Te asignaron una emisión', 'message' => 'Vinilos del sur', 'status' => RadioNotification::ENVIADA,
        'dedupe_key' => 'panel-test-1']);

    // Otra organización: su operador no tiene que aparecer nunca.
    $this->otraOrg = communityOrg();
    $this->otroUser = orgUser($this->otraOrg, 'OPERADOR_RADIO', ['username' => 'otro_panel']);
});

/** Token JWT del usuario (los nombres de función son globales: no reusar los de otros tests). */
function tokenPanelRadio(string $username): array
{
    $token = test()->postJson('/api/auth/login', ['username' => $username, 'password' => 'password123'])->assertOk()->json('data.access_token');

    return ['Authorization' => 'Bearer '.$token];
}

it('el operador de radio es admin de radio y ve el calendario, pero nada de otros módulos', function () {
    $svc = app(PermissionService::class);

    expect($svc->allowed($this->anaUser, 'radio.panel'))->toBeTrue()
        ->and($svc->allowed($this->anaUser, 'radio.view'))->toBeTrue()
        ->and($svc->allowed($this->anaUser, 'radio.create'))->toBeTrue()
        ->and($svc->allowed($this->anaUser, 'radio.update'))->toBeTrue()
        ->and($svc->allowed($this->anaUser, 'radio.delete'))->toBeTrue()
        ->and($svc->allowed($this->anaUser, 'agenda.view'))->toBeTrue()
        ->and($svc->allowed($this->anaUser, 'agenda.create'))->toBeFalse()
        ->and($svc->allowed($this->anaUser, 'workshops.view'))->toBeFalse()
        ->and($svc->allowed($this->anaUser, 'contacts.view'))->toBeFalse()
        ->and($svc->allowed($this->anaUser, 'messages.send'))->toBeFalse()
        ->and($svc->allowed($this->anaUser, 'products.view'))->toBeFalse();

    $claves = Capabilities::keysFor($this->anaUser);
    expect($claves)->toContain('radio.view', 'radio.panel', 'agenda.read')
        ->not->toContain('contacts.read')->not->toContain('workshops.read')->not->toContain('products.read');
});

it('el panel muestra sus emisiones y el equipo, sin teléfonos de otros', function () {
    $this->actingAs($this->anaUser)->get(route('radio.panel'))->assertOk()
        ->assertSee('Vinilos del sur')
        ->assertSee('Luis')
        ->assertSee('Lunes: 09:00 a 12:00')
        ->assertSee('Te asignaron una emisión')
        ->assertDontSee('6666-7777')
        ->assertDontSee('5555-4444');
});

it('el operador ve su panel en el inicio y en el menú', function () {
    $this->actingAs($this->anaUser)->get(route('dashboard'))->assertRedirect(route('radio.panel'));
    $this->actingAs($this->anaUser)->get(route('radio.panel'))->assertOk()->assertSee('Mi panel Conur TV');
});

it('el operador de radio opera todo el módulo, y otros módulos le dan 403', function () {
    $this->actingAs($this->anaUser)->get(route('radio.index'))->assertOk();
    $this->actingAs($this->anaUser)->get(route('radio.programas.index'))->assertOk();
    $this->actingAs($this->anaUser)->get(route('radio.operadores.index'))->assertOk();
    $this->actingAs($this->anaUser)->get(route('radio.configuracion'))->assertOk();
    $this->actingAs($this->anaUser)->get(route('agenda.index'))->assertOk();

    $this->actingAs($this->anaUser)->get(route('products.index'))->assertForbidden();
    $this->actingAs($this->anaUser)->get(route('contacts.index'))->assertForbidden();
    $this->actingAs($this->anaUser)->get(route('workshops.index'))->assertForbidden();
});

it('el operador de radio puede crear un programa', function () {
    $this->actingAs($this->anaUser)->post(route('radio.programas.store'), [
        'name' => 'Rock nacional', 'host' => 'Ana', 'duration_minutes' => 60, 'operators_needed' => 1,
        'operator_ids' => [$this->ana->id], 'is_active' => 1,
    ])->assertRedirect();

    expect(RadioProgram::query()->where('restaurant_id', $this->org->id)->where('name', 'Rock nacional')->exists())->toBeTrue();
});

it('una cuenta sin operador vinculado ve el panel con aviso, sin datos', function () {
    $sinVincular = orgUser($this->org, 'OPERADOR_RADIO', ['username' => 'sin_vincular_panel']);

    $this->actingAs($sinVincular)->get(route('radio.panel'))->assertOk()
        ->assertSee('todavía no está vinculada')
        ->assertDontSee('Vinilos del sur');
});

it('el operador marca un aviso propio como leído y no puede tocar el de otro', function () {
    $this->actingAs($this->anaUser)->post(route('radio.panel.avisos.leer', $this->aviso))->assertRedirect(route('radio.panel'));
    expect($this->aviso->fresh()->read_at)->not->toBeNull();

    $ajeno = RadioNotification::create(['restaurant_id' => $this->org->id, 'user_id' => $this->admin->id,
        'trigger' => 'ASIGNACION', 'channel' => 'app', 'title' => 'Ajeno', 'message' => 'x', 'status' => RadioNotification::ENVIADA,
        'dedupe_key' => 'panel-test-ajeno']);
    $this->actingAs($this->anaUser)->post(route('radio.panel.avisos.leer', $ajeno))->assertNotFound();
    expect($ajeno->fresh()->read_at)->toBeNull();
});

it('la API del operador devuelve emisiones con compañeros, disponibilidad, programas y avisos', function () {
    $h = tokenPanelRadio('ana_panel');

    $this->withHeaders($h)->getJson('/api/radio/mi-agenda')->assertOk()
        ->assertJsonPath('data.operador.name', 'Ana')
        ->assertJsonPath('data.emisiones.0.companeros.0', 'Luis')
        ->assertJsonPath('data.disponibilidad.0.dia', 'Lunes')
        ->assertJsonPath('data.disponibilidad.0.desde', '09:00')
        ->assertJsonPath('data.programas.0.name', 'Vinilos del sur')
        ->assertJsonStructure(['data' => ['banco' => ['mes', 'minutos', 'horas', 'monto', 'pendiente', 'filas', 'pagos']]]);

    $this->withHeaders($h)->getJson('/api/radio/avisos')->assertOk()->assertJsonPath('data.0.read', false);

    $this->withHeaders($h)->postJson("/api/radio/avisos/{$this->aviso->id}/leer")->assertOk();
    expect($this->aviso->fresh()->read_at)->not->toBeNull();
});

it('la API no muestra emisiones de otro operador ni de otra organización', function () {
    $h = tokenPanelRadio('otro_panel');

    $this->withHeaders($h)->getJson('/api/radio/mi-agenda')->assertOk()
        ->assertJsonPath('data.operador', null)
        ->assertJsonPath('data.banco', null)
        ->assertJsonCount(0, 'data.emisiones');

    // El aviso de Ana no es leíble por otra cuenta.
    $this->withHeaders($h)->postJson("/api/radio/avisos/{$this->aviso->id}/leer")->assertNotFound();
});

it('un MOZO sin radio.panel responde 403 en la API de Conur TV', function () {
    $mozo = orgUser($this->org, 'MOZO', ['username' => 'mozo_panel']);
    $token = test()->postJson('/api/auth/login', ['username' => $mozo->username, 'password' => 'password123'])->json('data.access_token');

    $this->withHeaders(['Authorization' => 'Bearer '.$token])->getJson('/api/radio/mi-agenda')->assertForbidden();
});

it('sin licencia de Conur TV en el local, /dashboard no entra en bucle con el operador', function () {
    $settings = (array) ($this->org->fresh()->settings ?? []);
    $this->org->update(['settings' => array_merge($settings, ['licensed_modules' => ['radio' => false]])]);

    $this->actingAs($this->anaUser)->get(route('dashboard'))->assertRedirect(route('manual'));
});

it('el operador de radio nunca ve el dashboard operativo', function () {
    $this->actingAs($this->anaUser)->get(route('dashboard'))->assertRedirect(route('radio.panel'));
});

it('la grilla por operador muestra sólo sus emisiones de la semana', function () {
    $otroPrograma = RadioProgram::create(['restaurant_id' => $this->org->id, 'name' => 'Solo Luis', 'duration_minutes' => 60,
        'operators_needed' => 1, 'requires_studio' => false, 'is_active' => true]);
    $pasado = CarbonImmutable::now()->addDays(2)->setTime(20, 0);
    $soloLuis = RadioSlot::create(['restaurant_id' => $this->org->id, 'radio_program_id' => $otroPrograma->id,
        'starts_at' => $pasado, 'ends_at' => $pasado->addHour(), 'requires_studio' => false, 'status' => RadioSlot::PROGRAMADO]);
    $soloLuis->operators()->sync([$this->luis->id]);

    $desde = CarbonImmutable::now()->addDay()->toDateString();

    // El enlace de edición sólo aparece en las filas de la grilla (el selector de programas repite los nombres).
    $this->actingAs($this->admin)->get(route('radio.index', ['desde' => $desde, 'operador' => $this->ana->id]))->assertOk()
        ->assertSee(route('radio.slots.edit', $this->slot))
        ->assertDontSee(route('radio.slots.edit', $soloLuis))
        ->assertSee('Disponibilidad: Lunes 09:00–12:00');

    $this->actingAs($this->admin)->get(route('radio.index', ['desde' => $desde, 'operador' => $this->luis->id]))->assertOk()
        ->assertSee(route('radio.slots.edit', $soloLuis))
        ->assertSee(route('radio.slots.edit', $this->slot)); // Vinilos del sur también tiene a Luis

    // Sin filtro: la grilla completa.
    $this->actingAs($this->admin)->get(route('radio.index', ['desde' => $desde]))->assertOk()
        ->assertSee(route('radio.slots.edit', $this->slot))->assertSee(route('radio.slots.edit', $soloLuis));
});
