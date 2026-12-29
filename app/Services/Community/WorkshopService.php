<?php

declare(strict_types=1);

namespace App\Services\Community;

use App\Models\Contact;
use App\Models\User;
use App\Models\Workshop;
use App\Models\WorkshopAttendance;
use App\Models\WorkshopEnrollment;
use App\Models\WorkshopEvaluation;
use App\Models\WorkshopSchedule;
use App\Models\WorkshopSession;
use App\Services\Finance\ActivityFinanceService;
use App\Services\Notifier;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Inscripciones con cupo y lista de espera, clases materializadas desde los horarios,
 * reprogramaciones/cancelaciones con aviso, asistencia y alerta de faltas seguidas.
 */
final class WorkshopService
{
    public const MIN_CONSECUTIVE_ABSENCES = 3;

    public function __construct(
        private readonly Notifier $notifier,
        private readonly OrganizationDirectory $directory,
    ) {}

    // ── Alta, edición y baja (web y API) ─────────────────────────────────────

    public const DELETE_BLOCKED = 'No se puede eliminar: tiene inscripciones o movimientos de finanzas. Cambiá el estado a Cerrado en su lugar.';

    /** @return array<string, list<mixed>> */
    public static function rules(int $restaurantId): array
    {
        return [
            'name' => ['required', 'string', 'max:255'], 'description' => ['nullable', 'string', 'max:5000'],
            'teacher_contact_id' => ['nullable', 'integer', Rule::exists('contacts', 'id')->where('restaurant_id', $restaurantId)],
            'room' => ['nullable', 'string', 'max:255'], 'capacity' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'fee' => ['nullable', 'string', 'max:20'], 'fee_fix' => ['nullable', 'boolean'],
            'fee_type' => ['nullable', Rule::in(array_keys(Workshop::FEE_TYPES))], 'billing_from' => ['nullable', 'date'],
            // Meses, «fechas» (vale la fecha de fin cargada) o vacío (sin fecha de fin).
            'duration' => ['nullable', 'string', 'regex:/^(fechas|[1-9]|1[0-9]|2[0-4])$/'],
            'starts_on' => ['nullable', 'date'], 'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'status' => ['required', Rule::in(array_keys(Workshop::STATUSES))],
            'distribution_rule_id' => ['nullable', 'integer', Rule::exists('distribution_rules', 'id')->where('restaurant_id', $restaurantId)],
            'activity_category_id' => ['nullable', 'integer', Rule::exists('activity_categories', 'id')->where('restaurant_id', $restaurantId)],
            'schedules' => ['nullable', 'array', 'max:14'],
            'schedules.*.weekday' => ['nullable', 'integer', 'between:1,7'],
            'schedules.*.start_time' => ['nullable', 'date_format:H:i'],
            'schedules.*.end_time' => ['nullable', 'date_format:H:i'],
        ];
    }

    /**
     * Crea (sin $workshop) o actualiza un taller con sus horarios y deja creadas las clases próximas.
     *
     * @param  array<string, mixed>  $data  validado con rules()
     * @param  array<int, mixed>  $schedules  filas {weekday, start_time, end_time}; las incompletas se ignoran
     * @return array{0: Workshop, 1: int} taller y cantidad de clases creadas
     */
    public function save(?Workshop $workshop, int $restaurantId, array $data, array $schedules): array
    {
        $data['fee_cents'] = ActivityFinanceService::toCents($data['fee'] ?? 0);
        $data = $this->withDuration($data, $workshop);
        if ($workshop !== null) {
            $data += $this->feeHistory($workshop, $data['fee_cents'], (bool) ($data['fee_fix'] ?? false));
        }
        unset($data['fee'], $data['fee_fix'], $data['duration'], $data['schedules']);

        if ($workshop === null) {
            $workshop = Workshop::query()->create($data + ['restaurant_id' => $restaurantId]);
        } else {
            $workshop->update($data);
        }
        $this->syncSchedules($workshop, $schedules);

        return [$workshop, $this->syncUpcomingSessions($workshop)];
    }

    /**
     * Duración elegida en meses: calcula la fecha de fin. «fechas» respeta la que se cargó
     * y vacío es un taller sin fecha de fin. Sin el dato (app anterior) no se toca nada.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function withDuration(array $data, ?Workshop $workshop): array
    {
        $data['fee_type'] ??= $workshop->fee_type ?? Workshop::PAGO_MENSUAL;
        if (array_key_exists('duration', $data)) {
            $duration = (string) $data['duration'];
            if ($duration === '') {
                $data['ends_on'] = null;
            } elseif ($duration !== 'fechas') {
                if (empty($data['starts_on'])) {
                    throw ValidationException::withMessages(['starts_on' => 'Para calcular cuándo termina hace falta la fecha de inicio.']);
                }
                $data['ends_on'] = CarbonImmutable::parse($data['starts_on'])->addMonthsNoOverflow((int) $duration)->subDay()->toDateString();
            }
        }
        $startsOn = array_key_exists('starts_on', $data) ? $data['starts_on'] : $workshop?->starts_on;
        $endsOn = array_key_exists('ends_on', $data) ? $data['ends_on'] : $workshop?->ends_on;
        if ($data['fee_type'] === Workshop::PAGO_UNICO && $data['fee_cents'] > 0 && (empty($startsOn) || empty($endsOn))) {
            throw ValidationException::withMessages(['duration' => 'Con un solo pago hace falta saber cuánto dura: elegí la duración y la fecha de inicio.']);
        }

        return $data;
    }

    /**
     * Cambio de arancel: el anterior queda para las cuotas que ya empezaron, salvo que se esté
     * corrigiendo un error de carga.
     *
     * @return array{fee_history?: list<array{fee_cents: int, until: string}>|null}
     */
    private function feeHistory(Workshop $workshop, int $newFeeCents, bool $fix): array
    {
        if ((int) $workshop->fee_cents === $newFeeCents) {
            return [];
        }
        if ($fix) {
            return ['fee_history' => null];
        }

        return ['fee_history' => [...array_values($workshop->fee_history ?? []), ['fee_cents' => (int) $workshop->fee_cents, 'until' => today()->toDateString()]]];
    }

    /**
     * Se conservan los horarios que no cambiaron (las clases reprogramadas siguen ligadas
     * a su horario original); los quitados se borran y las clases ya creadas quedan.
     *
     * @param  array<int, mixed>  $schedules
     */
    public function syncSchedules(Workshop $workshop, array $schedules): void
    {
        $rows = collect($schedules)
            ->filter(fn ($r) => is_array($r) && ! empty($r['weekday']) && ! empty($r['start_time']) && ! empty($r['end_time']) && $r['end_time'] > $r['start_time']);
        $keep = [];
        foreach ($rows as $r) {
            $keep[] = WorkshopSchedule::query()->firstOrCreate([
                'workshop_id' => $workshop->id, 'weekday' => (int) $r['weekday'],
                'start_time' => $r['start_time'].':00', 'end_time' => $r['end_time'].':00',
            ])->id;
        }
        $workshop->schedules()->whereNotIn('id', $keep)->delete();
    }

    public function sessionsNote(Workshop $workshop, int $created): string
    {
        if ($created > 0) {
            return " Se crearon {$created} clases de las próximas semanas.";
        }

        $waiting = ! in_array($workshop->status, self::ACTIVE_STATUSES, true) && $workshop->schedules()->exists();

        return $waiting ? ' Cuando abra la inscripción se crean solas las clases de sus horarios.' : '';
    }

    /** Profes/responsables posibles: contactos activos de la organización, primero los PROFESOR. */
    public function teacherOptions(int $restaurantId): Collection
    {
        return Contact::query()->withoutGlobalScopes()->where('restaurant_id', $restaurantId)->where('is_active', true)
            ->orderByRaw("kind = 'PROFESOR' DESC")->orderBy('name')->get(['id', 'name', 'kind']);
    }

    /** Con inscripciones o movimientos de finanzas no se borra (se perdería historial de cobros). */
    public function deleteBlocked(Workshop $workshop): bool
    {
        return $workshop->enrollments()->exists() || $workshop->entries()->exists() || $workshop->payouts()->exists();
    }

    // ── Inscripciones ─────────────────────────────────────────────────────────

    /**
     * @param  CarbonInterface|null  $signedUpAt  cuándo se anotó (ej. marca temporal del formulario); por defecto ahora
     * @param  string|null  $via  de dónde vino (ej. «Formulario Inscripciones 2027»)
     * @param  bool  $notifyStaff  avisar a coordinación y profe (no en cargas históricas)
     */
    public function enroll(Workshop $workshop, Contact $contact, ?string $note = null, ?CarbonInterface $signedUpAt = null, ?string $via = null, bool $notifyStaff = true): WorkshopEnrollment
    {
        if ((int) $contact->restaurant_id !== (int) $workshop->restaurant_id) {
            throw ValidationException::withMessages(['contact_id' => 'El contacto no pertenece a esta organización.']);
        }
        if (in_array($workshop->status, ['CERRADO', 'FINALIZADO'], true)) {
            throw ValidationException::withMessages(['contact_id' => 'El taller no admite inscripciones.']);
        }

        $promoted = [];
        $enrollment = DB::transaction(function () use ($workshop, $contact, $note, $signedUpAt, &$promoted) {
            // Bloquea el taller: dos inscripciones simultáneas no pueden pasarse del cupo.
            $locked = Workshop::withoutGlobalScopes()->whereKey($workshop->id)->lockForUpdate()->firstOrFail();

            $existing = WorkshopEnrollment::query()->where('workshop_id', $locked->id)->where('contact_id', $contact->id)->first();
            if ($existing && in_array($existing->status, [WorkshopEnrollment::ACTIVA, WorkshopEnrollment::EN_ESPERA], true)) {
                throw ValidationException::withMessages(['contact_id' => "{$contact->name} ya está inscripto/a en este taller."]);
            }

            // Si hay lugar y gente esperando, primero entra quien ya esperaba.
            $promoted = $this->takeFromWaitlist($locked);
            $hasRoom = $locked->capacity === null
                || WorkshopEnrollment::query()->where('workshop_id', $locked->id)->where('status', WorkshopEnrollment::ACTIVA)->count() < $locked->capacity;

            $data = [
                'status' => $hasRoom ? WorkshopEnrollment::ACTIVA : WorkshopEnrollment::EN_ESPERA,
                'waitlist_position' => $hasRoom ? null : ((int) WorkshopEnrollment::query()->where('workshop_id', $locked->id)
                    ->where('status', WorkshopEnrollment::EN_ESPERA)->max('waitlist_position')) + 1,
                'enrolled_at' => $signedUpAt ?? now(),
                'cancelled_at' => null,
                'note' => $note,
            ];

            if ($existing) {
                $existing->update($data); // re-inscripción: conserva la misma fila e historial

                return $existing;
            }

            return WorkshopEnrollment::query()->create(['workshop_id' => $locked->id, 'contact_id' => $contact->id] + $data);
        });

        $this->notifyPromoted($promoted);

        $this->notifyContact($contact, 'inscripciones',
            $enrollment->status === WorkshopEnrollment::ACTIVA ? "Inscripción confirmada: {$workshop->name}" : "Lista de espera: {$workshop->name}",
            $enrollment->status === WorkshopEnrollment::ACTIVA
                ? 'Tu lugar en el taller está confirmado.'
                : "El taller está completo. Quedaste en el lugar {$enrollment->waitlist_position} de la lista de espera.",
            "enroll:{$enrollment->id}:{$enrollment->updated_at?->timestamp}");

        if ($notifyStaff) {
            $this->notifyStaffNewEnrollment($workshop, $contact, $enrollment, $via);
        }

        return $enrollment;
    }

    /**
     * Aviso a coordinación y al profe del taller: quién se anotó, a qué taller y cuándo.
     * No le avisa a quien hizo la inscripción a mano (ya lo sabe).
     */
    private function notifyStaffNewEnrollment(Workshop $workshop, Contact $contact, WorkshopEnrollment $enrollment, ?string $via): void
    {
        $recipients = $this->directory->managers((int) $workshop->restaurant_id);
        $teacher = $workshop->teacher()->withoutGlobalScopes()->first()?->user;
        if ($teacher) {
            $recipients->push($teacher);
        }
        $actorId = auth()->id();
        $recipients = $recipients->reject(fn (User $u) => $u->id === $actorId);

        $when = $enrollment->enrolled_at ?? now();
        $parts = [
            "Taller: {$workshop->name}",
            'Se anotó: '.$when->format('d/m/Y H:i'),
            $enrollment->status === WorkshopEnrollment::EN_ESPERA ? "Lista de espera #{$enrollment->waitlist_position}" : 'Inscripción confirmada',
        ];
        if ($contact->phone) {
            $parts[] = "Tel: {$contact->phone}";
        }
        if ($via) {
            $parts[] = "Vía: {$via}";
        }

        $this->notifier->sendMany($recipients, 'inscripciones', "Nueva inscripción: {$contact->name}", implode(' · ', $parts),
            route('workshops.show', $workshop), "new-enrollment:{$enrollment->id}:".$when->timestamp, (int) $workshop->restaurant_id);
    }

    /**
     * Cancela la inscripción. Si liberó un lugar, lo ocupa la primera persona en espera.
     */
    public function cancel(WorkshopEnrollment $enrollment): ?WorkshopEnrollment
    {
        $promoted = DB::transaction(function () use ($enrollment) {
            $workshop = Workshop::withoutGlobalScopes()->whereKey($enrollment->workshop_id)->lockForUpdate()->firstOrFail();
            $wasActive = $enrollment->status === WorkshopEnrollment::ACTIVA;
            $enrollment->update(['status' => WorkshopEnrollment::CANCELADA, 'cancelled_at' => now(), 'waitlist_position' => null]);

            return $wasActive ? $this->takeFromWaitlist($workshop) : [];
        });

        $workshop = $enrollment->workshop()->withoutGlobalScopes()->first();
        $contact = $enrollment->contact()->withoutGlobalScopes()->first();
        if ($contact && $workshop) {
            $this->notifyContact($contact, 'inscripciones', "Inscripción cancelada: {$workshop->name}",
                'Tu inscripción quedó cancelada.', "enroll-cancel:{$enrollment->id}:".now()->timestamp);
        }
        $this->notifyPromoted($promoted);

        return $promoted[0] ?? null;
    }

    /**
     * Borra una inscripción cargada por error (no avisa a la persona: no fue una baja).
     * El lugar que deja lo ocupa la lista de espera.
     */
    public function removeEnrollment(WorkshopEnrollment $enrollment): ?WorkshopEnrollment
    {
        $promoted = DB::transaction(function () use ($enrollment) {
            $workshop = Workshop::withoutGlobalScopes()->whereKey($enrollment->workshop_id)->lockForUpdate()->firstOrFail();
            $wasActive = $enrollment->status === WorkshopEnrollment::ACTIVA;
            $enrollment->delete();

            return $wasActive ? $this->takeFromWaitlist($workshop) : [];
        });
        $this->notifyPromoted($promoted);

        return $promoted[0] ?? null;
    }

    /**
     * Pasa a inscriptas a las personas en espera que entren en el cupo (ej. después de ampliarlo).
     *
     * @return list<WorkshopEnrollment>
     */
    public function promoteWaitlist(Workshop $workshop): array
    {
        $promoted = DB::transaction(fn () => $this->takeFromWaitlist(
            Workshop::withoutGlobalScopes()->whereKey($workshop->id)->lockForUpdate()->firstOrFail()));
        $this->notifyPromoted($promoted);

        return $promoted;
    }

    /**
     * Por orden de llegada, mientras haya lugar. Se llama con el taller bloqueado.
     *
     * @return list<WorkshopEnrollment>
     */
    private function takeFromWaitlist(Workshop $workshop): array
    {
        if (in_array($workshop->status, ['CERRADO', 'FINALIZADO'], true)) {
            return [];
        }
        $waiting = WorkshopEnrollment::query()->where('workshop_id', $workshop->id)
            ->where('status', WorkshopEnrollment::EN_ESPERA)->orderBy('waitlist_position')->orderBy('id');
        if ($workshop->capacity !== null) {
            $active = WorkshopEnrollment::query()->where('workshop_id', $workshop->id)->where('status', WorkshopEnrollment::ACTIVA)->count();
            if ($active >= $workshop->capacity) {
                return [];
            }
            $waiting->limit($workshop->capacity - $active);
        }
        $promoted = [];
        foreach ($waiting->with('contact.user')->lockForUpdate()->get() as $next) {
            $next->update(['status' => WorkshopEnrollment::ACTIVA, 'waitlist_position' => null]);
            $promoted[] = $next;
        }

        return $promoted;
    }

    /** @param  list<WorkshopEnrollment>  $promoted */
    private function notifyPromoted(array $promoted): void
    {
        foreach ($promoted as $enrollment) {
            $contact = $enrollment->contact()->withoutGlobalScopes()->first();
            $workshop = $enrollment->workshop()->withoutGlobalScopes()->first();
            if ($contact && $workshop) {
                $this->notifyContact($contact, 'inscripciones', "¡Tenés lugar en {$workshop->name}!",
                    'Se liberó un cupo y tu inscripción pasó de la lista de espera a confirmada.', "promoted:{$enrollment->id}:{$enrollment->updated_at?->timestamp}");
            }
        }
    }

    /**
     * Corrige una inscripción mal cargada: datos de la persona, estado, fecha y nota.
     * Pasarla a cancelada libera el cupo para la lista de espera.
     *
     * @param  array<string, mixed>  $data  name, phone, email, status, enrolled_at, note (ya validados)
     * @return string aviso extra para mostrar (vacío si no hay nada que avisar)
     */
    public function correctEnrollment(Workshop $workshop, WorkshopEnrollment $enrollment, array $data): string
    {
        $contact = Contact::query()->where('restaurant_id', $workshop->restaurant_id)->findOrFail($enrollment->contact_id);
        $contact->update(['name' => $data['name'], 'phone' => $data['phone'] ?? null, 'email' => $data['email'] ?? null]);

        $extra = '';
        if ($data['status'] === WorkshopEnrollment::CANCELADA && $enrollment->status !== WorkshopEnrollment::CANCELADA) {
            $promoted = $this->cancel($enrollment);
            $extra = $promoted ? " {$promoted->contact->name} pasó de la lista de espera a inscripto/a." : '';
        } elseif ($data['status'] !== $enrollment->status) {
            $waitlist = $data['status'] === WorkshopEnrollment::EN_ESPERA
                ? (int) WorkshopEnrollment::query()->where('workshop_id', $workshop->id)->where('status', WorkshopEnrollment::EN_ESPERA)->max('waitlist_position') + 1
                : null;
            $enrollment->update(['status' => $data['status'], 'waitlist_position' => $waitlist,
                'cancelled_at' => $data['status'] === WorkshopEnrollment::FINALIZADA ? now() : null]);
            $active = WorkshopEnrollment::query()->where('workshop_id', $workshop->id)->where('status', WorkshopEnrollment::ACTIVA)->count();
            if ($data['status'] === WorkshopEnrollment::ACTIVA && $workshop->capacity !== null && $active > $workshop->capacity) {
                $extra = " Ojo: el taller quedó con {$active} inscriptos para {$workshop->capacity} lugares.";
            }
        }
        $enrollment->update(['note' => $data['note'] ?? null]
            + (! empty($data['enrolled_at']) ? ['enrolled_at' => CarbonImmutable::parse($data['enrolled_at'])] : []));

        return $extra;
    }

    // ── Clases ────────────────────────────────────────────────────────────────

    /** Semanas hacia adelante que se mantienen con las clases creadas. */
    public const UPCOMING_WEEKS = 8;

    /** Estados en los que el taller tiene clases por delante. */
    public const ACTIVE_STATUSES = ['ABIERTO', 'EN_CURSO'];

    /**
     * Deja creadas las clases de las próximas semanas y quita las futuras de horarios que ya
     * no existen. Sólo toca clases programadas, sin asistencia: las reprogramadas, suspendidas
     * o ya dictadas quedan como están. Si el taller se cerró o se acortó, quita las que sobran.
     */
    public function syncUpcomingSessions(Workshop $workshop, int $weeks = self::UPCOMING_WEEKS): int
    {
        $active = in_array($workshop->status, self::ACTIVE_STATUSES, true);
        $today = CarbonImmutable::today();
        $upcoming = WorkshopSession::query()->where('workshop_id', $workshop->id)
            ->where('status', WorkshopSession::PROGRAMADA)->whereDate('date', '>', $today->toDateString())
            ->whereDoesntHave('attendances');
        if ($active) {
            $scheduleIds = $workshop->schedules()->pluck('id');
            $upcoming->where(function ($q) use ($scheduleIds, $workshop) {
                $q->whereNull('workshop_schedule_id')->orWhereNotIn('workshop_schedule_id', $scheduleIds);
                if ($workshop->ends_on) {
                    $q->orWhereDate('date', '>', $workshop->ends_on->toDateString());
                }
            });
        }
        $upcoming->delete();
        if (! $active) {
            return 0;
        }

        return $this->generateSessions($workshop, $today, $today->addWeeks($weeks));
    }

    /**
     * Crea las clases de los horarios semanales entre dos fechas. No pisa las existentes:
     * una clase reprogramada o cancelada conserva su estado.
     */
    public function generateSessions(Workshop $workshop, CarbonInterface $from, CarbonInterface $to): int
    {
        $from = CarbonImmutable::parse($from)->startOfDay();
        $to = CarbonImmutable::parse($to)->startOfDay();
        if ($workshop->starts_on && $from->lt($workshop->starts_on)) {
            $from = CarbonImmutable::parse($workshop->starts_on);
        }
        if ($workshop->ends_on && $to->gt($workshop->ends_on)) {
            $to = CarbonImmutable::parse($workshop->ends_on);
        }
        if ($from->gt($to) || $from->diffInDays($to) > 400) {
            return 0;
        }

        $created = 0;
        /** @var WorkshopSchedule $schedule */
        foreach ($workshop->schedules()->get() as $schedule) {
            for ($d = $from; $d->lte($to); $d = $d->addDay()) {
                if ($d->dayOfWeekIso !== $schedule->weekday) {
                    continue;
                }
                $date = $d->toDateString();
                $exists = WorkshopSession::query()->where('workshop_id', $workshop->id)
                    ->where(fn ($q) => $q->where(fn ($q) => $q->whereDate('date', $date)->where('start_time', $schedule->start_time))
                        ->orWhere(fn ($q) => $q->whereDate('original_date', $date)->where('workshop_schedule_id', $schedule->id)))
                    ->exists();
                if ($exists) {
                    continue;
                }
                WorkshopSession::query()->create([
                    'workshop_id' => $workshop->id, 'workshop_schedule_id' => $schedule->id, 'date' => $date,
                    'start_time' => $schedule->start_time, 'end_time' => $schedule->end_time, 'status' => WorkshopSession::PROGRAMADA,
                ]);
                $created++;
            }
        }

        return $created;
    }

    public function reschedule(WorkshopSession $session, string $date, string $start, string $end, ?string $note): WorkshopSession
    {
        $before = $session->date->format('d/m').' '.substr((string) $session->start_time, 0, 5);
        $session->update([
            'original_date' => $session->original_date ?? $session->date,
            // HH:MM:SS siempre (MySQL TIME lo devuelve así; mismo formato en cualquier base).
            'date' => $date, 'start_time' => $this->hora($start), 'end_time' => $this->hora($end),
            'status' => WorkshopSession::REPROGRAMADA, 'note' => $note,
        ]);
        $session->refresh();
        $after = $session->date->format('d/m').' '.substr((string) $session->start_time, 0, 5);
        $this->notifyEnrolled($session->workshop, 'clases', "Cambio de horario: {$session->workshop->name}",
            "La clase del {$before} pasa al {$after}.".($note ? " {$note}" : ''), "session-moved:{$session->id}:{$session->updated_at?->timestamp}");

        return $session;
    }

    private function hora(string $hora): string
    {
        return strlen($hora) === 5 ? $hora.':00' : $hora;
    }

    public function cancelSession(WorkshopSession $session, ?string $note): WorkshopSession
    {
        if ($session->status === WorkshopSession::CANCELADA) {
            return $session;
        }
        $session->update(['status' => WorkshopSession::CANCELADA, 'note' => $note]);
        $this->notifyEnrolled($session->workshop, 'clases', "Clase suspendida: {$session->workshop->name}",
            'No hay clase el '.$session->date->format('d/m').'.'.($note ? " {$note}" : ''), "session-cancel:{$session->id}:{$session->updated_at?->timestamp}");

        return $session;
    }

    /** Vuelve a programar una clase suspendida, en la fecha que tenía. */
    public function reactivateSession(WorkshopSession $session): WorkshopSession
    {
        if ($session->status !== WorkshopSession::CANCELADA) {
            return $session;
        }
        $session->update([
            'status' => $session->original_date !== null ? WorkshopSession::REPROGRAMADA : WorkshopSession::PROGRAMADA, 'note' => null,
        ]);
        $this->notifyEnrolled($session->workshop, 'clases', "Hay clase: {$session->workshop->name}",
            'La clase del '.$session->date->format('d/m').' a las '.substr((string) $session->start_time, 0, 5).' que estaba suspendida se hace.',
            "session-back:{$session->id}:{$session->updated_at?->timestamp}");

        return $session;
    }

    // ── Evaluaciones ──────────────────────────────────────────────────────────

    /** @param  array<string, mixed>  $data  contact_id, title, grade, comment, evaluated_on (ya validados) */
    public function addEvaluation(Workshop $workshop, array $data, User $by): WorkshopEvaluation
    {
        return WorkshopEvaluation::query()->create($data + ['workshop_id' => $workshop->id, 'recorded_by' => $by->id]);
    }

    /** @param  array<string, mixed>  $data  title, grade, comment, evaluated_on (ya validados) */
    public function updateEvaluation(WorkshopEvaluation $evaluation, array $data): WorkshopEvaluation
    {
        $evaluation->update($data);

        return $evaluation;
    }

    public function removeEvaluation(WorkshopEvaluation $evaluation): void
    {
        $evaluation->delete();
    }

    // ── Asistencia ────────────────────────────────────────────────────────────

    /**
     * @param  array<int|string, string>  $statuses  contact_id => PRESENTE|TARDE|AUSENTE|JUSTIFICADA
     * @return int alertas de faltas seguidas enviadas
     */
    public function recordAttendance(WorkshopSession $session, array $statuses, User $by): int
    {
        if ($session->status === WorkshopSession::CANCELADA) {
            throw ValidationException::withMessages(['attendance' => 'La clase está cancelada.']);
        }
        $enrolled = $session->workshop->enrollments()->where('status', WorkshopEnrollment::ACTIVA)->pluck('contact_id')->all();

        DB::transaction(function () use ($session, $statuses, $by, $enrolled) {
            foreach ($statuses as $contactId => $status) {
                if (! in_array((int) $contactId, $enrolled, true) || ! array_key_exists($status, WorkshopAttendance::STATUSES)) {
                    continue;
                }
                WorkshopAttendance::query()->updateOrCreate(
                    ['workshop_session_id' => $session->id, 'contact_id' => (int) $contactId],
                    ['status' => $status, 'recorded_by' => $by->id],
                );
            }
        });

        return $this->alertConsecutiveAbsences($session->workshop);
    }

    /**
     * Alumnos activos con N o más faltas seguidas sin aviso (las justificadas y las clases
     * canceladas no cuentan ni cortan; presente o tarde corta la racha).
     *
     * @return Collection<int, array{contact: Contact, absences: int, since: string}>
     */
    public function consecutiveAbsences(Workshop $workshop, int $min = self::MIN_CONSECUTIVE_ABSENCES): Collection
    {
        $sessionIds = WorkshopSession::query()->where('workshop_id', $workshop->id)
            ->where('status', '!=', WorkshopSession::CANCELADA)->whereDate('date', '<=', today())
            ->orderByDesc('date')->orderByDesc('start_time')->pluck('id');
        if ($sessionIds->isEmpty()) {
            return collect();
        }
        $order = $sessionIds->flip();

        $rows = WorkshopAttendance::query()->whereIn('workshop_session_id', $sessionIds)->get()->groupBy('contact_id');
        $result = collect();
        $enrollments = $workshop->enrollments()->where('status', WorkshopEnrollment::ACTIVA)->with('contact')->get();
        foreach ($enrollments as $enrollment) {
            $list = ($rows[$enrollment->contact_id] ?? collect())->sortBy(fn ($a) => $order[$a->workshop_session_id]);
            $count = 0;
            $since = null;
            foreach ($list as $a) {
                if ($a->status === 'JUSTIFICADA') {
                    continue;
                }
                if (in_array($a->status, ['PRESENTE', 'TARDE'], true)) {
                    break;
                }
                $count++;
                $since = $a->workshop_session_id;
            }
            if ($count >= $min && $enrollment->contact) {
                $result->push(['contact' => $enrollment->contact, 'absences' => $count, 'since' => (string) $since]);
            }
        }

        return $result->sortByDesc('absences')->values();
    }

    private function alertConsecutiveAbsences(Workshop $workshop): int
    {
        $recipients = $this->directory->managers((int) $workshop->restaurant_id);
        $teacherUser = $workshop->teacher()->withoutGlobalScopes()->first()?->user;
        if ($teacherUser) {
            $recipients = $recipients->push($teacherUser);
        }

        $sent = 0;
        foreach ($this->consecutiveAbsences($workshop) as $row) {
            $sent += $this->notifier->sendMany($recipients, 'clases', "{$row['contact']->name} faltó {$row['absences']} clases seguidas",
                "Taller {$workshop->name}: conviene contactarlo/a.", route('workshops.show', $workshop),
                "absences:{$workshop->id}:{$row['contact']->id}:{$row['since']}", (int) $workshop->restaurant_id);
        }

        return $sent;
    }

    // ── Avisos ────────────────────────────────────────────────────────────────

    private function notifyContact(Contact $contact, string $category, string $title, string $message, string $key): void
    {
        $user = $contact->user;
        if ($user instanceof User) {
            $this->notifier->send($user, $category, $title, $message, route('agenda.index'), $key, (int) $contact->restaurant_id);
        }
    }

    private function notifyEnrolled(Workshop $workshop, string $category, string $title, string $message, string $key): int
    {
        $users = $workshop->enrollments()->where('status', WorkshopEnrollment::ACTIVA)->with('contact.user')->get()
            ->map(fn ($e) => $e->contact?->user)->filter();
        $teacher = $workshop->teacher?->user;
        if ($teacher) {
            $users->push($teacher);
        }

        return $this->notifier->sendMany($users, $category, $title, $message, route('agenda.index'), $key, (int) $workshop->restaurant_id);
    }
}
