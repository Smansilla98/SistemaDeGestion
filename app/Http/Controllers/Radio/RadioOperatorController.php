<?php

namespace App\Http\Controllers\Radio;

use App\Http\Controllers\Concerns\OrganizationContext;
use App\Http\Controllers\Controller;
use App\Models\RadioOperator;
use App\Models\RadioOperatorAvailability;
use App\Models\User;
use App\Services\Radio\RadioHoursService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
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
            $datos['hourly_rate'] = $request->validate(['hourly_rate' => ['nullable', 'numeric', 'min:0', 'max:9999999']])['hourly_rate'] ?? null;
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

        $data = $request->validate([
            'username' => ['required', 'string', 'max:255', 'alpha_dash', 'unique:users,username'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'role' => ['required', Rule::in($this->rolesQuePuedeCrear())],
        ]);

        $user = User::query()->create([
            'name' => $operador->name, 'username' => $data['username'], 'password' => Hash::make($data['password']),
            'role' => $data['role'], 'restaurant_id' => $this->org(), 'is_active' => true,
        ]);
        $operador->update(['user_id' => $user->id]);

        return back()->with('success', "Cuenta «{$user->username}» creada y vinculada a {$operador->name}.");
    }

    /** Nueva contraseña para la cuenta de radio vinculada (no toca cuentas de otros roles). */
    public function updateCuenta(Request $request, RadioOperator $operador): RedirectResponse
    {
        $this->ensureOrg($operador);
        $this->requirePermission('radio.cuentas');
        $user = $operador->user;
        abort_if($user === null, 404);
        abort_unless($this->puedeGestionarCuenta($user), 403, 'Esa cuenta no es de Conur TV: cambiala desde Usuarios.');

        $data = $request->validate(['password' => ['required', 'string', 'min:8', 'confirmed']]);
        $user->update(['password' => Hash::make($data['password'])]);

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

    /** El jefe crea operadores; un administrador también puede crear jefes. @return list<string> */
    private function rolesQuePuedeCrear(): array
    {
        return $this->user()->isAdminLevel() ? User::RADIO_ROLES : [User::ROLE_OPERADOR_RADIO];
    }

    private function puedeGestionarCuenta(User $user): bool
    {
        return (int) $user->restaurant_id === $this->org()
            && ($user->role === User::ROLE_OPERADOR_RADIO || ($user->role === User::ROLE_JEFE_OPERADORES && $this->user()->isAdminLevel())
                || (int) $user->id === (int) $this->user()->id);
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
