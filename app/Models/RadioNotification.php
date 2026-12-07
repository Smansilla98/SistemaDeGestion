<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Bandeja de avisos a operadores. Canal app: se envía push y queda en la bandeja del operador.
 * Canal whatsapp: queda PENDIENTE con su enlace; el operador general lo abre y lo envía.
 */
class RadioNotification extends Model
{
    public const PENDIENTE = 'PENDIENTE';

    public const ENVIADA = 'ENVIADA';

    public const FALLIDA = 'FALLIDA';

    protected $fillable = ['restaurant_id', 'radio_slot_id', 'radio_operator_id', 'user_id', 'trigger', 'channel', 'title',
        'message', 'url', 'whatsapp_url', 'status', 'dedupe_key', 'sent_at', 'read_at'];

    protected $casts = ['sent_at' => 'datetime', 'read_at' => 'datetime'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<RadioOperator, $this> */
    public function operator(): BelongsTo
    {
        return $this->belongsTo(RadioOperator::class, 'radio_operator_id');
    }

    /** @return BelongsTo<RadioSlot, $this> */
    public function slot(): BelongsTo
    {
        return $this->belongsTo(RadioSlot::class, 'radio_slot_id');
    }
}
