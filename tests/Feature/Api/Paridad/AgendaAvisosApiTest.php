<?php

use App\Models\ActivityCategory;
use App\Models\AgendaNotice;
use App\Models\Workshop;
use Illuminate\Foundation\Testing\RefreshDatabase;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.demo_entry' => false]);
    $this->org = communityOrg();
    orgUser($this->org, 'MARKETING', ['username' => 'ag_mkt']);
    $this->alumno = orgUser($this->org, 'ALUMNO', ['username' => 'ag_alumno']);
    $this->otraOrg = communityOrg();
    orgUser($this->otraOrg, 'MARKETING', ['username' => 'ag_ajeno']);
    $this->catAjena = ActivityCategory::query()->create(['restaurant_id' => $this->otraOrg->id, 'name' => 'Ajena', 'color' => '#000000']);
});

it('sin token 401; sin licencia de talleres y agenda 403', function () {
    $this->postJson('/api/agenda/notices', [])->assertStatus(401);

    $org = paridadOrgSin('workshops');
    orgUser($org, 'MARKETING', ['username' => 'ag_sinlic']);
    $this->withHeaders(paridadAuth('ag_sinlic'))->getJson('/api/agenda/categories')->assertForbidden();
});

it('crea un aviso, avisa a los miembros si se pide y lo lista', function () {
    $h = paridadAuth('ag_mkt');
    $this->withHeaders($h)->postJson('/api/agenda/notices', ['kind' => 'FERIA', 'title' => 'Feria de invierno', 'date' => today()->addDays(3)->toDateString(),
        'time' => '15:00', 'notify' => true])
        ->assertCreated()->assertJsonPath('data.kind_label', 'Feria')->assertJsonPath('data.time', '15:00');

    expect(notificationsTitled($this->alumno, 'Feria de invierno'))->toBe(1);
    $this->withHeaders($h)->getJson('/api/agenda/notices')->assertOk()->assertJsonPath('data.notices.0.title', 'Feria de invierno');
});

it('valida el aviso como la web (tipo, fechas y categoría de la organización)', function () {
    $h = paridadAuth('ag_mkt');
    $base = ['kind' => 'AVISO', 'title' => 'X', 'date' => '2027-05-10'];
    $this->withHeaders($h)->postJson('/api/agenda/notices', ['kind' => 'NOPE'] + $base)->assertStatus(422);
    $this->withHeaders($h)->postJson('/api/agenda/notices', ['end_date' => '2027-05-01'] + $base)->assertStatus(422)->assertJsonValidationErrors('end_date');
    $this->withHeaders($h)->postJson('/api/agenda/notices', ['activity_category_id' => $this->catAjena->id] + $base)->assertStatus(422);
    expect(AgendaNotice::query()->count())->toBe(0);
});

it('un alumno no crea ni borra avisos; un aviso ajeno es 404', function () {
    $n = AgendaNotice::query()->create(['restaurant_id' => $this->org->id, 'kind' => 'AVISO', 'title' => 'Cierre', 'date' => today()]);
    $this->withHeaders(paridadAuth('ag_alumno'))->postJson('/api/agenda/notices', ['kind' => 'AVISO', 'title' => 'X', 'date' => '2027-01-01'])->assertForbidden();
    $this->withHeaders(paridadAuth('ag_alumno'))->deleteJson("/api/agenda/notices/{$n->id}")->assertForbidden();
    $this->withHeaders(paridadAuth('ag_ajeno'))->deleteJson("/api/agenda/notices/{$n->id}")->assertNotFound();
    $this->withHeaders(paridadAuth('ag_mkt'))->deleteJson("/api/agenda/notices/{$n->id}")->assertOk();
    expect(AgendaNotice::query()->count())->toBe(0);
});

it('CRUD de categorías con nombre único por organización', function () {
    $h = paridadAuth('ag_mkt');
    $id = $this->withHeaders($h)->postJson('/api/agenda/categories', ['name' => 'Música', 'color' => '#ff0066'])->assertCreated()->json('data.id');
    $this->withHeaders($h)->postJson('/api/agenda/categories', ['name' => 'Música', 'color' => '#ff0066'])->assertStatus(422)->assertJsonValidationErrors('name');
    $this->withHeaders($h)->postJson('/api/agenda/categories', ['name' => 'Ajena', 'color' => '#ff0066'])->assertCreated(); // mismo nombre en otra org: vale
    $this->withHeaders($h)->postJson('/api/agenda/categories', ['name' => 'Teatro', 'color' => 'rojo'])->assertStatus(422)->assertJsonValidationErrors('color');

    Workshop::query()->create(['restaurant_id' => $this->org->id, 'name' => 'Bombo', 'status' => 'ABIERTO', 'activity_category_id' => $id]);
    $this->withHeaders(paridadAuth('ag_alumno'))->getJson('/api/agenda/categories')->assertOk()->assertJsonFragment(['name' => 'Música', 'uses' => 1]);
    $this->withHeaders(paridadAuth('ag_alumno'))->postJson('/api/agenda/categories', ['name' => 'X', 'color' => '#000000'])->assertForbidden();

    $this->withHeaders($h)->putJson("/api/agenda/categories/{$id}", ['name' => 'Música en vivo', 'color' => '#00ff00'])->assertOk()->assertJsonPath('data.name', 'Música en vivo');
    $this->withHeaders($h)->putJson("/api/agenda/categories/{$this->catAjena->id}", ['name' => 'Y', 'color' => '#00ff00'])->assertNotFound();
    $this->withHeaders($h)->deleteJson("/api/agenda/categories/{$this->catAjena->id}")->assertNotFound();
    $this->withHeaders($h)->deleteJson("/api/agenda/categories/{$id}")->assertOk();
    expect(Workshop::query()->where('name', 'Bombo')->value('activity_category_id'))->toBeNull();
});
