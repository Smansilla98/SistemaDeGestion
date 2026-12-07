<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Fila de la planilla de programas de Conur TV. */
class RadioProgram extends Model
{
    protected $fillable = ['restaurant_id', 'name', 'host', 'description', 'duration_minutes', 'operators_needed',
        'weekday', 'preferred_start', 'requires_studio', 'is_active', 'color'];

    protected $casts = [
        'duration_minutes' => 'integer', 'operators_needed' => 'integer', 'weekday' => 'integer',
        'requires_studio' => 'boolean', 'is_active' => 'boolean',
    ];

    public const DIAS = [1 => 'Lunes', 2 => 'Martes', 3 => 'Miércoles', 4 => 'Jueves', 5 => 'Viernes', 6 => 'Sábado', 7 => 'Domingo'];

    /** @return BelongsToMany<RadioOperator, $this> */
    public function operators(): BelongsToMany
    {
        return $this->belongsToMany(RadioOperator::class, 'radio_program_operator', 'radio_program_id', 'radio_operator_id');
    }

    /** @return HasMany<RadioSlot, $this> */
    public function slots(): HasMany
    {
        return $this->hasMany(RadioSlot::class);
    }
}
