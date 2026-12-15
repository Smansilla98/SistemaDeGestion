<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Pago registrado en Conur TV con su comprobante: liquidación del banco de horas de un operador
 * u otro pago (o cobro) ligado a un programa, una emisión o un operador.
 */
class RadioPayment extends Model
{
    public const EGRESO = 'EGRESO';

    public const INGRESO = 'INGRESO';

    public const LIQUIDACION = 'LIQUIDACION';

    public const OTRO = 'OTRO';

    public const METODOS = ['Efectivo', 'Transferencia', 'Mercado Pago', 'Otro'];

    protected $fillable = ['restaurant_id', 'number', 'direction', 'kind', 'radio_operator_id', 'radio_program_id', 'radio_slot_id',
        'period', 'concept', 'minutes', 'amount', 'paid_at', 'method', 'reference', 'receipt_path', 'receipt_name', 'receipt_mime',
        'notes', 'created_by'];

    protected $casts = ['paid_at' => 'date', 'amount' => 'decimal:2', 'minutes' => 'integer', 'number' => 'integer'];

    public function numero(): string
    {
        return str_pad((string) $this->number, 6, '0', STR_PAD_LEFT);
    }

    /** @return BelongsTo<RadioOperator, $this> */
    public function operator(): BelongsTo
    {
        return $this->belongsTo(RadioOperator::class, 'radio_operator_id');
    }

    /** @return BelongsTo<RadioProgram, $this> */
    public function program(): BelongsTo
    {
        return $this->belongsTo(RadioProgram::class, 'radio_program_id');
    }

    /** @return BelongsTo<RadioSlot, $this> */
    public function slot(): BelongsTo
    {
        return $this->belongsTo(RadioSlot::class, 'radio_slot_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Horas del banco que cubre esta liquidación.
     *
     * @return HasMany<RadioHour, $this>
     */
    public function hours(): HasMany
    {
        return $this->hasMany(RadioHour::class)->orderBy('date')->orderBy('starts_at');
    }
}
