<?php

declare(strict_types=1);

namespace App\Http\Controllers\Event;

use App\Http\Controllers\Controller;
use App\Models\ActivityCategory;
use App\Models\Event;
use App\Services\Events\AgendaPlanillaService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * La agenda del espacio en formato planilla: carga de la semana en una sola pantalla (como el Excel),
 * importar el Excel que ya usa el equipo y exportar los eventos en ese mismo formato.
 */
class EventPlanillaController extends Controller
{
    private const SESION = 'agenda_planilla_import';

    public function __construct(private readonly AgendaPlanillaService $planilla) {}

    /** Semana en formato planilla: una fila por evento y filas vacías para cargar los nuevos. */
    public function semana(Request $request): View
    {
        Gate::authorize('create', Event::class);
        $org = $this->org();
        $desde = CarbonImmutable::parse($request->query('desde', today()->toDateString()))->startOfWeek();
        $hasta = $desde->addDays(6);

        $eventos = Event::query()->with('category')->where('restaurant_id', $org)
            ->whereBetween('date', [$desde->toDateString(), $hasta->toDateString()])
            ->where('status', '!=', Event::STATUS_CANCELADO)
            ->orderBy('date')->orderByRaw('time IS NULL')->orderBy('time')->get()
            ->groupBy(fn (Event $e) => $e->date->toDateString());

        // «Copiar la semana anterior»: los eventos de hace 7 días se proponen como filas nuevas (no se guardan solas).
        $propuestas = collect();
        if ($request->boolean('copiar')) {
            $propuestas = Event::query()->with('category')->where('restaurant_id', $org)
                ->whereBetween('date', [$desde->subWeek()->toDateString(), $hasta->subWeek()->toDateString()])
                ->where('status', '!=', Event::STATUS_CANCELADO)->orderBy('date')->orderBy('time')->get()
                ->reject(fn (Event $e) => $eventos->get($e->date->addWeek()->toDateString(), collect())
                    ->contains(fn (Event $x) => mb_strtolower($x->name) === mb_strtolower($e->name)))
                ->groupBy(fn (Event $e) => $e->date->addWeek()->toDateString());
        }

        $dias = [];
        for ($d = $desde; $d->lte($hasta); $d = $d->addDay()) {
            $dias[$d->toDateString()] = ['fecha' => $d, 'eventos' => $eventos->get($d->toDateString(), collect()),
                'propuestas' => $propuestas->get($d->toDateString(), collect())];
        }

        return view('events.planilla', [
            'desde' => $desde, 'hasta' => $hasta, 'dias' => $dias, 'copiando' => $propuestas->isNotEmpty(),
            'tipos' => $this->tipos($org),
            'listas' => config('agenda_planilla'),
            'sugerencias' => [
                'responsible' => $this->valoresUsados($org, 'responsible'),
                'sound_tech' => collect(config('agenda_planilla.sonidistas'))->merge($this->valoresUsados($org, 'sound_tech'))->unique()->values(),
                'entry' => collect(['si', 'no', 'a la gorra', 'gratis'])->merge($this->valoresUsados($org, 'entry'))->unique()->values(),
            ],
        ]);
    }

    /** Guarda la semana: actualiza las filas existentes, crea las nuevas con nombre y cancela las marcadas. */
    public function guardarSemana(Request $request): RedirectResponse
    {
        Gate::authorize('create', Event::class);
        $org = $this->org();
        $data = $request->validate([
            'desde' => ['required', 'date'],
            'rows' => ['array'],
            'rows.*.id' => ['nullable', 'integer'],
            'rows.*.date' => ['required', 'date'],
            'rows.*.name' => ['nullable', 'string', 'max:255'],
            'rows.*.time' => ['nullable', 'date_format:H:i'],
            'rows.*.time_slot' => ['nullable', 'string', 'max:20'],
            'rows.*.tipo' => ['nullable', 'string', 'max:60'],
            'rows.*.responsible' => ['nullable', 'string', 'max:150'],
            'rows.*.sound_tech' => ['nullable', 'string', 'max:80'],
            'rows.*.room_setup' => ['nullable', 'string', 'max:40'],
            'rows.*.entry' => ['nullable', 'string', 'max:120'],
            'rows.*.flyer' => ['nullable', 'string', 'max:255'],
            'rows.*.expected_attendance' => ['nullable', 'integer', 'min:0'],
            'rows.*.contact_info' => ['nullable', 'string', 'max:255'],
            'rows.*.description' => ['nullable', 'string', 'max:5000'],
            'rows.*.to_confirm' => ['nullable', 'boolean'],
            'rows.*.cancel' => ['nullable', 'boolean'],
        ]);

        $creados = $actualizados = $cancelados = 0;
        foreach ($data['rows'] ?? [] as $i => $f) {
            $nombre = trim((string) ($f['name'] ?? ''));
            $f['time_slot'] = ($f['time_slot'] ?? null) ?: AgendaPlanillaService::franjaDeHora($f['time'] ?? null);
            $datos = $this->planilla->datosEvento($org, $f);

            if (! empty($f['id'])) {
                $ev = Event::query()->where('restaurant_id', $org)->find((int) $f['id']);
                if ($ev === null) {
                    continue;
                }
                Gate::authorize('update', $ev);
                if (! empty($f['cancel'])) {
                    $ev->update(['status' => Event::STATUS_CANCELADO]);
                    $cancelados++;

                    continue;
                }
                if ($nombre === '') {
                    throw ValidationException::withMessages(["rows.{$i}.name" => 'El evento del '.CarbonImmutable::parse($f['date'])->format('d/m').' necesita un nombre.']);
                }
                $ev->fill($datos + ['name' => $nombre, 'date' => $f['date']]);
                if ($ev->isDirty()) {
                    $ev->save();
                    $actualizados++;
                }
            } elseif ($nombre !== '') {
                Event::query()->create($datos + ['restaurant_id' => $org, 'created_by' => auth()->id(), 'name' => $nombre,
                    'date' => $f['date'], 'status' => Event::STATUS_PROGRAMADO]);
                $creados++;
            }
        }

        $partes = array_filter([$creados ? "{$creados} creados" : null, $actualizados ? "{$actualizados} actualizados" : null,
            $cancelados ? "{$cancelados} cancelados" : null]);

        return redirect()->route('events.planilla', ['desde' => CarbonImmutable::parse($data['desde'])->toDateString()])
            ->with('success', $partes ? 'Semana guardada: '.implode(', ', $partes).'.' : 'No había cambios para guardar.');
    }

    public function importarForm(): View
    {
        Gate::authorize('create', Event::class);

        return view('events.planilla-importar', ['previa' => session(self::SESION), 'anio' => (int) date('Y')]);
    }

    /** Lee el Excel y muestra qué se va a crear o actualizar, sin tocar nada todavía. */
    public function previsualizar(Request $request): RedirectResponse
    {
        Gate::authorize('create', Event::class);
        $data = $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls', 'max:10240'],
            'year' => ['nullable', 'integer', 'between:2000,2100'],
        ]);
        $anio = (int) ($data['year'] ?? 0)
            ?: (preg_match('/(20\d{2})/', $request->file('file')->getClientOriginalName(), $m) ? (int) $m[1] : (int) date('Y'));

        try {
            $leido = $this->planilla->leer($request->file('file')->getRealPath(), $anio);
        } catch (\Throwable $e) {
            report($e);

            return back()->withErrors(['file' => 'No se pudo leer el archivo. ¿Es el Excel de la agenda (.xlsx)?']);
        }

        session([self::SESION => [
            'archivo' => $request->file('file')->getClientOriginalName(), 'anio' => $anio,
            'filas' => $this->planilla->comparar($this->org(), $leido['filas']), 'avisos' => $leido['avisos'],
        ]]);

        return redirect()->route('events.planilla.importar');
    }

    public function aplicarImportacion(): RedirectResponse
    {
        Gate::authorize('create', Event::class);
        $previa = session(self::SESION);
        abort_if(! is_array($previa) || empty($previa['filas']), 422, 'No hay una planilla leída para importar.');

        $r = $this->planilla->aplicar($this->org(), (int) auth()->id(), $previa['filas']);
        session()->forget(self::SESION);
        $primera = $previa['filas'][0]['date'];

        return redirect()->route('events.index', ['year' => substr($primera, 0, 4), 'month' => (int) substr($primera, 5, 2)])
            ->with('success', "Planilla importada: {$r['creados']} eventos nuevos, {$r['actualizados']} actualizados, {$r['iguales']} sin cambios.");
    }

    public function descartarImportacion(): RedirectResponse
    {
        session()->forget(self::SESION);

        return redirect()->route('events.planilla.importar');
    }

    /**
     * Descarga la agenda en el formato de la planilla del espacio: un mes (year+month), el año (year)
     * o una temporada (desde=AAAA-MM y meses, ej. mayo a abril).
     */
    public function exportar(Request $request): StreamedResponse
    {
        Gate::authorize('viewAny', Event::class);
        $data = $request->validate([
            'year' => ['nullable', 'integer', 'between:2000,2100'],
            'month' => ['nullable', 'integer', 'between:1,12'],
            'desde' => ['nullable', 'date_format:Y-m'],
            'meses' => ['nullable', 'integer', 'between:1,24'],
        ]);

        if (! empty($data['desde'])) {
            $desde = CarbonImmutable::createFromFormat('!Y-m', $data['desde']);
            $meses = (int) ($data['meses'] ?? 12);
        } elseif (! empty($data['month'])) {
            $desde = CarbonImmutable::create((int) ($data['year'] ?? date('Y')), (int) $data['month'], 1);
            $meses = 1;
        } else {
            $desde = CarbonImmutable::create((int) ($data['year'] ?? date('Y')), 1, 1);
            $meses = 12;
        }

        $libro = $this->planilla->exportar($this->org(), $desde, $meses);
        $hasta = $desde->addMonthsNoOverflow($meses - 1);
        $mesTxt = fn (CarbonImmutable $d) => ucfirst(mb_strtolower(config('agenda_planilla.meses')[$d->month]));
        $periodo = match (true) {
            $meses === 1 => $mesTxt($desde).' '.$desde->year,
            $desde->month === 1 && $meses === 12 => (string) $desde->year,
            default => $mesTxt($desde).' '.$desde->year.' a '.$mesTxt($hasta).' '.$hasta->year,
        };
        $nombre = 'Agenda '.(auth()->user()->restaurant?->name ?? 'espacio').' '.$periodo.'.xlsx';

        return response()->streamDownload(function () use ($libro) {
            (new Xlsx($libro))->save('php://output');
        }, $nombre, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    private function org(): int
    {
        $id = auth()->user()->restaurant_id;
        abort_if($id === null, 403, 'Elegí una organización para continuar.');

        return (int) $id;
    }

    /** Tipos de la planilla más las categorías que ya tiene el local. */
    private function tipos(int $org): array
    {
        return collect(config('agenda_planilla.tipos'))
            ->merge(ActivityCategory::query()->where('restaurant_id', $org)->orderBy('name')->pluck('name'))
            ->unique(fn ($t) => mb_strtolower($t))->values()->all();
    }

    private function valoresUsados(int $org, string $campo): array
    {
        return Event::query()->where('restaurant_id', $org)->whereNotNull($campo)->where($campo, '!=', '')
            ->distinct()->orderBy($campo)->limit(40)->pluck($campo)->all();
    }
}
