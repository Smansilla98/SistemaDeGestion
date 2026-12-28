<?php

use App\Models\NotificationPreference;
use App\Models\UserMessage;
use App\Services\Notifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.demo_entry' => false]);
    $this->org = communityOrg();
    $this->coord = orgUser($this->org, 'COORDINADOR', ['username' => 'msg_coord', 'name' => 'Coordi']);
    $this->alumno = orgUser($this->org, 'ALUMNO', ['username' => 'msg_alumno', 'name' => 'Alu']);
    $this->radio = orgUser($this->org, 'OPERADOR_RADIO', ['username' => 'msg_radio']);
    $this->otraOrg = communityOrg();
    $this->ajeno = orgUser($this->otraOrg, 'COORDINADOR', ['username' => 'msg_ajeno']);
});

it('sin token responde 401', function () {
    $this->getJson('/api/messages')->assertStatus(401);
    $this->getJson('/api/notifications/preferences')->assertStatus(401);
});

it('envía un mensaje a un miembro, aparece en recibidos y al abrirlo queda leído', function () {
    $this->withHeaders(paridadAuth('msg_coord'))->getJson('/api/messages/recipients')->assertOk()
        ->assertJsonFragment(['id' => $this->alumno->id, 'name' => 'Alu'])
        ->assertJsonMissing(['id' => $this->coord->id, 'name' => 'Coordi'])
        ->assertJsonMissing(['id' => $this->ajeno->id]);

    $id = $this->withHeaders(paridadAuth('msg_coord'))->postJson('/api/messages', ['recipient_id' => $this->alumno->id, 'subject' => 'Hola', 'body' => 'Mañana hay clase'])
        ->assertCreated()->assertJsonPath('data.direction', 'sent')->json('data.id');
    expect(notificationsTitled($this->alumno, 'Mensaje de Coordi'))->toBe(1);

    $h = paridadAuth('msg_alumno');
    $this->withHeaders($h)->getJson('/api/messages')->assertOk()
        ->assertJsonPath('meta.unread', 1)->assertJsonPath('data.0.subject', 'Hola')->assertJsonPath('data.0.read_at', null);
    $this->withHeaders($h)->getJson("/api/messages/{$id}")->assertOk()->assertJsonPath('data.body', 'Mañana hay clase');
    expect(UserMessage::query()->find($id)->read_at)->not->toBeNull();

    $this->withHeaders(paridadAuth('msg_coord'))->getJson('/api/messages?folder=sent')->assertOk()->assertJsonPath('meta.total', 1);
});

it('no deja escribir a alguien de otra organización ni a uno mismo (422)', function () {
    $h = paridadAuth('msg_coord');
    $this->withHeaders($h)->postJson('/api/messages', ['recipient_id' => $this->ajeno->id, 'body' => 'x'])->assertStatus(422)->assertJsonValidationErrors('recipient_id');
    $this->withHeaders($h)->postJson('/api/messages', ['recipient_id' => $this->coord->id, 'body' => 'x'])->assertStatus(422);
    $this->withHeaders($h)->postJson('/api/messages', ['recipient_id' => $this->alumno->id])->assertStatus(422)->assertJsonValidationErrors('body');
    expect(UserMessage::query()->count())->toBe(0);
});

it('sin messages.send no envía (403) pero ve su bandeja; un mensaje ajeno es 404', function () {
    $h = paridadAuth('msg_radio');
    $this->withHeaders($h)->postJson('/api/messages', ['recipient_id' => $this->alumno->id, 'body' => 'x'])->assertForbidden();
    $this->withHeaders($h)->getJson('/api/messages')->assertOk();

    $m = UserMessage::query()->create(['restaurant_id' => $this->org->id, 'sender_id' => $this->coord->id, 'recipient_id' => $this->alumno->id, 'body' => 'privado']);
    $this->withHeaders($h)->getJson("/api/messages/{$m->id}")->assertNotFound();
    $this->withHeaders(paridadAuth('msg_ajeno'))->getJson("/api/messages/{$m->id}")->assertNotFound();
});

it('el envío tiene el mismo límite que la web (30 por minuto)', function () {
    $route = collect(Route::getRoutes()->getRoutes())->first(fn ($r) => $r->uri() === 'api/messages' && in_array('POST', $r->methods(), true));
    expect($route->gatherMiddleware())->toContain('throttle:30,1');
});

it('lee y guarda preferencias de avisos por categoría', function () {
    $h = paridadAuth('msg_alumno');
    $r = $this->withHeaders($h)->getJson('/api/notifications/preferences')->assertOk();
    expect($r->json('data'))->toHaveCount(count(Notifier::CATEGORIES))
        ->and($r->json('data.0'))->toBe(['category' => 'inscripciones', 'label' => Notifier::CATEGORIES['inscripciones'], 'in_app' => true, 'email' => false]);

    $this->withHeaders($h)->postJson('/api/notifications/preferences', ['preferences' => [
        ['category' => 'mensajes', 'in_app' => false, 'email' => true],
    ]])->assertOk()->assertJsonFragment(['category' => 'mensajes', 'in_app' => false, 'email' => true]);

    expect(NotificationPreference::query()->where('user_id', $this->alumno->id)->where('category', 'mensajes')->first()->email)->toBeTrue();

    $this->withHeaders($h)->postJson('/api/notifications/preferences', ['preferences' => [['category' => 'nope', 'in_app' => true, 'email' => true]]])
        ->assertStatus(422);
});
