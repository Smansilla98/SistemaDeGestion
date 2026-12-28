<?php

use App\Models\OrganizationMembership;
use App\Models\Printer;
use App\Models\Restaurant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.demo_entry' => false]);
    $this->org = communityOrg();
    orgUser($this->org, 'ADMIN', ['username' => 'org_admin']);
    orgUser($this->org, 'COORDINADOR', ['username' => 'org_coord']);
    $this->otraOrg = communityOrg();
    $this->persona = orgUser($this->otraOrg, 'ALUMNO', ['username' => 'org_persona', 'email' => 'persona@test.com']);
    orgUser($this->otraOrg, 'ADMIN', ['username' => 'org_ajeno']);
    $this->impresoraAjena = Printer::query()->create(['restaurant_id' => $this->otraOrg->id, 'name' => 'Ajena', 'type' => 'kitchen', 'driver' => 'file',
        'connection_type' => 'file', 'paper_width' => 80]);
});

function impresoraPayload(array $extra = []): array
{
    return $extra + ['name' => 'Cocina', 'type' => 'kitchen', 'driver' => 'network', 'connection_type' => 'network',
        'ip_address' => '192.168.0.50', 'port' => 9100, 'paper_width' => 80];
}

it('sin token 401; sólo ADMIN administra la organización (403 para coordinación)', function () {
    $this->getJson('/api/organization')->assertStatus(401);
    $h = paridadAuth('org_coord');
    $this->withHeaders($h)->getJson('/api/organization')->assertForbidden();
    $this->withHeaders($h)->getJson('/api/branches')->assertForbidden();
    $this->withHeaders($h)->getJson('/api/printers')->assertForbidden();
});

it('muestra la organización con módulos y miembros, y edita el tipo', function () {
    $h = paridadAuth('org_admin');
    $this->withHeaders($h)->getJson('/api/organization')->assertOk()
        ->assertJsonPath('data.organization.id', $this->org->id)
        ->assertJsonPath('data.organization.kind', 'ESPACIO_CULTURAL')
        ->assertJsonFragment(['key' => 'documents', 'label' => 'Documentos', 'on' => true]);

    $this->withHeaders($h)->putJson('/api/organization', ['kind' => 'ESCUELA'])->assertOk()->assertJsonPath('data.kind', 'ESCUELA');
    $this->withHeaders($h)->putJson('/api/organization', ['kind' => 'NOPE'])->assertStatus(422);
    expect($this->org->fresh()->kind)->toBe('ESCUELA');
});

it('suma una persona de otra cuenta como miembro y edita su membresía; la ajena es 404', function () {
    $h = paridadAuth('org_admin');
    $id = $this->withHeaders($h)->postJson('/api/organization/members', ['identifier' => 'org_persona', 'role' => 'PROFESOR'])->assertCreated()
        ->assertJsonPath('data.user.id', $this->persona->id)->json('data.id');
    $this->withHeaders($h)->patchJson("/api/organization/members/{$id}", ['role' => 'ALUMNO', 'is_active' => false])->assertOk()->assertJsonPath('data.is_active', false);
    $this->withHeaders($h)->postJson('/api/organization/members', ['identifier' => 'org_persona', 'role' => 'SUPERADMIN'])->assertStatus(422);

    $ajena = OrganizationMembership::query()->create(['restaurant_id' => $this->otraOrg->id, 'user_id' => $this->persona->id, 'role' => 'ALUMNO', 'is_active' => true]);
    $this->withHeaders($h)->patchJson("/api/organization/members/{$ajena->id}", ['role' => 'ALUMNO', 'is_active' => false])->assertNotFound();
});

it('lista, crea y edita sucursales del grupo; no desactiva la actual y lo ajeno es 404', function () {
    $h = paridadAuth('org_admin');
    $id = $this->withHeaders($h)->postJson('/api/branches', ['name' => 'Sede Sur'])->assertCreated()->assertJsonPath('data.is_main', false)->json('data.id');
    $this->withHeaders($h)->getJson('/api/branches')->assertOk()->assertJsonCount(2, 'data.branches');

    $this->withHeaders($h)->putJson("/api/branches/{$id}", ['name' => 'Sede Sur 2', 'is_active' => false])->assertOk()->assertJsonPath('data.is_active', false);
    $this->withHeaders($h)->putJson("/api/branches/{$id}", ['name' => 'Sede Sur 2', 'is_active' => true])->assertOk(); // reactivar
    $this->withHeaders($h)->putJson("/api/branches/{$this->org->id}", ['name' => 'Central', 'is_active' => false])->assertStatus(422)->assertJsonPath('code', 'CURRENT_BRANCH');
    $this->withHeaders($h)->putJson("/api/branches/{$this->otraOrg->id}", ['name' => 'Robada', 'is_active' => true])->assertNotFound();
    $this->withHeaders($h)->postJson('/api/branches', [])->assertStatus(422);
    expect(Restaurant::query()->find($this->otraOrg->id)->name)->not->toBe('Robada');
});

it('CRUD de impresoras acotado a la organización', function () {
    $h = paridadAuth('org_admin');
    $id = $this->withHeaders($h)->postJson('/api/printers', impresoraPayload())->assertCreated()
        ->assertJsonPath('data.is_active', true)->assertJsonPath('data.auto_print', false)->json('data.id');
    $this->withHeaders($h)->postJson('/api/printers', impresoraPayload(['paper_width' => 99]))->assertStatus(422);
    $this->withHeaders($h)->putJson("/api/printers/{$id}", impresoraPayload(['name' => 'Barra', 'auto_print' => true]))->assertOk()->assertJsonPath('data.name', 'Barra');
    $this->withHeaders($h)->getJson('/api/printers')->assertOk()->assertJsonCount(1, 'data');

    $this->withHeaders($h)->putJson("/api/printers/{$this->impresoraAjena->id}", impresoraPayload())->assertNotFound();
    $this->withHeaders($h)->deleteJson("/api/printers/{$this->impresoraAjena->id}")->assertNotFound();
    $this->withHeaders($h)->deleteJson("/api/printers/{$id}")->assertOk();
    expect(Printer::query()->count())->toBe(1);
});

it('cualquier usuario ve los tutoriales en PDF', function () {
    Storage::fake('public');
    Storage::disk('public')->putFileAs('tutoriales', UploadedFile::fake()->create('caja.pdf', 10, 'application/pdf'), 'caja.pdf');
    Storage::disk('public')->put('tutoriales/_meta.json', json_encode(['caja.pdf' => 'Cómo abrir la caja']));

    $this->withHeaders(paridadAuth('org_coord'))->getJson('/api/tutorials')->assertOk()
        ->assertJsonPath('data.0.title', 'Cómo abrir la caja')->assertJsonPath('data.0.name', 'caja.pdf');
});
