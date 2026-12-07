<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Ventana semanal en la que el operador puede trabajar. Sin ventanas = siempre disponible. */
class RadioOperatorAvailability extends Model
{
    protected $fillable = ['radio_operator_id', 'weekday', 'starts_at', 'ends_at'];

    protected $casts = ['weekday' => 'integer'];
}
