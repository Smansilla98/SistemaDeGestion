<?php

use App\Models\Document;
use App\Models\DocumentVersion;
use App\Services\Documents\DocumentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.demo_entry' => false]);
    Storage::fake(DocumentService::DISK);
    $this->org = communityOrg();
    $this->coord = orgUser($this->org, 'COORDINADOR', ['username' => 'doc_coord']);
    $this->alumno = orgUser($this->org, 'ALUMNO', ['username' => 'doc_alumno']);
    $this->otraOrg = communityOrg();
    orgUser($this->otraOrg, 'COORDINADOR', ['username' => 'doc_ajeno']);

    $this->borrador = Document::query()->create(['restaurant_id' => $this->org->id, 'title' => 'Borrador interno', 'category' => 'REGLAMENTO',
        'visibility' => 'MIEMBROS', 'status' => 'BORRADOR', 'created_by' => $this->coord->id]);
    $this->publicado = Document::query()->create(['restaurant_id' => $this->org->id, 'title' => 'Reglamento 2027', 'category' => 'REGLAMENTO',
        'visibility' => 'MIEMBROS', 'status' => 'PUBLICADO', 'created_by' => $this->coord->id]);
    $this->version = app(DocumentService::class)->addVersion($this->publicado, UploadedFile::fake()->create('reglamento.pdf', 20, 'application/pdf'), $this->coord);
});

it('sin token responde 401', function () {
    $this->getJson('/api/documents')->assertStatus(401);
});

it('sin licencia de documentos responde 403', function () {
    $org = paridadOrgSin('documents');
    orgUser($org, 'COORDINADOR', ['username' => 'doc_sinlic']);
    $this->withHeaders(paridadAuth('doc_sinlic'))->getJson('/api/documents')->assertForbidden()->assertJsonPath('code', 'MODULE_DISABLED');
});

it('gestión ve todos; un alumno sólo lo publicado para miembros, con el mismo filtro de categoría', function () {
    $this->withHeaders(paridadAuth('doc_coord'))->getJson('/api/documents')->assertOk()
        ->assertJsonPath('meta.total', 2)->assertJsonPath('meta.can_manage', true);

    $this->withHeaders(paridadAuth('doc_alumno'))->getJson('/api/documents')->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.title', 'Reglamento 2027')
        ->assertJsonPath('data.0.latest_version.version', 1)
        ->assertJsonPath('meta.can_manage', false);

    $this->withHeaders(paridadAuth('doc_coord'))->getJson('/api/documents?category=LOGO')->assertOk()->assertJsonPath('meta.total', 0);
    $this->withHeaders(paridadAuth('doc_coord'))->getJson('/api/documents?category=NOPE')->assertStatus(422);
});

it('el detalle trae las versiones; un borrador no es visible para un alumno y lo ajeno es 404', function () {
    $this->withHeaders(paridadAuth('doc_alumno'))->getJson("/api/documents/{$this->publicado->id}")->assertOk()
        ->assertJsonPath('data.versions.0.version', 1)
        ->assertJsonPath('data.versions.0.original_name', 'reglamento.pdf');

    $this->withHeaders(paridadAuth('doc_alumno'))->getJson("/api/documents/{$this->borrador->id}")->assertForbidden();
    $this->withHeaders(paridadAuth('doc_ajeno'))->getJson("/api/documents/{$this->publicado->id}")->assertNotFound();
});

it('crea un documento multipart con su primera versión y valida el archivo', function () {
    $h = paridadAuth('doc_coord');

    $r = $this->withHeaders($h)->post('/api/documents', [
        'title' => 'Manual de bienvenida', 'category' => 'MATERIAL', 'visibility' => 'MIEMBROS', 'publish' => '1',
        'file' => UploadedFile::fake()->create('manual.pdf', 30, 'application/pdf'),
    ], ['Accept' => 'application/json'])->assertCreated()
        ->assertJsonPath('data.status', 'PUBLICADO')
        ->assertJsonPath('data.latest_version.version', 1);

    $doc = Document::query()->findOrFail($r->json('data.id'));
    expect($doc->restaurant_id)->toBe($this->org->id)
        ->and(Storage::disk(DocumentService::DISK)->exists($doc->latestVersion()->path))->toBeTrue();

    $this->withHeaders($h)->postJson('/api/documents', ['title' => 'Sin archivo', 'category' => 'MATERIAL', 'visibility' => 'MIEMBROS'])
        ->assertStatus(422)->assertJsonValidationErrors('file');
});

it('un alumno no puede crear, editar ni subir versiones', function () {
    $h = paridadAuth('doc_alumno');
    $this->withHeaders($h)->post('/api/documents', ['title' => 'X', 'category' => 'OTRO', 'visibility' => 'MIEMBROS',
        'file' => UploadedFile::fake()->create('x.pdf', 5, 'application/pdf')], ['Accept' => 'application/json'])->assertForbidden();
    $this->withHeaders($h)->putJson("/api/documents/{$this->publicado->id}", ['title' => 'X', 'category' => 'OTRO', 'visibility' => 'MIEMBROS', 'status' => 'BORRADOR'])
        ->assertForbidden();
    $this->withHeaders($h)->post("/api/documents/{$this->publicado->id}/versions", ['file' => UploadedFile::fake()->create('x.pdf', 5, 'application/pdf')],
        ['Accept' => 'application/json'])->assertForbidden();
});

it('editar a PUBLICADO publica y avisa; una versión nueva suma 1', function () {
    $h = paridadAuth('doc_coord');

    $this->withHeaders($h)->putJson("/api/documents/{$this->borrador->id}", ['title' => 'Borrador listo', 'category' => 'REGLAMENTO',
        'visibility' => 'MIEMBROS', 'status' => 'PUBLICADO'])->assertOk()
        ->assertJsonPath('data.status', 'PUBLICADO')
        ->assertJsonPath('data.title', 'Borrador listo');
    expect($this->borrador->fresh()->published_at)->not->toBeNull()
        ->and(notificationsTitled($this->alumno, 'Borrador listo'))->toBe(1);

    $this->withHeaders($h)->post("/api/documents/{$this->publicado->id}/versions", ['note' => 'Corrección',
        'file' => UploadedFile::fake()->create('v2.pdf', 10, 'application/pdf')], ['Accept' => 'application/json'])
        ->assertCreated()->assertJsonPath('data.version', 2)->assertJsonPath('data.note', 'Corrección');

    $this->withHeaders($h)->putJson("/api/documents/{$this->publicado->id}", ['title' => 'X'])->assertStatus(422);
    $this->withHeaders(paridadAuth('doc_ajeno'))->putJson("/api/documents/{$this->publicado->id}", ['title' => 'X', 'category' => 'OTRO',
        'visibility' => 'MIEMBROS', 'status' => 'BORRADOR'])->assertNotFound();
});

it('descarga el binario con JWT; lo no visible o ajeno es 404', function () {
    $this->withHeaders(paridadAuth('doc_alumno'))->get("/api/documents/{$this->publicado->id}/versions/{$this->version->id}/download")
        ->assertOk()->assertDownload('reglamento.pdf');

    $v = app(DocumentService::class)->addVersion($this->borrador, UploadedFile::fake()->create('b.pdf', 5, 'application/pdf'), $this->coord);
    $this->withHeaders(paridadAuth('doc_alumno'))->getJson("/api/documents/{$this->borrador->id}/versions/{$v->id}/download")->assertNotFound();
    $this->withHeaders(paridadAuth('doc_ajeno'))->getJson("/api/documents/{$this->publicado->id}/versions/{$this->version->id}/download")->assertNotFound();
    // Versión de otro documento con el id de este documento: 404.
    $this->withHeaders(paridadAuth('doc_coord'))->getJson("/api/documents/{$this->publicado->id}/versions/{$v->id}/download")->assertNotFound();
    $this->flushHeaders()->get("/api/documents/{$this->publicado->id}/versions/{$this->version->id}/download", ['Accept' => 'application/json'])->assertStatus(401);
    expect(DocumentVersion::query()->count())->toBe(2);
});
