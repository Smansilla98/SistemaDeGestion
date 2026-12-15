<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Core\ApiResponse;
use App\Http\Controllers\Concerns\OrganizationContext;
use App\Models\RadioHour;
use App\Models\RadioOperator;
use App\Models\RadioPayment;
use App\Models\RadioProgram;
use App\Services\Radio\RadioHoursService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Banco de horas y pagos de Conur TV desde la app. Toda regla vive en RadioHoursService (la misma de la web):
 * la tarifa de una fila sólo la decide quien maneja pagos, lo pagado no se corrige ni se quita, la liquidación
 * bloquea las horas sin pagar (un segundo envío responde 422) y el comprobante sólo lo descarga quien maneja
 * pagos o el operador dueño del pago.
 */
final class RadioHoursOpsController extends ApiController
{
    use OrganizationContext;

    public function __construct(private readonly RadioHoursService $banco) {}

    /** Resumen del mes (?mes=YYYY-MM) por operador y, con ?operador=ID, el detalle de sus horas. */
    public function index(Request $request): JsonResponse
    {
        $org = $this->org();
        [$desde, $hasta] = RadioHoursService::mes((string) $request->query('mes', ''));
        $operador = $request->filled('operador')
            ? RadioOperator::query()->where('restaurant_id', $org)->find((int) $request->query('operador'))
            : null;

        return ApiResponse::success([
            'month' => $desde->format('Y-m'),
            'month_label' => ucfirst($desde->locale('es')->isoFormat('MMMM YYYY')),
            'previous' => $desde->subMonthNoOverflow()->format('Y-m'), 'next' => $desde->addMonthNoOverflow()->format('Y-m'),
            'summary' => $this->banco->resumen($org, $desde, $hasta)->map(fn (array $r) => [
                'operator' => ['id' => $r['operador']->id, 'name' => $r['operador']->name],
                'minutes' => $r['minutos'], 'hours' => RadioHoursService::horas($r['minutos']), 'amount' => $r['monto'],
                'paid' => $r['pagado'], 'pending' => $r['pendiente'], 'rows' => $r['filas'],
            ])->values()->all(),
            'operator' => $operador ? ['id' => $operador->id, 'name' => $operador->name, 'hourly_rate' => $this->banco->tarifa($operador)] : null,
            'detail' => $operador
                ? RadioHour::query()->with(['program', 'payment'])->where('radio_operator_id', $operador->id)
                    ->whereBetween('date', [$desde->toDateString(), $hasta->toDateString()])
                    ->orderBy('date')->orderBy('starts_at')->get()->map(fn (RadioHour $h) => self::hourRow($h))->values()->all()
                : [],
            'local_hourly_rate' => $this->banco->tarifaLocal($org),
            'tasks' => RadioHour::TAREAS,
            'methods' => RadioPayment::METODOS,
            'operators' => RadioOperator::query()->where('restaurant_id', $org)->where('is_active', true)->orderBy('name')->get()
                ->map(fn (RadioOperator $o) => ['id' => $o->id, 'name' => $o->name])->values()->all(),
            'programs' => RadioProgram::query()->where('restaurant_id', $org)->orderBy('name')->get()
                ->map(fn (RadioProgram $p) => ['id' => $p->id, 'name' => $p->name])->values()->all(),
            'can' => ['edit' => $this->can('radio.horas'), 'payments' => $this->can('radio.pagos')],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $org = $this->org();
        $hora = $this->banco->cargar($org, $request->validate(RadioHoursService::horaRules($org)), $this->can('radio.pagos'), (int) $this->user()->id);

        return ApiResponse::success(self::hourRow($hora->fresh(['program', 'payment'])), 201,
            'Horas cargadas: '.RadioHoursService::horas((int) $hora->minutes).' de '.RadioHour::TAREAS[$hora->task].'.');
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $hora = RadioHour::query()->where('restaurant_id', $this->org())->find($id);
        if ($hora === null) {
            return $this->notFound('Horas no encontradas');
        }
        if ($hora->pagada()) {
            return ApiResponse::error('Esas horas ya están pagadas: anulá el pago para corregirlas.', 422, 'ALREADY_PAID');
        }
        $this->banco->corregir($hora, $request->validate(RadioHoursService::horaRules($this->org(), true)), $this->can('radio.pagos'));

        return ApiResponse::success(self::hourRow($hora->fresh(['program', 'payment'])), 200, 'Horas actualizadas.');
    }

    public function destroy(int $id): JsonResponse
    {
        $hora = RadioHour::query()->where('restaurant_id', $this->org())->find($id);
        if ($hora === null) {
            return $this->notFound('Horas no encontradas');
        }
        if ($hora->pagada()) {
            return ApiResponse::error('Esas horas ya están pagadas: anulá el pago para quitarlas.', 422, 'ALREADY_PAID');
        }
        $this->banco->quitar($hora);

        return ApiResponse::success(null, 200, 'Horas quitadas del banco.');
    }

    /** Trae las emisiones hechas del mes desde la grilla (y resincroniza lo no pagado). */
    public function import(Request $request): JsonResponse
    {
        [$desde, $hasta] = RadioHoursService::mes((string) $request->input('mes', ''));
        $r = $this->banco->traerDeLaGrilla($this->org(), $desde, $hasta, (int) $this->user()->id);

        return ApiResponse::success(['created' => $r['creadas'], 'updated' => $r['actualizadas'], 'removed' => $r['quitadas']], 200, 'Horas de la grilla sincronizadas.');
    }

    public function rate(Request $request): JsonResponse
    {
        $data = $request->validate(['hourly_rate' => ['required', 'numeric', 'min:0', 'max:9999999']]);
        $this->banco->guardarTarifaLocal($this->org(), (float) $data['hourly_rate']);

        return ApiResponse::success(['local_hourly_rate' => $this->banco->tarifaLocal($this->org())], 200,
            'Tarifa por hora guardada. Se aplica a las horas que se carguen desde ahora.');
    }

    /** Liquida el mes (?mes=YYYY-MM o campo mes) de un operador: un pago numerado con todas sus horas sin pagar. */
    public function settle(Request $request, int $operator): JsonResponse
    {
        $operador = RadioOperator::query()->where('restaurant_id', $this->org())->find($operator);
        if ($operador === null) {
            return $this->notFound('Operador no encontrado');
        }
        [$desde, $hasta] = RadioHoursService::mes((string) $request->input('mes', ''));
        $data = $request->validate(RadioHoursService::liquidacionRules());

        $pago = $this->banco->liquidar($operador, $desde, $hasta, [
            'paid_at' => $data['paid_at'], 'method' => $data['method'] ?? null,
            'reference' => $data['reference'] ?? null, 'notes' => $data['notes'] ?? null,
        ], $request->file('receipt'), (int) $this->user()->id);

        return ApiResponse::success($this->paymentDetail($pago), 201, "Liquidación N.º {$pago->numero()} registrada.");
    }

    public function payments(Request $request): JsonResponse
    {
        $org = $this->org();
        [$desde, $hasta] = RadioHoursService::mes((string) $request->query('mes', ''));

        $pagos = RadioPayment::query()->with(['operator', 'program', 'slot.program'])
            ->where('restaurant_id', $org)
            ->whereBetween('paid_at', [$desde->toDateString(), $hasta->toDateString()])
            ->when($request->filled('operador'), fn ($q) => $q->where('radio_operator_id', (int) $request->query('operador')))
            ->when($request->filled('programa'), fn ($q) => $q->where('radio_program_id', (int) $request->query('programa')))
            ->orderByDesc('paid_at')->orderByDesc('number')->get();

        $porOperador = $pagos->where('direction', RadioPayment::EGRESO)->whereNotNull('radio_operator_id')
            ->groupBy('radio_operator_id')->map(fn ($g) => ['operator_id' => (int) $g->first()->radio_operator_id, 'name' => $g->first()->operator->name ?? '—',
                'payments' => $g->count(), 'minutes' => (int) $g->sum('minutes'), 'amount' => (float) $g->sum('amount')])
            ->sortByDesc('amount')->values()->all();

        return ApiResponse::success([
            'month' => $desde->format('Y-m'),
            'previous' => $desde->subMonthNoOverflow()->format('Y-m'), 'next' => $desde->addMonthNoOverflow()->format('Y-m'),
            'payments' => $pagos->map(fn (RadioPayment $p) => self::paymentRow($p))->values()->all(),
            'expenses' => (float) $pagos->where('direction', RadioPayment::EGRESO)->sum('amount'),
            'income' => (float) $pagos->where('direction', RadioPayment::INGRESO)->sum('amount'),
            'by_operator' => $porOperador,
            'methods' => RadioPayment::METODOS,
        ]);
    }

    public function storePayment(Request $request): JsonResponse
    {
        $org = $this->org();
        $pago = $this->banco->registrarOtro($org, $request->validate(RadioHoursService::pagoRules($org)), $request->file('receipt'), (int) $this->user()->id);

        return ApiResponse::success($this->paymentDetail($pago), 201, "Pago N.º {$pago->numero()} registrado.");
    }

    public function payment(int $id): JsonResponse
    {
        $pago = $this->visiblePayment($id);
        if ($pago === null) {
            return $this->notFound('Pago no encontrado');
        }

        return ApiResponse::success($this->paymentDetail($pago));
    }

    public function attachReceipt(Request $request, int $id): JsonResponse
    {
        $pago = RadioPayment::query()->where('restaurant_id', $this->org())->find($id);
        if ($pago === null) {
            return $this->notFound('Pago no encontrado');
        }
        $request->validate(RadioHoursService::comprobanteRules(true));
        $this->banco->adjuntar($pago, $request->file('receipt'));

        return ApiResponse::success($this->paymentDetail($pago->fresh()), 200, 'Comprobante adjuntado.');
    }

    /** Descarga del comprobante con el JWT (no hay URL pública del archivo). */
    public function receipt(int $id): Response
    {
        $pago = $this->visiblePayment($id);
        if ($pago === null || ! $pago->receipt_path || ! Storage::disk(RadioHoursService::DISK)->exists($pago->receipt_path)) {
            return $this->notFound('Comprobante no encontrado');
        }

        return Storage::disk(RadioHoursService::DISK)->download($pago->receipt_path, $pago->receipt_name ?: 'comprobante-'.$pago->numero(),
            ['Content-Type' => $pago->receipt_mime ?: 'application/octet-stream']);
    }

    /** Anula el pago: sus horas vuelven a quedar pendientes y se borra el comprobante. */
    public function destroyPayment(int $id): JsonResponse
    {
        $pago = RadioPayment::query()->where('restaurant_id', $this->org())->find($id);
        if ($pago === null) {
            return $this->notFound('Pago no encontrado');
        }
        $numero = $pago->numero();
        $this->banco->anular($pago);

        return ApiResponse::success(null, 200, "Pago N.º {$numero} anulado. Sus horas vuelven a quedar pendientes.");
    }

    /** De la organización, y visible para quien maneja pagos o para el operador dueño (si no, 404). */
    private function visiblePayment(int $id): ?RadioPayment
    {
        $pago = RadioPayment::query()->where('restaurant_id', $this->org())->find($id);

        return $pago !== null && $this->banco->puedeVerPago($this->user(), $pago) ? $pago : null;
    }

    /** @return array<string, mixed> */
    public static function hourRow(RadioHour $h): array
    {
        return [
            'id' => $h->id,
            'radio_operator_id' => $h->radio_operator_id,
            'date' => $h->date->toDateString(),
            'starts_at' => substr((string) $h->starts_at, 0, 5),
            'ends_at' => substr((string) $h->ends_at, 0, 5),
            'minutes' => (int) $h->minutes,
            'hours' => RadioHoursService::horas((int) $h->minutes),
            'task' => $h->task,
            'task_label' => RadioHour::TAREAS[$h->task] ?? $h->task,
            'program' => $h->program ? ['id' => $h->program->id, 'name' => $h->program->name] : null,
            'rate' => (float) $h->rate,
            'amount' => (float) $h->amount,
            'from_grid' => (bool) $h->from_grid,
            'paid' => $h->pagada(),
            'payment_id' => $h->radio_payment_id,
            'notes' => $h->notes,
        ];
    }

    /** @return array<string, mixed> */
    public static function paymentRow(RadioPayment $p): array
    {
        return [
            'id' => $p->id,
            'number' => $p->numero(),
            'direction' => $p->direction,
            'kind' => $p->kind,
            'concept' => $p->concept,
            'amount' => (float) $p->amount,
            'minutes' => $p->minutes !== null ? (int) $p->minutes : null,
            'paid_at' => $p->paid_at?->toDateString(),
            'period' => $p->period,
            'method' => $p->method,
            'reference' => $p->reference,
            'notes' => $p->notes,
            'operator' => $p->operator ? ['id' => $p->operator->id, 'name' => $p->operator->name] : null,
            'program' => $p->program ? ['id' => $p->program->id, 'name' => $p->program->name] : null,
            'slot_id' => $p->radio_slot_id,
            'has_receipt' => $p->receipt_path !== null,
            'receipt_name' => $p->receipt_name,
            'receipt_url' => $p->receipt_path !== null ? url("/api/radio/payments/{$p->id}/receipt") : null,
        ];
    }

    /** @return array<string, mixed> */
    private function paymentDetail(RadioPayment $p): array
    {
        $p->load(['operator', 'program', 'hours.program']);

        return self::paymentRow($p) + [
            'hours' => $p->hours->map(fn (RadioHour $h) => self::hourRow($h))->values()->all(),
            'can' => ['manage' => $this->can('radio.pagos')],
        ];
    }

    private function notFound(string $message): JsonResponse
    {
        return ApiResponse::error($message, 404, 'NOT_FOUND');
    }
}
