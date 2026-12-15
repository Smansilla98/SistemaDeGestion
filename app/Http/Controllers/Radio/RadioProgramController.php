<?php

namespace App\Http\Controllers\Radio;

use App\Http\Controllers\Concerns\OrganizationContext;
use App\Http\Controllers\Controller;
use App\Models\RadioOperator;
use App\Models\RadioProgram;
use App\Services\Radio\RadioCatalogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
        $programa = $this->guardar($request, null);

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
        $this->guardar($request, $programa);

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

    private function guardar(Request $request, ?RadioProgram $programa): RadioProgram
    {
        $data = $request->validate(RadioCatalogService::programRules($this->org()));

        return app(RadioCatalogService::class)->guardarPrograma($this->org(), $programa, $data,
            $request->boolean('requires_studio'), $request->boolean('is_active'));
    }
}
