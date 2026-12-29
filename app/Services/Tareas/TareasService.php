<?php

namespace App\Services\Tareas;

use App\Models\AreaTrabajo;
use App\Models\Event;
use App\Models\Tarea;
use App\Models\TareaEvento;
use App\Models\TareaPlantilla;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Tareas por sector de Patuka. Reglas:
 * - El admin crea sectores, responsables y tareas fijas. Son fijos: no se borran.
 * - Un responsable ve y marca las tareas de sus sectores.
 * - El encargado (y gerente/admin) ve todos los sectores y el cumplimiento.
 * - Las tareas de un evento las carga el admin o quien creó el evento.
 * - Cada cambio queda en el historial, que nunca se edita: no hay excusas, queda escrito.
 */
class TareasService
{
    private const ROLES_ENCARGADO = [User::ROLE_SUPERADMIN, User::ROLE_ADMIN, User::ROLE_GERENTE, User::ROLE_ENCARGADO];

    private const ROLES_ADMIN = [User::ROLE_SUPERADMIN, User::ROLE_ADMIN];

    public function esEncargado(User $user): bool
    {
        return in_array($user->role, self::ROLES_ENCARGADO, true);
    }

    public function puedeAdministrar(User $user): bool
    {
        return in_array($user->role, self::ROLES_ADMIN, true);
    }

    /** Mostrar «Tareas» en el menú: encargados y responsables de algún sector. */
    public function visibleEnMenu(User $user): bool
    {
        return $this->esEncargado($user) || AreaTrabajo::query()->where('activo', true)
            ->whereHas('responsables', fn ($r) => $r->whereKey($user->id))->exists();
    }

    public function puedeVerArea(User $user, AreaTrabajo $area): bool
    {
        return $this->esEncargado($user) || $area->responsables()->whereKey($user->id)->exists();
    }

    /** @return Collection<int, AreaTrabajo> */
    public function areasVisibles(User $user, int $restaurantId): Collection
    {
        $q = AreaTrabajo::query()->where('restaurant_id', $restaurantId)->where('activo', true)
            ->with('responsables:id,name')->orderBy('orden')->orderBy('nombre');

        if (! $this->esEncargado($user)) {
            $q->whereHas('responsables', fn ($r) => $r->whereKey($user->id));
        }

        return $q->get();
    }

    /** Genera las tareas fijas del día (una vez por plantilla y fecha). */
    public function generarDelDia(int $restaurantId, Carbon $fecha): void
    {
        $plantillas = TareaPlantilla::query()->where('restaurant_id', $restaurantId)->where('activo', true)
            ->whereHas('area', fn ($a) => $a->where('activo', true))->with('area')->get();

        foreach ($plantillas as $plantilla) {
            if (! $plantilla->aplicaA($fecha->dayOfWeekIso)) {
                continue;
            }
            $existente = Tarea::query()->where('tarea_plantilla_id', $plantilla->id)->whereDate('fecha', $fecha)->exists();
            if ($existente) {
                continue;
            }
            $tarea = Tarea::query()->create([
                'restaurant_id' => $restaurantId, 'area_trabajo_id' => $plantilla->area_trabajo_id,
                'tarea_plantilla_id' => $plantilla->id, 'titulo' => $plantilla->titulo, 'fecha' => $fecha->toDateString(),
                'estado' => Tarea::PENDIENTE,
            ]);
            $this->registrar($tarea, null, TareaEvento::CREADA, 'Tarea fija del día.');
        }
    }

    /** @return Collection<int, Tarea> */
    public function tareasDelDia(int $restaurantId, Carbon $fecha, Collection $areas): Collection
    {
        $hoy = today();

        return Tarea::query()->where('restaurant_id', $restaurantId)
            ->whereIn('area_trabajo_id', $areas->pluck('id'))
            ->where(function ($q) use ($fecha, $hoy) {
                $q->whereDate('fecha', $fecha);
                // Mirando hoy, las pendientes de días anteriores siguen a la vista: son incumplidas.
                if ($fecha->gte($hoy)) {
                    $q->orWhere(fn ($p) => $p->where('estado', Tarea::PENDIENTE)->whereDate('fecha', '<', $hoy));
                }
            })
            ->with(['area', 'event:id,name', 'resueltaPor:id,name', 'historial.user:id,name'])
            ->orderBy('fecha')->orderBy('titulo')->get();
    }

    /** Cumplimiento por sector para el encargado. */
    public function resumenPorArea(Collection $areas, Collection $tareas, Carbon $hoy): Collection
    {
        return $areas->map(function (AreaTrabajo $a) use ($tareas, $hoy) {
            $propias = $tareas->where('area_trabajo_id', $a->id);

            return [
                'area' => $a,
                'total' => $propias->count(),
                'hechas' => $propias->where('estado', Tarea::HECHA)->count(),
                'no_hechas' => $propias->where('estado', Tarea::NO_HECHA)->count(),
                'pendientes' => $propias->where('estado', Tarea::PENDIENTE)->count(),
                'vencidas' => $propias->filter(fn (Tarea $t) => $t->estaVencida($hoy))->count(),
            ];
        });
    }

    /** Puede cargar una tarea puntual: admin, o quien creó el evento. */
    public function puedeCrearPuntual(User $user, ?Event $evento): bool
    {
        return $this->puedeAdministrar($user) || ($evento !== null && (int) $evento->created_by === (int) $user->id);
    }

    /** @param  array{titulo: string, fecha: string, event_id?: ?int}  $datos */
    public function crearPuntual(User $user, AreaTrabajo $area, array $datos): Tarea
    {
        $tarea = Tarea::query()->create([
            'restaurant_id' => $area->restaurant_id, 'area_trabajo_id' => $area->id,
            'event_id' => $datos['event_id'] ?? null, 'titulo' => $datos['titulo'], 'fecha' => $datos['fecha'],
            'estado' => Tarea::PENDIENTE, 'creada_por' => $user->id,
        ]);
        $this->registrar($tarea, $user, TareaEvento::CREADA, null);

        return $tarea;
    }

    /**
     * Marca la tarea. Hecha, no hecha (con motivo opcional) o pendiente otra vez.
     * Cada cambio se agrega al historial.
     */
    public function resolver(Tarea $tarea, User $user, string $estado, ?string $motivo = null): Tarea
    {
        if (! in_array($estado, [Tarea::HECHA, Tarea::NO_HECHA, Tarea::PENDIENTE], true)) {
            throw ValidationException::withMessages(['estado' => 'Estado inválido.']);
        }
        $anterior = $tarea->estado;
        $motivo = $motivo !== null && trim($motivo) !== '' ? trim($motivo) : null;

        $tarea->forceFill([
            'estado' => $estado,
            'motivo' => $estado === Tarea::NO_HECHA ? $motivo : null,
            'resuelta_por' => $estado === Tarea::PENDIENTE ? null : $user->id,
            'resuelta_at' => $estado === Tarea::PENDIENTE ? null : now(),
        ])->save();

        $accion = match (true) {
            $estado === Tarea::PENDIENTE => TareaEvento::REABIERTA,
            $estado === Tarea::HECHA => TareaEvento::HECHA,
            default => TareaEvento::NO_HECHA,
        };
        $detalle = $estado === Tarea::NO_HECHA ? $motivo : ($anterior !== $estado ? 'Antes: '.Tarea::ESTADOS[$anterior] : null);
        $this->registrar($tarea, $user, $accion, $detalle);

        return $tarea->fresh();
    }

    private function registrar(Tarea $tarea, ?User $user, string $accion, ?string $detalle): void
    {
        TareaEvento::query()->create([
            'tarea_id' => $tarea->id, 'user_id' => $user?->id, 'accion' => $accion, 'detalle' => $detalle,
        ]);
    }
}
