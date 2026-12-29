<?php

use App\Models\Contact;
use App\Models\Workshop;
use App\Models\WorkshopEnrollment;
use App\Models\WorkshopEvaluation;
use App\Models\WorkshopSchedule;
use App\Models\WorkshopSession;
use Illuminate\Foundation\Testing\RefreshDatabase;

require_once __DIR__.'/../Community/helpers.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->org = communityOrg();
    orgUser($this->org, 'ADMIN', ['username' => 'admin_tp']);
    orgUser($this->org, 'COORDINADOR', ['username' => 'coord_tp']);
    orgUser($this->org, 'ALUMNO', ['username' => 'alumna_tp']);
    $profeUser = orgUser($this->org, 'PROFESOR', ['username' => 'profe_tp']);
    $profe = Contact::query()->create(['restaurant_id' => $this->org->id, 'kind' => 'PROFESOR', 'name' => 'Marta Profe', 'user_id' => $profeUser->id]);

    // Taller con cupo para una sola persona, ya ocupado por Ana.
    $this->ws = Workshop::query()->create(['restaurant_id' => $this->org->id, 'name' => 'Percusión', 'status' => 'EN_CURSO',
        'capacity' => 1, 'teacher_contact_id' => $profe->id]);
    $this->ana = Contact::query()->create(['restaurant_id' => $this->org->id, 'kind' => 'ALUMNO', 'name' => 'Ana']);
    $this->anaInscripcion = WorkshopEnrollment::query()->create(['workshop_id' => $this->ws->id, 'contact_id' => $this->ana->id,
        'status' => 'ACTIVA', 'enrolled_at' => now()]);
    $this->clase = WorkshopSession::query()->create(['workshop_id' => $this->ws->id, 'date' => today()->addDay()->toDateString(),
        'start_time' => '18:00', 'end_time' => '20:00', 'status' => 'PROGRAMADA']);

    // Otra organización con su propio taller.
    $this->otraOrg = communityOrg();
    orgUser($this->otraOrg, 'ADMIN', ['username' => 'admin_otra_tp']);
    $this->tallerAjeno = Workshop::query()->create(['restaurant_id' => $this->otraOrg->id, 'name' => 'Ajeno', 'status' => 'EN_CURSO']);
    $this->contactoAjeno = Contact::query()->create(['restaurant_id' => $this->otraOrg->id, 'kind' => 'ALUMNO', 'name' => 'Ajena']);
});

/** Token JWT del usuario (los nombres de función son globales: no reusar los de otros tests). */
function tokenTalleresParidad(string $username): array
{
    $token = test()->postJson('/api/auth/login', ['username' => $username, 'password' => 'password123'])->assertOk()->json('data.access_token');

    return ['Authorization' => 'Bearer '.$token];
}

it('inscribe un contacto con cupo libre como confirmado', function () {
    $this->ws->update(['capacity' => 2]);
    $luis = Contact::query()->create(['restaurant_id' => $this->org->id, 'kind' => 'ALUMNO', 'name' => 'Luis']);
    $h = tokenTalleresParidad('coord_tp');

    $this->withHeaders($h)->postJson("/api/workshops/{$this->ws->id}/enrollments", ['contact_id' => $luis->id])
        ->assertCreated()->assertJsonPath('data.status', 'ACTIVA')->assertJsonPath('data.name', 'Luis');

    expect(WorkshopEnrollment::query()->where('workshop_id', $this->ws->id)->where('contact_id', $luis->id)->value('status'))->toBe('ACTIVA');
});

it('al llenar el cupo la inscripción pasa a lista de espera', function () {
    $h = tokenTalleresParidad('coord_tp');

    $this->withHeaders($h)->postJson("/api/workshops/{$this->ws->id}/enrollments", ['new_name' => 'Luis', 'new_phone' => '1155554444'])
        ->assertCreated()->assertJsonPath('data.status', 'EN_ESPERA')->assertJsonPath('data.waitlist_position', 1);

    $this->withHeaders($h)->getJson("/api/workshops/{$this->ws->id}/enrollments")->assertOk()
        ->assertJsonPath('data.capacity', 1)->assertJsonPath('data.active_count', 1)
        ->assertJsonCount(2, 'data.enrollments');
});

it('no admite inscribir sin contacto ni nombre (422)', function () {
    $this->withHeaders(tokenTalleresParidad('coord_tp'))->postJson("/api/workshops/{$this->ws->id}/enrollments", [])
        ->assertUnprocessable();
});

it('cancelar una inscripción libera el cupo para quien esperaba', function () {
    $h = tokenTalleresParidad('coord_tp');
    $this->withHeaders($h)->postJson("/api/workshops/{$this->ws->id}/enrollments", ['new_name' => 'Luis']);
    $luisId = WorkshopEnrollment::query()->where('workshop_id', $this->ws->id)->where('status', 'EN_ESPERA')->value('id');

    $this->withHeaders($h)->postJson("/api/workshops/{$this->ws->id}/enrollments/{$this->anaInscripcion->id}/cancel")
        ->assertOk()->assertJsonPath('data.status', 'CANCELADA')->assertJsonPath('data.promoted', 'Luis');

    expect(WorkshopEnrollment::query()->find($luisId)->status)->toBe('ACTIVA');
});

it('edita una inscripción: datos de la persona, nota y estado', function () {
    $h = tokenTalleresParidad('coord_tp');
    $url = "/api/workshops/{$this->ws->id}/enrollments/{$this->anaInscripcion->id}";

    $this->withHeaders($h)->putJson($url, ['name' => 'Ana Paula', 'status' => 'ACTIVA', 'note' => 'Viene los martes'])
        ->assertOk()->assertJsonPath('data.name', 'Ana Paula')->assertJsonPath('data.note', 'Viene los martes');

    expect($this->ana->fresh()->name)->toBe('Ana Paula');

    $this->withHeaders($h)->putJson($url, ['name' => 'Ana Paula', 'status' => 'CANCELADA'])->assertOk();
    expect($this->anaInscripcion->fresh()->status)->toBe('CANCELADA');
});

it('genera las clases desde los horarios y no duplica al repetir', function () {
    WorkshopSchedule::query()->create(['workshop_id' => $this->ws->id, 'weekday' => 2, 'start_time' => '18:00', 'end_time' => '20:00']);
    $h = tokenTalleresParidad('coord_tp');
    $body = ['from' => today()->toDateString(), 'to' => today()->addDays(14)->toDateString()];

    $this->withHeaders($h)->postJson("/api/workshops/{$this->ws->id}/sessions/generate", $body)
        ->assertOk()->assertJsonPath('data.created', fn ($n) => $n >= 1);
    $cantidad = WorkshopSession::query()->where('workshop_id', $this->ws->id)->count();

    $this->withHeaders($h)->postJson("/api/workshops/{$this->ws->id}/sessions/generate", $body)
        ->assertOk()->assertJsonPath('data.created', 0);
    expect(WorkshopSession::query()->where('workshop_id', $this->ws->id)->count())->toBe($cantidad);
});

it('suspende una clase con nota', function () {
    $this->withHeaders(tokenTalleresParidad('coord_tp'))
        ->putJson("/api/workshops/{$this->ws->id}/sessions/{$this->clase->id}", ['action' => 'cancel', 'note' => 'Feriado'])
        ->assertOk()->assertJsonPath('data.status', 'CANCELADA')->assertJsonPath('data.note', 'Feriado');
});

it('reprograma una clase: queda como reprogramada con la nueva fecha', function () {
    $nueva = today()->addDays(3)->toDateString();
    $this->withHeaders(tokenTalleresParidad('coord_tp'))
        ->putJson("/api/workshops/{$this->ws->id}/sessions/{$this->clase->id}", [
            'action' => 'reschedule', 'date' => $nueva, 'start_time' => '19:00', 'end_time' => '21:00', 'note' => 'Cambio de sala',
        ])->assertOk()->assertJsonPath('data.status', 'REPROGRAMADA')->assertJsonPath('data.date', $nueva);

    expect($this->clase->fresh()->start_time)->toBe('19:00:00');
});

it('crea, lista y borra evaluaciones de un taller', function () {
    $h = tokenTalleresParidad('admin_tp');

    $id = $this->withHeaders($h)->postJson("/api/workshops/{$this->ws->id}/evaluations", [
        'contact_id' => $this->ana->id, 'title' => 'Parcial 1', 'grade' => 'Muy bien', 'comment' => 'Buen ritmo', 'evaluated_on' => today()->toDateString(),
    ])->assertCreated()->assertJsonPath('data.contact_name', 'Ana')->json('data.id');

    $this->withHeaders($h)->getJson("/api/workshops/{$this->ws->id}/evaluations")->assertOk()
        ->assertJsonPath('data.0.title', 'Parcial 1');

    $this->withHeaders($h)->deleteJson("/api/workshops/{$this->ws->id}/evaluations/{$id}")->assertOk();
    expect(WorkshopEvaluation::query()->find($id))->toBeNull();
});

it('no evalúa a alguien que no está inscripto en el taller', function () {
    $this->withHeaders(tokenTalleresParidad('admin_tp'))->postJson("/api/workshops/{$this->ws->id}/evaluations", [
        'contact_id' => $this->contactoAjeno->id, 'title' => 'X', 'evaluated_on' => today()->toDateString(),
    ])->assertUnprocessable();
});

it('sin permiso de escritura responde 403 (profesor gestiona asistencia, no inscripciones)', function () {
    $h = tokenTalleresParidad('profe_tp');

    $this->withHeaders($h)->postJson("/api/workshops/{$this->ws->id}/enrollments", ['new_name' => 'Luis'])->assertForbidden();
    $this->withHeaders($h)->postJson("/api/workshops/{$this->ws->id}/sessions/generate", ['from' => today()->toDateString(), 'to' => today()->addDay()->toDateString()])->assertForbidden();
    $this->withHeaders($h)->putJson("/api/workshops/{$this->ws->id}/sessions/{$this->clase->id}", ['action' => 'cancel'])->assertForbidden();
});

it('un alumno no ve inscriptos ni evaluaciones (403)', function () {
    $h = tokenTalleresParidad('alumna_tp');

    $this->withHeaders($h)->getJson("/api/workshops/{$this->ws->id}/enrollments")->assertForbidden();
    $this->withHeaders($h)->getJson("/api/workshops/{$this->ws->id}/evaluations")->assertForbidden();
});

it('un taller de otra organización responde 404 en todas las rutas nuevas', function () {
    $h = tokenTalleresParidad('admin_tp');
    $ajeno = $this->tallerAjeno->id;

    $this->withHeaders($h)->getJson("/api/workshops/{$ajeno}/enrollments")->assertNotFound();
    $this->withHeaders($h)->postJson("/api/workshops/{$ajeno}/enrollments", ['new_name' => 'Intruso'])->assertNotFound();
    $this->withHeaders($h)->postJson("/api/workshops/{$ajeno}/sessions/generate", ['from' => today()->toDateString(), 'to' => today()->addDay()->toDateString()])->assertNotFound();
    $this->withHeaders($h)->getJson("/api/workshops/{$ajeno}/evaluations")->assertNotFound();
    $this->withHeaders($h)->getJson("/api/workshops/{$ajeno}/contacts")->assertNotFound();

    // Desde la otra organización tampoco se toca una inscripción ni una clase de este taller.
    $otroAdmin = tokenTalleresParidad('admin_otra_tp');
    $this->withHeaders($otroAdmin)->postJson("/api/workshops/{$this->ws->id}/enrollments/{$this->anaInscripcion->id}/cancel")->assertNotFound();
    $this->withHeaders($otroAdmin)->putJson("/api/workshops/{$this->ws->id}/sessions/{$this->clase->id}", ['action' => 'cancel'])->assertNotFound();
    expect($this->anaInscripcion->fresh()->status)->toBe('ACTIVA');
});

it('lista sólo contactos activos de la organización para inscribir', function () {
    $this->withHeaders(tokenTalleresParidad('coord_tp'))->getJson("/api/workshops/{$this->ws->id}/contacts")
        ->assertOk()->assertJsonFragment(['name' => 'Ana'])->assertJsonMissing(['name' => 'Ajena']);
});
