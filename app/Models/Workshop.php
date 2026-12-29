<?php

namespace App\Models;

use App\Models\Concerns\BelongsToRestaurant;
use App\Services\Finance\ActivityFinanceService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Taller o curso de una organización, con horarios semanales y cupo opcional.
 */
class Workshop extends Model
{
    use BelongsToRestaurant;

    public const STATUSES = ['PROPUESTA' => 'Propuesta (a evaluar)', 'ABIERTO' => 'Inscripción abierta', 'EN_CURSO' => 'En curso', 'CERRADO' => 'Cerrado', 'FINALIZADO' => 'Finalizado'];

    public const PAGO_MENSUAL = 'MENSUAL';

    public const PAGO_UNICO = 'UNICO';

    public const FEE_TYPES = [self::PAGO_MENSUAL => 'Por mes', self::PAGO_UNICO => 'Un solo pago por todo el taller'];

    protected $attributes = ['fee_type' => self::PAGO_MENSUAL];

    protected $fillable = ['restaurant_id', 'name', 'description', 'teacher_contact_id', 'room', 'capacity', 'min_students', 'fee_cents', 'fee_type', 'billing_from', 'fee_history', 'closed_on',
        'starts_on', 'ends_on', 'status', 'distribution_rule_id', 'activity_category_id'];

    protected $casts = ['starts_on' => 'date', 'ends_on' => 'date', 'capacity' => 'integer', 'min_students' => 'integer', 'fee_cents' => 'integer',
        'billing_from' => 'date', 'fee_history' => 'array', 'closed_on' => 'date'];

    /** @return BelongsTo<Contact, $this> */
    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'teacher_contact_id');
    }

    /** @return HasMany<WorkshopSchedule, $this> */
    public function schedules(): HasMany
    {
        return $this->hasMany(WorkshopSchedule::class)->orderBy('weekday')->orderBy('start_time');
    }

    /** @return HasMany<WorkshopSession, $this> */
    public function sessions(): HasMany
    {
        return $this->hasMany(WorkshopSession::class)->orderBy('date')->orderBy('start_time');
    }

    /**
     * Consumos del espacio durante el taller (movimientos de stock).
     *
     * @return HasMany<MarketStockMovement, $this>
     */
    public function consumos(): HasMany
    {
        return $this->hasMany(MarketStockMovement::class)->where('type', 'CONSUMO_TALLER');
    }

    /** @return HasMany<WorkshopEnrollment, $this> */
    public function enrollments(): HasMany
    {
        return $this->hasMany(WorkshopEnrollment::class);
    }

    /** @return HasMany<WorkshopEvaluation, $this> */
    public function evaluations(): HasMany
    {
        return $this->hasMany(WorkshopEvaluation::class);
    }

    /** @return BelongsTo<DistributionRule, $this> */
    public function distributionRule(): BelongsTo
    {
        return $this->belongsTo(DistributionRule::class);
    }

    /** @return MorphMany<ActivityEntry, $this> */
    public function entries(): MorphMany
    {
        return $this->morphMany(ActivityEntry::class, 'entryable');
    }

    /** @return MorphMany<DistributionPayout, $this> */
    public function payouts(): MorphMany
    {
        return $this->morphMany(DistributionPayout::class, 'payoutable');
    }

    public function activeCount(): int
    {
        return $this->enrollments()->where('status', WorkshopEnrollment::ACTIVA)->count();
    }

    public function hasRoom(): bool
    {
        return $this->capacity === null || $this->activeCount() < $this->capacity;
    }

    /** ¿El usuario es el profesor del taller (por su contacto)? */
    public function isTaughtBy(User $user): bool
    {
        return $this->teacher_contact_id !== null
            && Contact::withoutGlobalScopes()->whereKey($this->teacher_contact_id)->where('user_id', $user->id)->exists();
    }

    /** @return BelongsTo<ActivityCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ActivityCategory::class, 'activity_category_id');
    }

    /** Al cerrarlo se anota el día (dejan de correr las cuotas); al reabrirlo se borra. */
    protected static function booted(): void
    {
        static::saving(function (Workshop $workshop) {
            if ($workshop->isDirty('status')) {
                $workshop->closed_on = in_array($workshop->status, ['CERRADO', 'FINALIZADO'], true) ? ($workshop->closed_on ?? today()) : null;
            }
        });
    }

    /** Cuántos meses dura (null si no tiene fecha de inicio y de fin). */
    public function months(): ?int
    {
        if ($this->starts_on === null || $this->ends_on === null) {
            return null;
        }
        $months = 1;
        while ($this->starts_on->copy()->addMonthsNoOverflow($months)->lessThanOrEqualTo($this->ends_on)) {
            $months++;
        }

        return $months;
    }

    public function durationLabel(): ?string
    {
        return match ($months = $this->months()) {
            null => null,
            1 => '1 mes',
            12 => 'anual',
            default => "{$months} meses",
        };
    }

    /** «$15.000,00 por mes», «$40.000,00 por todo el taller (2 meses)» o «Gratuito». */
    public function feeLabel(): string
    {
        if ((int) $this->fee_cents <= 0) {
            return 'Gratuito';
        }
        $duration = $this->durationLabel();

        return ActivityFinanceService::money((int) $this->fee_cents)
            .($this->fee_type === self::PAGO_UNICO ? ' por todo el taller' : ' por mes')
            .($duration !== null ? " ({$duration})" : '');
    }

    /** Lo que representa el arancel por mes (un pago único se divide por los meses que dura). */
    public function monthlyFeeCents(): int
    {
        return $this->fee_type === self::PAGO_UNICO
            ? (int) round((int) $this->fee_cents / ($this->months() ?? 1))
            : (int) $this->fee_cents;
    }
}
