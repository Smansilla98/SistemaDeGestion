<?php

use App\Models\Restaurant;
use App\Services\Campos\CamposService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->org = Restaurant::factory()->create(['is_active' => true]);
    $this->campos = app(CamposService::class);
});

it('valida y convierte cada tipo de campo según su definición', function () {
    $this->campos->definir($this->org->id, 'INSTALACION', 'producto', ['clave' => 'peso', 'etiqueta' => 'Peso', 'tipo' => 'numero', 'reglas' => ['min' => 0]]);
    $this->campos->definir($this->org->id, 'INSTALACION', 'producto', ['clave' => 'vence', 'etiqueta' => 'Vence', 'tipo' => 'fecha']);
    $this->campos->definir($this->org->id, 'INSTALACION', 'producto', ['clave' => 'frio', 'etiqueta' => 'Refrigerado', 'tipo' => 'booleano']);
    $this->campos->definir($this->org->id, 'INSTALACION', 'producto', ['clave' => 'talle', 'etiqueta' => 'Talle', 'tipo' => 'lista', 'opciones' => ['S', 'M']]);

    $limpios = $this->campos->validar('producto', $this->org->id, [
        'peso' => '1.5', 'vence' => '2026-12-01', 'talle' => 'M', 'no_definido' => 'se ignora',
    ]);

    expect($limpios)->toMatchArray(['peso' => 1.5, 'vence' => '2026-12-01', 'frio' => false, 'talle' => 'M'])
        ->and($limpios)->not->toHaveKey('no_definido');
});

it('rechaza valores que no cumplen el tipo, la lista o el mínimo', function () {
    $this->campos->definir($this->org->id, 'INSTALACION', 'producto', ['clave' => 'peso', 'etiqueta' => 'Peso', 'tipo' => 'numero', 'reglas' => ['min' => 0]]);
    $this->campos->definir($this->org->id, 'INSTALACION', 'producto', ['clave' => 'talle', 'etiqueta' => 'Talle', 'tipo' => 'lista', 'opciones' => ['S', 'M']]);

    expect(fn () => $this->campos->validar('producto', $this->org->id, ['peso' => -1]))->toThrow(ValidationException::class)
        ->and(fn () => $this->campos->validar('producto', $this->org->id, ['talle' => 'XXL']))->toThrow(ValidationException::class);
});

it('un campo requerido no puede quedar vacío', function () {
    $this->campos->definir($this->org->id, 'INSTALACION', 'cliente', ['clave' => 'cuit', 'etiqueta' => 'CUIT', 'tipo' => 'texto', 'reglas' => ['requerido' => true]]);

    expect(fn () => $this->campos->validar('cliente', $this->org->id, ['cuit' => '']))->toThrow(ValidationException::class);
});

it('guarda y lee los valores por registro', function () {
    $this->campos->definir($this->org->id, 'INSTALACION', 'producto', ['clave' => 'color', 'etiqueta' => 'Color', 'tipo' => 'texto']);
    $this->campos->definir($this->org->id, 'INSTALACION', 'producto', ['clave' => 'vegano', 'etiqueta' => 'Vegano', 'tipo' => 'booleano']);

    $this->campos->guardar('producto', $this->org->id, 10, ['color' => 'negro', 'vegano' => '1']);
    $this->campos->guardar('producto', $this->org->id, 11, ['color' => 'rojo']);

    expect($this->campos->valores('producto', $this->org->id, 10))->toMatchArray(['color' => 'negro', 'vegano' => true])
        ->and($this->campos->valores('producto', $this->org->id, 11))->toMatchArray(['color' => 'rojo', 'vegano' => false]);
});

it('el ámbito de instalación pisa al de plantilla cuando comparten clave', function () {
    $this->campos->definir($this->org->id, CamposService::AMBITO_PLANTILLA, 'producto', ['clave' => 'talle', 'etiqueta' => 'Talle (plantilla)', 'tipo' => 'texto']);
    $this->campos->definir($this->org->id, CamposService::AMBITO_PLANTILLA, 'producto', ['clave' => 'marca', 'etiqueta' => 'Marca', 'tipo' => 'texto']);
    $this->campos->definir($this->org->id, CamposService::AMBITO_INSTALACION, 'producto', ['clave' => 'talle', 'etiqueta' => 'Talle (cliente)', 'tipo' => 'lista', 'opciones' => ['S', 'M']]);

    $definiciones = $this->campos->definiciones('producto', $this->org->id);

    expect($definiciones->pluck('clave')->all())->toBe(['talle', 'marca'])
        ->and($definiciones->firstWhere('clave', 'talle')->etiqueta)->toBe('Talle (cliente)')
        ->and($definiciones->firstWhere('clave', 'talle')->tipo)->toBe('lista');
});

it('los campos de una organización no aparecen en otra', function () {
    $otra = Restaurant::factory()->create(['is_active' => true]);
    $this->campos->definir($this->org->id, 'INSTALACION', 'producto', ['clave' => 'secreto', 'etiqueta' => 'Secreto', 'tipo' => 'texto']);

    expect($this->campos->definiciones('producto', $otra->id))->toHaveCount(0);
});

it('filtra los campos según dónde se muestran', function () {
    $this->campos->definir($this->org->id, 'INSTALACION', 'producto', ['clave' => 'ticket_nota', 'etiqueta' => 'Nota', 'tipo' => 'texto', 'visible_en' => ['ticket']]);
    $this->campos->definir($this->org->id, 'INSTALACION', 'producto', ['clave' => 'interno', 'etiqueta' => 'Interno', 'tipo' => 'texto', 'visible_en' => ['formulario']]);

    expect($this->campos->visibles('producto', $this->org->id, 'ticket')->pluck('clave')->all())->toBe(['ticket_nota']);
});

it('una lista sin opciones no se puede definir', function () {
    expect(fn () => $this->campos->definir($this->org->id, 'INSTALACION', 'producto', ['clave' => 'talle', 'etiqueta' => 'Talle', 'tipo' => 'lista']))
        ->toThrow(ValidationException::class);
});

it('la clave de campo tiene que ser un identificador simple', function () {
    expect(fn () => $this->campos->definir($this->org->id, 'INSTALACION', 'producto', ['clave' => 'Mi Campo!', 'etiqueta' => 'x', 'tipo' => 'texto']))
        ->toThrow(ValidationException::class);
});
