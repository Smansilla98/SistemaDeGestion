<?php

namespace App\Services\Mesas;

use App\Models\Product;
use App\Models\Sector;
use App\Models\Table;
use App\Models\TableSession;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * Pantallas del salón: listado de mesas por sector, plano visual y guardado de posiciones.
 */
class SalonMesasService
{
    /**
     * Datos del listado de mesas. Un MOZO sólo ve las mesas libres o asignadas a él.
     *
     * @return array{sectors: mixed, products: mixed, waiters: mixed, tableSort: string}
     */
    public function listadoMesas(User $user, mixed $sortSolicitado): array
    {
        $restaurantId = $user->restaurant_id;

        // Si es MOZO, solo ver mesas asignadas a él o libres
        $tablesQuery = Table::where('restaurant_id', $restaurantId);

        if (($user->role ?? null) === 'MOZO') {
            $tablesQuery->where(function ($q) use ($user) {
                $q->where('status', 'LIBRE')
                    ->orWhereHas('currentSession', function ($sq) use ($user) {
                        $sq->where('waiter_id', $user->id)
                            ->where('status', TableSession::STATUS_ABIERTA);
                    });
            });
        }

        $sectors = Sector::where('restaurant_id', $restaurantId)
            ->where('is_active', true)
            ->with(['tables' => function ($query) {
                $query->orderBy('number')
                    ->with(['currentOrder', 'currentSession.waiter']); // Eager loading de pedido actual y sesión con mozo
            }])
            ->get();

        // Filtrar mesas por sector según el query del mozo
        if (($user->role ?? null) === 'MOZO') {
            $allowedTableIds = $tablesQuery->pluck('id')->toArray();
            foreach ($sectors as $sector) {
                $sector->setRelation('tables', $sector->tables->filter(function ($table) use ($allowedTableIds) {
                    return in_array($table->id, $allowedTableIds);
                }));
            }
        }

        // Orden elegido por el usuario (se recuerda en la sesión); por defecto, número natural.
        $tableSort = Table::normalizeSort($sortSolicitado);
        foreach ($sectors as $sector) {
            $sector->setRelation('tables', Table::sortCollection($sector->tables, $tableSort));
        }

        return [
            'sectors' => $sectors,
            'products' => $this->productosActivosAgrupados($restaurantId),
            'waiters' => $this->mozosAsignables($restaurantId),
            'tableSort' => $tableSort,
        ];
    }

    /**
     * Datos del plano visual de un sector. Sin sector elegido se abre el primero.
     *
     * @return array{sectors: mixed, selectedSector: ?Sector, tables: mixed, waiters: mixed, products: mixed}
     */
    public function datosPlano(int $restaurantId, ?int $sectorId): array
    {
        // Solo mostrar sectores principales (no subsectores) en el selector
        $sectors = Sector::where('restaurant_id', $restaurantId)
            ->where('is_active', true)
            ->where('type', Sector::TYPE_SECTOR)
            ->whereNull('parent_id')
            ->orderBy('name')
            ->get();

        $selectedSector = null;
        $tables = collect();

        // Sin sector elegido, se abre el primero en vez de una pantalla vacía.
        $sectorId = $sectorId ?: $sectors->first()?->id;

        if ($sectorId) {
            // Cargar el sector principal con sus mesas y subsectores
            $selectedSector = Sector::where('restaurant_id', $restaurantId)
                ->where('id', $sectorId)
                ->where('type', Sector::TYPE_SECTOR)
                ->whereNull('parent_id')
                ->firstOrFail();

            // Cargar mesas del sector principal y ordenar por grupos numéricos (0-9, 10-19, etc.)
            $tables = Table::sortByNumericGroup(
                Table::where('sector_id', $sectorId)->with(['currentOrder', 'currentSession.waiter'])->get()
            );

            // Cargar subsectores con sus items ordenados
            $selectedSector->load(['subsectors' => function ($query) {
                $query->where('is_active', true)
                    ->orderBy('name');
            }, 'subsectors.items' => function ($query) {
                $query->orderBy('position');
            }]);
        }

        return [
            'sectors' => $sectors,
            'selectedSector' => $selectedSector,
            'tables' => $tables,
            'waiters' => $this->mozosAsignables($restaurantId),
            'products' => $this->productosActivosAgrupados($restaurantId),
        ];
    }

    /**
     * Guarda posiciones de mesas, elementos fijos del sector y posiciones de subsectores.
     * La autorización se verifica mesa por mesa, igual que antes.
     */
    public function guardarPlano(array $validated): void
    {
        foreach ($validated['tables'] as $tableData) {
            $table = Table::find($tableData['id']);
            if ($table) {
                Gate::authorize('update', $table);
                $table->update([
                    'position_x' => $tableData['position_x'],
                    'position_y' => $tableData['position_y'],
                ]);
            }
        }

        // Guardar elementos fijos del sector (ej: escenario) en layout_config
        $sector = Sector::find($validated['sector_id']);
        if ($sector) {
            $layoutConfig = is_array($sector->layout_config) ? $sector->layout_config : [];

            if (! empty($validated['fixtures'])) {
                $layoutConfig['fixtures'] = $layoutConfig['fixtures'] ?? [];

                foreach ($validated['fixtures'] as $fixture) {
                    $layoutConfig['fixtures'][$fixture['id']] = [
                        'x' => (int) $fixture['position_x'],
                        'y' => (int) $fixture['position_y'],
                    ];
                }
            }

            $sector->update(['layout_config' => $layoutConfig]);
        }

        // Guardar posiciones de subsectores
        if (! empty($validated['subsectors'])) {
            foreach ($validated['subsectors'] as $subsectorData) {
                $subsector = Sector::find($subsectorData['id']);
                if ($subsector && $subsector->parent_id == $validated['sector_id']) {
                    $subsectorLayoutConfig = is_array($subsector->layout_config) ? $subsector->layout_config : [];
                    $subsectorLayoutConfig['x'] = (int) $subsectorData['position_x'];
                    $subsectorLayoutConfig['y'] = (int) $subsectorData['position_y'];

                    $subsector->update(['layout_config' => $subsectorLayoutConfig]);
                }
            }
        }
    }

    /** Usuarios que pueden recibir una mesa (sin SUPERADMIN ni la cuenta de prueba). */
    public function mozosAsignables(int $restaurantId)
    {
        return \App\Models\User::where('restaurant_id', $restaurantId)
            ->whereIn('role', ['MOZO', 'ENCARGADO', 'ADMIN'])
            ->where('name', '!=', 'prueba')
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
    }

    /** Productos activos agrupados por nombre de categoría, para el modal de pedidos. */
    public function productosActivosAgrupados(int $restaurantId)
    {
        return Product::where('restaurant_id', $restaurantId)
            ->where('is_active', true)
            ->with(['category'])
            ->orderBy('name')
            ->get()
            ->groupBy('category.name');
    }
}
