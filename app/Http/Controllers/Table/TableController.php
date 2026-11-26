<?php

namespace App\Http\Controllers\Table;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Sector;
use App\Models\Table;
use App\Models\TableSession;
use App\Services\TableService;
use App\Support\MensajeErrorSeguro;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;

class TableController extends Controller
{
    public function __construct(
        private TableService $tableService,
        private \App\Services\PaymentMethodConfigurationService $paymentMethods,
        private \App\Services\Mesas\SalonMesasService $salon,
        private \App\Services\Mesas\EstadoMesaService $estadoMesa,
    ) {}

    /**
     * Mostrar lista de mesas
     */
    public function index(Request $request)
    {
        $datos = $this->salon->listadoMesas(auth()->user(), request()->query('sort', session('tables_sort')));

        // El orden elegido por el usuario se recuerda en la sesión
        session(['tables_sort' => $datos['tableSort']]);

        return view('tables.index', $datos);
    }

    /**
     * Mostrar layout visual de mesas
     */
    public function layout(Request $request, ?int $sectorId = null)
    {
        return view('tables.layout', $this->salon->datosPlano(auth()->user()->restaurant_id, $sectorId));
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

        $this->salon->guardarPlano($validated);

        return response()->json(['success' => true, 'message' => 'Layout actualizado exitosamente']);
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

        $error = $this->estadoMesa->cambiarEstado($table, $validated, (int) auth()->id());

        if ($error !== null) {
            return $this->backToTables($request)->with('error', $error);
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
    private function backToTables(Request $request): \Illuminate\Http\RedirectResponse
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
        $discountTypes = \App\Models\DiscountType::where('restaurant_id', $table->restaurant_id)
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
                'payments.*.payment_method' => 'required|in:EFECTIVO,DEBITO,CREDITO,TRANSFERENCIA,QR,MIXTO',
                'payments.*.amount' => 'required|numeric|min:0.01',
                'payments.*.operation_number' => 'nullable|string|max:255',
                'payments.*.notes' => 'nullable|string|max:500',
                'discount_type_id' => 'nullable|exists:discount_types,id',
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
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
                    'message' => 'Ocurrió un error al procesar el pago. '.MensajeErrorSeguro::de($e, 'Reintentá en un momento o avisá a soporte.'),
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
                $lastSession = \App\Models\TableSession::where('table_id', $table->id)
                    ->where('status', \App\Models\TableSession::STATUS_CERRADA)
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

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('tables.print-consolidated-receipt', $data)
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
}
