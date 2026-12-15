<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Core\ApiResponse;
use App\Http\Controllers\Concerns\OrganizationContext;
use App\Models\RadioOperator;
use App\Models\RadioOperatorAvailability;
use App\Models\RadioProgram;
use App\Models\User;
use App\Services\Radio\RadioCatalogService;
use App\Services\Radio\RadioHoursService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Operadores de Conur TV desde la app: alta, edición, disponibilidad semanal y cuenta de acceso.
 * Mismas reglas que la web (RadioCatalogService): la tarifa propia sólo la toca quien maneja pagos;
 * un jefe crea cuentas de operador y sólo un administrador crea jefes.
 */
final class RadioTeamOpsController extends ApiController
{
    use OrganizationContext;

    public function __construct(private readonly RadioCatalogService $catalogo) {}

    public function index(): JsonResponse
    {
        $operadores = RadioOperator::query()->with(['availabilities', 'user'])->where('restaurant_id', $this->org())->orderBy('name')->get();

        return ApiResponse::success([
            'operators' => $operadores->map(fn (RadioOperator $o) => $this->row($o))->values()->all(),
            'can' => ['create' => $this->can('radio.create'), 'update' => $this->can('radio.update'), 'delete' => $this->can('radio.delete')],
        ]);
    }

    public function show(RadioHoursService $banco, int $id): JsonResponse
    {
        $operador = $this->operador($id);
        if ($operador === null) {
            return $this->notFound();
        }
        $org = $this->org();

        return ApiResponse::success($this->row($operador) + [
            'hourly_rate' => $operador->hourly_rate !== null ? (float) $operador->hourly_rate : null,
            'local_hourly_rate' => $banco->tarifaLocal($org),
            'account_roles' => $this->catalogo->rolesQuePuedeCrear($this->user()),
            // Cuentas del local que pueden ser operadores: las de rol de radio, más la ya vinculada.
            'linkable_users' => User::query()->where('restaurant_id', $org)
                ->where(fn ($q) => $q->whereIn('role', User::RADIO_ROLES)->orWhere('id', $operador->user_id))
                ->orderBy('name')->get(['id', 'name', 'username', 'role'])
                ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'username' => $u->username, 'role' => $u->role])->values()->all(),
            'can' => ['update' => $this->can('radio.update'), 'accounts' => $this->can('radio.cuentas'), 'payments' => $this->can('radio.pagos')],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $org = $this->org();
        $datos = $this->catalogo->operatorFields($request->validate(RadioCatalogService::operatorRules($org)), $request->boolean('is_active', true));
        $operador = RadioOperator::query()->create($datos + ['restaurant_id' => $org]);

        return ApiResponse::success($this->row($operador->fresh(['availabilities', 'user'])), 201, "Operador «{$operador->name}» agregado.");
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $operador = $this->operador($id);
        if ($operador === null) {
            return $this->notFound();
        }
        $datos = $this->catalogo->operatorFields($request->validate(RadioCatalogService::operatorRules($this->org(), $operador)), $request->boolean('is_active', true));
        if ($this->can('radio.pagos') && $request->has('hourly_rate')) {
            $datos['hourly_rate'] = $request->validate(RadioCatalogService::hourlyRateRules())['hourly_rate'] ?? null;
        }
        $operador->update($datos);

        return ApiResponse::success($this->row($operador->fresh(['availabilities', 'user'])), 200, 'Operador actualizado.');
    }

    public function destroy(int $id): JsonResponse
    {
        $operador = $this->operador($id);
        if ($operador === null) {
            return $this->notFound();
        }
        $operador->delete();

        return ApiResponse::success(null, 200, 'Operador eliminado.');
    }

    public function storeAvailability(Request $request, int $id): JsonResponse
    {
        $operador = $this->operador($id);
        if ($operador === null) {
            return $this->notFound();
        }
        $operador->availabilities()->create($request->validate(RadioCatalogService::availabilityRules()));

        return ApiResponse::success($this->row($operador->fresh(['availabilities', 'user'])), 201, 'Ventana de disponibilidad agregada.');
    }

    public function destroyAvailability(int $id, int $window): JsonResponse
    {
        $operador = $this->operador($id);
        $ventana = $operador?->availabilities()->whereKey($window)->first();
        if ($operador === null || ! $ventana instanceof RadioOperatorAvailability) {
            return $this->notFound();
        }
        $ventana->delete();

        return ApiResponse::success($this->row($operador->fresh(['availabilities', 'user'])), 200, 'Ventana eliminada.');
    }

    public function storeAccount(Request $request, int $id): JsonResponse
    {
        $operador = $this->operador($id);
        if ($operador === null) {
            return $this->notFound();
        }
        if ($operador->user_id !== null) {
            return ApiResponse::error('El operador ya tiene una cuenta vinculada.', 422, 'ACCOUNT_EXISTS');
        }
        $user = $this->catalogo->crearCuenta($operador, $request->validate($this->catalogo->cuentaRules($this->user())));

        return ApiResponse::success($this->row($operador->fresh(['availabilities', 'user'])), 201, "Cuenta «{$user->username}» creada y vinculada a {$operador->name}.");
    }

    public function updateAccount(Request $request, int $id): JsonResponse
    {
        $operador = $this->operador($id);
        if ($operador === null || $operador->user === null) {
            return $this->notFound();
        }
        if (! $this->catalogo->puedeGestionarCuenta($this->user(), $operador->user, $this->org())) {
            return ApiResponse::error('Esa cuenta no es de Conur TV: cambiala desde Usuarios.', 403, 'FORBIDDEN');
        }
        $data = $request->validate(RadioCatalogService::claveRules());
        $user = $this->catalogo->cambiarClave($this->user(), $operador, $data['password']);

        return ApiResponse::success(null, 200, "Contraseña de «{$user->username}» actualizada.");
    }

    private function operador(int $id): ?RadioOperator
    {
        return RadioOperator::query()->with(['availabilities', 'user'])->where('restaurant_id', $this->org())->find($id);
    }

    /** @return array<string, mixed> */
    private function row(RadioOperator $o): array
    {
        return [
            'id' => $o->id,
            'name' => $o->name,
            'phone' => $o->phone,
            'notes' => $o->notes,
            'is_active' => (bool) $o->is_active,
            'user' => $o->user ? ['id' => $o->user->id, 'name' => $o->user->name, 'username' => $o->user->username, 'role' => $o->user->role] : null,
            'availability' => $o->availabilities->map(fn (RadioOperatorAvailability $a) => [
                'id' => $a->id, 'weekday' => (int) $a->weekday, 'weekday_label' => RadioProgram::DIAS[(int) $a->weekday] ?? '',
                'starts_at' => substr((string) $a->starts_at, 0, 5), 'ends_at' => substr((string) $a->ends_at, 0, 5),
            ])->values()->all(),
        ];
    }

    private function notFound(): JsonResponse
    {
        return ApiResponse::error('Operador no encontrado', 404, 'NOT_FOUND');
    }
}
