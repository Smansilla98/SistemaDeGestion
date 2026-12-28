<?php

use App\Models\ActivityCategory;
use App\Models\Event;
use App\Services\Events\AgendaPlanillaService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

require_once __DIR__.'/../Community/helpers.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.demo_entry' => false]);
    $this->org = communityOrg();
    $this->admin = orgUser($this->org);
});

/** Excel con el formato de la planilla del espacio (una hoja DICIEMBRE). */
function planillaDePrueba(array $filas): string
{
    $libro = new Spreadsheet;
    $hoja = $libro->getActiveSheet();
    $hoja->setTitle('DICIEMBRE');
    $hoja->fromArray(config('agenda_planilla.columnas'), null, 'A1');
    $hoja->fromArray($filas, null, 'A2');
    $ruta = tempnam(sys_get_temp_dir(), 'agenda').'.xlsx';
    (new Xlsx($libro))->save($ruta);

    return $ruta;
}

function filasDePrueba(): array
{
    return [
        ['MARTES', 1, 'LIBRE'],
        ['VIERNES', 4, 'COMPLETO', null, 'Fiesta de fin de año', 'Fiesta', 'TRASNOCHE', 'dai', 'Taro', 'Sin Mesas'],
        ['SÁBADO', 5, 'COMPLETO', '16:30 hs', 'Charla de yoga', 'Charla / Presentación', 'DÍA / TARDE', 'laky', 'Valen', 'Normal'],
        [null, null, 'A CONFIRMAR', '21hs', 'Banda invitada', 'Banda/s', null, null, 'Taro', 'Ampliado', null, null, '120', '@banda', 'Traen backline'],
        ['LUNES', 14, 'COMPLETO', '15 a 19', 'Milonga del lunes', 'tango / MILONGA', 'NOCHE', null, 'Taro', 'Normal', 'a la gorra'],
    ];
}

it('lee la planilla: varios eventos por día, hora, tipo, a confirmar y texto de HS que no es hora', function () {
    $leido = app(AgendaPlanillaService::class)->leer(planillaDePrueba(filasDePrueba()), 2026);
    $f = collect($leido['filas'])->keyBy('name');

    expect($leido['filas'])->toHaveCount(4)
        ->and($f['Charla de yoga']['date'])->toBe('2026-12-05')
        ->and($f['Charla de yoga']['time'])->toBe('16:30')
        ->and($f['Banda invitada']['date'])->toBe('2026-12-05')
        ->and($f['Banda invitada']['time'])->toBe('21:00')
        ->and($f['Banda invitada']['time_slot'])->toBe('NOCHE')
        ->and($f['Banda invitada']['to_confirm'])->toBeTrue()
        ->and($f['Banda invitada']['expected_attendance'])->toBe(120)
        ->and($f['Milonga del lunes']['tipo'])->toBe('Tango / milonga')
        ->and($f['Milonga del lunes']['time'])->toBeNull()
        ->and($f['Milonga del lunes']['description'])->toContain('HS: 15 a 19')
        ->and($f['Fiesta de fin de año']['room_setup'])->toBe('Sin Mesas');
});

it('importa con vista previa, crea categorías y no duplica al volver a importar', function () {
    $archivo = fn () => new UploadedFile(planillaDePrueba(filasDePrueba()), 'Agenda Conurbania 2026.xlsx', null, null, true);

    $this->actingAs($this->admin)->post(route('events.planilla.previsualizar'), ['file' => $archivo()])
        ->assertRedirect(route('events.planilla.importar'));
    expect(Event::query()->count())->toBe(0);
    $this->actingAs($this->admin)->get(route('events.planilla.importar'))->assertOk()
        ->assertSee('4 nuevos')->assertSee('Banda invitada');

    $this->actingAs($this->admin)->post(route('events.planilla.aplicar'))->assertRedirect();
    expect(Event::query()->where('restaurant_id', $this->org->id)->count())->toBe(4)
        ->and(ActivityCategory::query()->where('restaurant_id', $this->org->id)->pluck('name')->all())
        ->toContain('Fiesta', 'Banda/s', 'Tango / milonga');

    $banda = Event::query()->where('name', 'Banda invitada')->first();
    expect($banda->sound_tech)->toBe('Taro')->and($banda->to_confirm)->toBeTrue()->and(substr($banda->time, 0, 5))->toBe('21:00');

    // Segunda vez: todo igual, nada nuevo.
    $this->actingAs($this->admin)->post(route('events.planilla.previsualizar'), ['file' => $archivo()]);
    $this->actingAs($this->admin)->get(route('events.planilla.importar'))->assertSee('0 nuevos')->assertSee('4 sin cambios');
    $this->actingAs($this->admin)->post(route('events.planilla.aplicar'));
    expect(Event::query()->count())->toBe(4);
});

it('exporta en el mismo formato y vuelve a leerse igual (ida y vuelta)', function () {
    $svc = app(AgendaPlanillaService::class);
    $svc->aplicar($this->org->id, $this->admin->id, $svc->leer(planillaDePrueba(filasDePrueba()), 2026)['filas']);
    Event::query()->create(['restaurant_id' => $this->org->id, 'created_by' => $this->admin->id, 'name' => 'Suspendido',
        'date' => '2026-12-06', 'status' => Event::STATUS_CANCELADO]);

    $libro = $svc->exportar($this->org->id, CarbonImmutable::create(2026, 12, 1), 1);
    $hoja = $libro->getSheetByName('DICIEMBRE');
    expect($hoja->getCell('A1')->getValue())->toBe('DÍA')
        ->and($hoja->getCell('O1')->getValue())->toBe('DETALLES')
        ->and($hoja->getCell('A2')->getValue())->toBe('MARTES')
        ->and($hoja->getCell('C2')->getValue())->toBe('LIBRE')
        ->and(collect($hoja->getDataValidationCollection())->first(fn ($v, $rango) => str_starts_with($rango, 'F2'))?->getFormula1())->toContain('Tango / milonga');

    // El día 5 tiene dos filas: la segunda sin DÍA ni FECHA y «A CONFIRMAR»; el cancelado del 6 no sale.
    $valores = collect($hoja->toArray());
    $dia5 = $valores->search(fn ($r) => $r[1] == 5);
    expect($valores[$dia5 + 1][0])->toBeNull()
        ->and($valores[$dia5 + 1][2])->toBe('A CONFIRMAR')
        ->and($valores->firstWhere(fn ($r) => $r[4] === 'Suspendido'))->toBeNull()
        ->and($valores->firstWhere(fn ($r) => $r[1] == 6)[2])->toBe('LIBRE');

    $ruta = tempnam(sys_get_temp_dir(), 'exp').'.xlsx';
    IOFactory::createWriter($libro, 'Xlsx')->save($ruta);
    expect(collect($svc->comparar($this->org->id, $svc->leer($ruta, 2026)['filas']))->pluck('accion')->unique()->all())->toBe(['igual']);

    $this->actingAs($this->admin)->get(route('events.planilla.exportar', ['year' => 2026, 'month' => 12]))->assertOk()
        ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

    // Temporada mayo 2026 a abril 2027: 12 hojas en orden, de MAYO a ABRIL.
    $temporada = $svc->exportar($this->org->id, CarbonImmutable::create(2026, 5, 1), 12);
    expect($temporada->getSheetNames())->toHaveCount(12)
        ->and($temporada->getSheetNames()[0])->toBe('MAYO')
        ->and($temporada->getSheetNames()[11])->toBe('ABRIL');
    $this->actingAs($this->admin)->get(route('events.planilla.exportar', ['desde' => '2026-05', 'meses' => 12]))->assertOk()
        ->assertDownload('Agenda '.$this->org->name.' Mayo 2026 a Abril 2027.xlsx');
});

it('la planilla semanal crea, edita y cancela varios eventos de una vez', function () {
    $existente = Event::query()->create(['restaurant_id' => $this->org->id, 'created_by' => $this->admin->id, 'name' => 'Jam',
        'date' => '2026-12-08', 'time' => '21:00', 'status' => Event::STATUS_PROGRAMADO]);
    $otro = Event::query()->create(['restaurant_id' => $this->org->id, 'created_by' => $this->admin->id, 'name' => 'Cine',
        'date' => '2026-12-09', 'status' => Event::STATUS_PROGRAMADO]);

    $this->actingAs($this->admin)->get(route('events.planilla', ['desde' => '2026-12-09']))->assertOk()
        ->assertSee('Jam')->assertSee('Lunes 07/12')->assertSee('Libre');

    $this->actingAs($this->admin)->post(route('events.planilla.guardar'), ['desde' => '2026-12-07', 'rows' => [
        ['id' => $existente->id, 'date' => '2026-12-08', 'name' => 'Jam de jazz', 'time' => '21:30', 'tipo' => 'Jam', 'sound_tech' => 'Ale'],
        ['id' => $otro->id, 'date' => '2026-12-09', 'name' => 'Cine', 'cancel' => 1],
        ['date' => '2026-12-11', 'name' => 'Muestra de canto', 'time' => '17:00', 'tipo' => 'Muestra', 'room_setup' => 'Ampliado', 'to_confirm' => 1],
        ['date' => '2026-12-12', 'name' => ''],
    ]])->assertRedirect()->assertSessionHas('success');

    $existente->refresh();
    $nuevo = Event::query()->where('name', 'Muestra de canto')->first();
    expect($existente->name)->toBe('Jam de jazz')
        ->and($existente->sound_tech)->toBe('Ale')
        ->and($existente->time_slot)->toBe('NOCHE')
        ->and($otro->fresh()->status)->toBe(Event::STATUS_CANCELADO)
        ->and($nuevo->to_confirm)->toBeTrue()
        ->and($nuevo->time_slot)->toBe('DÍA / TARDE')
        ->and($nuevo->category->name)->toBe('Muestra')
        ->and(Event::query()->count())->toBe(3);
});

it('copiar la semana anterior propone los eventos sin guardarlos', function () {
    Event::query()->create(['restaurant_id' => $this->org->id, 'created_by' => $this->admin->id, 'name' => 'Milonga',
        'date' => '2026-12-07', 'time' => '20:00', 'status' => Event::STATUS_PROGRAMADO]);

    $this->actingAs($this->admin)->get(route('events.planilla', ['desde' => '2026-12-14', 'copiar' => 1]))->assertOk()
        ->assertSee('planilla-propuesta', false)->assertSee('Milonga');
    expect(Event::query()->count())->toBe(1);
});

it('quien no crea eventos no usa la planilla ni importa', function () {
    $alumno = orgUser($this->org, 'ALUMNO', ['username' => 'alumno_pl']);
    $this->actingAs($alumno)->get(route('events.planilla'))->assertForbidden();
    $this->actingAs($alumno)->get(route('events.planilla.importar'))->assertForbidden();
});

it('cada hoja toma el año en que coinciden sus días de la semana (planilla de temporada)', function () {
    // Las filas de prueba son de diciembre 2026 (martes 1): elegido 2025, se toma 2026 y se avisa.
    $leido = app(AgendaPlanillaService::class)->leer(planillaDePrueba(filasDePrueba()), 2025);

    expect(collect($leido['filas'])->pluck('date')->first())->toStartWith('2026-12')
        ->and(implode(' ', $leido['avisos']))->toContain('tomada como 2026');
    expect(app(AgendaPlanillaService::class)->leer(planillaDePrueba(filasDePrueba()), 2026)['avisos'])->toBe([]);
});
