<?php

use App\Models\Contact;
use App\Models\Workshop;
use App\Models\WorkshopEnrollment;
use App\Models\WorkshopSession;
use Illuminate\Foundation\Testing\RefreshDatabase;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.demo_entry' => false]);
    $this->org = communityOrg();
    orgUser($this->org, 'COORDINADOR', ['username' => 'tall_coord']);
    orgUser($this->org, 'PROFESOR', ['username' => 'tall_profe']);
    orgUser($this->org, 'MARKETING', ['username' => 'tall_mkt']);
    $this->profe = Contact::query()->create(['restaurant_id' => $this->org->id, 'kind' => 'PROFESOR', 'name' => 'Zulma Profe']);
    $this->alumna = Contact::query()->create(['restaurant_id' => $this->org->id, 'kind' => 'ALUMNO', 'name' => 'Ana']);
    Contact::query()->create(['restaurant_id' => $this->org->id, 'kind' => 'PROFESOR', 'name' => 'Inactivo', 'is_active' => false]);

    $this->otraOrg = communityOrg();
    orgUser($this->otraOrg, 'COORDINADOR', ['username' => 'tall_ajeno']);
    $this->profeAjeno = Contact::query()->create(['restaurant_id' => $this->otraOrg->id, 'kind' => 'PROFESOR', 'name' => 'Ajeno']);
});

function tallerPayload(array $extra = []): array
{
    return $extra + [
        'name' => 'Murga', 'status' => 'ABIERTO', 'capacity' => 20, 'fee' => '15.000',
        'schedules' => [['weekday' => 2, 'start_time' => '18:00', 'end_time' => '20:00'], ['weekday' => 4, 'start_time' => '', 'end_time' => '']],
    ];
}

it('sin token responde 401 y sin licencia 403', function () {
    $this->postJson('/api/workshops', tallerPayload())->assertStatus(401);

    $org = paridadOrgSin('workshops');
    orgUser($org, 'COORDINADOR', ['username' => 'tall_sinlic']);
    $this->withHeaders(paridadAuth('tall_sinlic'))->postJson('/api/workshops', tallerPayload())->assertForbidden();
});

it('lista los profes posibles: contactos activos de la organización, primero los PROFESOR', function () {
    $r = $this->withHeaders(paridadAuth('tall_coord'))->getJson('/api/workshops/teachers')->assertOk();
    expect(collect($r->json('data'))->pluck('name')->all())->toBe(['Zulma Profe', 'Ana']);

    $this->withHeaders(paridadAuth('tall_coord'))->getJson('/api/workshops/form-options')->assertOk()
        ->assertJsonPath('data.teachers.0.id', $this->profe->id)
        ->assertJsonPath('data.statuses.ABIERTO', Workshop::STATUSES['ABIERTO']);
    $this->withHeaders(paridadAuth('tall_profe'))->getJson('/api/workshops/teachers')->assertForbidden();
});

it('crea un taller con horarios, arancel y clases próximas como la web', function () {
    $r = $this->withHeaders(paridadAuth('tall_coord'))->postJson('/api/workshops', tallerPayload(['teacher_contact_id' => $this->profe->id]))
        ->assertCreated()
        ->assertJsonPath('data.fee_cents', 1500000)
        ->assertJsonPath('data.teacher', 'Zulma Profe')
        ->assertJsonCount(1, 'data.schedules')
        ->assertJsonPath('data.schedules.0.start_time', '18:00');

    $w = Workshop::query()->findOrFail($r->json('data.id'));
    expect($w->restaurant_id)->toBe($this->org->id)
        ->and($r->json('data.sessions_created'))->toBeGreaterThan(0)
        ->and(WorkshopSession::query()->where('workshop_id', $w->id)->count())->toBe($r->json('data.sessions_created'));
});

it('valida como la web: profe de otra organización, fechas y estado', function () {
    $h = paridadAuth('tall_coord');
    $this->withHeaders($h)->postJson('/api/workshops', tallerPayload(['teacher_contact_id' => $this->profeAjeno->id]))
        ->assertStatus(422)->assertJsonValidationErrors('teacher_contact_id');
    $this->withHeaders($h)->postJson('/api/workshops', tallerPayload(['starts_on' => '2027-03-10', 'ends_on' => '2027-03-01']))
        ->assertStatus(422)->assertJsonValidationErrors('ends_on');
    $this->withHeaders($h)->postJson('/api/workshops', tallerPayload(['status' => 'NOPE']))->assertStatus(422);
    expect(Workshop::query()->count())->toBe(0);
});

it('un profe no crea ni edita talleres (403)', function () {
    $w = Workshop::query()->create(['restaurant_id' => $this->org->id, 'name' => 'Teatro', 'status' => 'ABIERTO']);
    $this->withHeaders(paridadAuth('tall_profe'))->postJson('/api/workshops', tallerPayload())->assertForbidden();
    $this->withHeaders(paridadAuth('tall_profe'))->putJson("/api/workshops/{$w->id}", tallerPayload())->assertForbidden();
});

it('edita: cambia horarios y quita las clases futuras del horario borrado; lo ajeno es 404', function () {
    $h = paridadAuth('tall_coord');
    $id = $this->withHeaders($h)->postJson('/api/workshops', tallerPayload())->assertCreated()->json('data.id');

    $this->withHeaders($h)->putJson("/api/workshops/{$id}", tallerPayload(['name' => 'Murga avanzada',
        'schedules' => [['weekday' => 5, 'start_time' => '10:00', 'end_time' => '11:30']]]))
        ->assertOk()->assertJsonPath('data.name', 'Murga avanzada')->assertJsonPath('data.schedules.0.weekday', 5);

    $futuras = WorkshopSession::query()->where('workshop_id', $id)->whereDate('date', '>', today())->get();
    expect($futuras->every(fn ($s) => $s->date->dayOfWeekIso === 5))->toBeTrue();

    $this->withHeaders(paridadAuth('tall_ajeno'))->putJson("/api/workshops/{$id}", tallerPayload())->assertNotFound();
});

it('borra sólo sin inscripciones ni finanzas; exige workshops.delete', function () {
    $h = paridadAuth('tall_coord');
    $libre = Workshop::query()->create(['restaurant_id' => $this->org->id, 'name' => 'Libre', 'status' => 'PROPUESTA']);
    $conAlumnos = Workshop::query()->create(['restaurant_id' => $this->org->id, 'name' => 'Con alumnos', 'status' => 'ABIERTO']);
    WorkshopEnrollment::query()->create(['workshop_id' => $conAlumnos->id, 'contact_id' => $this->alumna->id, 'status' => 'ACTIVA', 'enrolled_at' => now()]);

    $this->withHeaders(paridadAuth('tall_mkt'))->deleteJson("/api/workshops/{$libre->id}")->assertForbidden();
    $this->withHeaders($h)->deleteJson("/api/workshops/{$conAlumnos->id}")->assertStatus(422)->assertJsonPath('code', 'HAS_HISTORY');
    $this->withHeaders(paridadAuth('tall_ajeno'))->deleteJson("/api/workshops/{$libre->id}")->assertNotFound();
    $this->withHeaders($h)->deleteJson("/api/workshops/{$libre->id}")->assertOk();

    expect(Workshop::query()->whereKey($libre->id)->exists())->toBeFalse()
        ->and(Workshop::query()->whereKey($conAlumnos->id)->exists())->toBeTrue();
});
