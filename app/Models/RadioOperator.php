<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RadioOperator extends Model
{
    protected $fillable = ['restaurant_id', 'user_id', 'name', 'phone', 'notes', 'hourly_rate', 'is_active'];

    protected $casts = ['is_active' => 'boolean', 'hourly_rate' => 'decimal:2'];

    /**
     * Cuenta de la app de este operador (opcional: sin cuenta, sólo recibe WhatsApp).
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<RadioOperatorAvailability, $this> */
    public function availabilities(): HasMany
    {
        return $this->hasMany(RadioOperatorAvailability::class)->orderBy('weekday')->orderBy('starts_at');
    }

    /** @return BelongsToMany<RadioSlot, $this> */
    public function slots(): BelongsToMany
    {
        return $this->belongsToMany(RadioSlot::class, 'radio_slot_operator', 'radio_operator_id', 'radio_slot_id');
    }

    /**
     * Banco de horas.
     *
     * @return HasMany<RadioHour, $this>
     */
    public function hours(): HasMany
    {
        return $this->hasMany(RadioHour::class);
    }
}
