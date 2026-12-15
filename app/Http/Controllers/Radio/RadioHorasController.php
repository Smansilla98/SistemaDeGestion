<?php

declare(strict_types=1);

namespace App\Http\Controllers\Radio;

use App\Http\Controllers\Concerns\OrganizationContext;
use App\Http\Controllers\Controller;
use App\Models\RadioHour;
use App\Models\RadioOperator;
use App\Models\RadioPayment;
use App\Models\RadioProgram;
use App\Services\Radio\RadioHoursService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Banco de horas de los operadores de Conur TV: lo que se trabajó en el mes y cuánto hay que pagarle a cada uno. */
class RadioHorasController extends Controller
{
    use OrganizationContext;

    public function __construct(private readonly RadioHoursService $banco) {}

    public function index(Request $request): View
    {
        $this->requirePermission('radio.horas');
        $org = $this->org();
        [$desde, $hasta] = $this->mes($request);

        $operador = $request->filled('operador')
            ? RadioOperator::query()->where('restaurant_id', $org)->find((int) $request->query('operador'))
            : null;

        $detalle = $operador
            ? RadioHour::query()->with(['program', 'payment'])->where('radio_operator_id', $operador->id)
                ->whereBetween('date', [$desde->toDateString(), $hasta->toDateString()])
                ->orderBy('date')->orderBy('starts_at')->get()
            : collect();

        return view('radio.horas.index', [
            'desde' => $desde, 'hasta' => $hasta,
            'anterior' => $desde->subMonthNoOverflow()->format('Y-m'), 'siguiente' => $desde->addMonthNoOverflow()->format('Y-m'),
            'resumen' => $this->banco->resumen($org, $desde, $hasta),
            'operador' => $operador,
            'detalle' => $detalle,
            'tarifaOperador' => $operador ? $this->banco->tarifa($operador) : null,
            'tarifaLocal' => $this->banco->tarifaLocal($org),
            'operadores' => RadioOperator::query()->where('restaurant_id', $org)->where('is_active', true)->orderBy('name')->get(),
            'programas' => RadioProgram::query()->where('restaurant_id', $org)->orderBy('name')->get(),
            'tareas' => RadioHour::TAREAS,
            'metodos' => RadioPayment::METODOS,
            'canEdit' => $this->can('radio.horas'),
            'canPagos' => $this->can('radio.pagos'),
        ]);
    }

    /** Trae las emisiones hechas del mes desde la grilla (y resincroniza lo no pagado). */
    public function importar(Request $request): RedirectResponse
    {
        $this->requirePermission('radio.horas');
        [$desde, $hasta] = $this->mes($request);
        $r = $this->banco->traerDeLaGrilla($this->org(), $desde, $hasta, (int) $this->user()->id);

        $partes = array_filter([
            $r['creadas'] ? "{$r['creadas']} nuevas" : null,
            $r['actualizadas'] ? "{$r['actualizadas']} actualizadas" : null,
            $r['quitadas'] ? "{$r['quitadas']} quitadas (emisión cancelada o sin ese operador)" : null,
        ]);

        return back()->with('success', $partes ? 'Horas de la grilla: '.implode(', ', $partes).'.' : 'La grilla ya estaba al día: no hay emisiones hechas nuevas.');
    }

    public function store(Request $request): RedirectResponse
    {
        $this->requirePermission('radio.horas');
        $org = $this->org();
        $hora = $this->banco->cargar($org, $request->validate(RadioHoursService::horaRules($org)), $this->can('radio.pagos'), (int) $this->user()->id);

        return redirect()->route('radio.horas.index', ['mes' => $hora->date->format('Y-m'), 'operador' => $hora->radio_operator_id])
            ->with('success', 'Horas cargadas: '.RadioHoursService::horas($hora->minutes).' de '.RadioHour::TAREAS[$hora->task].'.');
    }

    public function update(Request $request, RadioHour $hora): RedirectResponse
    {
        $this->ensureOrg($hora);
        $this->requirePermission('radio.horas');
        abort_if($hora->pagada(), 422, 'Esas horas ya están pagadas: anulá el pago para corregirlas.');
        $this->banco->corregir($hora, $request->validate(RadioHoursService::horaRules($this->org(), true)), $this->can('radio.pagos'));

        return back()->with('success', 'Horas actualizadas.');
    }

    public function destroy(RadioHour $hora): RedirectResponse
    {
        $this->ensureOrg($hora);
        $this->requirePermission('radio.horas');
        $this->banco->quitar($hora);

        return back()->with('success', 'Horas quitadas del banco.');
    }

    public function tarifa(Request $request): RedirectResponse
    {
        $this->requirePermission('radio.pagos');
        $data = $request->validate(['hourly_rate' => ['required', 'numeric', 'min:0', 'max:9999999']]);
        $this->banco->guardarTarifaLocal($this->org(), (float) $data['hourly_rate']);

        return back()->with('success', 'Tarifa por hora guardada. Se aplica a las horas que se carguen desde ahora.');
    }

    /** Liquida el mes de un operador: pago numerado que cubre todas sus horas sin pagar. */
    public function liquidar(Request $request, RadioOperator $operador): RedirectResponse
    {
        $this->ensureOrg($operador);
        $this->requirePermission('radio.pagos');
        [$desde, $hasta] = $this->mes($request);
        $data = $request->validate(RadioHoursService::liquidacionRules());

        $pago = $this->banco->liquidar($operador, $desde, $hasta, [
            'paid_at' => $data['paid_at'], 'method' => $data['method'] ?? null,
            'reference' => $data['reference'] ?? null, 'notes' => $data['notes'] ?? null,
        ], $request->file('receipt'), (int) $this->user()->id);

        return redirect()->route('radio.pagos.show', $pago)
            ->with('success', "Liquidación N.º {$pago->numero()} registrada: $ ".number_format((float) $pago->amount, 0, ',', '.').'.');
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private function mes(Request $request): array
    {
        return RadioHoursService::mes((string) $request->input('mes', ''));
    }
}
