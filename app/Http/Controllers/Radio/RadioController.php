<?php

namespace App\Http\Controllers\Radio;

use App\Http\Controllers\Concerns\OrganizationContext;
use App\Http\Controllers\Controller;
use App\Models\RadioOperator;
use App\Models\RadioProgram;
use App\Models\RadioSlot;
use App\Services\Radio\RadioScheduleService;
use App\Services\Radio\RadioSpaceOccupancy;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Tablero semanal de Conur TV, alta de emisiones y generación de horarios. */
class RadioController extends Controller
{
    use OrganizationContext;

    public function index(Request $request, RadioSpaceOccupancy $espacio): View
    {
        $this->requirePermission('radio.view');
        $org = $this->org();
        $desde = CarbonImmutable::parse($request->input('desde', today()->toDateString()))->startOfWeek();
        $hasta = $desde->addDays(6);

        $slots = RadioSlot::query()->with(['program', 'operators'])->where('restaurant_id', $org)
            ->whereBetween('starts_at', [$desde->startOfDay(), $hasta->endOfDay()])
            ->orderBy('starts_at')->get()->groupBy(fn ($s) => $s->starts_at->toDateString());
        $bloques = $espacio->between($org, $desde, $hasta)->groupBy(fn ($b) => $b['start']->toDateString());

        $dias = [];
        for ($d = $desde; $d->lte($hasta); $d = $d->addDay()) {
            $dias[$d->toDateString()] = ['fecha' => $d, 'slots' => $slots->get($d->toDateString(), collect()),
                'espacio' => $bloques->get($d->toDateString(), collect())];
        }

        return view('radio.index', [
            'dias' => $dias, 'desde' => $desde, 'hasta' => $hasta,
            'anterior' => $desde->subWeek()->toDateString(), 'siguiente' => $desde->addWeek()->toDateString(),
            'programas' => RadioProgram::query()->where('restaurant_id', $org)->where('is_active', true)->orderBy('name')->get(),
            'operadores' => RadioOperator::query()->where('restaurant_id', $org)->where('is_active', true)->orderBy('name')->get(),
            'canCreate' => $this->can('radio.create'),
            'canUpdate' => $this->can('radio.update'),
        ]);
    }

    public function storeSlot(Request $request, RadioScheduleService $horarios): RedirectResponse
    {
        $this->requirePermission('radio.create');
        $org = $this->org();

        $data = $request->validate([
            'radio_program_id' => ['required', Rule::exists('radio_programs', 'id')->where('restaurant_id', $org)],
            'date' => ['required', 'date'],
            'time' => ['required', 'date_format:H:i'],
            'operator_ids' => ['required', 'array', 'min:1'],
            'operator_ids.*' => ['integer', Rule::exists('radio_operators', 'id')->where('restaurant_id', $org)],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $programa = RadioProgram::query()->where('restaurant_id', $org)->findOrFail($data['radio_program_id']);
        $inicio = CarbonImmutable::parse($data['date'].' '.$data['time']);
        $fin = $inicio->addMinutes($programa->duration_minutes);
        $operadores = array_map('intval', $data['operator_ids']);

        $motivos = $horarios->conflictos($org, $inicio, $fin, $operadores, $programa->requires_studio);
        if ($motivos !== []) {
            return back()->withInput()->withErrors(['conflictos' => $motivos]);
        }

        $slot = RadioSlot::query()->create([
            'restaurant_id' => $org, 'radio_program_id' => $programa->id, 'starts_at' => $inicio, 'ends_at' => $fin,
            'requires_studio' => $programa->requires_studio, 'status' => RadioSlot::PROGRAMADO,
            'notes' => $data['notes'] ?? null, 'created_by' => $this->user()->id,
        ]);
        $slot->operators()->sync($operadores);

        return redirect()->route('radio.index', ['desde' => $inicio->toDateString()])
            ->with('success', "Emisión de «{$programa->name}» agendada el {$inicio->format('d/m')} a las {$inicio->format('H:i')}.");
    }

    public function cancelSlot(RadioSlot $slot): RedirectResponse
    {
        $this->ensureOrg($slot);
        $this->requirePermission('radio.update');
        $slot->update(['status' => RadioSlot::CANCELADO]);

        return back()->with('success', 'Emisión cancelada. Su horario queda libre.');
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
}
