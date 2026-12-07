<?php

declare(strict_types=1);

namespace App\Services\Radio;

use App\Models\RadioNotification;
use App\Models\RadioOperator;
use App\Models\RadioProgram;
use App\Models\RadioSlot;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Datos del panel propio del operador de radio (web y app). Todo sale filtrado por el operador
 * vinculado a la cuenta: sus emisiones, su equipo (sólo nombres, sin teléfonos), su disponibilidad,
 * los programas en los que participa y sus avisos.
 */
final class RadioPanelService
{
    public const HORIZONTE_DIAS = 30;

    /** Operador activo vinculado a la cuenta, o null si la cuenta no está enlazada. */
    public function operadorDe(?User $user): ?RadioOperator
    {
        if ($user === null || $user->restaurant_id === null) {
            return null;
        }

        return RadioOperator::query()
            ->where('restaurant_id', $user->restaurant_id)
            ->where('user_id', $user->id)
            ->where('is_active', true)
            ->first();
    }

    /** Próximas emisiones (incluye canceladas, marcadas) en el horizonte. */
    public function emisiones(RadioOperator $operador): array
    {
        $desde = CarbonImmutable::now()->startOfDay();
        $hasta = $desde->addDays(self::HORIZONTE_DIAS)->endOfDay();

        return RadioSlot::query()->with(['program', 'operators'])
            ->where('restaurant_id', $operador->restaurant_id)
            ->whereHas('operators', fn ($q) => $q->whereKey($operador->id))
            ->whereBetween('starts_at', [$desde, $hasta])
            ->orderBy('starts_at')->get()
            ->map(fn (RadioSlot $s) => [
                'id' => $s->id,
                'date' => $s->starts_at->toDateString(),
                'start' => $s->starts_at->format('H:i'),
                'end' => $s->ends_at->format('H:i'),
                'program' => $s->program->name,
                'host' => $s->program->host,
                'status' => $s->status,
                'cancelled' => $s->status === RadioSlot::CANCELADO,
                'operators' => $s->operators->pluck('name')->values()->all(),
                'companeros' => $s->operators->where('id', '!=', $operador->id)->pluck('name')->values()->all(),
                'notes' => $s->notes,
            ])->values()->all();
    }

    /** Ventanas semanales en las que puede trabajar. Sin ventanas = siempre disponible. */
    public function disponibilidad(RadioOperator $operador): array
    {
        return $operador->availabilities->map(fn ($a) => [
            'weekday' => (int) $a->weekday,
            'dia' => RadioProgram::DIAS[(int) $a->weekday] ?? '',
            'desde' => substr((string) $a->starts_at, 0, 5),
            'hasta' => substr((string) $a->ends_at, 0, 5),
        ])->values()->all();
    }

    /** Programas activos en los que el operador participa. */
    public function programas(RadioOperator $operador): array
    {
        return RadioProgram::query()
            ->where('restaurant_id', $operador->restaurant_id)
            ->where('is_active', true)
            ->whereHas('operators', fn ($q) => $q->whereKey($operador->id))
            ->orderBy('name')->get()
            ->map(fn (RadioProgram $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'host' => $p->host,
                'duration_minutes' => (int) $p->duration_minutes,
            ])->values()->all();
    }

    /** Avisos de la app de la cuenta (los más recientes). */
    public function avisos(User $user): array
    {
        return RadioNotification::query()
            ->where('user_id', $user->id)
            ->where('channel', 'app')
            ->latest('id')->limit(50)->get()
            ->map(fn (RadioNotification $a) => [
                'id' => $a->id,
                'title' => $a->title,
                'message' => $a->message,
                'url' => $a->url,
                'trigger' => $a->trigger,
                'read' => $a->read_at !== null,
                'created_at' => $a->created_at?->toIso8601String(),
            ])->values()->all();
    }

    /** Panel completo para la web: todo lo de Conur TV que le toca al operador. */
    public function resumen(User $user): array
    {
        $operador = $this->operadorDe($user);
        $avisos = $this->avisos($user);

        return [
            'operador' => $operador ? ['id' => $operador->id, 'name' => $operador->name] : null,
            'emisiones' => $operador ? $this->emisiones($operador) : [],
            'disponibilidad' => $operador ? $this->disponibilidad($operador) : [],
            'programas' => $operador ? $this->programas($operador) : [],
            'avisos' => $avisos,
            'noLeidos' => count(array_filter($avisos, fn (array $a) => ! $a['read'])),
        ];
    }
}
