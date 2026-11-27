<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Historial de una tarea. Append-only: no tiene updated_at y no se edita desde la app. */
class TareaEvento extends Model
{
    public const UPDATED_AT = null;

    public const CREADA = 'CREADA';

    public const HECHA = 'HECHA';

    public const NO_HECHA = 'NO_HECHA';

    public const REABIERTA = 'REABIERTA';

    protected $table = 'tarea_eventos';

    protected $fillable = ['tarea_id', 'user_id', 'accion', 'detalle'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
