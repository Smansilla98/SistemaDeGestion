<?php

namespace App\Models;

use App\Models\Concerns\BelongsToRestaurant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Tarea fija de un sector: se genera sola para los días que indica. */
class TareaPlantilla extends Model
{
    use BelongsToRestaurant;

    protected $table = 'tareas_plantilla';

    public const DIAS = [1 => 'Lun', 2 => 'Mar', 3 => 'Mié', 4 => 'Jue', 5 => 'Vie', 6 => 'Sáb', 7 => 'Dom'];

    protected $fillable = ['restaurant_id', 'area_trabajo_id', 'titulo', 'dias', 'activo'];

    protected $casts = ['dias' => 'array', 'activo' => 'boolean'];

    /** @return BelongsTo<AreaTrabajo, $this> */
    public function area(): BelongsTo
    {
        return $this->belongsTo(AreaTrabajo::class, 'area_trabajo_id');
    }

    /** Si la tarea corresponde a ese día (ISO 1..7). Sin días = todos. */
    public function aplicaA(int $diaIso): bool
    {
        return empty($this->dias) || in_array($diaIso, $this->dias, true);
    }
}
