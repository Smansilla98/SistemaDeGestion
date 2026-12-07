<?php

use App\Models\Contact;
use App\Models\Order;
use App\Models\Restaurant;
use App\Models\User;
use App\Models\Workshop;
use App\Models\WorkshopEnrollment;
use App\Models\WorkshopEvaluation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

require_once __DIR__.'/../Community/helpers.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->org = communityOrg();
    orgUser($this->org, 'ADMIN', ['username' => 'admin_tlc']);
    $this->ws = Workshop::query()->create(['restaurant_id' => $this->org->id, 'name' => 'Guitarra', 'status' => 'EN_CURSO', 'capacity' => 5]);
    $this->ana = Contact::query()->create(['restaurant_id' => $this->org->id, 'kind' => 'ALUMNO', 'name' => 'Ana']);
    $this->inscripcion = WorkshopEnrollment::query()->create(['workshop_id' => $this->ws->id, 'contact_id' => $this->ana->id,
        'status' => 'ACTIVA', 'enrolled_at' => now()]);
    $this->token = test()->postJson('/api/auth/login', ['username' => 'admin_tlc', 'password' => 'password123'])->assertOk()->json('data.access_token');
    $this->h = ['Authorization' => 'Bearer '.$this->token];
});

it('corrige una evaluación y conserva el alumno', function () {
    $ev = WorkshopEvaluation::query()->create(['workshop_id' => $this->ws->id, 'contact_id' => $this->ana->id,
        'title' => 'Parcial', 'grade' => 'Regular', 'evaluated_on' => today()->toDateString(), 'recorded_by' => User::query()->where('username', 'admin_tlc')->value('id')]);

    $this->withHeaders($this->h)->putJson("/api/workshops/{$this->ws->id}/evaluations/{$ev->id}", [
        'title' => 'Parcial corregido', 'grade' => 'Bien', 'comment' => 'Mejoró', 'evaluated_on' => today()->toDateString(),
    ])->assertOk()->assertJsonPath('data.title', 'Parcial corregido')->assertJsonPath('data.contact_name', 'Ana');

    expect($ev->fresh()->grade)->toBe('Bien');
});

it('borra una inscripción cargada por error (sin pagos)', function () {
    $this->withHeaders($this->h)->deleteJson("/api/workshops/{$this->ws->id}/enrollments/{$this->inscripcion->id}")->assertOk();
    expect(WorkshopEnrollment::query()->find($this->inscripcion->id))->toBeNull();
});

it('una inscripción de otra organización no se puede borrar (404)', function () {
    $otra = communityOrg();
    orgUser($otra, 'ADMIN', ['username' => 'admin_tlc_otra']);
    $token = test()->postJson('/api/auth/login', ['username' => 'admin_tlc_otra', 'password' => 'password123'])->json('data.access_token');

    $this->withHeaders(['Authorization' => 'Bearer '.$token])
        ->deleteJson("/api/workshops/{$this->ws->id}/enrollments/{$this->inscripcion->id}")->assertNotFound();
    expect($this->inscripcion->fresh())->not->toBeNull();
});

it('con lock_version desactualizado responde 409 y no pisa el pedido', function () {
    $pedido = Order::factory()->create(['restaurant_id' => $this->org->id, 'table_id' => null, 'status' => 'ABIERTO', 'customer_name' => 'Original', 'lock_version' => 0]);

    // Primer guardado: versión 0 → 1.
    $this->withHeaders($this->h)->putJson("/api/orders/{$pedido->id}", ['customer_name' => 'Primero', 'lock_version' => 0])
        ->assertOk();
    expect($pedido->fresh()->lock_version)->toBe(1)->and($pedido->fresh()->customer_name)->toBe('Primero');

    // Otro dispositivo llegó con la versión vieja (0): rechazado.
    $this->withHeaders($this->h)->putJson("/api/orders/{$pedido->id}", ['customer_name' => 'Pisado', 'lock_version' => 0])
        ->assertStatus(409)
        ->assertJsonPath('code', 'STALE_ORDER');
    expect($pedido->fresh()->customer_name)->toBe('Primero');
});

it('sin lock_version la actualización sigue funcionando como antes', function () {
    $pedido = Order::factory()->create(['restaurant_id' => $this->org->id, 'table_id' => null, 'status' => 'ABIERTO', 'customer_name' => 'Uno']);

    $this->withHeaders($this->h)->putJson("/api/orders/{$pedido->id}", ['customer_name' => 'Dos'])->assertOk();
    expect($pedido->fresh()->customer_name)->toBe('Dos');
});
