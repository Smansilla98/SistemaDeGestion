<?php

use App\Models\AreaTrabajo;
use App\Models\Event;
use App\Models\Tarea;
use App\Models\TareaEvento;
use App\Models\TareaPlantilla;
use Carbon\Carbon;

require_once __DIR__.'/helpers.php';

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    config(['app.demo_entry' => false]);
    $this->org = communityOrg(true, 'ESPACIO_CULTURAL');
    $this->admin = orgUser($this->org, 'ADMIN');
    $this->encargado = orgUser($this->org, 'ENCARGADO');
    $this->sonidista = orgUser($this->org, 'MOZO', ['name' => 'Sonidista']);
    $this->bandas = orgUser($this->org, 'MOZO', ['name' => 'Bandas']);

    $this->sonido = AreaTrabajo::query()->create(['restaurant_id' => $this->org->id, 'nombre' => 'Sonido', 'orden' => 1]);
    $this->bandasArea = AreaTrabajo::query()->create(['restaurant_id' => $this->org->id, 'nombre' => 'Bandas', 'orden' => 2]);
    $this->sonido->responsables()->attach($this->sonidista->id);
    $this->bandasArea->responsables()->attach($this->bandas->id);
});

function tareaSonido(object $test, string $fecha, string $titulo = 'Probar micrófonos'): Tarea
{
    return Tarea::query()->create(['restaurant_id' => $test->org->id, 'area_trabajo_id' => $test->sonido->id,
        'titulo' => $titulo, 'fecha' => $fecha, 'estado' => Tarea::PENDIENTE]);
}

it('el responsable ve sólo sus sectores; el encargado ve todos', function () {
    $this->actingAs($this->sonidista)->get(route('tareas.index'))->assertOk()
        ->assertSee('Sonido')->assertDontSee('Bandas');

    $this->actingAs($this->encargado)->get(route('tareas.index'))->assertOk()
        ->assertSee('Sonido')->assertSee('Bandas')->assertSee('Cumplimiento del día');
});

it('una tarea fija se genera sólo en sus días', function () {
    TareaPlantilla::query()->create(['restaurant_id' => $this->org->id, 'area_trabajo_id' => $this->sonido->id,
        'titulo' => 'Revisar parlantes', 'dias' => [5]]); // viernes

    $viernes = Carbon::parse('2026-12-04');  // viernes
    $lunes = Carbon::parse('2026-11-30');    // lunes
    app(\App\Services\Tareas\TareasService::class)->generarDelDia($this->org->id, $viernes);
    app(\App\Services\Tareas\TareasService::class)->generarDelDia($this->org->id, $lunes);
    app(\App\Services\Tareas\TareasService::class)->generarDelDia($this->org->id, $viernes); // no duplica

    expect(Tarea::query()->where('titulo', 'Revisar parlantes')->count())->toBe(1)
        ->and(Tarea::query()->where('titulo', 'Revisar parlantes')->value('fecha')->toDateString())->toBe('2026-12-04');
});

it('el responsable marca hecha y queda en el historial con su nombre', function () {
    $tarea = tareaSonido($this, now()->toDateString());

    $this->actingAs($this->sonidista)->put(route('tareas.resolver', $tarea), ['estado' => 'HECHA'])->assertSessionHasNoErrors();

    $tarea->refresh();
    expect($tarea->estado)->toBe(Tarea::HECHA)
        ->and($tarea->resuelta_por)->toBe($this->sonidista->id)
        ->and(TareaEvento::query()->where('tarea_id', $tarea->id)->where('accion', 'HECHA')->where('user_id', $this->sonidista->id)->exists())->toBeTrue();
});

it('no hecha con motivo queda escrito; el motivo es opcional', function () {
    $tarea = tareaSonido($this, now()->toDateString());

    $this->actingAs($this->sonidista)->put(route('tareas.resolver', $tarea), ['estado' => 'NO_HECHA', 'motivo' => 'Se cortó la luz']);
    $tarea->refresh();
    expect($tarea->estado)->toBe(Tarea::NO_HECHA)->and($tarea->motivo)->toBe('Se cortó la luz');

    $otra = tareaSonido($this, now()->toDateString(), 'Cables');
    $this->actingAs($this->sonidista)->put(route('tareas.resolver', $otra), ['estado' => 'NO_HECHA']);
    expect($otra->fresh()->estado)->toBe(Tarea::NO_HECHA)->and($otra->fresh()->motivo)->toBeNull();
    expect(TareaEvento::query()->where('tarea_id', $tarea->id)->where('accion', 'NO_HECHA')->value('detalle'))->toBe('Se cortó la luz');
});

it('un responsable de otro sector no puede marcar la tarea', function () {
    $tarea = tareaSonido($this, now()->toDateString());

    $this->actingAs($this->bandas)->put(route('tareas.resolver', $tarea), ['estado' => 'HECHA'])->assertForbidden();
    expect($tarea->fresh()->estado)->toBe(Tarea::PENDIENTE);
});

it('una tarea pendiente de un día anterior aparece como incumplida', function () {
    $ayer = tareaSonido($this, now()->subDay()->toDateString(), 'Cerrar caja de sonido');

    $this->actingAs($this->encargado)->get(route('tareas.index'))->assertOk()
        ->assertSee('Cerrar caja de sonido')->assertSee('Lo que quedó sin hacer');
    expect($ayer->fresh()->estaVencida())->toBeTrue();
});

it('la tarea de un evento la carga el admin o quien creó el evento, no otro', function () {
    $evento = Event::query()->create(['restaurant_id' => $this->org->id, 'created_by' => $this->sonidista->id,
        'name' => 'Show de viernes', 'date' => now()->addDays(3)->toDateString(), 'status' => Event::STATUS_PROGRAMADO]);

    $datos = ['area_trabajo_id' => $this->sonido->id, 'titulo' => 'Pasar setlist', 'fecha' => now()->addDays(3)->toDateString(), 'event_id' => $evento->id];

    $this->actingAs($this->sonidista)->post(route('tareas.store'), $datos)->assertSessionHasNoErrors();
    $this->actingAs($this->bandas)->post(route('tareas.store'), array_merge($datos, ['titulo' => 'Otra']))->assertForbidden();
    $this->actingAs($this->admin)->post(route('tareas.store'), array_merge($datos, ['titulo' => 'Del admin']))->assertSessionHasNoErrors();

    expect(Tarea::query()->where('event_id', $evento->id)->pluck('titulo')->sort()->values()->all())->toBe(['Del admin', 'Pasar setlist']);
});

it('sólo el admin configura sectores, responsables y tareas fijas', function () {
    $this->actingAs($this->encargado)->get(route('tareas.configurar'))->assertForbidden();
    $this->actingAs($this->sonidista)->post(route('tareas.areas.store'), ['nombre' => 'Limpieza'])->assertForbidden();

    $this->actingAs($this->admin)->post(route('tareas.areas.store'), ['nombre' => 'Cocina'])->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->post(route('tareas.plantillas.store', $this->sonido), ['titulo' => 'Probar micrófonos', 'dias' => [1, 3]])->assertSessionHasNoErrors();

    expect(AreaTrabajo::query()->where('nombre', 'Cocina')->exists())->toBeTrue()
        ->and(TareaPlantilla::query()->where('titulo', 'Probar micrófonos')->value('dias'))->toBe([1, 3]);
    $this->actingAs($this->admin)->get(route('tareas.configurar'))->assertOk()->assertSee('Probar micrófonos');
});
