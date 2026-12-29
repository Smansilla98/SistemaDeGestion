<?php

use App\Models\Contact;
use App\Models\FormSource;
use App\Models\FormSourceRow;
use App\Models\Restaurant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/../Community/helpers.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.demo_entry' => false]);
    Storage::fake('local');
    $this->org = communityOrg();
    $this->coordinador = orgUser($this->org, 'COORDINADOR', ['username' => 'coord_forms']);
    $this->marketing = orgUser($this->org, 'MARKETING', ['username' => 'mkt_forms']);
    $this->alumno = orgUser($this->org, 'ALUMNO', ['username' => 'alumno_forms']);
});

const FORMS_SHEET = 'https://docs.google.com/spreadsheets/d/AbC123_x/edit#gid=777';

function formulariosTokenFor(string $username): array
{
    $token = test()->postJson('/api/auth/login', ['username' => $username, 'password' => 'password123'])->assertOk()->json('data.access_token');

    return ['Authorization' => 'Bearer '.$token];
}

/** Planilla de respuestas con encabezados que el mapeo automático reconoce (destino CONTACTOS). */
function formulariosCsv(array $rows): string
{
    $lines = ['Marca temporal,Nombre y apellido,Correo,WhatsApp'];
    foreach ($rows as $r) {
        $lines[] = implode(',', array_map(fn ($v) => '"'.str_replace('"', '""', $v).'"', $r));
    }

    return implode("\n", $lines);
}

function formulariosSource(Restaurant $org, array $attrs = []): FormSource
{
    return FormSource::query()->create($attrs + [
        'restaurant_id' => $org->id, 'name' => 'Contactos 2027', 'target' => 'CONTACTOS',
        'sheet_url' => FORMS_SHEET, 'mapping' => ['name' => 'Nombre y apellido', 'email' => 'Correo', 'phone' => 'WhatsApp'],
        'headers' => ['Marca temporal', 'Nombre y apellido', 'Correo', 'WhatsApp'], 'is_active' => true,
    ]);
}

it('crea una fuente con un link de Google Sheets válido y baja la planilla', function () {
    Http::fake(['docs.google.com/*' => Http::response(formulariosCsv([['29/10/2026 10:00:00', 'Ana Pérez', 'ana@test.com', '11 5555 0001']]), 200)]);
    $h = formulariosTokenFor('coord_forms');

    $this->withHeaders($h)->postJson('/api/forms', ['name' => 'Inscripciones 2027', 'target' => 'CONTACTOS', 'sheet_url' => FORMS_SHEET])
        ->assertCreated()
        ->assertJsonPath('data.name', 'Inscripciones 2027')
        ->assertJsonPath('data.pending_count', 1);

    $source = FormSource::query()->firstOrFail();
    expect($source->restaurant_id)->toBe($this->org->id)->and($source->created_by)->toBe($this->coordinador->id)
        ->and($source->mapping)->toMatchArray(['name' => 'Nombre y apellido', 'email' => 'Correo']);
});

it('rechaza un link que no es de Google Sheets y no guarda nada', function () {
    Http::fake();
    $h = formulariosTokenFor('coord_forms');

    $this->withHeaders($h)->postJson('/api/forms', ['name' => 'Malo', 'target' => 'CONTACTOS', 'sheet_url' => 'https://evil.example.com/planilla'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('sheet_url');
    $this->withHeaders($h)->postJson('/api/forms', ['name' => 'Form', 'target' => 'CONTACTOS', 'sheet_url' => 'https://docs.google.com/forms/d/xyz/viewform'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('sheet_url');

    expect(FormSource::query()->count())->toBe(0);
    Http::assertNothingSent();
});

it('sincroniza una fuente, no repite respuestas y expone las filas por estado', function () {
    $source = formulariosSource($this->org);
    $rows = [
        ['29/10/2026 10:00:00', 'Ana Pérez', 'ana@test.com', '11 5555 0001'],
        ['29/10/2026 11:00:00', 'Beto Gil', 'beto@test.com', '11 5555 0002'],
    ];
    Http::fake(['docs.google.com/*' => Http::response(formulariosCsv($rows), 200)]);
    $h = formulariosTokenFor('coord_forms');

    $this->withHeaders($h)->postJson("/api/forms/{$source->id}/sync")
        ->assertOk()
        ->assertJsonPath('data.imported', 2)
        ->assertJsonPath('data.errors', 0);
    Http::assertSent(fn ($r) => $r->url() === 'https://docs.google.com/spreadsheets/d/AbC123_x/export?format=csv&gid=777');

    // Segunda sincronización con las mismas respuestas: no se repiten.
    $this->withHeaders($h)->postJson("/api/forms/{$source->id}/sync")->assertOk()->assertJsonPath('data.imported', 0);
    expect(Contact::query()->where('restaurant_id', $this->org->id)->count())->toBe(2)
        ->and(FormSourceRow::query()->where('form_source_id', $source->id)->where('status', 'IMPORTADA')->count())->toBe(2);

    $this->withHeaders($h)->getJson("/api/forms/{$source->id}")
        ->assertOk()
        ->assertJsonPath('data.source.id', $source->id)
        ->assertJsonPath('data.source.pending_count', 0)
        ->assertJsonPath('data.counts.IMPORTADA', 2)
        ->assertJsonCount(2, 'data.rows');

    $this->withHeaders($h)->getJson("/api/forms/{$source->id}?estado=ERROR")->assertOk()->assertJsonCount(0, 'data.rows');
});

it('lista sólo los formularios de la organización propia y responde 404 a los ajenos', function () {
    $otra = communityOrg();
    $propio = formulariosSource($this->org);
    $ajeno = formulariosSource($otra, ['name' => 'De otra organización']);
    $h = formulariosTokenFor('coord_forms');

    $this->withHeaders($h)->getJson('/api/forms')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $propio->id);

    $this->withHeaders($h)->getJson("/api/forms/{$ajeno->id}")->assertNotFound();
    $this->withHeaders($h)->postJson("/api/forms/{$ajeno->id}/sync")->assertNotFound();
    $this->withHeaders(formulariosTokenFor('mkt_forms'))->deleteJson("/api/forms/{$ajeno->id}")->assertNotFound();

    expect(FormSource::withoutGlobalScopes()->whereKey($ajeno->id)->exists())->toBeTrue();
});

it('responde 403 sin permiso: alumno no lista, coordinación no borra', function () {
    $source = formulariosSource($this->org);

    $this->withHeaders(formulariosTokenFor('alumno_forms'))->getJson('/api/forms')->assertForbidden();
    $this->withHeaders(formulariosTokenFor('alumno_forms'))->getJson("/api/forms/{$source->id}")->assertForbidden();

    $this->withHeaders(formulariosTokenFor('coord_forms'))->deleteJson("/api/forms/{$source->id}")->assertForbidden();
    expect(FormSource::query()->whereKey($source->id)->exists())->toBeTrue();

    $this->withHeaders(formulariosTokenFor('mkt_forms'))->deleteJson("/api/forms/{$source->id}")->assertOk();
    expect(FormSource::query()->whereKey($source->id)->exists())->toBeFalse();
});
