<?php

namespace App\Http\Controllers\Radio;

use App\Http\Controllers\Concerns\OrganizationContext;
use App\Http\Controllers\Controller;
use App\Models\RadioOperator;
use App\Models\RadioOperatorAvailability;
use App\Models\User;
use App\Services\Radio\RadioCatalogService;
use App\Services\Radio\RadioHoursService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

        return view('radio.operadores.edit', ['operador' => $operador->load(['availabilities', 'user']),
            'canUpdate' => $this->can('radio.update'),
            'canCuentas' => $this->can('radio.cuentas'),
            'canPagos' => $this->can('radio.pagos'),
            'rolesCuenta' => $this->rolesQuePuedeCrear(),
            'tarifaLocal' => app(RadioHoursService::class)->tarifaLocal($this->org()),
            // Cuentas del local que pueden ser operadores: las de rol de radio (operador o jefe), más la ya vinculada.
            'usuarios' => User::query()->where('restaurant_id', $this->org())
                ->where(fn ($q) => $q->whereIn('role', User::RADIO_ROLES)->orWhere('id', $operador->user_id))
                ->orderBy('name')->get()]);
    }

    public function update(Request $request, RadioOperator $operador): RedirectResponse
    {
        $this->ensureOrg($operador);
        $this->requirePermission('radio.update');
        $datos = $this->datos($request, $operador);
        // La tarifa propia sólo la toca quien maneja los pagos.
        if ($this->can('radio.pagos') && $request->has('hourly_rate')) {
            $datos['hourly_rate'] = $request->validate(RadioCatalogService::hourlyRateRules())['hourly_rate'] ?? null;
        }
        $operador->update($datos);

        return back()->with('success', 'Operador actualizado.');
    }

    /** Crea la cuenta de acceso del operador (rol de radio) y la deja vinculada. */
    public function storeCuenta(Request $request, RadioOperator $operador): RedirectResponse
    {
        $this->ensureOrg($operador);
        $this->requirePermission('radio.cuentas');
        abort_if($operador->user_id !== null, 422, 'El operador ya tiene una cuenta vinculada.');
        $user = $this->catalogo()->crearCuenta($operador, $request->validate($this->catalogo()->cuentaRules($this->user())));

        return back()->with('success', "Cuenta «{$user->username}» creada y vinculada a {$operador->name}.");
    }

    /** Nueva contraseña para la cuenta de radio vinculada (no toca cuentas de otros roles). */
    public function updateCuenta(Request $request, RadioOperator $operador): RedirectResponse
    {
        $this->ensureOrg($operador);
        $this->requirePermission('radio.cuentas');
        abort_if($operador->user === null, 404);
        abort_unless($this->catalogo()->puedeGestionarCuenta($this->user(), $operador->user, $this->org()), 403, 'Esa cuenta no es de Conur TV: cambiala desde Usuarios.');
        $data = $request->validate(RadioCatalogService::claveRules());
        $user = $this->catalogo()->cambiarClave($this->user(), $operador, $data['password']);

        return back()->with('success', "Contraseña de «{$user->username}» actualizada.");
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
        $operador->availabilities()->create($request->validate(RadioCatalogService::availabilityRules()));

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

    /** @return list<string> */
    private function rolesQuePuedeCrear(): array
    {
        return $this->catalogo()->rolesQuePuedeCrear($this->user());
    }

    private function catalogo(): RadioCatalogService
    {
        return app(RadioCatalogService::class);
    }

    private function datos(Request $request, ?RadioOperator $operador = null): array
    {
        return $this->catalogo()->operatorFields($request->validate(RadioCatalogService::operatorRules($this->org(), $operador)),
            $request->boolean('is_active', true));
    }
}
