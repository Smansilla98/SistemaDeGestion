<?php

namespace App\Http\Controllers\Radio;

use App\Http\Controllers\Concerns\OrganizationContext;
use App\Http\Controllers\Controller;
use App\Models\RadioNotification;
use App\Models\RadioOperator;
use App\Models\RadioProgram;
use App\Models\RadioSlot;
use App\Services\Community\AgendaService;
use App\Services\Radio\RadioGridService;
use App\Services\Radio\RadioNotifier;
use App\Services\Radio\RadioScheduleService;
use App\Services\Radio\RadioSpaceOccupancy;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/** Tablero semanal de Conur TV, alta de emisiones y generación de horarios. */
class RadioController extends Controller
{
    use OrganizationContext;

    public function index(Request $request, RadioSpaceOccupancy $espacio, RadioNotifier $avisos, AgendaService $agenda): View
    {
        $this->requirePermission('radio.view');
        $org = $this->org();
        $vista = $request->input('vista') === 'mes' ? 'mes' : 'semana';
        $ref = CarbonImmutable::parse($request->input('desde', today()->toDateString()));
        if ($vista === 'mes') {
            $desde = $ref->startOfMonth();
            $hasta = $ref->endOfMonth()->startOfDay();
        } else {
            $desde = $ref->startOfWeek();
            $hasta = $desde->addDays(6);
        }

        // Grilla por operador: sólo sus emisiones de la semana (y sin bloques del espacio, que no son de nadie).
        $operadorFiltro = $request->filled('operador')
            ? RadioOperator::query()->where('restaurant_id', $org)->find((int) $request->input('operador'))
            : null;

        $consulta = RadioSlot::query()->with(['program', 'operators'])->where('restaurant_id', $org)
            ->whereBetween('starts_at', [$desde->startOfDay(), $hasta->endOfDay()]);
        if ($operadorFiltro) {
            $consulta->whereHas('operators', fn ($q) => $q->whereKey($operadorFiltro->id));
        }
        $slots = $consulta->orderBy('starts_at')->get()->groupBy(fn ($s) => $s->starts_at->toDateString());
        $dias = [];
        if ($vista === 'semana') {
            $bloques = $operadorFiltro
                ? collect()
                : $espacio->between($org, $desde, $hasta)->groupBy(fn ($b) => $b['start']->toDateString());
            for ($d = $desde; $d->lte($hasta); $d = $d->addDay()) {
                $dias[$d->toDateString()] = ['fecha' => $d, 'slots' => $slots->get($d->toDateString(), collect()),
                    'espacio' => $bloques->get($d->toDateString(), collect())];
            }
        }

        return view('radio.index', [
            'vista' => $vista,
            'dias' => $dias, 'desde' => $desde, 'hasta' => $hasta,
            'calendario' => $vista === 'mes' ? $this->calendarioDelMes($org, $desde, $hasta, $slots, $operadorFiltro, $agenda) : collect(),
            'operadorFiltro' => $operadorFiltro,
            'anterior' => $vista === 'mes' ? $desde->subMonth()->toDateString() : $desde->subWeek()->toDateString(),
            'siguiente' => $vista === 'mes' ? $desde->addMonth()->toDateString() : $desde->addWeek()->toDateString(),
            'programas' => RadioProgram::query()->where('restaurant_id', $org)->where('is_active', true)->orderBy('name')->get(),
            'operadores' => RadioOperator::query()->where('restaurant_id', $org)->where('is_active', true)->orderBy('name')->get(),
            'canCreate' => $this->can('radio.create'),
            'canUpdate' => $this->can('radio.update'),
            'disparadores' => $avisos->disparadoresDelLocal($org),
            'pendientesWhatsapp' => RadioNotification::query()->with('operator')->where('restaurant_id', $org)
                ->where('channel', 'whatsapp')->where('status', RadioNotification::PENDIENTE)
                ->orderBy('created_at')->limit(50)->get(),
        ]);
    }

    public function storeSlot(Request $request, RadioGridService $grilla): RedirectResponse
    {
        $this->requirePermission('radio.create');
        $org = $this->org();
        $slot = $grilla->crear($org, $request->validate(RadioGridService::emisionRules($org)), $this->user()->id);
        $slot->loadMissing('program');

        return redirect()->route('radio.index', ['desde' => $slot->starts_at->toDateString()])
            ->with('success', "Emisión de «{$slot->program->name}» agendada el {$slot->starts_at->format('d/m')} a las {$slot->starts_at->format('H:i')}.");
    }

    public function editSlot(RadioSlot $slot, RadioNotifier $avisos): View
    {
        $this->ensureOrg($slot);
        $this->requirePermission('radio.update');
        app(RadioGridService::class)->asegurarEditable($slot);
        $org = $this->org();

        return view('radio.emision-editar', [
            'slot' => $slot->load('operators'),
            'programas' => RadioProgram::query()->where('restaurant_id', $org)->where('is_active', true)->orderBy('name')->get(),
            'operadores' => RadioOperator::query()->where('restaurant_id', $org)->where('is_active', true)->orderBy('name')->get(),
            'disparadores' => is_array($slot->triggers) ? $slot->triggers : $avisos->disparadoresDelLocal($org),
        ]);
    }

    public function updateSlot(Request $request, RadioSlot $slot, RadioGridService $grilla): RedirectResponse
    {
        $this->ensureOrg($slot);
        $this->requirePermission('radio.update');
        $grilla->asegurarEditable($slot);
        $slot = $grilla->actualizar($slot, $request->validate(RadioGridService::emisionRules($this->org())));

        return redirect()->route('radio.index', ['desde' => $slot->starts_at->toDateString()])
            ->with('success', 'Emisión actualizada. Se avisó a los operadores que corresponde.');
    }

    public function cancelSlot(RadioSlot $slot, RadioGridService $grilla): RedirectResponse
    {
        $this->ensureOrg($slot);
        $this->requirePermission('radio.update');
        $grilla->cancelar($slot);

        return back()->with('success', 'Emisión cancelada. Su horario queda libre y se avisó a los operadores.');
    }

    /** El operador general marca como enviado un aviso de WhatsApp después de mandarlo desde el enlace. */
    public function marcarWhatsappEnviado(RadioNotification $aviso, RadioGridService $grilla): RedirectResponse
    {
        abort_unless($aviso->restaurant_id === $this->org(), 404);
        $this->requirePermission('radio.update');
        $grilla->marcarWhatsappEnviado($aviso);

        return back()->with('success', 'Aviso marcado como enviado.');
    }

    public function generarForm(): View
    {
        $this->requirePermission('radio.create');

        return view('radio.generar', [
            'desde' => today()->addDay()->toDateString(), 'hasta' => today()->addDays(7)->toDateString(), 'propuestas' => null,
        ]);
    }

    public function previsualizar(Request $request, RadioScheduleService $horarios): View
    {
        $this->requirePermission('radio.create');
        [$desde, $hasta] = $this->rango($request);

        return view('radio.generar', [
            'desde' => $desde->toDateString(), 'hasta' => $hasta->toDateString(),
            'propuestas' => $horarios->plan($this->org(), $desde, $hasta),
        ]);
    }

    public function aplicarGeneracion(Request $request, RadioScheduleService $horarios): RedirectResponse
    {
        $this->requirePermission('radio.create');
        [$desde, $hasta] = $this->rango($request);

        // Se recalcula con el estado actual de la base: lo que cambió desde la previsualización se respeta.
        $resultado = $horarios->aplicar($this->org(), $horarios->plan($this->org(), $desde, $hasta), $this->user()->id);

        return redirect()->route('radio.index', ['desde' => $desde->toDateString()])
            ->with('success', "Horarios generados: {$resultado['creadas']} emisiones. Omitidas por cruce o cambios recientes: {$resultado['omitidas']}.");
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private function rango(Request $request): array
    {
        $data = $request->validate([
            'desde' => ['required', 'date'],
            'hasta' => ['required', 'date', 'after_or_equal:desde', 'before_or_equal:'.now()->addYear()->toDateString()],
        ]);
        $desde = CarbonImmutable::parse($data['desde'])->startOfDay();
        $hasta = CarbonImmutable::parse($data['hasta'])->startOfDay();
        abort_if($desde->diffInDays($hasta) > 31, 422, 'La generación cubre como máximo 31 días.');

        return [$desde, $hasta];
    }

    /**
     * Calendario mensual: emisiones de Conur TV cruzadas con la agenda general del espacio
     * (talleres, eventos, etapas, actividades, entregas y avisos). Con filtro de operador sólo van
     * sus emisiones, igual que la grilla semanal oculta los bloques del espacio.
     *
     * @param  Collection<string, Collection<int, RadioSlot>>  $slots
     * @return Collection<string, Collection<int, array<string, mixed>>> fecha => items ordenados por hora
     */
    private function calendarioDelMes(int $org, CarbonImmutable $desde, CarbonImmutable $hasta, Collection $slots, ?RadioOperator $operador, AgendaService $agenda): Collection
    {
        // Sin flatten(): Eloquent es Arrayable y flatten() desarmaría los modelos.
        $todas = $slots->reduce(fn (Collection $acc, Collection $dia) => $acc->concat($dia->all()), collect());
        $emisiones = $todas->map(fn (RadioSlot $s) => [
            'date' => $s->starts_at->toDateString(), 'time' => $s->starts_at->format('H:i'),
            'kind' => 'Emisión', 'type' => 'Emisión',
            'title' => 'Conur TV · '.$s->program->name,
            'detail' => $s->operators->pluck('name')->implode(', ') ?: null,
            'url' => route('radio.index', ['desde' => $s->starts_at->toDateString()]),
            'cancelled' => $s->status === RadioSlot::CANCELADO, 'color' => null,
        ]);

        $items = $emisiones->values();
        if ($operador === null && $this->can('agenda.view')) {
            $tiposAgenda = array_keys(array_diff_key(AgendaService::TYPES, ['Emisión' => true]));
            $delEspacio = $agenda->between($this->user(), $org, $desde, $hasta, ['types' => $tiposAgenda])->flatten(1);
            $items = $items->concat($delEspacio)->values();
        }

        return $items->groupBy('date')->map(fn ($dia) => $dia->sortBy(fn ($i) => $i['time'] ?? '00:00')->values());
    }
}
