<?php

use App\Models\Contact;
use Illuminate\Foundation\Testing\RefreshDatabase;

require_once __DIR__.'/../Community/helpers.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.demo_entry' => false]);
    $this->org = communityOrg();
    $this->admin = orgUser($this->org, 'ADMIN', ['username' => 'admin_contactos']);
    $this->mozo = orgUser($this->org, 'MOZO', ['username' => 'mozo_contactos']);
    $this->token = $this->postJson('/api/auth/login', ['username' => 'admin_contactos', 'password' => 'password123'])->json('data.access_token');
    $this->tokenMozo = $this->postJson('/api/auth/login', ['username' => 'mozo_contactos', 'password' => 'password123'])->json('data.access_token');
});

function api(object $t, string $method, string $uri, array $body = [], ?string $token = null)
{
    return $t->withHeaders(['Authorization' => 'Bearer '.($token ?? $t->token)])->json($method, "/api/{$uri}", $body);
}

it('crea, lista, busca, edita y borra contactos con etiquetas', function () {
    $r = $this->withHeaders(['Authorization' => 'Bearer '.$this->token])->postJson('/api/contacts', [
        'name' => 'María Gómez', 'kind' => 'ALUMNO', 'email' => 'maria@example.com', 'tags' => ['taller', 'vecina'],
    ])->assertStatus(201)->assertJsonPath('data.tags.0', 'taller');
    $id = $r->json('data.id');

    $this->withHeaders(['Authorization' => 'Bearer '.$this->token])->getJson('/api/contacts?q=Gómez')
        ->assertOk()->assertJsonPath('data.meta.total', 1)->assertJsonPath('data.data.0.name', 'María Gómez');

    $this->withHeaders(['Authorization' => 'Bearer '.$this->token])->putJson("/api/contacts/{$id}", [
        'name' => 'María Gómez', 'kind' => 'ALUMNO', 'accepts_marketing' => true, 'tags' => ['taller'],
    ])->assertOk()->assertJsonPath('data.accepts_marketing', true);
    expect(Contact::find($id)->marketing_consent_at)->not->toBeNull();

    $this->withHeaders(['Authorization' => 'Bearer '.$this->token])->deleteJson("/api/contacts/{$id}")->assertOk();
    expect(Contact::find($id))->toBeNull();
});

it('un contacto de otra organización no se ve ni se edita', function () {
    $otra = communityOrg();
    $ajeno = Contact::create(['restaurant_id' => $otra->id, 'name' => 'Ajeno', 'kind' => 'PUBLICO', 'is_active' => true]);

    $this->withHeaders(['Authorization' => 'Bearer '.$this->token])->getJson("/api/contacts/{$ajeno->id}")->assertNotFound();
    $this->withHeaders(['Authorization' => 'Bearer '.$this->token])->putJson("/api/contacts/{$ajeno->id}", ['name' => 'X', 'kind' => 'PUBLICO'])->assertNotFound();
});

it('valida el tipo de contacto', function () {
    $this->withHeaders(['Authorization' => 'Bearer '.$this->token])->postJson('/api/contacts', ['name' => 'X', 'kind' => 'INVENTADO'])
        ->assertStatus(422)->assertJsonValidationErrors('kind');
});
