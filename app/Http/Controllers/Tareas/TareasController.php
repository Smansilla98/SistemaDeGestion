<?php

namespace App\Http\Controllers\Tareas;

use App\Http\Controllers\Concerns\OrganizationContext;
use App\Http\Controllers\Controller;
use App\Models\AreaTrabajo;
use App\Models\Event;
use App\Models\Tarea;
use App\Models\TareaPlantilla;
use App\Models\User;
use App\Services\Tareas\TareasService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TareasController extends Controller
{
    use OrganizationContext;

    public function index(Request $request, TareasService $tareas): View
    {
        $user = $this->user();
        $valida = Validator::make($request->only('fecha'), ['fecha' => ['required', 'date_format:Y-m-d']])->passes();
        $fecha = ($valida ? Carbon::parse($request->input('fecha')) : today())->startOfDay();

        $areas = $tareas->areasVisibles($user, $this->org());
        // Sólo hoy: mirar otro día no puede crear tareas viejas (quedarían como incumplidas) ni futuras.
        if ($fecha->isToday()) {
            $tareas->generarDelDia($this->org(), $fecha);
        }
        $lista = $tareas->tareasDelDia($this->org(), $fecha, $areas);
        $encargado = $tareas->esEncargado($user);

        $eventos = Event::query()->where('restaurant_id', $this->org())->whereDate('date', '>=', today()->subDays(7))
            ->orderBy('date')->get(['id', 'name', 'date', 'created_by']);

        return view('tareas.index', [
            'fecha' => $fecha,
            'areas' => $areas,
            'porArea' => $areas->mapWithKeys(fn (AreaTrabajo $a) => [$a->id => $lista->where('area_trabajo_id', $a->id)->values()]),
            'resumen' => $encargado ? $tareas->resumenPorArea($areas, $lista, today()) : collect(),
            'incumplidas' => $lista->filter(fn (Tarea $t) => $t->estaVencida() || $t->estado === Tarea::NO_HECHA)->values(),
            'encargado' => $encargado,
            'puedeAdministrar' => $tareas->puedeAdministrar($user),
            'eventos' => $eventos,
            'puedeCrearPuntual' => $areas->isNotEmpty() && ($tareas->puedeAdministrar($user) || $eventos->contains(fn ($e) => (int) $e->created_by === (int) $user->id)),
            'estados' => Tarea::ESTADOS,
        ]);
    }

    /** Tarea puntual (de un evento o de un día). Admin, o quien creó el evento. */
    public function store(Request $request, TareasService $tareas): RedirectResponse
    {
        $data = $request->validate([
            'area_trabajo_id' => ['required', 'integer', Rule::exists('areas_trabajo', 'id')->where('restaurant_id', $this->org())],
            'titulo' => ['required', 'string', 'max:160'],
            'fecha' => ['required', 'date'],
            'event_id' => ['nullable', 'integer', Rule::exists('events', 'id')->where('restaurant_id', $this->org())],
        ]);
        $evento = ! empty($data['event_id']) ? Event::query()->find($data['event_id']) : null;
        abort_unless($tareas->puedeCrearPuntual($this->user(), $evento), 403, 'Solo el admin o quien creó el evento puede cargar estas tareas.');

        $area = AreaTrabajo::query()->findOrFail($data['area_trabajo_id']);
        $tareas->crearPuntual($this->user(), $area, $data);

        return back()->with('success', 'Tarea cargada en '.$area->nombre.'.');
    }

    /** Marca hecha, no hecha (con motivo) o pendiente. Sólo responsables del sector o encargado. */
    public function resolver(Request $request, Tarea $tarea, TareasService $tareas): RedirectResponse
    {
        $this->ensureOrg($tarea);
        $area = $tarea->area;
        abort_unless($tareas->puedeVerArea($this->user(), $area), 403, 'Esta tarea es de otro sector.');

        $data = $request->validate([
            'estado' => ['required', Rule::in([Tarea::HECHA, Tarea::NO_HECHA, Tarea::PENDIENTE])],
            'motivo' => ['nullable', 'string', 'max:500'],
        ]);
        $tareas->resolver($tarea, $this->user(), $data['estado'], $data['motivo'] ?? null);

        return back()->with('success', 'Tarea actualizada: '.Tarea::ESTADOS[$data['estado']].'.');
    }

    /** Configuración: sectores, responsables y tareas fijas. Sólo admin. */
    public function configurar(TareasService $tareas): View
    {
        abort_unless($tareas->puedeAdministrar($this->user()), 403);

        return view('tareas.configurar', [
            'areas' => AreaTrabajo::query()->where('restaurant_id', $this->org())->with(['responsables:id,name', 'plantillas'])->orderBy('orden')->orderBy('nombre')->get(),
            'usuarios' => User::query()->where('restaurant_id', $this->org())->where('is_active', true)->orderBy('name')->get(['id', 'name', 'role']),
            'dias' => TareaPlantilla::DIAS,
        ]);
    }

    public function storeArea(Request $request, TareasService $tareas): RedirectResponse
    {
        abort_unless($tareas->puedeAdministrar($this->user()), 403);
        $data = $request->validate(['nombre' => ['required', 'string', 'max:80', Rule::unique('areas_trabajo', 'nombre')->where('restaurant_id', $this->org())]]);
        AreaTrabajo::query()->create(['restaurant_id' => $this->org(), 'nombre' => $data['nombre'], 'orden' => AreaTrabajo::query()->where('restaurant_id', $this->org())->count() + 1]);

        return back()->with('success', 'Sector creado.');
    }

    public function updateArea(Request $request, AreaTrabajo $area, TareasService $tareas): RedirectResponse
    {
        abort_unless($tareas->puedeAdministrar($this->user()), 403);
        $this->ensureOrg($area);
        $data = $request->validate(['nombre' => ['required', 'string', 'max:80', Rule::unique('areas_trabajo', 'nombre')->where('restaurant_id', $this->org())->ignore($area->id)], 'activo' => ['nullable', 'boolean']]);
        $area->update(['nombre' => $data['nombre'], 'activo' => $request->boolean('activo')]);

        return back()->with('success', 'Sector actualizado.');
    }

    public function syncResponsables(Request $request, AreaTrabajo $area, TareasService $tareas): RedirectResponse
    {
        abort_unless($tareas->puedeAdministrar($this->user()), 403);
        $this->ensureOrg($area);
        $data = $request->validate(['user_ids' => ['nullable', 'array'], 'user_ids.*' => ['integer', Rule::exists('users', 'id')->where('restaurant_id', $this->org())]]);
        $area->responsables()->sync($data['user_ids'] ?? []);

        return back()->with('success', 'Responsables de '.$area->nombre.' actualizados.');
    }

    public function storePlantilla(Request $request, AreaTrabajo $area, TareasService $tareas): RedirectResponse
    {
        abort_unless($tareas->puedeAdministrar($this->user()), 403);
        $this->ensureOrg($area);
        $data = $request->validate([
            'titulo' => ['required', 'string', 'max:160'],
            'dias' => ['nullable', 'array'], 'dias.*' => ['integer', 'between:1,7'],
        ]);
        $area->plantillas()->create([
            'restaurant_id' => $this->org(), 'titulo' => $data['titulo'],
            'dias' => empty($data['dias']) ? null : array_values(array_unique($data['dias'])),
        ]);

        return back()->with('success', 'Tarea fija agregada a '.$area->nombre.'.');
    }

    /** Las tareas fijas no se borran: se desactivan y el historial de lo ya hecho queda. */
    public function togglePlantilla(TareaPlantilla $plantilla, TareasService $tareas): RedirectResponse
    {
        abort_unless($tareas->puedeAdministrar($this->user()), 403);
        $this->ensureOrg($plantilla);
        $plantilla->update(['activo' => ! $plantilla->activo]);

        return back()->with('success', $plantilla->activo ? 'Tarea fija activada.' : 'Tarea fija desactivada.');
    }
}
