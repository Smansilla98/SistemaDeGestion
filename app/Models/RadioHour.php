<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Fila del banco de horas de un operador de Conur TV (una tarea en una fecha, con su monto). */
class RadioHour extends Model
{
    /** Tareas que se cargan en el banco (como la planilla de control de horas). */
    public const TAREAS = [
        'VIDEO' => 'Video (emisión)',
        'HORA_INTERMEDIA' => 'Hora intermedia',
        'FERIADO' => 'Feriado',
        'OTRA' => 'Otra tarea',
    ];

    protected $fillable = ['restaurant_id', 'radio_operator_id', 'radio_slot_id', 'radio_program_id', 'radio_payment_id',
        'date', 'starts_at', 'ends_at', 'minutes', 'task', 'rate', 'amount', 'from_grid', 'notes', 'created_by'];

    protected $casts = ['date' => 'date', 'minutes' => 'integer', 'rate' => 'decimal:2', 'amount' => 'decimal:2', 'from_grid' => 'boolean'];

    public function pagada(): bool
    {
        return $this->radio_payment_id !== null;
    }

    public function tareaLabel(): string
    {
        return self::TAREAS[$this->task] ?? $this->task;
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

    /** @return BelongsTo<RadioPayment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(RadioPayment::class, 'radio_payment_id');
    }
}
