<?php

use App\Core\Access\Capabilities;
use App\Models\RadioHour;
use App\Models\RadioNotification;
use App\Models\RadioOperator;
use App\Models\RadioPayment;
use App\Models\RadioProgram;
use App\Models\RadioSlot;
use App\Models\User;
use App\Models\UserPermission;
use App\Services\ModuleLicenseService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/../Community/helpers.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.demo_entry' => false, 'radio.tarifa_hora' => 6000]);
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-03-18 12:00'));
    Carbon::setTestNow(Carbon::parse('2026-03-18 12:00'));
    Storage::fake('local');

    $this->org = communityOrg();
    $this->admin = orgUser($this->org, 'ADMIN', ['username' => 'admin_ra']);
    $this->jefe = orgUser($this->org, 'JEFE_OPERADORES', ['username' => 'jefe_ra']);
    $this->opUser = orgUser($this->org, 'OPERADOR_RADIO', ['username' => 'ana_ra']);
    $this->luisUser = orgUser($this->org, 'OPERADOR_RADIO', ['username' => 'luis_ra']);
    orgUser($this->org, 'MOZO', ['username' => 'mozo_ra']);

    $this->ana = RadioOperator::create(['restaurant_id' => $this->org->id, 'user_id' => $this->opUser->id, 'name' => 'Ana', 'phone' => '1155550000', 'is_active' => true]);
    $this->luis = RadioOperator::create(['restaurant_id' => $this->org->id, 'user_id' => $this->luisUser->id, 'name' => 'Luis', 'is_active' => true]);
    $this->programa = RadioProgram::create(['restaurant_id' => $this->org->id, 'name' => 'Vinilos', 'duration_minutes' => 60,
        'operators_needed' => 1, 'requires_studio' => false, 'is_active' => true]);
    $this->slot = RadioSlot::create(['restaurant_id' => $this->org->id, 'radio_program_id' => $this->programa->id,
        'starts_at' => '2026-03-19 18:00', 'ends_at' => '2026-03-19 19:00', 'requires_studio' => false, 'status' => RadioSlot::PROGRAMADO]);
    $this->slot->operators()->sync([$this->ana->id]);

    $this->otraOrg = communityOrg();
    orgUser($this->otraOrg, 'ADMIN', ['username' => 'admin_otra_ra']);
    $this->opAjeno = RadioOperator::create(['restaurant_id' => $this->otraOrg->id, 'name' => 'Ajeno', 'is_active' => true]);
    $this->progAjeno = RadioProgram::create(['restaurant_id' => $this->otraOrg->id, 'name' => 'Ajeno', 'duration_minutes' => 60,
        'operators_needed' => 1, 'requires_studio' => false, 'is_active' => true]);
    $this->slotAjeno = RadioSlot::create(['restaurant_id' => $this->otraOrg->id, 'radio_program_id' => $this->progAjeno->id,
        'starts_at' => '2026-03-19 18:00', 'ends_at' => '2026-03-19 19:00', 'requires_studio' => false, 'status' => RadioSlot::PROGRAMADO]);
});

afterEach(function () {
    CarbonImmutable::setTestNow();
    Carbon::setTestNow();
});

/** Token JWT del usuario (los nombres de función son globales: no reusar los de otros tests). */
function tokenRadioAdmin(string $username): array
{
    $token = test()->postJson('/api/auth/login', ['username' => $username, 'password' => 'password123'])->assertOk()->json('data.access_token');

    return ['Authorization' => 'Bearer '.$token];
}

it('sin token responde 401', function () {
    $this->getJson('/api/radio/grid')->assertUnauthorized();
    $this->postJson('/api/radio/slots')->assertUnauthorized();
    $this->getJson('/api/radio/hours')->assertUnauthorized();
    $this->getJson('/api/radio/payments')->assertUnauthorized();
    $this->getJson('/api/radio/payments/1/receipt')->assertUnauthorized();
});

it('sin la capacidad responde 403: fuera de radio nada, el operador no maneja horas, pagos ni cuentas', function () {
    $mozo = tokenRadioAdmin('mozo_ra');
    $this->withHeaders($mozo)->getJson('/api/radio/grid')->assertForbidden()->assertJsonPath('code', 'FORBIDDEN');
    $this->withHeaders($mozo)->getJson('/api/radio/programs')->assertForbidden();

    $op = tokenRadioAdmin('ana_ra');
    $this->withHeaders($op)->getJson('/api/radio/grid')->assertOk();
    $this->withHeaders($op)->getJson('/api/radio/hours')->assertForbidden();
    $this->withHeaders($op)->getJson('/api/radio/payments')->assertForbidden();
    $this->withHeaders($op)->postJson("/api/radio/hours/settle/{$this->ana->id}", ['paid_at' => '2026-03-31'])->assertForbidden();
    $this->withHeaders($op)->postJson("/api/radio/operators/{$this->luis->id}/account", [])->assertForbidden();
});

it('las capacidades nuevas salen de los permisos web de radio', function () {
    expect(Capabilities::keysFor($this->jefe))
        ->toContain('radio.view', 'radio.create', 'radio.update', 'radio.delete', 'radio.horas', 'radio.pagos', 'radio.cuentas', 'radio.panel');
    expect(Capabilities::keysFor($this->opUser))
        ->toContain('radio.create', 'radio.update', 'radio.panel')->not->toContain('radio.horas')->not->toContain('radio.pagos');
});

it('sin licencia de radio la administración responde 403 y el panel del operador sigue igual', function () {
    $licencias = app(ModuleLicenseService::class);
    $licencias->save($this->org, array_merge(array_fill_keys(array_keys($licencias->catalog()), true), ['radio' => false]));
    $aviso = RadioNotification::create(['restaurant_id' => $this->org->id, 'radio_operator_id' => $this->ana->id, 'trigger' => 'ASIGNACION',
        'channel' => 'whatsapp', 'title' => 'Aviso', 'message' => 'x', 'status' => RadioNotification::PENDIENTE, 'dedupe_key' => uniqid('t', true)]);
    $h = tokenRadioAdmin('admin_ra');

    foreach (['/api/radio/grid', '/api/radio/programs', '/api/radio/operators', '/api/radio/hours', '/api/radio/payments'] as $url) {
        $this->withHeaders($h)->getJson($url)->assertForbidden()->assertJsonPath('code', 'MODULE_DISABLED');
    }
    $this->withHeaders($h)->postJson("/api/radio/avisos/{$aviso->id}/sent")->assertForbidden()->assertJsonPath('code', 'MODULE_DISABLED');
    // El panel del operador depende sólo de radio.panel.
    $this->withHeaders(tokenRadioAdmin('ana_ra'))->getJson('/api/radio/mi-agenda')->assertOk()->assertJsonPath('data.operador.name', 'Ana');
    expect($aviso->fresh()->status)->toBe(RadioNotification::PENDIENTE);
});

it('la grilla muestra la semana con emisiones, programas y avisos de WhatsApp pendientes', function () {
    RadioNotification::create(['restaurant_id' => $this->org->id, 'radio_operator_id' => $this->ana->id, 'trigger' => 'ASIGNACION',
        'channel' => 'whatsapp', 'title' => 'Te asignaron', 'message' => 'x', 'whatsapp_url' => 'https://wa.me/1', 'status' => RadioNotification::PENDIENTE, 'dedupe_key' => uniqid('t', true)]);

    $r = $this->withHeaders(tokenRadioAdmin('ana_ra'))->getJson('/api/radio/grid?desde=2026-03-18')->assertOk()
        ->assertJsonPath('data.from', '2026-03-16')->assertJsonPath('data.to', '2026-03-22')
        ->assertJsonCount(7, 'data.days')
        ->assertJsonPath('data.days.3.date', '2026-03-19')
        ->assertJsonPath('data.days.3.slots.0.program.name', 'Vinilos')
        ->assertJsonPath('data.days.3.slots.0.operators.0.name', 'Ana')
        ->assertJsonPath('data.pending_whatsapp.0.title', 'Te asignaron')
        ->assertJsonPath('data.can.create', true);
    expect(collect($r->json('data.days.3.slots'))->pluck('id'))->not->toContain($this->slotAjeno->id);
});

it('agenda una emisión, rechaza cruces de operador (422), la edita y la cancela', function () {
    $h = tokenRadioAdmin('ana_ra');

    $this->withHeaders($h)->postJson('/api/radio/slots', ['radio_program_id' => $this->programa->id, 'date' => '2026-03-19', 'time' => '18:30',
        'operator_ids' => [$this->ana->id]])->assertUnprocessable()->assertJsonValidationErrors('conflictos');

    $id = $this->withHeaders($h)->postJson('/api/radio/slots', ['radio_program_id' => $this->programa->id, 'date' => '2026-03-20', 'time' => '10:00',
        'operator_ids' => [$this->ana->id, $this->luis->id], 'notes' => 'Con invitado'])
        ->assertCreated()->assertJsonPath('data.start', '10:00')->assertJsonPath('data.end', '11:00')
        ->assertJsonCount(2, 'data.operators')->json('data.id');
    expect(RadioNotification::query()->where('radio_slot_id', $id)->where('trigger', 'ASIGNACION')->exists())->toBeTrue();

    $this->withHeaders($h)->putJson("/api/radio/slots/{$id}", ['radio_program_id' => $this->programa->id, 'date' => '2026-03-20', 'time' => '12:00',
        'operator_ids' => [$this->luis->id]])->assertOk()->assertJsonPath('data.start', '12:00')->assertJsonCount(1, 'data.operators');

    $this->withHeaders($h)->postJson("/api/radio/slots/{$id}/cancel")->assertOk()->assertJsonPath('data.status', RadioSlot::CANCELADO);
    // Una emisión cancelada no se edita.
    $this->withHeaders($h)->putJson("/api/radio/slots/{$id}", ['radio_program_id' => $this->programa->id, 'date' => '2026-03-20', 'time' => '12:00',
        'operator_ids' => [$this->luis->id]])->assertStatus(422);
});

it('valida la emisión y no acepta programas ni operadores de otra organización', function () {
    $h = tokenRadioAdmin('admin_ra');
    $this->withHeaders($h)->postJson('/api/radio/slots', [])->assertUnprocessable()
        ->assertJsonValidationErrors(['radio_program_id', 'date', 'time', 'operator_ids']);
    $this->withHeaders($h)->postJson('/api/radio/slots', ['radio_program_id' => $this->progAjeno->id, 'date' => '2026-03-20', 'time' => '10:00',
        'operator_ids' => [$this->opAjeno->id]])->assertUnprocessable()->assertJsonValidationErrors(['radio_program_id', 'operator_ids.0']);

    $this->withHeaders($h)->putJson("/api/radio/slots/{$this->slotAjeno->id}", ['radio_program_id' => $this->programa->id, 'date' => '2026-03-20',
        'time' => '10:00', 'operator_ids' => [$this->ana->id]])->assertNotFound();
    $this->withHeaders($h)->postJson("/api/radio/slots/{$this->slotAjeno->id}/cancel")->assertNotFound();
    expect($this->slotAjeno->fresh()->status)->toBe(RadioSlot::PROGRAMADO);
});

it('marca enviado un aviso de WhatsApp del local y no uno ajeno', function () {
    $aviso = RadioNotification::create(['restaurant_id' => $this->org->id, 'radio_operator_id' => $this->ana->id, 'trigger' => 'ASIGNACION',
        'channel' => 'whatsapp', 'title' => 'Aviso', 'message' => 'x', 'status' => RadioNotification::PENDIENTE, 'dedupe_key' => uniqid('t', true)]);
    $ajeno = RadioNotification::create(['restaurant_id' => $this->otraOrg->id, 'radio_operator_id' => $this->opAjeno->id, 'trigger' => 'ASIGNACION',
        'channel' => 'whatsapp', 'title' => 'Aviso', 'message' => 'x', 'status' => RadioNotification::PENDIENTE, 'dedupe_key' => uniqid('t', true)]);
    $h = tokenRadioAdmin('ana_ra');

    $this->withHeaders($h)->postJson("/api/radio/avisos/{$aviso->id}/sent")->assertOk()->assertJsonPath('data.status', RadioNotification::ENVIADA);
    $this->withHeaders($h)->postJson("/api/radio/avisos/{$ajeno->id}/sent")->assertNotFound();
    expect($ajeno->fresh()->status)->toBe(RadioNotification::PENDIENTE);
});

it('planilla: alta, edición con operadores, validación, aislamiento y baja', function () {
    $h = tokenRadioAdmin('ana_ra');
    $this->withHeaders($h)->postJson('/api/radio/programs', ['name' => 'X', 'duration_minutes' => 5, 'operators_needed' => 1])
        ->assertUnprocessable()->assertJsonValidationErrors('duration_minutes');
    $this->withHeaders($h)->postJson('/api/radio/programs', ['name' => 'X', 'duration_minutes' => 60, 'operators_needed' => 1, 'operator_ids' => [$this->opAjeno->id]])
        ->assertUnprocessable()->assertJsonValidationErrors('operator_ids.0');

    $id = $this->withHeaders($h)->postJson('/api/radio/programs', ['name' => 'Tango', 'duration_minutes' => 90, 'operators_needed' => 2,
        'weekday' => 3, 'preferred_start' => '20:00', 'requires_studio' => true, 'is_active' => true, 'color' => '#AA00FF',
        'operator_ids' => [$this->ana->id]])
        ->assertCreated()->assertJsonPath('data.weekday_label', 'Miércoles')->assertJsonPath('data.operators.0.name', 'Ana')->json('data.id');
    $this->withHeaders($h)->putJson("/api/radio/programs/{$id}", ['name' => 'Tango', 'duration_minutes' => 60, 'operators_needed' => 1,
        'is_active' => true, 'operator_ids' => [$this->luis->id]])
        ->assertOk()->assertJsonPath('data.requires_studio', false)->assertJsonPath('data.operators.0.name', 'Luis');
    $this->withHeaders($h)->getJson('/api/radio/programs')->assertOk()->assertJsonCount(2, 'data.programs');
    $this->withHeaders($h)->getJson("/api/radio/programs/{$this->progAjeno->id}")->assertNotFound();
    $this->withHeaders($h)->deleteJson("/api/radio/programs/{$this->progAjeno->id}")->assertNotFound();
    $this->withHeaders($h)->deleteJson("/api/radio/programs/{$id}")->assertOk();
    expect(RadioProgram::query()->find($id))->toBeNull()->and($this->progAjeno->fresh())->not->toBeNull();
});

it('operadores: alta, disponibilidad, vínculo de cuenta y tarifa sólo con pagos', function () {
    $h = tokenRadioAdmin('ana_ra');
    $id = $this->withHeaders($h)->postJson('/api/radio/operators', ['name' => 'Rocío', 'phone' => '1144443333'])
        ->assertCreated()->assertJsonPath('data.is_active', true)->json('data.id');

    $this->withHeaders($h)->postJson("/api/radio/operators/{$id}/availability", ['weekday' => 1, 'starts_at' => '12:00', 'ends_at' => '09:00'])
        ->assertUnprocessable()->assertJsonValidationErrors('ends_at');
    $ventana = $this->withHeaders($h)->postJson("/api/radio/operators/{$id}/availability", ['weekday' => 1, 'starts_at' => '09:00', 'ends_at' => '12:00'])
        ->assertCreated()->assertJsonPath('data.availability.0.weekday_label', 'Lunes')->json('data.availability.0.id');
    $this->withHeaders($h)->deleteJson("/api/radio/operators/{$id}/availability/{$ventana}")->assertOk()->assertJsonCount(0, 'data.availability');

    // Una cuenta ya vinculada a otro operador no se puede repetir; una de otra organización tampoco.
    $this->withHeaders($h)->putJson("/api/radio/operators/{$id}", ['name' => 'Rocío', 'user_id' => $this->opUser->id])
        ->assertUnprocessable()->assertJsonValidationErrors('user_id');
    // El operador (sin radio.pagos) no cambia la tarifa propia.
    $this->withHeaders($h)->putJson("/api/radio/operators/{$id}", ['name' => 'Rocío', 'hourly_rate' => 99999])->assertOk();
    expect(RadioOperator::find($id)->hourly_rate)->toBeNull();
    $this->withHeaders(tokenRadioAdmin('jefe_ra'))->putJson("/api/radio/operators/{$id}", ['name' => 'Rocío', 'hourly_rate' => 7000])->assertOk();
    expect((float) RadioOperator::find($id)->hourly_rate)->toBe(7000.0);

    $this->withHeaders(tokenRadioAdmin('jefe_ra'))->getJson("/api/radio/operators/{$id}")->assertOk()
        ->assertJsonPath('data.hourly_rate', 7000)->assertJsonPath('data.account_roles', [User::ROLE_OPERADOR_RADIO]);
    $this->withHeaders($h)->getJson("/api/radio/operators/{$this->opAjeno->id}")->assertNotFound();
    $this->withHeaders($h)->deleteJson("/api/radio/operators/{$this->opAjeno->id}")->assertNotFound();
});

it('cuentas: el jefe crea cuentas de operador pero no de jefe, y no toca cuentas ajenas a radio', function () {
    $sinCuenta = RadioOperator::create(['restaurant_id' => $this->org->id, 'name' => 'Rocío', 'is_active' => true]);
    $jefe = tokenRadioAdmin('jefe_ra');

    $this->withHeaders($jefe)->postJson("/api/radio/operators/{$sinCuenta->id}/account", ['username' => 'rocio_ra', 'password' => 'secreto123',
        'password_confirmation' => 'secreto123', 'role' => User::ROLE_JEFE_OPERADORES])->assertUnprocessable()->assertJsonValidationErrors('role');
    $this->withHeaders($jefe)->postJson("/api/radio/operators/{$sinCuenta->id}/account", ['username' => 'rocio_ra', 'password' => 'secreto123',
        'password_confirmation' => 'secreto123', 'role' => User::ROLE_OPERADOR_RADIO])
        ->assertCreated()->assertJsonPath('data.user.username', 'rocio_ra')->assertJsonPath('data.user.role', User::ROLE_OPERADOR_RADIO);
    $this->withHeaders($jefe)->postJson("/api/radio/operators/{$sinCuenta->id}/account", ['username' => 'otra', 'password' => 'secreto123',
        'password_confirmation' => 'secreto123', 'role' => User::ROLE_OPERADOR_RADIO])->assertUnprocessable()->assertJsonPath('code', 'ACCOUNT_EXISTS');
    $this->postJson('/api/auth/login', ['username' => 'rocio_ra', 'password' => 'secreto123'])->assertOk();

    $this->withHeaders($jefe)->putJson("/api/radio/operators/{$sinCuenta->id}/account", ['password' => 'nueva1234', 'password_confirmation' => 'nueva1234'])->assertOk();
    $this->postJson('/api/auth/login', ['username' => 'rocio_ra', 'password' => 'nueva1234'])->assertOk();

    // Operador vinculado a una cuenta de otro rol: no se le cambia la clave desde radio.
    $mozo = User::query()->where('username', 'mozo_ra')->first();
    $op = RadioOperator::create(['restaurant_id' => $this->org->id, 'name' => 'Mozo', 'user_id' => $mozo->id, 'is_active' => true]);
    $this->withHeaders($jefe)->putJson("/api/radio/operators/{$op->id}/account", ['password' => 'nueva1234', 'password_confirmation' => 'nueva1234'])
        ->assertForbidden();
});

it('banco de horas: carga, tarifa sólo con pagos, corrección e importación de la grilla', function () {
    $h = tokenRadioAdmin('jefe_ra');
    $this->withHeaders($h)->postJson('/api/radio/hours', ['radio_operator_id' => $this->ana->id, 'date' => '2026-03-10', 'starts_at' => '10:00',
        'ends_at' => '10:00', 'task' => 'NADA'])->assertUnprocessable()->assertJsonValidationErrors(['ends_at', 'task']);
    $this->withHeaders($h)->postJson('/api/radio/hours', ['radio_operator_id' => $this->opAjeno->id, 'date' => '2026-03-10', 'starts_at' => '10:00',
        'ends_at' => '12:00', 'task' => 'OTRA'])->assertUnprocessable()->assertJsonValidationErrors('radio_operator_id');

    $id = $this->withHeaders($h)->postJson('/api/radio/hours', ['radio_operator_id' => $this->ana->id, 'date' => '2026-03-10', 'starts_at' => '10:00',
        'ends_at' => '11:30', 'task' => 'OTRA', 'rate' => 8000])
        ->assertCreated()->assertJsonPath('data.minutes', 90)->assertJsonPath('data.amount', 12000)->json('data.id');
    $this->withHeaders($h)->putJson("/api/radio/hours/{$id}", ['date' => '2026-03-10', 'starts_at' => '10:00', 'ends_at' => '11:00', 'task' => 'OTRA'])
        ->assertOk()->assertJsonPath('data.amount', 8000);

    // Con radio.horas sin radio.pagos, la tarifa enviada se ignora (igual que la web).
    UserPermission::create(['user_id' => $this->jefe->id, 'permission_key' => 'radio.pagos', 'allowed' => false]);
    $otra = $this->withHeaders($h)->postJson('/api/radio/hours', ['radio_operator_id' => $this->luis->id, 'date' => '2026-03-11', 'starts_at' => '10:00',
        'ends_at' => '11:00', 'task' => 'OTRA', 'rate' => 99999])->assertCreated();
    expect($otra->json('data.rate'))->toEqual(6000);

    $this->withHeaders($h)->getJson("/api/radio/hours?mes=2026-03&operador={$this->ana->id}")->assertOk()
        ->assertJsonPath('data.month', '2026-03')->assertJsonCount(1, 'data.detail')
        ->assertJsonPath('data.can.payments', false);
});

it('liquidación: paga las horas del mes una sola vez (422 y reintento idempotente), con comprobante descargable por JWT', function () {
    RadioHour::create(['restaurant_id' => $this->org->id, 'radio_operator_id' => $this->ana->id, 'date' => '2026-03-05', 'starts_at' => '10:00',
        'ends_at' => '12:00', 'minutes' => 120, 'task' => 'OTRA', 'rate' => 6000, 'amount' => 12000]);
    $h = tokenRadioAdmin('jefe_ra');
    $datos = ['mes' => '2026-03', 'paid_at' => '2026-03-31', 'method' => 'Transferencia',
        'receipt' => UploadedFile::fake()->create('comprobante.pdf', 50, 'application/pdf')];

    $pago = $this->withHeaders($h + ['Idempotency-Key' => 'liq-ana-03'])->post("/api/radio/hours/settle/{$this->ana->id}", $datos, ['Accept' => 'application/json'])
        ->assertCreated()->assertJsonPath('data.amount', 12000)->assertJsonPath('data.kind', RadioPayment::LIQUIDACION)
        ->assertJsonPath('data.has_receipt', true)->assertJsonCount(1, 'data.hours')->json('data');
    // Reintento con la misma clave: la misma respuesta, sin otro pago.
    $this->withHeaders($h + ['Idempotency-Key' => 'liq-ana-03'])->post("/api/radio/hours/settle/{$this->ana->id}", $datos, ['Accept' => 'application/json'])
        ->assertCreated()->assertHeader('Idempotent-Replayed', 'true')->assertJsonPath('data.id', $pago['id']);
    // Otro envío (sin la clave; withHeaders queda pegado entre requests): ya no hay horas sin pagar.
    $this->flushHeaders();
    $this->withHeaders($h)->postJson("/api/radio/hours/settle/{$this->ana->id}", ['mes' => '2026-03', 'paid_at' => '2026-03-31'])
        ->assertUnprocessable()->assertJsonValidationErrors('liquidar');
    expect(RadioPayment::query()->where('radio_operator_id', $this->ana->id)->count())->toBe(1);

    // Las horas pagadas no se corrigen ni se quitan.
    $hora = RadioHour::query()->where('radio_operator_id', $this->ana->id)->first();
    $this->withHeaders($h)->deleteJson("/api/radio/hours/{$hora->id}")->assertUnprocessable()->assertJsonPath('code', 'ALREADY_PAID');

    // Descarga: quien maneja pagos y el propio operador; otro operador no lo ve.
    $this->withHeaders($h)->get("/api/radio/payments/{$pago['id']}/receipt")->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->withHeaders(tokenRadioAdmin('ana_ra'))->get("/api/radio/payments/{$pago['id']}/receipt")->assertOk();
    $this->withHeaders(tokenRadioAdmin('ana_ra'))->getJson("/api/radio/payments/{$pago['id']}")->assertOk()->assertJsonPath('data.can.manage', false);
    $this->withHeaders(tokenRadioAdmin('luis_ra'))->getJson("/api/radio/payments/{$pago['id']}/receipt")->assertNotFound();
    $this->withHeaders(tokenRadioAdmin('admin_otra_ra'))->getJson("/api/radio/payments/{$pago['id']}")->assertNotFound();

    // Anular: las horas vuelven a quedar pendientes.
    $this->withHeaders($h)->deleteJson("/api/radio/payments/{$pago['id']}")->assertOk();
    expect($hora->fresh()->radio_payment_id)->toBeNull()->and(RadioPayment::query()->count())->toBe(0);
});

it('pagos: otro pago con comprobante, totales del mes, validación y aislamiento', function () {
    $h = tokenRadioAdmin('jefe_ra');
    $this->withHeaders($h)->postJson('/api/radio/payments', ['direction' => 'EGRESO', 'concept' => 'X', 'amount' => 0, 'paid_at' => '2026-03-10'])
        ->assertUnprocessable()->assertJsonValidationErrors('amount');
    $this->withHeaders($h)->postJson('/api/radio/payments', ['direction' => 'EGRESO', 'concept' => 'X', 'amount' => 10, 'paid_at' => '2026-03-10',
        'radio_slot_id' => $this->slotAjeno->id])->assertUnprocessable()->assertJsonValidationErrors('radio_slot_id');
    $this->withHeaders($h)->post('/api/radio/payments', ['direction' => 'EGRESO', 'concept' => 'X', 'amount' => 10, 'paid_at' => '2026-03-10',
        'receipt' => UploadedFile::fake()->create('virus.exe', 10)], ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors('receipt');

    $id = $this->withHeaders($h)->post('/api/radio/payments', ['direction' => 'EGRESO', 'concept' => 'Flete', 'amount' => '2500.5',
        'paid_at' => '2026-03-10', 'radio_slot_id' => $this->slot->id, 'radio_operator_id' => $this->luis->id,
        'receipt' => UploadedFile::fake()->image('ticket.jpg')], ['Accept' => 'application/json'])
        ->assertCreated()->assertJsonPath('data.number', '000001')->assertJsonPath('data.program.name', 'Vinilos')
        ->assertJsonPath('data.amount', 2500.5)->json('data.id');
    $this->withHeaders($h)->postJson('/api/radio/payments', ['direction' => 'INGRESO', 'concept' => 'Auspicio', 'amount' => 10000, 'paid_at' => '2026-03-12'])
        ->assertCreated()->assertJsonPath('data.number', '000002');

    $this->withHeaders($h)->getJson('/api/radio/payments?mes=2026-03')->assertOk()
        ->assertJsonCount(2, 'data.payments')->assertJsonPath('data.expenses', 2500.5)->assertJsonPath('data.income', 10000)
        ->assertJsonPath('data.by_operator.0.name', 'Luis');

    $this->withHeaders($h)->post("/api/radio/payments/{$id}/receipt", ['receipt' => UploadedFile::fake()->create('nuevo.pdf', 20, 'application/pdf')],
        ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.receipt_name', 'nuevo.pdf');
    $this->withHeaders(tokenRadioAdmin('admin_otra_ra'))->deleteJson("/api/radio/payments/{$id}")->assertNotFound();
    expect(RadioPayment::find($id))->not->toBeNull();
});

it('la licencia de la API cubre la administración de radio y el mercado, pero no el panel del operador', function () {
    $licencias = app(ModuleLicenseService::class);
    expect($licencias->moduleForApiPath('api/radio/grid'))->toBe('radio')
        ->and($licencias->moduleForApiPath('api/radio/payments/3/receipt'))->toBe('radio')
        ->and($licencias->moduleForApiPath('api/radio/mi-agenda'))->toBeNull()
        ->and($licencias->moduleForApiPath('api/radio/avisos/4/leer'))->toBeNull()
        ->and($licencias->moduleForApiPath('api/market/consignments/2/settle'))->toBe('market');
});
