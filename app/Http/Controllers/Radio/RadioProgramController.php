<?php

namespace App\Http\Controllers\Radio;

use App\Http\Controllers\Concerns\OrganizationContext;
use App\Http\Controllers\Controller;
use App\Models\RadioOperator;
use App\Models\RadioProgram;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Planilla de programas de Conur TV: qué se emite, quién lo conduce y qué necesita. */
class RadioProgramController extends Controller
{
    use OrganizationContext;

    public function index(): View
    {
        $this->requirePermission('radio.view');

        return view('radio.programas.index', [
            'programas' => RadioProgram::query()->with('operators')->where('restaurant_id', $this->org())->orderBy('name')->get(),
            'canCreate' => $this->can('radio.create'), 'canUpdate' => $this->can('radio.update'), 'canDelete' => $this->can('radio.delete'),
        ]);
    }

    public function create(): View
    {
        $this->requirePermission('radio.create');

        return view('radio.programas.form', ['programa' => new RadioProgram(['duration_minutes' => 60, 'operators_needed' => 1, 'requires_studio' => true, 'is_active' => true]),
            'operadores' => $this->operadores(), 'elegidos' => [], 'accion' => route('radio.programas.store'), 'metodo' => 'POST']);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->requirePermission('radio.create');
        $programa = RadioProgram::query()->create($this->datos($request) + ['restaurant_id' => $this->org()]);
        $programa->operators()->sync($this->operadoresValidos($request));

        return redirect()->route('radio.programas.index')->with('success', "Programa «{$programa->name}» cargado en la planilla.");
    }

    public function edit(RadioProgram $programa): View
    {
        $this->ensureOrg($programa);
        $this->requirePermission('radio.update');

        return view('radio.programas.form', ['programa' => $programa, 'operadores' => $this->operadores(),
            'elegidos' => $programa->operators->pluck('id')->all(), 'accion' => route('radio.programas.update', $programa), 'metodo' => 'PUT']);
    }

    public function update(Request $request, RadioProgram $programa): RedirectResponse
    {
        $this->ensureOrg($programa);
        $this->requirePermission('radio.update');
        $programa->update($this->datos($request));
        $programa->operators()->sync($this->operadoresValidos($request));

        return redirect()->route('radio.programas.index')->with('success', 'Programa actualizado.');
    }

    public function destroy(RadioProgram $programa): RedirectResponse
    {
        $this->ensureOrg($programa);
        $this->requirePermission('radio.delete');
        $programa->delete(); // las emisiones futuras se borran; usá "inactivo" si querés conservar el historial

        return redirect()->route('radio.programas.index')->with('success', 'Programa eliminado de la planilla.');
    }

    private function operadores()
    {
        return RadioOperator::query()->where('restaurant_id', $this->org())->where('is_active', true)->orderBy('name')->get();
    }

    private function datos(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'host' => ['nullable', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:2000'],
            'duration_minutes' => ['required', 'integer', 'min:15', 'max:360'],
            'operators_needed' => ['required', 'integer', 'min:1', 'max:5'],
            'weekday' => ['nullable', 'integer', 'between:1,7'],
            'preferred_start' => ['nullable', 'date_format:H:i'],
            'requires_studio' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
        ]);

        return [
            'name' => $data['name'], 'host' => $data['host'] ?? null, 'description' => $data['description'] ?? null,
            'duration_minutes' => (int) $data['duration_minutes'], 'operators_needed' => (int) $data['operators_needed'],
            'weekday' => $data['weekday'] ?? null, 'preferred_start' => $data['preferred_start'] ?? null,
            'requires_studio' => $request->boolean('requires_studio'), 'is_active' => $request->boolean('is_active'),
            'color' => $data['color'] ?? null,
        ];
    }

    /** @return list<int> */
    private function operadoresValidos(Request $request): array
    {
        $ids = $request->validate(['operator_ids' => ['nullable', 'array'], 'operator_ids.*' => ['integer',
            Rule::exists('radio_operators', 'id')->where('restaurant_id', $this->org())]])['operator_ids'] ?? [];

        return array_map('intval', $ids);
    }
}
