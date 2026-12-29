<?php

use App\Models\ActivityEntry;
use App\Models\Contact;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Workshop;
use App\Models\WorkshopEnrollment;
use Illuminate\Foundation\Testing\RefreshDatabase;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.demo_entry' => false]);
    $this->org = communityOrg();
    $this->admin = orgUser($this->org, 'ADMIN', ['username' => 'admin_borra_taller']);
    $this->profe = orgUser($this->org, 'PROFESOR', ['username' => 'profe_borra_taller']);
    $this->workshop = Workshop::query()->create(['restaurant_id' => $this->org->id, 'name' => 'Cerámica', 'status' => 'ABIERTO']);
});

it('el administrador elimina un taller sin inscripciones ni movimientos', function () {
    $this->actingAs($this->admin)->delete(route('workshops.destroy', $this->workshop))
        ->assertRedirect(route('workshops.index'))
        ->assertSessionHas('success');

    expect(Workshop::withoutGlobalScopes()->whereKey($this->workshop->id)->exists())->toBeFalse();
});

it('no elimina un taller que tiene inscripciones y avisa cómo cerrarlo', function () {
    $contacto = Contact::query()->create(['restaurant_id' => $this->org->id, 'name' => 'Ana', 'kind' => 'ALUMNO', 'is_active' => true]);
    WorkshopEnrollment::query()->create(['workshop_id' => $this->workshop->id, 'contact_id' => $contacto->id, 'status' => 'ACTIVA', 'enrolled_at' => now()]);

    $this->actingAs($this->admin)->delete(route('workshops.destroy', $this->workshop))
        ->assertRedirect()
        ->assertSessionHas('error');

    expect(Workshop::withoutGlobalScopes()->whereKey($this->workshop->id)->exists())->toBeTrue();
});

it('no elimina un taller con movimientos de finanzas', function () {
    ActivityEntry::query()->create([
        'restaurant_id' => $this->org->id, 'entryable_type' => 'workshop', 'entryable_id' => $this->workshop->id,
        'type' => 'INGRESO', 'concept' => 'Cuota', 'amount_cents' => 100000, 'date' => now()->toDateString(),
        'recorded_by' => $this->admin->id,
    ]);

    $this->actingAs($this->admin)->delete(route('workshops.destroy', $this->workshop))->assertSessionHas('error');

    expect(Workshop::withoutGlobalScopes()->whereKey($this->workshop->id)->exists())->toBeTrue();
});

it('un profesor no puede eliminar talleres', function () {
    $this->actingAs($this->profe)->delete(route('workshops.destroy', $this->workshop))->assertForbidden();

    expect(Workshop::withoutGlobalScopes()->whereKey($this->workshop->id)->exists())->toBeTrue();
});

it('no se puede eliminar un taller de otra organización', function () {
    $otra = communityOrg(true, 'ESPACIO_CULTURAL');
    $ajeno = Workshop::query()->create(['restaurant_id' => $otra->id, 'name' => 'Ajeno', 'status' => 'ABIERTO']);

    $this->actingAs($this->admin)->delete(route('workshops.destroy', $ajeno))->assertNotFound();

    expect(Workshop::withoutGlobalScopes()->whereKey($ajeno->id)->exists())->toBeTrue();
});

it('la ficha del taller muestra el botón de eliminar sólo a quien tiene permiso', function () {
    // El profe ve sólo sus talleres: se le asigna como docente para poder abrir la ficha.
    $docente = orgUser($this->org, 'PROFESOR', ['username' => 'profe_ficha_taller']);
    $contactoDocente = Contact::query()->create(['restaurant_id' => $this->org->id, 'name' => 'Docente', 'kind' => 'PROFESOR', 'user_id' => $docente->id, 'is_active' => true]);
    $this->workshop->update(['teacher_contact_id' => $contactoDocente->id]);

    $this->actingAs($docente)->get(route('workshops.show', $this->workshop))->assertOk()
        ->assertDontSee('Eliminar taller');
});

it('no elimina un taller que tiene consumos de stock registrados', function () {
    $producto = Product::query()->create(['restaurant_id' => $this->org->id, 'name' => 'Té', 'price' => 100, 'is_active' => true]);
    StockMovement::query()->create([
        'restaurant_id' => $this->org->id, 'product_id' => $producto->id, 'user_id' => $this->admin->id,
        'type' => 'SALIDA', 'quantity' => -2, 'previous_stock' => 10, 'new_stock' => 8,
        'reason' => 'Consumo en taller', 'reference' => 'taller:'.$this->workshop->id,
    ]);

    $this->actingAs($this->admin)->delete(route('workshops.destroy', $this->workshop))->assertSessionHas('error');

    expect(Workshop::withoutGlobalScopes()->whereKey($this->workshop->id)->exists())->toBeTrue();
});
