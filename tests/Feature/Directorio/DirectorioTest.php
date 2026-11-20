<?php

use App\Models\Client;
use App\Models\Restaurant;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Campos\CamposService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.demo_entry' => false]);
    $this->org = Restaurant::factory()->create(['is_active' => true]);
    $this->admin = User::factory()->create(['restaurant_id' => $this->org->id, 'role' => 'ADMIN', 'is_active' => true]);
});

it('crea un cliente con sus campos personalizados y lo lista', function () {
    app(CamposService::class)->definir($this->org->id, CamposService::AMBITO_INSTALACION, 'cliente', [
        'clave' => 'cuit', 'etiqueta' => 'CUIT', 'tipo' => 'texto', 'reglas' => ['requerido' => true],
    ]);

    $this->actingAs($this->admin)->post(route('directorio.store', 'clientes'), [
        'name' => 'Ana Cliente', 'email' => 'ana@ejemplo.com', 'campos' => ['cuit' => '20-30123456-7'],
    ])->assertRedirect(route('directorio.index', 'clientes'));

    $cliente = Client::query()->where('name', 'Ana Cliente')->sole();
    expect($cliente->restaurant_id)->toBe($this->org->id)
        ->and(app(CamposService::class)->valores('cliente', $this->org->id, $cliente->id))->toMatchArray(['cuit' => '20-30123456-7']);

    $this->actingAs($this->admin)->get(route('directorio.index', 'clientes'))->assertSee('Ana Cliente');
});

it('un cliente sin el campo requerido no se crea', function () {
    app(CamposService::class)->definir($this->org->id, CamposService::AMBITO_INSTALACION, 'cliente', [
        'clave' => 'cuit', 'etiqueta' => 'CUIT', 'tipo' => 'texto', 'reglas' => ['requerido' => true],
    ]);

    $this->actingAs($this->admin)->post(route('directorio.store', 'clientes'), ['name' => 'Sin CUIT'])
        ->assertSessionHasErrors('cuit');
    expect(Client::query()->where('name', 'Sin CUIT')->count())->toBe(0);
});

it('el proveedor se edita y su estado activo se guarda', function () {
    $proveedor = Supplier::factory()->create(['restaurant_id' => $this->org->id, 'name' => 'Frutas SA', 'is_active' => true]);

    $this->actingAs($this->admin)->put(route('directorio.update', ['proveedores', $proveedor->id]), [
        'name' => 'Frutas SA', 'contact_name' => 'Juan', 'is_active' => '0',
    ])->assertRedirect();

    expect($proveedor->fresh())->is_active->toBeFalse()
        ->and($proveedor->fresh()->contact_name)->toBe('Juan');
});

it('no se puede editar ni eliminar un cliente de otro restaurante', function () {
    $otro = Restaurant::factory()->create(['is_active' => true]);
    $ajeno = Client::query()->create(['restaurant_id' => $otro->id, 'name' => 'Cliente ajeno']);

    $this->actingAs($this->admin)->get(route('directorio.edit', ['clientes', $ajeno->id]))->assertNotFound();
    $this->actingAs($this->admin)->put(route('directorio.update', ['clientes', $ajeno->id]), ['name' => 'Hackeado'])->assertNotFound();
    $this->actingAs($this->admin)->delete(route('directorio.destroy', ['clientes', $ajeno->id]))->assertNotFound();

    expect($ajeno->fresh()->name)->toBe('Cliente ajeno');
});

it('el listado no muestra clientes de otro restaurante', function () {
    $otro = Restaurant::factory()->create(['is_active' => true]);
    Client::query()->create(['restaurant_id' => $otro->id, 'name' => 'Oculto de otra org']);

    $this->actingAs($this->admin)->get(route('directorio.index', 'clientes'))
        ->assertOk()->assertDontSee('Oculto de otra org');
});

it('un tipo de directorio inexistente responde 404', function () {
    $this->actingAs($this->admin)->get('/directorio/otra-cosa')->assertNotFound();
});
