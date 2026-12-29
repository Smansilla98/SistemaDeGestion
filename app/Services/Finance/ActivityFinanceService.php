<?php

declare(strict_types=1);

namespace App\Services\Finance;

use App\Models\ActivityEntry;
use App\Models\DistributionPayout;
use App\Models\DistributionRule;
use App\Models\Event;
use App\Models\User;
use App\Models\Workshop;
use App\Models\WorkshopEnrollment;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Ingresos, gastos, repartos y liquidaciones de un taller o evento. Todo en centavos y en el
 * servidor. Los movimientos no se borran: se anulan, para conservar el historial.
 */
final class ActivityFinanceService
{
    /**
     * @param  array<int, array{label?: mixed, percent?: mixed}>  $parties
     * @return list<array{label: string, percent: float}>
     */
    public static function normalizeParties(array $parties): array
    {
        $clean = [];
        foreach ($parties as $p) {
            $label = trim((string) ($p['label'] ?? ''));
            $percent = round((float) str_replace(',', '.', (string) ($p['percent'] ?? 0)), 2);
            if ($label === '' && $percent == 0.0) {
                continue;
            }
            if ($label === '' || $percent <= 0) {
                throw ValidationException::withMessages(['parties' => 'Cada parte necesita un nombre y un porcentaje mayor a cero.']);
            }
            $clean[] = ['label' => mb_substr($label, 0, 60), 'percent' => $percent];
        }
        if (count($clean) < 2) {
            throw ValidationException::withMessages(['parties' => 'El reparto necesita al menos dos partes.']);
        }
        if (count(array_unique(array_map(fn ($p) => mb_strtolower($p['label']), $clean))) !== count($clean)) {
            throw ValidationException::withMessages(['parties' => 'Hay dos partes con el mismo nombre.']);
        }
        if (abs(array_sum(array_column($clean, 'percent')) - 100) > 0.001) {
            throw ValidationException::withMessages(['parties' => 'Los porcentajes tienen que sumar 100.']);
        }

        return $clean;
    }

    // ── Reglas de validación y altas compartidas por la web y la API ────────

    /** @return array<string, list<mixed>> */
    public static function ruleRules(): array
    {
        return ['name' => ['required', 'string', 'max:255'], 'base' => ['required', Rule::in(array_keys(DistributionRule::BASES))],
            'parties' => ['required', 'array', 'max:6']];
    }

    /** @return array<string, list<mixed>> */
    public static function setRuleRules(int $restaurantId): array
    {
        return ['distribution_rule_id' => ['nullable', 'integer', Rule::exists('distribution_rules', 'id')->where('restaurant_id', $restaurantId)]];
    }

    /** @return array<string, list<mixed>> */
    public static function entryRules(int $restaurantId): array
    {
        return [
            'type' => ['required', Rule::in(['INGRESO', 'GASTO'])], 'concept' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'string', 'max:20'], 'date' => ['required', 'date'], 'method' => ['nullable', 'string', 'max:30'],
            'contact_id' => ['nullable', 'integer', Rule::exists('contacts', 'id')->where('restaurant_id', $restaurantId)],
            'workshop_enrollment_id' => ['nullable', 'integer'], 'event_stage_id' => ['nullable', 'integer'],
        ];
    }

    /** @return array<string, list<string>> */
    public static function payoutRules(): array
    {
        return ['party' => ['required', 'string', 'max:60'], 'amount' => ['required', 'string', 'max:20'],
            'paid_on' => ['required', 'date'], 'note' => ['nullable', 'string', 'max:255']];
    }

    /** @return array<string, list<string>> */
    public static function voidRules(): array
    {
        return ['reason' => ['required', 'string', 'max:255']];
    }

    /** Taller o evento de la organización; null si el tipo no existe o es de otra organización. */
    public function findActivity(string $type, int $id, int $restaurantId): Workshop|Event|null
    {
        return match ($type) {
            'workshop' => Workshop::query()->withoutGlobalScopes()->where('restaurant_id', $restaurantId)->find($id),
            'event' => Event::query()->withoutGlobalScopes()->where('restaurant_id', $restaurantId)->find($id),
            default => null,
        };
    }

    /** @param  array<string, mixed>  $data  validado con ruleRules() */
    public function createRule(int $restaurantId, array $data): DistributionRule
    {
        return DistributionRule::query()->create(['restaurant_id' => $restaurantId, 'name' => $data['name'], 'base' => $data['base'],
            'parties' => self::normalizeParties($data['parties'])]);
    }

    /** @param  array<string, mixed>  $data  validado con entryRules() */
    public function recordValidated(Workshop|Event $activity, array $data, User $by): ActivityEntry
    {
        return $this->record($activity, $data['type'], $data['concept'], self::toCents($data['amount']), $data['date'], $by,
            array_filter(['contact_id' => $data['contact_id'] ?? null, 'workshop_enrollment_id' => $data['workshop_enrollment_id'] ?? null,
                'event_stage_id' => $data['event_stage_id'] ?? null, 'method' => $data['method'] ?? null]));
    }

    public function record(Workshop|Event $activity, string $type, string $concept, int $amountCents, string $date, User $by, array $extra = []): ActivityEntry
    {
        if (! in_array($type, ['INGRESO', 'GASTO'], true) || $amountCents <= 0) {
            throw ValidationException::withMessages(['amount' => 'Importe o tipo inválido.']);
        }
        if (isset($extra['workshop_enrollment_id']) && ! ($activity instanceof Workshop
            && WorkshopEnrollment::query()->whereKey($extra['workshop_enrollment_id'])->where('workshop_id', $activity->id)->exists())) {
            throw ValidationException::withMessages(['workshop_enrollment_id' => 'La inscripción no es de este taller.']);
        }
        if (isset($extra['event_stage_id']) && ! ($activity instanceof Event && $activity->stages()->whereKey($extra['event_stage_id'])->exists())) {
            throw ValidationException::withMessages(['event_stage_id' => 'La etapa no es de este evento.']);
        }

        return $activity->entries()->create([
            'restaurant_id' => $activity->restaurant_id, 'type' => $type, 'concept' => $concept, 'amount_cents' => $amountCents,
            'date' => $date, 'recorded_by' => $by->id,
        ] + array_intersect_key($extra, array_flip(['contact_id', 'workshop_enrollment_id', 'event_stage_id', 'method'])));
    }

    public function void(ActivityEntry $entry, string $reason): void
    {
        if ($entry->voided_at !== null) {
            throw ValidationException::withMessages(['entry' => 'El movimiento ya estaba anulado.']);
        }
        $entry->update(['voided_at' => now(), 'void_reason' => mb_substr($reason, 0, 250)]);
    }

    /**
     * @return array{income_cents: int, expense_cents: int, result_cents: int, base_cents: int, rule: ?DistributionRule,
     *               parties: list<array{label: string, percent: float, due_cents: int, paid_cents: int, pending_cents: int}>}
     */
    public function settlement(Workshop|Event $activity): array
    {
        $entries = $activity->entries()->whereNull('voided_at')->get();
        $income = (int) $entries->where('type', 'INGRESO')->sum('amount_cents');
        $expense = (int) $entries->where('type', 'GASTO')->sum('amount_cents');
        $rule = $activity->distributionRule;
        $base = $rule === null ? 0 : ($rule->base === 'BRUTO' ? $income : max(0, $income - $expense));

        $parties = [];
        if ($rule) {
            $paid = $activity->payouts()->whereNull('voided_at')->get()->groupBy('party')->map(fn ($g) => (int) $g->sum('amount_cents'));
            $shares = self::split($base, array_column($rule->parties, 'percent'));
            foreach ($rule->parties as $i => $p) {
                $partyPaid = (int) ($paid[$p['label']] ?? 0);
                $parties[] = ['label' => $p['label'], 'percent' => (float) $p['percent'], 'due_cents' => $shares[$i],
                    'paid_cents' => $partyPaid, 'pending_cents' => $shares[$i] - $partyPaid];
            }
        }

        return ['income_cents' => $income, 'expense_cents' => $expense, 'result_cents' => $income - $expense,
            'base_cents' => $base, 'rule' => $rule, 'parties' => $parties];
    }

    public function payout(Workshop|Event $activity, string $party, int $amountCents, string $paidOn, User $by, ?string $note = null): DistributionPayout
    {
        return DB::transaction(function () use ($activity, $party, $amountCents, $paidOn, $by, $note) {
            $activity::withoutGlobalScopes()->whereKey($activity->id)->lockForUpdate()->first();
            $row = collect($this->settlement($activity)['parties'])->firstWhere('label', $party);
            if ($row === null) {
                throw ValidationException::withMessages(['party' => 'Esa parte no está en la regla de reparto.']);
            }
            if ($amountCents <= 0 || $amountCents > $row['pending_cents']) {
                throw ValidationException::withMessages(['amount' => 'El pago no puede superar lo pendiente ($'.number_format(max(0, $row['pending_cents']) / 100, 2, ',', '.').').']);
            }

            return $activity->payouts()->create([
                'restaurant_id' => $activity->restaurant_id, 'party' => $party, 'amount_cents' => $amountCents,
                'paid_on' => $paidOn, 'note' => $note, 'recorded_by' => $by->id,
            ]);
        });
    }

    /**
     * Cambia la regla de reparto. Con pagos ya hechos no se puede: los pagos van por el nombre de cada
     * parte y con otra regla dejarían de contarse (se pagaría dos veces).
     */
    public function assignRule(Workshop|Event $activity, ?int $ruleId): void
    {
        DB::transaction(function () use ($activity, $ruleId) {
            $locked = $activity::withoutGlobalScopes()->whereKey($activity->id)->lockForUpdate()->firstOrFail();
            $current = $locked->distribution_rule_id !== null ? (int) $locked->distribution_rule_id : null;
            if ($current === $ruleId) {
                return;
            }
            if ($activity->payouts()->whereNull('voided_at')->exists()) {
                throw ValidationException::withMessages(['distribution_rule_id' => 'Ya hay pagos de reparto hechos con la regla actual. Anulalos primero para poder cambiarla.']);
            }
            $activity->update(['distribution_rule_id' => $ruleId]);
        });
    }

    public function voidPayout(DistributionPayout $payout): void
    {
        $voided = DistributionPayout::query()->whereKey($payout->id)->whereNull('voided_at')->update(['voided_at' => now()]);
        if ($voided === 0) {
            throw ValidationException::withMessages(['payout' => 'El pago ya estaba anulado.']);
        }
    }

    /**
     * Saldo de cada inscripción: las cuotas que ya corresponden menos lo pagado (acepta pagos parciales).
     *
     * @return array<int, array{fee_cents: int, paid_cents: int, pending_cents: int, installments: int, installments_due: int}> enrollment_id => saldo
     */
    public function enrollmentBalances(Workshop $workshop): array
    {
        $from = $workshop->fee_type === Workshop::PAGO_MENSUAL ? $workshop->billing_from?->toDateString() : null;
        $paid = $workshop->entries()->whereNull('voided_at')->where('type', 'INGRESO')->whereNotNull('workshop_enrollment_id')
            ->when($from !== null, fn ($q) => $q->whereDate('date', '>=', $from))
            ->get()->groupBy('workshop_enrollment_id')->map(fn ($g) => (int) $g->sum('amount_cents'));
        $out = [];
        foreach ($workshop->enrollments()->whereIn('status', [WorkshopEnrollment::ACTIVA, WorkshopEnrollment::FINALIZADA])->get() as $e) {
            $p = (int) ($paid[$e->id] ?? 0);
            $installments = CuotasTaller::vencidas($workshop, $e);
            $rest = $p;
            $due = 0;
            foreach ($installments as $cents) {
                $due += $rest < $cents ? 1 : 0;
                $rest = max(0, $rest - $cents);
            }
            $out[$e->id] = ['fee_cents' => array_sum($installments), 'paid_cents' => $p,
                'pending_cents' => max(0, array_sum($installments) - $p),
                'installments' => count($installments), 'installments_due' => $due];
        }

        return $out;
    }

    /**
     * Presupuesto, pagado y saldo por etapa de un evento.
     *
     * @return array{stages: list<array{id: int, name: string, budget_cents: int, paid_cents: int, pending_cents: int}>, budget_cents: int, paid_cents: int, pending_cents: int}
     */
    public function stagesSummary(Event $event): array
    {
        $paid = $event->entries()->whereNull('voided_at')->where('type', 'GASTO')->whereNotNull('event_stage_id')
            ->get()->groupBy('event_stage_id')->map(fn ($g) => (int) $g->sum('amount_cents'));
        $stages = [];
        foreach ($event->stages()->get() as $s) {
            $p = (int) ($paid[$s->id] ?? 0);
            $stages[] = ['id' => $s->id, 'name' => $s->name, 'budget_cents' => $s->budget_cents, 'paid_cents' => $p, 'pending_cents' => max(0, $s->budget_cents - $p)];
        }

        return ['stages' => $stages, 'budget_cents' => array_sum(array_column($stages, 'budget_cents')),
            'paid_cents' => array_sum(array_column($stages, 'paid_cents')), 'pending_cents' => array_sum(array_column($stages, 'pending_cents'))];
    }

    /**
     * Reparte centavos por porcentaje sin perder ni inventar centavos (resto mayor).
     *
     * @param  list<float>  $percents
     * @return list<int>
     */
    public static function split(int $cents, array $percents): array
    {
        $raw = array_map(fn ($p) => $cents * $p / 100, $percents);
        $floor = array_map(fn ($r) => (int) floor($r), $raw);
        $left = $cents - array_sum($floor);
        $order = array_keys($raw);
        usort($order, fn ($a, $b) => ($raw[$b] - $floor[$b]) <=> ($raw[$a] - $floor[$a]) ?: $a <=> $b);
        foreach (array_slice($order, 0, max(0, $left)) as $i) {
            $floor[$i]++;
        }

        return $floor;
    }

    public static function money(int $cents): string
    {
        return '$'.number_format($cents / 100, 2, ',', '.');
    }

    /** Convierte "1.234,50" / "1234.5" en centavos. */
    public static function toCents(mixed $value): int
    {
        $s = preg_replace('/[^\d.,-]/', '', trim((string) $value)) ?? '';
        if (preg_match('/^\d{1,3}(\.\d{3})+(,\d{1,2})?$/', $s) || str_contains($s, ',')) {
            $s = str_replace(['.', ','], ['', '.'], $s);
        }

        $cents = (int) round(((float) $s) * 100);
        if ($cents < 0) {
            throw ValidationException::withMessages(['amount' => 'El importe no puede ser negativo.']);
        }

        return $cents;
    }
}
