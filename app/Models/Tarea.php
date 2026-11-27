<?php

namespace App\Models;

use App\Models\Concerns\BelongsToRestaurant;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Tarea extends Model
{
    use BelongsToRestaurant;

    public const PENDIENTE = 'PENDIENTE';

    public const HECHA = 'HECHA';

    public const NO_HECHA = 'NO_HECHA';

    public const ESTADOS = [self::PENDIENTE => 'Pendiente', self::HECHA => 'Hecha', self::NO_HECHA => 'No hecha'];

    protected $fillable = ['restaurant_id', 'area_trabajo_id', 'tarea_plantilla_id', 'event_id', 'titulo', 'fecha',
        'estado', 'motivo', 'resuelta_por', 'resuelta_at', 'creada_por'];

    protected $casts = ['fecha' => 'date', 'resuelta_at' => 'datetime'];

    /** @return BelongsTo<AreaTrabajo, $this> */
    public function area(): BelongsTo
    {
        return $this->belongsTo(AreaTrabajo::class, 'area_trabajo_id');
    }

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /** @return BelongsTo<User, $this> */
    public function resueltaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resuelta_por');
    }

    /** @return HasMany<TareaEvento, $this> */
    public function historial(): HasMany
    {
        return $this->hasMany(TareaEvento::class)->orderBy('id');
    }

    /** Quedó pendiente de un día que ya pasó: incumplida. */
    public function estaVencida(?Carbon $hoy = null): bool
    {
        return $this->estado === self::PENDIENTE && $this->fecha->lt(($hoy ?? today())->copy()->startOfDay());
    }
}
