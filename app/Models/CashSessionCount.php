<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Arqueo de una sesión de caja por medio de pago: cuánto se esperaba, cuánto se contó
 * y, si no cuadra, el motivo.
 */
class CashSessionCount extends Model
{
    protected $fillable = [
        'restaurant_id',
        'cash_register_session_id',
        'payment_method',
        'expected_amount',
        'counted_amount',
        'difference',
        'reason',
    ];

    protected $casts = [
        'expected_amount' => 'decimal:2',
        'counted_amount' => 'decimal:2',
        'difference' => 'decimal:2',
    ];

    /** @return BelongsTo<CashRegisterSession, $this> */
    public function session(): BelongsTo
    {
        return $this->belongsTo(CashRegisterSession::class, 'cash_register_session_id');
    }
}
