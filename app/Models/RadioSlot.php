<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** Una emisión concreta de un programa (fecha y horario) con sus operadores. */
class RadioSlot extends Model
{
    public const PROGRAMADO = 'PROGRAMADO';

    public const CANCELADO = 'CANCELADO';

    protected $fillable = ['restaurant_id', 'radio_program_id', 'starts_at', 'ends_at', 'requires_studio', 'status', 'notes', 'created_by', 'triggers'];

    protected $casts = ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'requires_studio' => 'boolean', 'triggers' => 'array'];

    /** @return BelongsTo<RadioProgram, $this> */
    public function program(): BelongsTo
    {
        return $this->belongsTo(RadioProgram::class, 'radio_program_id');
    }

    /** @return BelongsToMany<RadioOperator, $this> */
    public function operators(): BelongsToMany
    {
        return $this->belongsToMany(RadioOperator::class, 'radio_slot_operator', 'radio_slot_id', 'radio_operator_id');
    }
}
