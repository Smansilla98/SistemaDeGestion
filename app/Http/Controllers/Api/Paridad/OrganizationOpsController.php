<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Paridad;

use App\Core\ApiResponse;
use App\Http\Controllers\Api\ApiController;
use App\Models\OrganizationMembership;
use App\Models\Printer;
use App\Models\Restaurant;
use App\Models\User;
use App\Services\BranchService;
use App\Services\Community\MembershipService;
use App\Services\Community\OrganizationDirectory;
use App\Services\ModuleLicenseService;
use App\Services\TutorialLibrary;
use App\Support\BranchAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Administración básica desde la app: organización (tipo, módulos, miembros), sucursales del
 * grupo e impresoras. Las rutas web equivalentes exigen role:ADMIN; la API usa las capacidades
 * organization.manage / printers.manage con los mismos roles. Tutoriales: lectura para todos.
 */
final class OrganizationOpsController extends ApiController
{
    public function show(Request $request, OrganizationDirectory $directory, ModuleLicenseService $licenses): JsonResponse
    {
        $organization = Restaurant::query()->find((int) $request->user()->restaurant_id);
        if ($organization === null) {
            return ApiResponse::error('Organización no encontrada', 404, 'NOT_FOUND');
        }
        $labels = User::roleLabels();

        return ApiResponse::success([
            'organization' => $this->organizationRow($organization),
            'kinds' => Restaurant::KINDS,
            'modules' => collect($licenses->catalog())->map(fn ($m, $k) => ['key' => $k, 'label' => $m['label'], 'on' => $licenses->isEnabled($organization->id, $k)])
                ->values()->all(),
            'members' => $directory->members($organization->id)->map(fn ($m) => [
                'user_id' => $m['user']->id, 'name' => $m['user']->name, 'role' => $m['role'], 'role_label' => $labels[$m['role']] ?? $m['role'], 'via' => $m['via'],
            ])->values()->all(),
            'memberships' => OrganizationMembership::query()->withoutGlobalScopes()->with('user')->where('restaurant_id', $organization->id)
                ->orderByDesc('is_active')->get()->map(fn (OrganizationMembership $m) => $this->membershipRow($m))->values()->all(),
            'membership_roles' => collect(User::membershipRoles())->map(fn ($r) => ['role' => $r, 'label' => $labels[$r] ?? $r])->values()->all(),
        ]);
    }

    /** Edición básica: tipo de organización (lo único editable en la web de organización). */
    public function update(Request $request): JsonResponse
    {
        $data = $request->validate(MembershipService::kindRules());
        $organization = Restaurant::query()->findOrFail((int) $request->user()->restaurant_id);
        $organization->update(['kind' => $data['kind']]);

        return ApiResponse::success($this->organizationRow($organization->fresh()), 200, 'Tipo de organización actualizado.');
    }

    public function storeMember(Request $request, MembershipService $service): JsonResponse
    {
        $data = $request->validate(MembershipService::addRules());
        $membership = $service->add((int) $request->user()->restaurant_id, $data['identifier'], $data['role'], $request->user());

        return ApiResponse::success($this->membershipRow($membership->load('user')), 201, 'La persona ya puede entrar a esta organización con su misma cuenta.');
    }

    public function updateMember(Request $request, int $id): JsonResponse
    {
        $membership = OrganizationMembership::query()->withoutGlobalScopes()->where('restaurant_id', (int) $request->user()->restaurant_id)->find($id);
        if ($membership === null) {
            return ApiResponse::error('Membresía no encontrada', 404, 'NOT_FOUND');
        }
        $membership->update($request->validate(MembershipService::updateRules()));

        return ApiResponse::success($this->membershipRow($membership->fresh('user')), 200, 'Membresía actualizada.');
    }

    public function branches(Request $request, BranchService $service): JsonResponse
    {
        $current = Restaurant::query()->findOrFail((int) $request->user()->restaurant_id);

        return ApiResponse::success([
            'current_id' => $current->id,
            'branches' => $service->groupBranches($current)->map(fn (Restaurant $b) => $this->branchRow($b))->values()->all(),
        ]);
    }

    public function storeBranch(Request $request, BranchService $service): JsonResponse
    {
        $data = $request->validate(BranchService::createRules());
        $source = Restaurant::query()->findOrFail((int) $request->user()->restaurant_id);
        $branch = $service->createBranch($source, $data, $request->boolean('copy_catalog'));

        return ApiResponse::success($this->branchRow($branch->loadCount('users')), 201, "Sucursal «{$branch->name}» creada. Cargá su stock con una puesta a punto.");
    }

    /** Misma regla que la web: sucursal accesible o del grupo actual (para reactivarla); si no, 404. */
    public function updateBranch(Request $request, BranchService $service, BranchAccess $access, int $id): JsonResponse
    {
        $user = $request->user();
        $current = Restaurant::query()->findOrFail((int) $user->restaurant_id);
        $branch = $service->groupBranches($current)->firstWhere('id', $id)
            ?? ($access->canAccess($user, $id) ? Restaurant::query()->find($id) : null);
        if ($branch === null) {
            return ApiResponse::error('Sucursal no encontrada', 404, 'NOT_FOUND');
        }
        $data = $request->validate(BranchService::updateRules());
        $isActive = $request->boolean('is_active');
        if (! $isActive && (int) $branch->id === (int) $user->restaurant_id) {
            return ApiResponse::error(BranchService::CANNOT_DEACTIVATE_CURRENT, 422, 'CURRENT_BRANCH');
        }
        $service->updateBranch($branch, $data, $isActive);

        return ApiResponse::success($this->branchRow($branch->fresh()->loadCount('users')), 200, 'Sucursal actualizada.');
    }

    public function printers(Request $request): JsonResponse
    {
        $rows = Printer::query()->where('restaurant_id', (int) $request->user()->restaurant_id)->orderBy('type')->orderBy('name')->get();

        return ApiResponse::success($rows->map(fn (Printer $p) => $this->printerRow($p))->values()->all());
    }

    /** Alta: auto_print por defecto false e is_active por defecto true (el formulario web usa checkboxes). */
    public function storePrinter(Request $request): JsonResponse
    {
        Gate::authorize('create', Printer::class);
        $data = $request->validate(Printer::RULES);
        $data['auto_print'] = $request->boolean('auto_print');
        $data['is_active'] = $request->boolean('is_active', true);
        $printer = Printer::query()->create($data + ['restaurant_id' => (int) $request->user()->restaurant_id]);

        return ApiResponse::success($this->printerRow($printer), 201, 'Impresora creada exitosamente');
    }

    public function updatePrinter(Request $request, int $id): JsonResponse
    {
        $printer = $this->findPrinter($request, $id);
        if ($printer === null) {
            return $this->printerNotFound();
        }
        Gate::authorize('update', $printer);
        $data = $request->validate(Printer::RULES);
        $data['auto_print'] = $request->boolean('auto_print');
        $data['is_active'] = $request->boolean('is_active', true);
        $printer->update($data);

        return ApiResponse::success($this->printerRow($printer->fresh()), 200, 'Impresora actualizada exitosamente');
    }

    public function destroyPrinter(Request $request, int $id): JsonResponse
    {
        $printer = $this->findPrinter($request, $id);
        if ($printer === null) {
            return $this->printerNotFound();
        }
        Gate::authorize('delete', $printer);
        $printer->delete();

        return ApiResponse::success(null, 200, 'Impresora eliminada exitosamente');
    }

    public function tutorials(TutorialLibrary $library): JsonResponse
    {
        return ApiResponse::success($library->list());
    }

    private function findPrinter(Request $request, int $id): ?Printer
    {
        return Printer::query()->where('restaurant_id', (int) $request->user()->restaurant_id)->find($id);
    }

    private function printerNotFound(): JsonResponse
    {
        return ApiResponse::error('Impresora no encontrada', 404, 'NOT_FOUND');
    }

    /** @return array<string, mixed> */
    private function organizationRow(Restaurant $o): array
    {
        return ['id' => $o->id, 'name' => $o->name, 'kind' => $o->kind ?? 'RESTAURANTE', 'kind_label' => $o->kindLabel(),
            'address' => $o->address, 'phone' => $o->phone, 'email' => $o->email, 'is_active' => (bool) $o->is_active];
    }

    /** @return array<string, mixed> */
    private function membershipRow(OrganizationMembership $m): array
    {
        return [
            'id' => $m->id, 'role' => $m->role, 'role_label' => User::roleLabels()[$m->role] ?? $m->role, 'is_active' => (bool) $m->is_active,
            'user' => $m->user ? ['id' => $m->user->id, 'name' => $m->user->name, 'username' => $m->user->username, 'email' => $m->user->email] : null,
        ];
    }

    /** @return array<string, mixed> */
    private function branchRow(Restaurant $b): array
    {
        return ['id' => $b->id, 'name' => $b->name, 'address' => $b->address, 'phone' => $b->phone, 'is_active' => (bool) $b->is_active,
            'is_main' => $b->parent_id === null, 'users_count' => (int) ($b->users_count ?? 0)];
    }

    /** @return array<string, mixed> */
    private function printerRow(Printer $p): array
    {
        return [
            'id' => $p->id, 'name' => $p->name, 'type' => $p->type, 'driver' => $p->driver, 'connection_type' => $p->connection_type,
            'ip_address' => $p->ip_address, 'port' => $p->port, 'path' => $p->path, 'paper_width' => $p->paper_width,
            'auto_print' => (bool) $p->auto_print, 'is_active' => (bool) $p->is_active,
        ];
    }
}
