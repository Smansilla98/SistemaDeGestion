<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Configuración de Conur TV por local: disparadores de aviso por defecto y operador general. */
class RadioSetting extends Model
{
    protected $fillable = ['restaurant_id', 'triggers', 'general_user_id', 'hourly_rate'];

    protected $casts = ['triggers' => 'array', 'hourly_rate' => 'decimal:2'];

    /** @return BelongsTo<User, $this> */
    public function generalUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'general_user_id');
    }
}
