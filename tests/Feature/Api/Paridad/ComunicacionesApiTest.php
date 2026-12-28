<?php

use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\Contact;
use App\Models\ContactGroup;
use App\Models\FormSource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabase::class);

const COMU_SHEET = 'https://docs.google.com/spreadsheets/d/ComuX_1/edit#gid=1';

beforeEach(function () {
    config(['app.demo_entry' => false]);
    Mail::fake();
    Storage::fake('local');
    $this->org = communityOrg();
    orgUser($this->org, 'MARKETING', ['username' => 'com_mkt']);
    orgUser($this->org, 'ALUMNO', ['username' => 'com_alumno']);
    $this->acepta = Contact::query()->create(['restaurant_id' => $this->org->id, 'kind' => 'ALUMNO', 'name' => 'Acepta', 'email' => 'a@test.com', 'accepts_marketing' => true]);
    $this->noAcepta = Contact::query()->create(['restaurant_id' => $this->org->id, 'kind' => 'ALUMNO', 'name' => 'No acepta', 'accepts_marketing' => false]);

    $this->otraOrg = communityOrg();
    orgUser($this->otraOrg, 'MARKETING', ['username' => 'com_ajeno']);
    $this->contactoAjeno = Contact::query()->create(['restaurant_id' => $this->otraOrg->id, 'kind' => 'ALUMNO', 'name' => 'Ajeno', 'accepts_marketing' => true]);
});

it('sin token 401, sin licencia 403 y sin contacts.campaign 403', function () {
    $this->getJson('/api/campaigns')->assertStatus(401);
    $org = paridadOrgSin('contacts');
    orgUser($org, 'MARKETING', ['username' => 'com_sinlic']);
    $this->withHeaders(paridadAuth('com_sinlic'))->getJson('/api/campaigns')->assertForbidden()->assertJsonPath('code', 'MODULE_DISABLED');
    $this->withHeaders(paridadAuth('com_alumno'))->getJson('/api/campaigns')->assertForbidden();
});

it('guarda un borrador sólo con contactos que aceptaron y lo envía una vez', function () {
    $h = paridadAuth('com_mkt');
    $this->withHeaders($h)->postJson('/api/campaigns', ['title' => 'Inscripciones', 'body' => 'Abrimos cupos'])->assertStatus(201)
        ->assertJsonPath('data.status', 'BORRADOR')->assertJsonPath('data.recipients_preview', 1);
    $id = Campaign::query()->value('id');

    $this->withHeaders($h)->getJson("/api/campaigns/{$id}")->assertOk()
        ->assertJsonPath('data.recipients_meta.total', 1)->assertJsonPath('data.recipients.0.name', 'Acepta');

    $this->withHeaders($h)->postJson("/api/campaigns/{$id}/send")->assertOk()
        ->assertJsonPath('data.status', 'ENVIADA')->assertJsonPath('data.recipients_count', 1);
    $this->withHeaders($h)->postJson("/api/campaigns/{$id}/send")->assertStatus(422)->assertJsonValidationErrors('campaign');

    expect(CampaignRecipient::query()->count())->toBe(1);
    $this->withHeaders($h)->getJson('/api/campaigns')->assertOk()->assertJsonPath('meta.total', 1);
});

it('el envío es idempotente: con la misma clave devuelve la respuesta guardada sin reenviar', function () {
    $h = paridadAuth('com_mkt') + ['Idempotency-Key' => 'campaign-send-1'];
    $id = $this->withHeaders($h)->postJson('/api/campaigns', ['title' => 'Feria', 'body' => 'Sábado', 'send_email' => true])->assertStatus(201)->json('data.id');

    $this->withHeaders($h)->postJson("/api/campaigns/{$id}/send")->assertOk();
    $this->withHeaders($h)->postJson("/api/campaigns/{$id}/send")->assertOk()->assertHeader('Idempotent-Replayed', 'true');

    expect(CampaignRecipient::query()->count())->toBe(1)
        ->and(Campaign::query()->find($id)->recipients_count)->toBe(1);
});

it('valida la campaña y no muestra ni envía campañas ajenas', function () {
    $h = paridadAuth('com_mkt');
    $this->withHeaders($h)->postJson('/api/campaigns', ['title' => 'X'])->assertStatus(422)->assertJsonValidationErrors('body');
    $this->withHeaders($h)->postJson('/api/campaigns', ['title' => 'X', 'body' => 'Y', 'kind' => ['NOPE']])->assertStatus(422);
    $this->withHeaders($h)->postJson('/api/campaigns', ['title' => 'X', 'body' => 'Y', 'link' => 'no-es-url'])->assertStatus(422);

    $ajena = Campaign::query()->create(['restaurant_id' => $this->otraOrg->id, 'title' => 'Ajena', 'body' => 'x']);
    $this->withHeaders($h)->getJson("/api/campaigns/{$ajena->id}")->assertNotFound();
    $this->withHeaders($h)->postJson("/api/campaigns/{$ajena->id}/send")->assertNotFound();
    expect($ajena->fresh()->status)->toBe('BORRADOR');
});

it('crea grupos y agrega sólo contactos de la organización', function () {
    $h = paridadAuth('com_mkt');
    $gid = $this->withHeaders($h)->postJson('/api/contact-groups', ['name' => 'Murga'])->assertCreated()->json('data.id');
    $this->withHeaders($h)->postJson('/api/contact-groups', ['name' => 'Murga'])->assertStatus(422)->assertJsonValidationErrors('name');

    $this->withHeaders($h)->postJson('/api/contact-groups/add', ['group_id' => $gid, 'contact_ids' => [$this->acepta->id, $this->contactoAjeno->id]])
        ->assertOk()->assertJsonPath('data.added', 1)->assertJsonPath('data.contacts_count', 1);
    $this->withHeaders($h)->getJson('/api/contact-groups')->assertOk()->assertJsonPath('data.0.contacts_count', 1);

    $ajeno = ContactGroup::query()->create(['restaurant_id' => $this->otraOrg->id, 'name' => 'Ajeno']);
    $this->withHeaders($h)->postJson('/api/contact-groups/add', ['group_id' => $ajeno->id, 'contact_ids' => [$this->acepta->id]])->assertNotFound();
    $this->withHeaders(paridadAuth('com_alumno'))->postJson('/api/contact-groups', ['name' => 'X'])->assertForbidden();
    expect($ajeno->contacts()->count())->toBe(0);
});

it('edita un formulario y guarda el mapeo de columnas como la web', function () {
    Http::fake(['docs.google.com/*' => Http::response("Marca temporal,Nombre,Mail\n\"01/03/2027 10:00:00\",\"Lía\",\"lia@test.com\"", 200)]);
    $h = paridadAuth('com_mkt');
    $id = $this->withHeaders($h)->postJson('/api/forms', ['name' => 'Inscripciones', 'target' => 'CONTACTOS', 'sheet_url' => COMU_SHEET])->assertCreated()->json('data.id');

    $this->withHeaders($h)->getJson("/api/forms/{$id}")->assertOk()->assertJsonPath('data.mapping.headers.1', 'Nombre');

    $this->withHeaders($h)->putJson("/api/forms/{$id}", ['name' => 'Inscripciones 2027', 'target' => 'CONTACTOS', 'sheet_url' => COMU_SHEET, 'auto_sync' => true])
        ->assertOk()->assertJsonPath('data.name', 'Inscripciones 2027')->assertJsonPath('data.auto_sync', true);
    $this->withHeaders($h)->putJson("/api/forms/{$id}", ['name' => 'X', 'target' => 'CONTACTOS', 'sheet_url' => 'https://example.com/planilla'])->assertStatus(422);

    $this->withHeaders($h)->postJson("/api/forms/{$id}/mapping", ['mapping' => ['name' => 'Columna inventada']])->assertStatus(422);
    $this->withHeaders($h)->postJson("/api/forms/{$id}/mapping", ['mapping' => ['name' => 'Nombre', 'email' => 'Mail']])->assertOk()
        ->assertJsonPath('data.imported', 1)->assertJsonPath('data.mapping.email', 'Mail');
    expect(Contact::query()->where('restaurant_id', $this->org->id)->where('email', 'lia@test.com')->exists())->toBeTrue();

    $ajena = FormSource::query()->create(['restaurant_id' => $this->otraOrg->id, 'name' => 'Ajena', 'target' => 'CONTACTOS', 'is_active' => true]);
    $this->withHeaders($h)->putJson("/api/forms/{$ajena->id}", ['name' => 'X', 'target' => 'CONTACTOS'])->assertNotFound();
    $this->withHeaders($h)->postJson("/api/forms/{$ajena->id}/mapping", ['mapping' => []])->assertNotFound();
});
