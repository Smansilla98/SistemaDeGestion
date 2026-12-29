<?php

namespace App\Http\Controllers\Table;

use App\Http\Controllers\Controller;
use App\Jobs\PrintKitchenTicket;
use App\Models\DiscountType;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Sector;
use App\Models\SubsectorItem;
use App\Models\Table;
use App\Models\TableSession;
use App\Models\User;
use App\Services\OrderService;
use App\Services\PaymentMethodConfigurationService;
use App\Services\PrintService;
use App\Services\Tables\MozoFloorService;
use App\Services\TableService;
use App\Support\EtiquetaMesa;
use App\Support\MensajeError;
use App\Support\PlanoSalon;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class TableController extends Controller
{
    public function __construct(
        private OrderService $orderService,
        private PrintService $printService,
        private TableService $tableService,
        private PaymentMethodConfigurationService $paymentMethods,
    ) {}

    /**
     * Mostrar lista de mesas
     */
    public function index(Request $request)
    {
        $restaurantId = auth()->user()->restaurant_id;
        $user = auth()->user();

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
        $tableSort = Table::normalizeSort(request()->query('sort', session('tables_sort')));
        session(['tables_sort' => $tableSort]);
        // Escenario y barras de cada sector: los criterios de plano los usan para ordenar.
        $referencias = Table::referenciasPorSector($sectors);
        foreach ($sectors as $sector) {
            $sector->setRelation('tables', Table::sortCollection($sector->tables, $tableSort, $referencias));
        }

        // Usuarios disponibles para asignación en mesa (sin SUPERADMIN)
        $waiters = User::where('restaurant_id', $restaurantId)
            ->whereIn('role', ['MOZO', 'ENCARGADO', 'ADMIN'])
            ->where('name', '!=', 'prueba')
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        // Productos activos para el modal de pedidos (mozos)
        $products = Product::where('restaurant_id', $restaurantId)
            ->where('is_active', true)
            ->with(['category'])
            ->orderBy('name')
            ->get()
            ->groupBy('category.name');

        return view('tables.index', compact('sectors', 'products', 'waiters', 'tableSort'));
    }

    /**
     * Crear un pedido desde el modal de mesas (AJAX)
     * POST /tables/{table}/orders
     */
    public function storeOrder(Request $request, Table $table)
    {
        if (! in_array(auth()->user()->role, Table::ORDER_TAKER_ROLES, true)) {
            abort(403, 'No tienes permisos para crear pedidos');
        }

        // Asegurar restaurante
        if ($table->restaurant_id !== auth()->user()->restaurant_id) {
            abort(403, 'No tienes acceso a esta mesa');
        }

        // Sentar + pedir: si la mesa está libre, se ocupa y abre sesión acá
        try {
            $this->orderService->ensureTableReadyForOrder($table, (int) auth()->id());
            $table->refresh();
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => MensajeError::seguro($e) ?: 'No se pudo preparar la mesa.',
            ], 422);
        }

        $session = TableSession::find($table->current_session_id);
        if (! $session || ! $session->isOpen()) {
            return response()->json([
                'success' => false,
                'message' => 'No se pudo abrir la sesión de la mesa. Reintentá.',
            ], 422);
        }

        $validated = $request->validate([
            'observations' => 'nullable|string',
            'send_to_kitchen' => 'nullable|boolean',
            'idempotency_key' => 'nullable|string|max:26',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.variant_id' => 'nullable|integer',
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.observations' => 'nullable|string',
        ]);

        // Normalizar boolean
        $validated['send_to_kitchen'] = $request->boolean('send_to_kitchen');

        try {
            $order = null;
            $addedToExisting = false;

            // Si la mesa ya tiene un pedido abierto, agregar ítems a ese pedido e imprimir solo los nuevos
            if ($table->current_order_id) {
                $existingOrder = Order::find($table->current_order_id);
                if ($existingOrder && $existingOrder->table_id == $table->id
                    && ! $this->esReintento($existingOrder, $validated)
                    && ! in_array($existingOrder->status, [Order::STATUS_CERRADO, Order::STATUS_CANCELADO])) {
                    $order = $existingOrder;
                    $addedToExisting = true;
                }
            }

            if ($addedToExisting && $order) {
                // Todo o nada: si un producto falla, no queda cargada la mitad.
                $newItems = DB::transaction(fn () => array_map(
                    fn (array $itemData) => $this->orderService->addItem($order, $itemData),
                    $validated['items']
                ));
                $order->load(['table', 'items.product', 'items.modifiers']);

                // Imprimir solo un ticket por cada ítem nuevo (no el pedido completo)
                $printOk = ! $validated['send_to_kitchen'] || $this->imprimirItemsNuevos($order, $newItems);

                return response()->json([
                    'success' => true,
                    'message' => (count($newItems) > 1 ? count($newItems).' ítems agregados.' : 'Ítem agregado.').match (true) {
                        ! $printOk => ' La impresora falló: reimprimí la comanda.',
                        $validated['send_to_kitchen'] => ' Se imprimió solo lo nuevo en cocina.',
                        default => '',
                    },
                    'print_ok' => $printOk,
                    'order_id' => $order->id,
                    'order_number' => $order->number,
                    'added_to_existing' => true,
                    'kitchen_ticket_url' => null,
                    'comanda_url' => route('orders.print.comanda', $order),
                ]);
            }

            // Pedido nuevo atómico (items en la misma transacción)
            $order = $this->orderService->createOrder([
                'restaurant_id' => auth()->user()->restaurant_id,
                'table_id' => $table->id,
                'user_id' => auth()->id(),
                'observations' => $validated['observations'] ?? null,
                'items' => $validated['items'],
                'idempotency_key' => $validated['idempotency_key'] ?? null,
                'ensure_table_occupied' => true,
            ]);

            $order->load(['table', 'items.product', 'items.modifiers']);

            $printOk = true;
            if ($validated['send_to_kitchen']) {
                try {
                    $this->orderService->sendToKitchen($order);
                } catch (\Throwable $e) {
                    Log::warning('sendToKitchen: '.$e->getMessage(), ['order_id' => $order->id]);
                }
                try {
                    $printer = $this->printService->getPrinterForKitchenTicket($order->restaurant_id);
                    if ($printer) {
                        $this->printService->printKitchenTicket($order, $printer);
                        $order->forceFill(['kitchen_printed_at' => now()])->saveQuietly();
                    }
                } catch (\Throwable $e) {
                    $printOk = false;
                    Log::warning('Error al imprimir ticket: '.$e->getMessage(), ['order_id' => $order->id]);
                    // El pedido ya está guardado: si la cola también falla, no puede volver como error.
                    rescue(function () use ($order): void {
                        PrintKitchenTicket::dispatch($order->id)->onQueue('printing');
                    });
                }
            }

            return response()->json([
                'success' => true,
                'message' => $printOk
                    ? 'Pedido creado. Ticket enviado a la impresora.'
                    : 'Pedido creado. La impresora falló: se reintentará; podés reimprimir desde el pedido.',
                'order_id' => $order->id,
                'order_number' => $order->number,
                'added_to_existing' => false,
                'print_ok' => $printOk,
                'kitchen_ticket_url' => route('orders.print.kitchen.auto', $order),
                'comanda_url' => route('orders.print.comanda', $order),
            ]);
        } catch (\Exception $e) {
            Log::error('Error al crear pedido desde mesa', ['error' => $e->getMessage(), 'exception' => $e::class]);

            return response()->json([
                'success' => false,
                'message' => $this->safeErrorMessage($e, 'No pudimos abrir el pedido. Reintentá en unos segundos.'),
            ], 422);
        }
    }

    /**
     * Mostrar layout visual de mesas
     */
    /** Vista del mozo: todas las mesas, las urgentes primero, pensada para el celular. */
    public function mozo(Request $request, MozoFloorService $floor)
    {
        $user = $request->user();
        $mesas = $floor->mesas((int) $user->restaurant_id, (int) $user->id);
        $resumen = $mesas->countBy('estado');

        // Mismo catálogo que el plano: el modal de pedido lo necesita.
        $products = Product::where('restaurant_id', $user->restaurant_id)
            ->where('is_active', true)
            ->with(['category'])
            ->orderBy('name')
            ->get()
            ->groupBy('category.name');

        return view('tables.mozo', compact('mesas', 'resumen', 'products'));
    }

    /** Marca (o desmarca) que el cliente pidió la cuenta. */
    public function billRequest(Request $request, Table $table)
    {
        abort_unless($request->user()->can('update', $table), 403);

        $sesion = $table->currentSession;
        if ($table->status !== Table::STATUS_OCUPADA || ! $sesion) {
            return response()->json(['message' => 'La mesa no tiene una consumición abierta.'], 422);
        }

        $sesion->update(['bill_requested_at' => $sesion->bill_requested_at ? null : now()]);

        return response()->json([
            'ok' => true,
            'pidio_cuenta' => $sesion->bill_requested_at !== null,
        ]);
    }

    public function layout(Request $request, ?int $sectorId = null)
    {
        $restaurantId = auth()->user()->restaurant_id;

        // Solo mostrar sectores principales (no subsectores) en el selector
        $sectors = Sector::where('restaurant_id', $restaurantId)
            ->where('is_active', true)
            ->where('type', Sector::TYPE_SECTOR)
            ->whereNull('parent_id')
            ->withSum('tables as lugares_mesas', 'capacity')
            ->withSum(['subsectors as lugares_barras' => fn ($q) => $q->where('is_active', true)], 'capacity')
            ->orderBy('name')
            ->get()
            // Primero el sector con más lugares (mesas + barras); a igualdad, por nombre.
            ->each(fn (Sector $s) => $s->setAttribute('lugares', (int) $s->getAttribute('lugares_mesas') + (int) $s->getAttribute('lugares_barras')))
            ->sortByDesc('lugares')
            ->values();

        $selectedSector = null;
        $tables = collect();

        // Sin sector elegido, se abre el más grande en vez de una pantalla vacía.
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

        // Usuarios disponibles para asignación en mesa (sin SUPERADMIN)
        $waiters = User::where('restaurant_id', $restaurantId)
            ->whereIn('role', ['MOZO', 'ENCARGADO', 'ADMIN'])
            ->where('name', '!=', 'prueba')
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        // Obtener productos para el modal de pedidos
        $products = Product::where('restaurant_id', $restaurantId)
            ->where('is_active', true)
            ->with(['category'])
            ->orderBy('name')
            ->get()
            ->groupBy('category.name');

        // Etiquetas cortas y parejas (solo en pantalla), por sector para no repetir letras.
        $todas = Table::where('restaurant_id', $restaurantId)->with('sector:id,name')->get();
        $etiquetas = $todas->groupBy('sector_id')->reduce(fn (array $acc, $mesas) => $acc + EtiquetaMesa::mapa($mesas), []);

        // Destinos posibles para «Mover mesa»: libres de cualquier sector, primero las del que se está viendo.
        $libres = Table::sortByNumericGroup($todas->where('status', Table::STATUS_LIBRE))
            ->sortBy(fn (Table $t) => [$t->sector_id === $selectedSector?->id ? 0 : 1, (string) $t->sector?->name])
            ->map(fn (Table $t) => [
                'id' => $t->id, 'etiqueta' => $etiquetas[$t->id], 'lugares' => $t->capacity, 'sector' => $t->sector->name ?? 'Sin sector',
            ])->values();

        $plano = $selectedSector ? new PlanoSalon($selectedSector, $tables, $selectedSector->subsectors) : null;

        return view('tables.layout', compact('sectors', 'selectedSector', 'tables', 'waiters', 'products', 'etiquetas', 'libres', 'plano'));
    }

    /** El pedido abierto es el que creó este mismo envío: el mozo reintentó tras un corte. */
    private function esReintento(Order $order, array $validated): bool
    {
        return ! empty($validated['idempotency_key']) && $order->idempotency_key === $validated['idempotency_key'];
    }

    /**
     * Imprime un ticket por ítem nuevo. Corta en la primera falla para no esperar a la impresora por cada uno.
     *
     * @param  array<int, OrderItem>  $items
     */
    private function imprimirItemsNuevos(Order $order, array $items): bool
    {
        try {
            $printer = $this->printService->getPrinterForKitchenTicket($order->restaurant_id);
            foreach ($items as $item) {
                $this->printService->printItemTicket($order, $item, $printer);
            }

            return true;
        } catch (\Throwable $e) {
            Log::warning('Error al imprimir ítems nuevos: '.$e->getMessage(), ['order_id' => $order->id]);

            return false;
        }
    }

    /**
     * Crear pedido desde un item de subsector
     */
    public function storeOrderFromSubsectorItem(Request $request, SubsectorItem $item)
    {
        if (! in_array(auth()->user()->role, Table::ORDER_TAKER_ROLES, true)) {
            abort(403, 'No tienes permisos para crear pedidos');
        }

        // Asegurar restaurante
        if ($item->subsector->restaurant_id !== auth()->user()->restaurant_id) {
            abort(403, 'No tienes acceso a este elemento');
        }

        if ($item->status !== SubsectorItem::STATUS_OCUPADA && $item->status !== SubsectorItem::STATUS_LIBRE) {
            return response()->json([
                'success' => false,
                'message' => 'Solo se pueden tomar pedidos en elementos libres u ocupados.',
            ], 422);
        }

        $validated = $request->validate([
            'observations' => 'nullable|string',
            'send_to_kitchen' => 'nullable|boolean',
            'idempotency_key' => 'nullable|string|max:26',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.variant_id' => 'nullable|integer',
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.observations' => 'nullable|string',
        ]);

        // Normalizar boolean
        $validated['send_to_kitchen'] = $request->boolean('send_to_kitchen');

        try {
            $order = null;
            $addedToExisting = false;

            if ($item->current_order_id) {
                $existingOrder = Order::find($item->current_order_id);
                if ($existingOrder && $existingOrder->subsector_item_id == $item->id
                    && ! $this->esReintento($existingOrder, $validated)
                    && ! in_array($existingOrder->status, [Order::STATUS_CERRADO, Order::STATUS_CANCELADO])) {
                    $order = $existingOrder;
                    $addedToExisting = true;
                }
            }

            if ($addedToExisting && $order) {
                // Todo o nada: si un producto falla, no queda cargada la mitad.
                $newItems = DB::transaction(fn () => array_map(
                    fn (array $itemData) => $this->orderService->addItem($order, $itemData),
                    $validated['items']
                ));
                $order->load(['subsectorItem.subsector', 'items.product', 'items.modifiers']);

                $printOk = ! $validated['send_to_kitchen'] || $this->imprimirItemsNuevos($order, $newItems);

                return response()->json([
                    'success' => true,
                    'message' => (count($newItems) > 1 ? count($newItems).' ítems agregados.' : 'Ítem agregado.').match (true) {
                        ! $printOk => ' La impresora falló: reimprimí la comanda.',
                        $validated['send_to_kitchen'] => ' Se imprimió solo lo nuevo en cocina.',
                        default => '',
                    },
                    'print_ok' => $printOk,
                    'order_id' => $order->id,
                    'order_number' => $order->number,
                    'added_to_existing' => true,
                    'kitchen_ticket_url' => null,
                    'comanda_url' => route('orders.print.comanda', $order),
                ]);
            }

            $data = [
                'restaurant_id' => auth()->user()->restaurant_id,
                'subsector_item_id' => $item->id,
                'user_id' => auth()->id(),
                'observations' => $validated['observations'] ?? null,
                'items' => $validated['items'],
                'idempotency_key' => $validated['idempotency_key'] ?? null,
            ];
            $order = $this->orderService->createOrder($data); // Ya carga los ítems.

            $order->load(['subsectorItem.subsector', 'items.product', 'items.modifiers']);

            if ($validated['send_to_kitchen']) {
                try {
                    $printer = $this->printService->getPrinterForKitchenTicket($order->restaurant_id);
                    if ($printer) {
                        $this->printService->printKitchenTicket($order, $printer);
                    }
                } catch (\Throwable $e) {
                    Log::warning('Error al imprimir ticket: '.$e->getMessage(), ['order_id' => $order->id]);
                }
            }

            return response()->json([
                'success' => true,
                'message' => 'Pedido creado. Ticket enviado a la impresora.',
                'order_id' => $order->id,
                'order_number' => $order->number,
                'added_to_existing' => false,
                'kitchen_ticket_url' => route('orders.print.kitchen.auto', $order),
                'comanda_url' => route('orders.print.comanda', $order),
            ]);
        } catch (\Exception $e) {
            Log::error('Error al crear pedido desde mesa', [
                'error' => MensajeError::seguro($e),
                'exception' => $e::class,
                'user_id' => auth()->id(),
            ]);

            return response()->json([
                'success' => false,
                'message' => $this->safeErrorMessage($e, 'No pudimos abrir el pedido. Reintentá en unos segundos.'),
            ], 500);
        }
    }

    /**
     * Crear nueva mesa
     */
    public function store(Request $request)
    {
        Gate::authorize('create', Table::class);

        $validated = $request->validate([
            'sector_id' => 'required|exists:sectors,id',
            'number' => 'required|string|max:255',
            'capacity' => 'required|integer|min:1',
            'position_x' => 'nullable|integer',
            'position_y' => 'nullable|integer',
        ]);

        $validated['restaurant_id'] = auth()->user()->restaurant_id;
        $validated['status'] = 'LIBRE';

        $table = Table::create($validated);

        return redirect()->route('tables.index')
            ->with('success', 'Mesa creada exitosamente');
    }

    /**
     * Mostrar formulario de edición
     */
    public function edit(Table $table)
    {
        Gate::authorize('update', $table);

        $restaurantId = auth()->user()->restaurant_id;
        $sectors = Sector::where('restaurant_id', $restaurantId)
            ->where('is_active', true)
            ->get();

        return view('tables.edit', compact('table', 'sectors'));
    }

    /**
     * Actualizar mesa
     */
    public function update(Request $request, Table $table)
    {
        Gate::authorize('update', $table);

        $validated = $request->validate([
            'sector_id' => 'required|exists:sectors,id',
            'number' => 'required|string|max:255',
            'capacity' => 'required|integer|min:1',
            'position_x' => 'nullable|integer',
            'position_y' => 'nullable|integer',
            'status' => 'required|in:'.implode(',', Table::getStatuses()),
        ]);

        $table->update($validated);

        return redirect()->route('tables.index')
            ->with('success', 'Mesa actualizada exitosamente');
    }

    /**
     * Eliminar mesa
     */
    public function destroy(Table $table)
    {
        Gate::authorize('delete', $table);

        // Verificar que no tenga pedidos activos
        if ($table->current_order_id) {
            return back()->with('error', 'No se puede eliminar una mesa con pedido activo');
        }

        // Verificar que no tenga sesión activa
        if ($table->current_session_id) {
            $session = TableSession::find($table->current_session_id);
            if ($session && $session->isOpen()) {
                return back()->with('error', 'No se puede eliminar una mesa con sesión abierta. Cerrá la sesión primero.');
            }
        }

        // Verificar que no tenga pedidos asociados (históricos)
        $hasOrders = Order::where('table_id', $table->id)->exists();
        if ($hasOrders) {
            // Aunque tenga pedidos históricos, permitir eliminación pero advertir
            // (opcional: podrías requerir confirmación adicional aquí)
        }

        $table->delete();

        return redirect()->route('tables.index')
            ->with('success', 'Mesa eliminada exitosamente');
    }

    /**
     * Actualizar layout de mesas (posiciones)
     */
    public function updateLayout(Request $request)
    {
        // Acomodar el plano es tarea de quien arma el salón (los mismos roles que crean mesas).
        Gate::authorize('create', Table::class);

        $validated = $request->validate([
            'sector_id' => 'required|exists:sectors,id',
            'tables' => 'required|array',
            'tables.*.id' => 'required|exists:tables,id',
            'tables.*.position_x' => 'required|integer|min:0',
            'tables.*.position_y' => 'required|integer|min:0',
            'fixtures' => 'nullable|array',
            'fixtures.*.id' => 'required_with:fixtures|string|max:50',
            'fixtures.*.position_x' => 'required_with:fixtures|integer|min:0',
            'fixtures.*.position_y' => 'required_with:fixtures|integer|min:0',
            'subsectors' => 'nullable|array',
            'subsectors.*.id' => 'required_with:subsectors|exists:sectors,id',
            'subsectors.*.position_x' => 'required_with:subsectors|integer|min:0',
            'subsectors.*.position_y' => 'required_with:subsectors|integer|min:0',
        ]);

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

        return response()->json(['success' => true, 'message' => 'Layout actualizado exitosamente']);
    }

    /** Pasar la cuenta de una mesa ocupada a otra libre. */
    public function transfer(Request $request, Table $table): RedirectResponse
    {
        Gate::authorize('update', $table);
        $validated = $request->validate(['target_table_id' => 'required|integer'], ['target_table_id.required' => 'Elegí a qué mesa pasa la cuenta.']);

        $destino = Table::where('restaurant_id', $table->restaurant_id)->findOrFail($validated['target_table_id']);
        Gate::authorize('update', $destino);

        try {
            $this->tableService->transferTable($table, $destino, (int) auth()->id());
        } catch (QueryException $e) {
            Log::error('Error al mover la mesa: '.$e->getMessage(), ['table_id' => $table->id, 'target_id' => $destino->id]);

            return $this->backToTables($request)->with('error', 'No se pudo mover la mesa. Reintentá en un momento.');
        } catch (\RuntimeException $e) {
            return $this->backToTables($request)->with('error', $e->getMessage());
        }

        return $this->backToTables($request)
            ->with('success', "Listo: la cuenta de {$table->displayName()} pasó a {$destino->displayName()}.");
    }

    /**
     * Actualizar estado de mesa con cantidad de personas
     */
    public function updateStatus(Request $request, Table $table)
    {
        Gate::authorize('update', $table);

        $validated = $request->validate([
            'status' => 'required|in:'.implode(',', Table::getStatuses()),
            'guests_count' => 'nullable|integer|min:0|max:'.$table->capacity,
            'waiter_id' => 'required_if:status,OCUPADA|nullable|exists:users,id', // OBLIGATORIO si pasa a OCUPADA
        ]);

        // Si el estado cambia a LIBRE, finalizar sesión y limpiar pedido actual
        if ($validated['status'] === 'LIBRE') {
            if ($table->current_session_id) {
                DB::table('table_sessions')
                    ->where('id', $table->current_session_id)
                    ->update([
                        'ended_at' => now(),
                        'status' => 'CERRADA', // Usar string directo
                        'updated_at' => now(),
                    ]);
            }
            $table->update([
                'status' => 'LIBRE',
                'current_order_id' => null,
                'current_session_id' => null,
            ]);
        } else {
            // Si pasa a OCUPADA y no hay sesión activa, crear una
            if ($validated['status'] === 'OCUPADA' && ! $table->current_session_id) {
                // Requerir waiter_id al abrir mesa
                if (empty($validated['waiter_id'])) {
                    return $this->backToTables($request)
                        ->with('error', 'Debes asignar un mozo al abrir la mesa.');
                }

                // Verificar que el waiter_id sea un usuario asignable (sin SUPERADMIN) del mismo restaurante
                $waiter = User::where('id', $validated['waiter_id'])
                    ->where('restaurant_id', $table->restaurant_id)
                    ->whereIn('role', ['MOZO', 'ENCARGADO', 'ADMIN'])
                    ->where('is_active', true)
                    ->first();

                if (! $waiter) {
                    return $this->backToTables($request)
                        ->with('error', 'El mozo seleccionado no es válido o no pertenece a este restaurante.');
                }

                // Fallback defensivo: si en prod aún no corrieron migraciones, evitar fatal
                if (! Schema::hasTable('table_sessions')) {
                    return $this->backToTables($request)
                        ->with('error', 'Faltan migraciones en la base de datos (table_sessions). Ejecutá migraciones para habilitar sesiones de mesa.');
                }

                try {
                    // tables.current_session_id puede quedar desincronizado (ej: la
                    // mesa se liberó sin cerrar bien la sesión) mientras
                    // table_sessions, la fuente de verdad, todavía tiene una fila
                    // ABIERTA huérfana para esta mesa. Reusar esa sesión en vez de
                    // crear otra — si no, el índice único
                    // table_sessions_one_open_per_table rechaza el insert.
                    $session = DB::transaction(function () use ($table, $validated) {
                        $existingOpenSession = TableSession::where('table_id', $table->id)
                            ->where('status', TableSession::STATUS_ABIERTA)
                            ->orderByDesc('started_at')
                            ->lockForUpdate()
                            ->first();

                        if ($existingOpenSession) {
                            Log::warning('Mesa desincronizada: reusando sesión ABIERTA huérfana en vez de crear otra', [
                                'table_id' => $table->id,
                                'session_id' => $existingOpenSession->id,
                            ]);

                            return $existingOpenSession;
                        }

                        return TableSession::create([
                            'restaurant_id' => $table->restaurant_id,
                            'table_id' => $table->id,
                            'waiter_id' => $validated['waiter_id'],
                            'opened_by_user_id' => auth()->id(),
                            'started_at' => now(),
                            'status' => TableSession::STATUS_ABIERTA,
                        ]);
                    });
                    $table->current_session_id = $session->id;
                } catch (\Exception $e) {
                    // Nunca mostrarle al usuario el mensaje crudo de la excepción
                    // (puede ser SQL con nombres de tabla/constraint) — se loguea
                    // completo y se muestra un mensaje genérico.
                    Log::error('Error al crear sesión de mesa: '.$e->getMessage(), [
                        'exception' => $e::class,
                        'table_id' => $table->id,
                    ]);

                    return $this->backToTables($request)
                        ->with('error', 'No se pudo abrir la mesa. Reintentá en un momento o avisá a soporte.');
                }
            }
            $table->update([
                'status' => $validated['status'],
                'current_session_id' => $table->current_session_id,
            ]);
        }

        return $this->backToTables($request)
            ->with('success', 'Estado de mesa actualizado exitosamente');
    }

    /**
     * Mostrar resumen y modal de pago antes de cerrar mesa
     */
    /**
     * Vuelve a la pantalla de mesas desde la que se operó (lista o plano).
     * Solo acepta rutas internas de /tables para no abrir redirecciones a otros sitios.
     */
    private function backToTables(Request $request): RedirectResponse
    {
        $to = (string) $request->input('return_to', '');

        return preg_match('#^/tables(/|\?|$)#', $to) === 1
            ? redirect()->to($to)
            : redirect()->route('tables.index');
    }

    public function showCloseTable(Table $table)
    {
        Gate::authorize('update', $table);

        // Auto-reparación: mesas OCUPADAS sin sesión y pedidos huérfanos quedaban
        // imposibles de cerrar. Se reusa/crea la sesión y se adoptan esos pedidos.
        $sessionId = $this->tableService->ensureSessionForClose($table);
        $table->refresh();

        if (! $sessionId) {
            return back()->with('error', $table->status === 'OCUPADA'
                ? 'La mesa no tiene pedidos abiertos para cerrar'
                : 'La mesa no está ocupada');
        }

        // Obtener todos los pedidos activos de la mesa
        $activeOrders = Order::where('table_id', $table->id)
            ->where('table_session_id', $table->current_session_id)
            ->where('status', '!=', Order::STATUS_CERRADO)
            ->where('status', '!=', Order::STATUS_CANCELADO)
            ->with(['items.product.category', 'items.modifiers'])
            ->get();

        if ($activeOrders->isEmpty()) {
            // Si no hay pedidos, solo liberar la mesa
            DB::table('table_sessions')
                ->where('id', $table->current_session_id)
                ->update([
                    'ended_at' => now(),
                    'status' => 'CERRADA', // Usar string directo
                    'updated_at' => now(),
                ]);
            $table->update([
                'status' => 'LIBRE',
                'current_order_id' => null,
                'current_session_id' => null,
            ]);

            return redirect()->route('tables.index')
                ->with('success', 'Mesa liberada exitosamente');
        }

        // Calcular totales
        $totalAmount = 0;
        $totalSubtotal = 0;
        $totalDiscount = 0;
        $allItems = collect();

        foreach ($activeOrders as $order) {
            $order->load(['items.product.category', 'items.modifiers']);
            $totalAmount += $order->total;
            $totalSubtotal += $order->subtotal;
            $totalDiscount += $order->discount;

            foreach ($order->items as $item) {
                $existingItem = $allItems->first(function ($i) use ($item) {
                    return $i['product_id'] === $item->product_id;
                });

                if ($existingItem) {
                    $existingItem['quantity'] += $item->quantity;
                    $existingItem['subtotal'] += $item->subtotal;
                    $existingItem['unit_price'] = $existingItem['subtotal'] / $existingItem['quantity'];
                } else {
                    $allItems->push([
                        'product_id' => $item->product_id,
                        'product_name' => $item->product->name,
                        'quantity' => $item->quantity,
                        'unit_price' => $item->unit_price,
                        'subtotal' => $item->subtotal,
                        'modifiers' => $item->modifiers,
                        'observations' => $item->observations,
                    ]);
                }
            }
        }

        $table->load('currentSession.waiter', 'sector');

        // Obtener tipos de descuentos activos
        $discountTypes = DiscountType::where('restaurant_id', $table->restaurant_id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $activeMethods = $this->paymentMethods->active((int) $table->restaurant_id)->values();

        return view('tables.close-payment', compact('table', 'activeOrders', 'totalAmount', 'totalSubtotal', 'totalDiscount', 'allItems', 'discountTypes', 'activeMethods'));
    }

    /**
     * Procesar pago y cerrar mesa
     */
    public function processPayment(Request $request, Table $table)
    {
        Gate::authorize('update', $table);

        // Helper para devolver respuesta JSON o HTML según el tipo de petición
        $respond = function ($success, $message, $data = null) use ($request) {
            if ($request->expectsJson() || $request->wantsJson()) {
                return response()->json([
                    'success' => $success,
                    'message' => $message,
                    'data' => $data,
                ], $success ? 200 : 422);
            }

            return $success
                ? redirect()->back()->with('success', $message)
                : redirect()->back()->with('error', $message)->withInput();
        };

        // Misma auto-reparación que en showCloseTable: sin esto, una mesa OCUPADA
        // con current_session_id nulo no se podía cobrar nunca.
        $sessionId = $this->tableService->ensureSessionForClose($table);
        $table->refresh();

        if (! $sessionId) {
            return $respond(false, $table->status === 'OCUPADA'
                ? 'La mesa no tiene pedidos abiertos para cerrar'
                : 'La mesa no está ocupada');
        }

        try {
            $validated = $request->validate([
                'payments' => 'required|array|min:1',
                'payments.*.payment_method' => 'required|in:EFECTIVO,DEBITO,CREDITO,TRANSFERENCIA,QR,MIXTO,MERCADOPAGO',
                'payments.*.amount' => 'required|numeric|min:0.01',
                'payments.*.operation_number' => 'nullable|string|max:255',
                'payments.*.notes' => 'nullable|string|max:500',
                'discount_type_id' => 'nullable|exists:discount_types,id',
            ]);
        } catch (ValidationException $e) {
            if ($request->expectsJson() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Error de validación',
                    'errors' => $e->errors(),
                ], 422);
            }

            return redirect()->back()->withErrors($e->errors())->withInput();
        }

        try {
            $result = $this->tableService->processTablePayment($table, $validated, (int) auth()->id());

            if (! $result['success']) {
                return $respond(false, $result['message'] ?? 'Error al procesar el pago');
            }

            if ($request->expectsJson() || $request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => $result['message'],
                    'redirect' => $result['redirect'],
                    'session_id' => $result['session_id'] ?? null,
                    'change' => $result['change'] ?? 0,
                ]);
            }

            $flash = $result['flash'] ?? [];
            $redirect = redirect()->route('tables.consolidated-receipt', $table)
                ->with('success', $result['message']);
            foreach ($flash as $key => $value) {
                $redirect->with($key, $value);
            }

            return $redirect;
        } catch (\Exception $e) {
            Log::error('Error al procesar pago: '.$e->getMessage(), [
                'table_id' => $table->id,
                'user_id' => auth()->id(),
                'trace' => $e->getTraceAsString(),
            ]);

            if ($request->expectsJson() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Ocurrió un error al procesar el pago. '.$this->safeErrorMessage($e, 'Reintentá en un momento o avisá a soporte.'),
                ], 500);
            }

            return redirect()->back()
                ->with('error', 'Ocurrió un error al procesar el pago. Por favor, intenta nuevamente.')
                ->withInput();
        }
    }

    /**
     * Cerrar mesa: cierra todos los pedidos activos y genera recibo único consolidado
     *
     * @deprecated Usar showCloseTable y processPayment en su lugar
     */
    public function closeTable(Table $table)
    {
        // Redirigir al nuevo flujo de pago
        return redirect()->route('tables.show-close', $table);
    }

    /**
     * Mostrar resumen de cierre de mesa
     */
    public function closeSummary(Table $table)
    {
        Gate::authorize('view', $table);

        // Obtener los pedidos que se cerraron (los más recientes de esta mesa)
        $closedOrders = Order::where('table_id', $table->id)
            ->where('status', Order::STATUS_CERRADO)
            ->whereNotNull('closed_at')
            ->with(['items.product.category', 'items.modifiers', 'user', 'payments'])
            ->orderBy('closed_at', 'desc')
            ->limit(10) // Últimos 10 pedidos cerrados
            ->get();

        $totalAmount = $closedOrders->sum('total');

        return view('tables.close-summary', compact('table', 'closedOrders', 'totalAmount'));
    }

    /**
     * Mostrar recibo consolidado de todos los pedidos de la mesa
     */
    public function consolidatedReceipt(Table $table)
    {
        Gate::authorize('view', $table);

        // Obtener los pedidos cerrados más recientes (de la sesión actual)
        // Asegurarse de que siempre sea una colección
        $closedOrders = collect(session('orders_closed', []));
        $consolidatedItems = collect(session('consolidated_items', []));
        $totalAmount = session('total_amount', 0);
        $totalSubtotal = session('total_subtotal', 0);
        $totalDiscount = session('total_discount', 0);
        $sessionId = session('table_session_id');
        $payments = collect(session('payments', []));

        // Si hay sessionId, obtener pagos de la base de datos
        if ($sessionId) {
            $dbPayments = Payment::where('table_session_id', $sessionId)
                ->with('user')
                ->get();
            if ($dbPayments->isNotEmpty()) {
                $payments = $dbPayments;
            }
        }

        // SIEMPRE recalcular desde la base de datos para asegurar precisión
        // Si no hay sessionId en sesión, intentar obtenerlo de los pagos más recientes
        if (! $sessionId) {
            $recentPayment = Payment::where('restaurant_id', $table->restaurant_id)
                ->whereHas('order', function ($query) use ($table) {
                    $query->where('table_id', $table->id);
                })
                ->whereNotNull('table_session_id')
                ->orderBy('created_at', 'desc')
                ->first();

            if ($recentPayment) {
                $sessionId = $recentPayment->table_session_id;
            } else {
                // Si no hay pagos, obtener la última sesión cerrada de la mesa
                $lastSession = TableSession::where('table_id', $table->id)
                    ->where('status', TableSession::STATUS_CERRADA)
                    ->orderBy('ended_at', 'desc')
                    ->first();

                if ($lastSession) {
                    $sessionId = $lastSession->id;
                }
            }
        }

        // CRÍTICO: Si no hay sessionId, NO obtener pedidos (evitar mezclar sesiones)
        if (! $sessionId) {
            Log::warning('No se pudo determinar table_session_id para el recibo consolidado', [
                'table_id' => $table->id,
                'restaurant_id' => $table->restaurant_id,
            ]);
            $closedOrders = collect();
            $consolidatedItems = collect();
            $totalAmount = 0;
            $totalSubtotal = 0;
            $totalDiscount = 0;
        } else {
            // SIEMPRE obtener pedidos desde la base de datos para asegurar datos correctos
            $closedOrders = Order::where('table_id', $table->id)
                ->where('table_session_id', $sessionId) // CRÍTICO: Filtrar por sesión
                ->where('status', Order::STATUS_CERRADO)
                ->whereNotNull('closed_at')
                ->with(['items.product.category', 'items.modifiers', 'user', 'payments'])
                ->orderBy('closed_at', 'desc')
                ->get();

            // Consolidar items desde la base de datos
            $consolidatedItems = collect();
            $totalItemsProcessed = 0;

            foreach ($closedOrders as $order) {
                // Asegurar que los items estén cargados
                if (! $order->relationLoaded('items')) {
                    $order->load('items.product.category', 'items.modifiers');
                }

                foreach ($order->items as $item) {
                    $totalItemsProcessed++;

                    // Buscar si ya existe un item con el mismo product_id
                    $existingItemIndex = $consolidatedItems->search(function ($i) use ($item) {
                        return $i['product_id'] === $item->product_id;
                    });

                    if ($existingItemIndex !== false) {
                        // Si existe, sumar cantidad y subtotal
                        $existingItem = $consolidatedItems[$existingItemIndex];
                        $newQuantity = $existingItem['quantity'] + $item->quantity;
                        $newSubtotal = $existingItem['subtotal'] + $item->subtotal;

                        // Actualizar el item en la colección
                        $consolidatedItems[$existingItemIndex] = [
                            'product_id' => $existingItem['product_id'],
                            'product_name' => $existingItem['product_name'],
                            'quantity' => $newQuantity,
                            'unit_price' => $newSubtotal / $newQuantity, // Recalcular precio unitario promedio
                            'subtotal' => $newSubtotal,
                            'modifiers' => $existingItem['modifiers'] ?? $item->modifiers,
                            'observations' => $existingItem['observations'] ?? $item->observations,
                        ];
                    } else {
                        // Si no existe, agregar nuevo item
                        $consolidatedItems->push([
                            'product_id' => $item->product_id,
                            'product_name' => $item->product->name,
                            'quantity' => $item->quantity,
                            'unit_price' => $item->unit_price,
                            'subtotal' => $item->subtotal,
                            'modifiers' => $item->modifiers,
                            'observations' => $item->observations,
                        ]);
                    }
                }
            }

            // Calcular totales: SIEMPRE usar la suma de los pedidos para el total final
            // Esto asegura que cuando hay múltiples pedidos, el total sea correcto
            $totalSubtotal = $closedOrders->sum('subtotal');
            $totalDiscount = $closedOrders->sum('discount');
            $totalAmount = $closedOrders->sum('total'); // Usar suma directa de totales de pedidos

            // Calcular también desde items consolidados para validación
            $calculatedSubtotalFromItems = $consolidatedItems->sum('subtotal');
            $calculatedTotalFromItems = $calculatedSubtotalFromItems - $totalDiscount;

            // Validación adicional: verificar que todos los items se procesaron
            $totalItemsInOrders = $closedOrders->sum(function ($order) {
                return $order->items->count();
            });

            if ($totalItemsProcessed !== $totalItemsInOrders) {
                Log::warning('Discrepancia en cantidad de items procesados', [
                    'table_id' => $table->id,
                    'session_id' => $sessionId,
                    'items_processed' => $totalItemsProcessed,
                    'items_in_orders' => $totalItemsInOrders,
                    'orders_count' => $closedOrders->count(),
                ]);
            }

            // Validar que los totales sean consistentes (solo para logging)
            if (abs($totalAmount - $calculatedTotalFromItems) > 0.01) {
                Log::info('Diferencia entre total de pedidos y total calculado desde items', [
                    'table_id' => $table->id,
                    'session_id' => $sessionId,
                    'total_from_orders' => $totalAmount,
                    'total_from_items' => $calculatedTotalFromItems,
                    'difference' => abs($totalAmount - $calculatedTotalFromItems),
                    'orders_count' => $closedOrders->count(),
                    'orders_numbers' => $closedOrders->pluck('number')->toArray(),
                    'orders_totals' => $closedOrders->pluck('total')->toArray(),
                ]);
            }
        }

        return view('tables.consolidated-receipt', compact(
            'table',
            'closedOrders',
            'consolidatedItems',
            'totalAmount',
            'totalSubtotal',
            'totalDiscount',
            'payments'
        ));
    }

    /**
     * Datos para recibo consolidado (sesión o BD). Delega a TableService.
     */
    protected function getConsolidatedReceiptData(Table $table): array
    {
        return $this->tableService->getConsolidatedReceiptData($table);
    }

    /**
     * Imprimir recibo consolidado (formato ticket térmico 72mm, Citizen CT-E301) - PDF.
     * Altura dinámica según contenido: más ítems o líneas (ej. "c/u") = más largo en mm.
     */
    public function printConsolidatedReceipt(Table $table)
    {
        Gate::authorize('view', $table);
        $data = $this->getConsolidatedReceiptData($table);
        $consolidatedItems = $data['consolidatedItems'] ?? collect();
        $payments = $data['payments'] ?? collect();

        // Estimar líneas de contenido: cada ítem = 1 línea; si quantity > 1 suma línea "c/u"
        $itemLines = $consolidatedItems->sum(fn ($i) => 1 + (((int) ($i['quantity'] ?? 0) > 1) ? 1 : 0));
        $paymentLines = $payments->count() > 0 ? $payments->count() * 2 + 3 : 0;
        $contentLines = $itemLines + $paymentLines;

        $widthPt = 204.09; // 72mm
        $basePt = 260;    // cabecera, datos mesa, totales, pie
        $perLinePt = 22;  // altura por línea de ítem/texto
        $heightPt = max($widthPt, min($basePt + (int) $contentLines * $perLinePt, 1700)); // máx ~600mm

        $pdf = Pdf::loadView('tables.print-consolidated-receipt', $data)
            ->setPaper([0, 0, $widthPt, $heightPt], 'portrait')
            ->setOption('enable-local-file-access', true);

        return $pdf->stream("recibo-consolidado-mesa-{$table->number}.pdf");
    }

    /**
     * Vista HTML del recibo consolidado que abre el diálogo de impresión al cargar (solo aceptar).
     */
    public function printConsolidatedReceiptAuto(Table $table)
    {
        Gate::authorize('view', $table);
        $table->load('sector');
        $data = $this->getConsolidatedReceiptData($table);

        return view('tables.print-consolidated-receipt-auto', $data);
    }

    /**
     * Mostrar pedidos de la sesión actual de una mesa (no histórico)
     */
    public function tableOrders(Table $table)
    {
        Gate::authorize('view', $table);

        $table->load('sector');

        $sessionId = $table->current_session_id;
        $orders = collect();

        if ($sessionId) {
            $orders = Order::where('table_id', $table->id)
                ->where('table_session_id', $sessionId)
                ->with(['items.product.category', 'items.modifiers', 'user', 'payments'])
                ->orderBy('created_at', 'desc')
                ->get();
        }

        return view('tables.orders', compact('table', 'orders'));
    }

    // (el método "Mostrar todos los pedidos de una mesa" fue reemplazado por
    //  "Mostrar pedidos de la sesión actual de una mesa (no histórico)")

    /**
     * Mensaje seguro para mostrarle al usuario ante una excepción.
     *
     * QueryException hereda de RuntimeException, así que un chequeo
     * `$e instanceof \RuntimeException` a secas (como se usaba en varios
     * catch de este controlador) termina mostrando SQL crudo — nombre de
     * tabla, constraint, hasta valores — cuando algo como un unique index
     * falla. Solo las excepciones de negocio que este código tira a
     * propósito (RuntimeException simple, con mensaje en español pensado
     * para mostrarse) llegan tal cual; cualquier otra cosa se loguea
     * completa y al usuario le llega un mensaje genérico.
     */
    private function safeErrorMessage(\Throwable $e, string $fallback): string
    {
        $isSafeToShow = ! ($e instanceof QueryException) && $e instanceof \RuntimeException;

        return $isSafeToShow ? $e->getMessage() : $fallback;
    }
}
