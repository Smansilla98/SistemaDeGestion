<?php

use App\Models\RadioNotification;
use App\Models\RadioOperator;
use App\Models\RadioProgram;
use App\Models\RadioSetting;
use App\Models\RadioSlot;
use App\Models\User;
use App\Services\Community\AgendaService;
use App\Services\Radio\RadioNotifier;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;

require_once __DIR__.'/../Community/helpers.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.demo_entry' => false]);
    $this->org = communityOrg();
    $this->admin = orgUser($this->org);
    $this->actingAs($this->admin);

    // Operadores: Ana tiene cuenta de la app y teléfono; Luis sólo WhatsApp.
    $this->anaUser = orgUser($this->org, 'OPERADOR_RADIO', ['username' => 'ana_radio']);
    $this->luisUser = orgUser($this->org, 'OPERADOR_RADIO', ['username' => 'luis_radio']);
    $this->ana = RadioOperator::create(['restaurant_id' => $this->org->id, 'user_id' => $this->anaUser->id, 'name' => 'Ana',
        'phone' => '11 5555-4444', 'is_active' => true]);
    $this->luis = RadioOperator::create(['restaurant_id' => $this->org->id, 'name' => 'Luis', 'phone' => '+54 9 11 6666-7777', 'is_active' => true]);
    $this->programa = RadioProgram::create(['restaurant_id' => $this->org->id, 'name' => 'Vinilos', 'duration_minutes' => 60,
        'operators_needed' => 1, 'requires_studio' => false, 'is_active' => true]);

    // Emisión mañana a las 18:00 con Ana, creada directamente (los tests del tablero ya cubren el alta).
    $this->manana = CarbonImmutable::now()->addDay()->setTime(18, 0);
    $this->slot = RadioSlot::create(['restaurant_id' => $this->org->id, 'radio_program_id' => $this->programa->id,
        'starts_at' => $this->manana, 'ends_at' => $this->manana->addHour(), 'requires_studio' => false,
        'status' => RadioSlot::PROGRAMADO, 'triggers' => app(RadioNotifier::class)->normalizarDisparadores([], $this->org->id)]);
    $this->slot->operators()->sync([$this->ana->id]);
});

afterEach(function () {
    CarbonImmutable::setTestNow();
});

function avisosDe(string $disparador): Collection
{
    return RadioNotification::query()->where('trigger', $disparador)->get();
}

it('normaliza teléfonos argentinos a formato internacional', function () {
    $n = app(RadioNotifier::class);

    expect($n->telefonoInternacional('11 5555-4444'))->toBe('5491155554444')
        ->and($n->telefonoInternacional('+54 9 11 5555-4444'))->toBe('5491155554444')
        ->and($n->telefonoInternacional(''))->toBeNull()
        ->and($n->telefonoInternacional('123'))->toBeNull();
});

it('el enlace de WhatsApp usa api.whatsapp.com con el teléfono y el mensaje precargados', function () {
    $enlace = app(RadioNotifier::class)->enlaceWhatsapp('11 5555-4444', 'Hola Ana');

    expect($enlace)->toStartWith('https://api.whatsapp.com/send?phone=%2B5491155554444')
        ->and($enlace)->toContain('text=Hola%20Ana');
});

it('la emisión entra al calendario mensual para el admin con el tipo Emisión', function () {
    $desde = CarbonImmutable::now()->startOfMonth();
    $hasta = CarbonImmutable::now()->endOfMonth();

    $dias = app(AgendaService::class)->between($this->admin, $this->org->id, $desde, $hasta, ['types' => ['Emisión']]);
    $items = $dias->flatten(1);

    expect($items)->toHaveCount(1)
        ->and($items[0]['type'])->toBe('Emisión')
        ->and($items[0]['title'])->toBe('Conur TV · Vinilos')
        ->and($items[0]['time'])->toBe('18:00');
});

it('el alumno no ve las emisiones de radio; el operador de radio ve el calendario completo', function () {
    $alumno = orgUser($this->org, 'ALUMNO', ['username' => 'alumno_radio']);
    $desde = CarbonImmutable::now()->startOfMonth();
    $hasta = CarbonImmutable::now()->endOfMonth();

    expect(app(AgendaService::class)->between($alumno, $this->org->id, $desde, $hasta, ['types' => ['Emisión']])->flatten(1))->toBeEmpty();

    // El operador de radio es admin del módulo: ve todas las emisiones del calendario (sólo lectura).
    expect(app(AgendaService::class)->between($this->luisUser, $this->org->id, $desde, $hasta, ['types' => ['Emisión']])->flatten(1))->toHaveCount(1);
    expect(app(AgendaService::class)->between($this->anaUser, $this->org->id, $desde, $hasta, ['types' => ['Emisión']])->flatten(1))->toHaveCount(1);
});

it('asignar una emisión avisa por app (con cuenta) y deja el WhatsApp pendiente con enlace', function () {
    app(RadioNotifier::class)->asignacion($this->slot);

    $app = RadioNotification::query()->where('channel', 'app')->get();
    $wa = RadioNotification::query()->where('channel', 'whatsapp')->get();

    expect($app)->toHaveCount(1)->and($app[0]->radio_operator_id)->toBe($this->ana->id)
        ->and($app[0]->user_id)->toBe($this->anaUser->id);
    // La emisión tiene sólo a Ana: un aviso por app y un enlace de WhatsApp.
    expect($wa)->toHaveCount(1)
        ->and($wa->pluck('status')->unique()->all())->toBe([RadioNotification::PENDIENTE])
        ->and($wa->first()->whatsapp_url)->toStartWith('https://api.whatsapp.com/send?phone=%2B549');
});

it('cambiar de operador avisa a ambos: al que sale y al que entra', function () {
    $desde = $this->slot->starts_at->toDateString();
    $this->actingAs($this->admin)->put(route('radio.slots.update', $this->slot), [
        'radio_program_id' => $this->programa->id, 'date' => $desde, 'time' => '18:00',
        'operator_ids' => [$this->luis->id], 'notes' => null,
        'triggers' => ['ASIGNACION' => ['']],
    ])->assertRedirect();

    $cambios = avisosDe('CAMBIO_OPERADOR');
    // Sale Ana (app + WhatsApp) y entra Luis (WhatsApp): 3 avisos.
    expect($cambios)->toHaveCount(3)
        ->and($cambios->where('radio_operator_id', $this->ana->id)->count())->toBe(2)
        ->and($cambios->where('radio_operator_id', $this->luis->id)->count())->toBe(1);
    expect($this->slot->fresh()->operators->pluck('id')->all())->toBe([$this->luis->id]);
});

it('cambiar el horario avisa a los operadores que siguen con CAMBIO_HORARIO', function () {
    $nuevo = $this->manana->addHour();
    $this->actingAs($this->admin)->put(route('radio.slots.update', $this->slot), [
        'radio_program_id' => $this->programa->id, 'date' => $nuevo->toDateString(), 'time' => $nuevo->format('H:i'),
        'operator_ids' => [$this->ana->id], 'triggers' => ['CAMBIO_HORARIO' => ['']],
    ])->assertRedirect();

    // Ana sigue; el horario nuevo no tiene canales activos (vacío) → no se avisa.
    expect(avisosDe('CAMBIO_HORARIO'))->toHaveCount(0);

    $this->actingAs($this->admin)->put(route('radio.slots.update', $this->slot), [
        'radio_program_id' => $this->programa->id, 'date' => $this->manana->toDateString(), 'time' => '20:00',
        'operator_ids' => [$this->ana->id], 'triggers' => ['CAMBIO_HORARIO' => ['app', 'whatsapp']],
    ])->assertRedirect();

    expect(avisosDe('CAMBIO_HORARIO'))->toHaveCount(2)
        ->and(RadioNotification::query()->where('trigger', 'CAMBIO_HORARIO')->where('channel', 'app')->count())->toBe(1);
});

it('cancelar la emisión avisa a sus operadores', function () {
    app(RadioNotifier::class)->asignacion($this->slot);
    $this->actingAs($this->admin)->post(route('radio.slots.cancel', $this->slot))->assertRedirect();

    expect(avisosDe('CANCELACION'))->toHaveCount(2)
        ->and($this->slot->fresh()->status)->toBe(RadioSlot::CANCELADO);
});

it('si el disparador está apagado en la emisión, no se envía nada', function () {
    $this->slot->update(['triggers' => ['ASIGNACION' => [], 'CAMBIO_OPERADOR' => [], 'CAMBIO_HORARIO' => [],
        'CANCELACION' => [], 'RECORDATORIO_24H' => [], 'RECORDATORIO_1H' => []]]);

    expect(app(RadioNotifier::class)->asignacion($this->slot))->toBe(0);
    expect(RadioNotification::count())->toBe(0);
});

it('la configuración del local precarga los disparadores de las emisiones nuevas', function () {
    RadioSetting::query()->create(['restaurant_id' => $this->org->id, 'triggers' => ['ASIGNACION' => ['whatsapp'], 'CANCELACION' => []]]);

    $normal = app(RadioNotifier::class)->normalizarDisparadores([], $this->org->id);

    expect($normal['ASIGNACION'])->toBe(['whatsapp'])
        ->and($normal['CANCELACION'])->toBe([])
        ->and($normal['RECORDATORIO_1H'])->toBe(['app']);
});

it('los recordatorios salen 24 h y 1 h antes, y correrlos de nuevo no duplica', function () {
    $notif = app(RadioNotifier::class);

    // 24 h antes: la emisión de mañana a las 18:00 cae en la ventana si son las 18:00 de hoy.
    CarbonImmutable::setTestNow($this->manana->subDay());
    $notif->recordatorios(CarbonImmutable::now());
    $primera = avisosDe('RECORDATORIO_24H')->count();
    $notif->recordatorios(CarbonImmutable::now());

    expect($primera)->toBeGreaterThan(0)
        ->and(avisosDe('RECORDATORIO_24H')->count())->toBe($primera);

    // 1 h antes: sólo app por defecto (Ana, la de cuenta).
    CarbonImmutable::setTestNow($this->manana->subHour());
    $notif->recordatorios(CarbonImmutable::now());
    expect(avisosDe('RECORDATORIO_1H'))->toHaveCount(1)
        ->and(avisosDe('RECORDATORIO_1H')->first()->channel)->toBe('app');
});

it('el operador general marca un WhatsApp como enviado', function () {
    app(RadioNotifier::class)->asignacion($this->slot);
    $aviso = RadioNotification::query()->where('channel', 'whatsapp')->first();

    $this->actingAs($this->admin)->post(route('radio.avisos.enviado', $aviso))->assertRedirect();

    expect($aviso->fresh()->status)->toBe(RadioNotification::ENVIADA)->and($aviso->fresh()->sent_at)->not->toBeNull();
});

it('el operador ve en la app su agenda y sus avisos, y no los de otro', function () {
    app(RadioNotifier::class)->asignacion($this->slot);
    $otra = RadioSlot::create(['restaurant_id' => $this->org->id, 'radio_program_id' => $this->programa->id,
        'starts_at' => $this->manana->addDay(), 'ends_at' => $this->manana->addDay()->addHour(), 'requires_studio' => false,
        'status' => RadioSlot::PROGRAMADO]);
    $otra->operators()->sync([$this->luis->id]);

    $token = $this->postJson('/api/auth/login', ['username' => 'ana_radio', 'password' => 'password123'])->json('data.access_token');
    $h = ['Authorization' => 'Bearer '.$token];

    $this->withHeaders($h)->getJson('/api/radio/mi-agenda')->assertOk()
        ->assertJsonPath('data.operador.name', 'Ana')
        ->assertJsonCount(1, 'data.emisiones')
        ->assertJsonPath('data.emisiones.0.id', $this->slot->id);

    $this->withHeaders($h)->getJson('/api/radio/avisos')->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.trigger', 'ASIGNACION');

    $idAviso = RadioNotification::query()->where('user_id', $this->anaUser->id)->value('id');
    $this->withHeaders($h)->postJson("/api/radio/avisos/{$idAviso}/leer")->assertOk();
    expect(RadioNotification::find($idAviso)->read_at)->not->toBeNull();
});

it('un operador sin cuenta de app no puede entrar a la agenda de radio', function () {
    $sinRol = orgUser($this->org, 'MOZO', ['username' => 'mozo_radio']);
    $token = $this->postJson('/api/auth/login', ['username' => $sinRol->username, 'password' => 'password123'])->json('data.access_token');

    $this->withHeaders(['Authorization' => 'Bearer '.$token])->getJson('/api/radio/mi-agenda')->assertForbidden();
});

it('las pantallas de edición, configuración de avisos y operador cargan', function () {
    $this->actingAs($this->admin)->get(route('radio.slots.edit', $this->slot))->assertOk()
        ->assertSee('Avisos de esta emisión')->assertSee('Editar emisión');
    $this->actingAs($this->admin)->get(route('radio.configuracion'))->assertOk()
        ->assertSee('Avisos a operadores')->assertSee('Asignación a una emisión');
    $this->actingAs($this->admin)->get(route('radio.operadores.edit', $this->ana))->assertOk()
        ->assertSee('Cuenta de la app')->assertSee('ana_radio', false);
});

it('la configuración guarda los disparadores y el operador general', function () {
    $this->actingAs($this->admin)->put(route('radio.configuracion.update'), [
        'general_user_id' => $this->admin->id,
        'triggers' => ['ASIGNACION' => ['app'], 'CANCELACION' => ['']],
    ])->assertRedirect();

    $setting = RadioSetting::query()->where('restaurant_id', $this->org->id)->firstOrFail();
    expect($setting->general_user_id)->toBe($this->admin->id)
        ->and($setting->triggers['ASIGNACION'])->toBe(['app'])
        ->and($setting->triggers['CANCELACION'])->toBe([]);
});

it('un operador no puede vincular una cuenta de otro local', function () {
    $otro = communityOrg();
    $ajena = orgUser($otro, 'OPERADOR_RADIO', ['username' => 'ajena_radio']);

    $this->actingAs($this->admin)->put(route('radio.operadores.update', $this->luis), [
        'name' => 'Luis', 'user_id' => $ajena->id, 'is_active' => 1,
    ])->assertSessionHasErrors('user_id');
    expect($this->luis->fresh()->user_id)->toBeNull();
});

it('el administrador puede crear una cuenta con rol de operador de radio', function () {
    expect(User::getAssignableRoles($this->admin))->toContain('OPERADOR_RADIO');

    $this->actingAs($this->admin)->post(route('users.store'), [
        'name' => 'Nueva operadora', 'username' => 'nueva_radio', 'email' => 'nueva@radio.test',
        'role' => 'OPERADOR_RADIO', 'password' => 'password123', 'password_confirmation' => 'password123',
    ])->assertRedirect();

    expect(User::query()->where('username', 'nueva_radio')->value('role'))->toBe('OPERADOR_RADIO');
});
