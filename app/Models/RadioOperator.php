<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RadioOperator extends Model
{
    protected $fillable = ['restaurant_id', 'name', 'phone', 'notes', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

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
}
