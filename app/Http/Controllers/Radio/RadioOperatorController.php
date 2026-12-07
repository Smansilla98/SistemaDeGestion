<?php

namespace App\Http\Controllers\Radio;

use App\Http\Controllers\Concerns\OrganizationContext;
use App\Http\Controllers\Controller;
use App\Models\RadioOperator;
use App\Models\RadioOperatorAvailability;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Operadores de Conur TV y su disponibilidad semanal. */
class RadioOperatorController extends Controller
{
    use OrganizationContext;

    public function index(): View
    {
        $this->requirePermission('radio.view');

        return view('radio.operadores.index', [
            'operadores' => RadioOperator::query()->with('availabilities')->where('restaurant_id', $this->org())->orderBy('name')->get(),
            'canCreate' => $this->can('radio.create'), 'canUpdate' => $this->can('radio.update'), 'canDelete' => $this->can('radio.delete'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->requirePermission('radio.create');
        $op = RadioOperator::query()->create($this->datos($request) + ['restaurant_id' => $this->org()]);

        return redirect()->route('radio.operadores.edit', $op)->with('success', "Operador «{$op->name}» agregado. Cargá su disponibilidad si tiene horarios fijos.");
    }

    public function edit(RadioOperator $operador): View
    {
        $this->ensureOrg($operador);
        $this->requirePermission('radio.view');

        return view('radio.operadores.edit', ['operador' => $operador->load('availabilities'),
            'canUpdate' => $this->can('radio.update'),
            // Cuentas del local que pueden ser operadores: las de rol operador, más la ya vinculada.
            'usuarios' => \App\Models\User::query()->where('restaurant_id', $this->org())
                ->where(fn ($q) => $q->where('role', \App\Models\User::ROLE_OPERADOR_RADIO)->orWhere('id', $operador->user_id))
                ->orderBy('name')->get()]);
    }

    public function update(Request $request, RadioOperator $operador): RedirectResponse
    {
        $this->ensureOrg($operador);
        $this->requirePermission('radio.update');
        $operador->update($this->datos($request, $operador));

        return back()->with('success', 'Operador actualizado.');
    }

    public function destroy(RadioOperator $operador): RedirectResponse
    {
        $this->ensureOrg($operador);
        $this->requirePermission('radio.delete');
        $operador->delete();

        return redirect()->route('radio.operadores.index')->with('success', 'Operador eliminado.');
    }

    public function storeDisponibilidad(Request $request, RadioOperator $operador): RedirectResponse
    {
        $this->ensureOrg($operador);
        $this->requirePermission('radio.update');
        $data = $request->validate([
            'weekday' => ['required', 'integer', 'between:1,7'],
            'starts_at' => ['required', 'date_format:H:i'],
            'ends_at' => ['required', 'date_format:H:i', 'after:starts_at'],
        ]);
        $operador->availabilities()->create($data);

        return back()->with('success', 'Ventana de disponibilidad agregada.');
    }

    public function destroyDisponibilidad(RadioOperator $operador, RadioOperatorAvailability $ventana): RedirectResponse
    {
        $this->ensureOrg($operador);
        $this->requirePermission('radio.update');
        abort_unless($ventana->radio_operator_id === $operador->id, 404);
        $ventana->delete();

        return back()->with('success', 'Ventana eliminada.');
    }

    private function datos(Request $request, ?RadioOperator $operador = null): array
    {
        $org = $this->org();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
            // Cuenta de la app (usuario del mismo local). Una cuenta sólo puede ser de un operador.
            'user_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('restaurant_id', $org),
                Rule::unique('radio_operators', 'user_id')->ignore($operador?->id)],
        ]);

        return ['name' => $data['name'], 'phone' => $data['phone'] ?? null, 'notes' => $data['notes'] ?? null,
            'user_id' => $data['user_id'] ?? null, 'is_active' => $request->boolean('is_active', true)];
    }
}
