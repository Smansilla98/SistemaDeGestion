<?php

declare(strict_types=1);

namespace App\Http\Controllers\Radio;

use App\Http\Controllers\Concerns\OrganizationContext;
use App\Http\Controllers\Controller;
use App\Models\RadioOperator;
use App\Models\RadioPayment;
use App\Models\RadioProgram;
use App\Models\RadioSlot;
use App\Services\Radio\RadioHoursService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Pagos de Conur TV con comprobante: liquidaciones del banco de horas y otros pagos o cobros
 * ligados a un programa, una emisión o un operador. Totales por operador, programa y emisión.
 */
class RadioPagosController extends Controller
{
    use OrganizationContext;

    public function __construct(private readonly RadioHoursService $banco) {}

    public function index(Request $request): View
    {
        $this->requirePermission('radio.pagos');
        $org = $this->org();
        [$desde, $hasta] = $this->mes($request);

        $pagos = RadioPayment::query()->with(['operator', 'program', 'slot.program'])
            ->where('restaurant_id', $org)
            ->whereBetween('paid_at', [$desde->toDateString(), $hasta->toDateString()])
            ->when($request->filled('operador'), fn ($q) => $q->where('radio_operator_id', (int) $request->query('operador')))
            ->when($request->filled('programa'), fn ($q) => $q->where('radio_program_id', (int) $request->query('programa')))
            ->orderByDesc('paid_at')->orderByDesc('number')->get();

        $porOperador = $pagos->where('direction', RadioPayment::EGRESO)->whereNotNull('radio_operator_id')
            ->groupBy('radio_operator_id')->map(fn ($g) => ['nombre' => $g->first()->operator?->name ?? '—',
                'pagos' => $g->count(), 'minutos' => (int) $g->sum('minutes'), 'monto' => (float) $g->sum('amount')])
            ->sortByDesc('monto')->values();

        return view('radio.pagos.index', [
            'desde' => $desde,
            'anterior' => $desde->subMonthNoOverflow()->format('Y-m'), 'siguiente' => $desde->addMonthNoOverflow()->format('Y-m'),
            'pagos' => $pagos,
            'egresos' => (float) $pagos->where('direction', RadioPayment::EGRESO)->sum('amount'),
            'ingresos' => (float) $pagos->where('direction', RadioPayment::INGRESO)->sum('amount'),
            'porOperador' => $porOperador,
            'totales' => $this->banco->totalesPorPrograma($org, $desde, $hasta),
            'operadores' => RadioOperator::query()->where('restaurant_id', $org)->orderBy('name')->get(),
            'programas' => RadioProgram::query()->where('restaurant_id', $org)->orderBy('name')->get(),
            'emisiones' => RadioSlot::query()->with('program')->where('restaurant_id', $org)
                ->whereBetween('starts_at', [$desde, $hasta->endOfDay()])->orderBy('starts_at')->get(),
            'metodos' => RadioPayment::METODOS,
            'filtroOperador' => $request->query('operador'),
            'filtroPrograma' => $request->query('programa'),
        ]);
    }

    /** Otro pago (o cobro): por un programa, una emisión o a un operador, con su comprobante. */
    public function store(Request $request): RedirectResponse
    {
        $this->requirePermission('radio.pagos');
        $org = $this->org();
        $pago = $this->banco->registrarOtro($org, $request->validate(RadioHoursService::pagoRules($org)), $request->file('receipt'), (int) $this->user()->id);

        return redirect()->route('radio.pagos.show', $pago)->with('success', "Pago N.º {$pago->numero()} registrado.");
    }

    /** Comprobante interno imprimible (la "factura" del sistema), con el detalle de horas si es una liquidación. */
    public function show(RadioPayment $pago): View
    {
        $this->ensureOrg($pago);
        $this->autorizarVer($pago);

        return view('radio.pagos.show', [
            'pago' => $pago->load(['operator', 'program', 'slot.program', 'hours.program', 'creator']),
            'local' => $this->user()->restaurant,
            'canPagos' => $this->can('radio.pagos'),
        ]);
    }

    public function adjuntar(Request $request, RadioPayment $pago): RedirectResponse
    {
        $this->ensureOrg($pago);
        $this->requirePermission('radio.pagos');
        $request->validate(RadioHoursService::comprobanteRules(true));
        $this->banco->adjuntar($pago, $request->file('receipt'));

        return back()->with('success', 'Comprobante adjuntado.');
    }

    public function comprobante(RadioPayment $pago): StreamedResponse
    {
        $this->ensureOrg($pago);
        $this->autorizarVer($pago);
        abort_unless($pago->receipt_path && Storage::disk(RadioHoursService::DISK)->exists($pago->receipt_path), 404);

        return Storage::disk(RadioHoursService::DISK)->response($pago->receipt_path, $pago->receipt_name ?: 'comprobante-'.$pago->numero());
    }

    public function destroy(RadioPayment $pago): RedirectResponse
    {
        $this->ensureOrg($pago);
        $this->requirePermission('radio.pagos');
        $numero = $pago->numero();
        $this->banco->anular($pago);

        return redirect()->route('radio.pagos.index')->with('success', "Pago N.º {$numero} anulado. Sus horas vuelven a quedar pendientes.");
    }

    /** Lo ve quien maneja los pagos, o el propio operador si el pago es suyo. */
    private function autorizarVer(RadioPayment $pago): void
    {
        abort_unless($this->banco->puedeVerPago($this->user(), $pago), 403, 'No tenés permiso para esta acción.');
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private function mes(Request $request): array
    {
        return RadioHoursService::mes((string) $request->input('mes', ''));
    }
}
