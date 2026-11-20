<?php

use App\Models\CampoDefinicion;
use App\Models\Restaurant;
use App\Models\User;
use App\Models\Workshop;
use App\Services\Campos\CamposService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.demo_entry' => false]);
    $this->org = Restaurant::factory()->create(['is_active' => true]);
    $this->admin = User::factory()->create(['restaurant_id' => $this->org->id, 'role' => 'ADMIN', 'is_active' => true]);
    // Talleres es un módulo de comunidad: apagado por defecto, hay que licenciarlo para el restaurante.
    // save() reemplaza todo el mapa: se licencian todos los módulos del catálogo.
    $licencias = app(\App\Services\ModuleLicenseService::class);
    $licencias->save($this->org, array_fill_keys(array_keys($licencias->catalog()), true));
});

it('el admin crea un campo de lista con opciones que llevan coma y aparece en el formulario', function () {
    $this->actingAs($this->admin)
        ->post(route('campos.store'), [
            'entidad' => 'producto',
            'clave' => 'envase',
            'etiqueta' => 'Envase',
            'tipo' => 'lista',
            'opciones' => "Vidrio, reciclable\nPlástico",
            'requerido' => '1',
            'visible_en' => ['formulario'],
        ])->assertRedirect();

    $campo = CampoDefinicion::query()->where('clave', 'envase')->sole();
    expect($campo->ambito)->toBe(CamposService::AMBITO_INSTALACION)
        ->and($campo->opciones)->toBe(['Vidrio, reciclable', 'Plástico'])
        ->and($campo->reglas['requerido'])->toBeTrue();

    $this->actingAs($this->admin)->get(route('products.create', ['type' => 'PRODUCT']))
        ->assertOk()->assertSee('name="campos[envase]"', false);

    // La opción con coma se acepta: el motor ya no usa una regla in: de texto.
    app(CamposService::class)->validar('producto', $this->org->id, ['envase' => 'Vidrio, reciclable']);
});

it('desactivar un campo lo saca del formulario y conserva el campo en la base', function () {
    $this->actingAs($this->admin)->post(route('campos.store'), [
        'entidad' => 'taller', 'clave' => 'nivel', 'etiqueta' => 'Nivel', 'tipo' => 'texto',
    ])->assertRedirect();
    $campo = CampoDefinicion::query()->where('clave', 'nivel')->sole();

    $this->actingAs($this->admin)->post(route('campos.desactivar', $campo))->assertRedirect();

    expect($campo->fresh()->activo)->toBeFalse()
        ->and(app(CamposService::class)->definiciones('taller', $this->org->id)->pluck('clave')->all())->not->toContain('nivel');
});

it('no se puede desactivar un campo de otra organización', function () {
    $otra = Restaurant::factory()->create(['is_active' => true]);
    $ajeno = CampoDefinicion::query()->create([
        'restaurant_id' => $otra->id, 'ambito' => 'INSTALACION', 'entidad' => 'producto',
        'clave' => 'ajeno', 'etiqueta' => 'Ajeno', 'tipo' => 'texto', 'activo' => true,
    ]);

    $this->actingAs($this->admin)->post(route('campos.desactivar', $ajeno))->assertNotFound();
    expect($ajeno->fresh()->activo)->toBeTrue();
});

it('un vendedor sin rol de admin no entra a la pantalla de campos', function () {
    $vendedor = User::factory()->create(['restaurant_id' => $this->org->id, 'role' => 'MOZO', 'is_active' => true]);

    $this->actingAs($vendedor)->get(route('campos.index'))->assertForbidden();
});

it('el taller guarda sus campos personalizados al crearse y al editarse', function () {
    app(CamposService::class)->definir($this->org->id, CamposService::AMBITO_INSTALACION, 'taller', [
        'clave' => 'nivel', 'etiqueta' => 'Nivel', 'tipo' => 'lista', 'opciones' => ['Inicial', 'Avanzado'],
    ]);

    $this->actingAs($this->admin)->post(route('workshops.store'), [
        'name' => 'Tambor de madera', 'status' => 'ABIERTO', 'campos' => ['nivel' => 'Avanzado'],
    ])->assertRedirect();

    $taller = Workshop::query()->where('name', 'Tambor de madera')->sole();
    expect(app(CamposService::class)->valores('taller', $this->org->id, $taller->id))->toMatchArray(['nivel' => 'Avanzado']);

    $this->actingAs($this->admin)->put(route('workshops.update', $taller), [
        'name' => 'Tambor de madera', 'status' => 'ABIERTO', 'campos' => ['nivel' => 'Inicial'],
    ])->assertRedirect();

    expect(app(CamposService::class)->valores('taller', $this->org->id, $taller->id))->toMatchArray(['nivel' => 'Inicial']);
});

it('un valor de lista inválido en el taller no crea el taller', function () {
    app(CamposService::class)->definir($this->org->id, CamposService::AMBITO_INSTALACION, 'taller', [
        'clave' => 'nivel', 'etiqueta' => 'Nivel', 'tipo' => 'lista', 'opciones' => ['Inicial'],
    ]);

    $this->actingAs($this->admin)->post(route('workshops.store'), [
        'name' => 'Taller inválido', 'status' => 'ABIERTO', 'campos' => ['nivel' => 'Experto'],
    ])->assertSessionHasErrors('nivel');

    expect(Workshop::query()->where('name', 'Taller inválido')->count())->toBe(0);
});
