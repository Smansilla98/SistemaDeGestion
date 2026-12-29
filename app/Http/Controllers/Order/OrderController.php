<?php

namespace App\Http\Controllers\Order;

use App\Domain\Money\Money;
use App\Enums\OrderStatus;
use App\Exceptions\InvalidOrderTransition;
use App\Exceptions\StaleOrderException;
use App\Http\Controllers\Controller;
use App\Jobs\PrintKitchenTicket;
use App\Models\AuditLog;
use App\Models\CashRegisterSession;
use App\Models\DiscountType;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Printer;
use App\Models\Product;
use App\Models\Table;
use App\Services\Cash\PaymentChange;
use App\Services\OrderService;
use App\Services\PrintService;
use App\Services\StockService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class OrderController extends Controller
{
    public function __construct(
        private OrderService $orderService,
        private PrintService $printService
    ) {}

    /**
     * Agrupar items de un pedido por producto (sumando cantidades y subtotales)
     */
    protected function groupOrderItems($items)
    {
        $groupedItems = collect();

        foreach ($items as $item) {
            // Buscar si ya existe un item con el mismo product_id
            $existingItemIndex = $groupedItems->search(function ($i) use ($item) {
                return $i['product_id'] === $item->product_id;
            });

            if ($existingItemIndex !== false) {
                // Si existe, sumar cantidad y subtotal
                $existingItem = $groupedItems[$existingItemIndex];
                $existingItem['quantity'] += $item->quantity;
                $existingItem['subtotal'] += $item->subtotal;
                $existingItem['order_item_ids'][] = $item->id;
                // Mantener el precio unitario del primer item (no promediar)
                // Si hay observaciones diferentes, combinarlas
                if ($item->observations && $existingItem['observations'] !== $item->observations) {
                    $existingItem['observations'] = ($existingItem['observations'] ? $existingItem['observations'].'; ' : '').$item->observations;
                }
                $groupedItems[$existingItemIndex] = $existingItem;
            } else {
                // Si no existe, agregarlo
                $groupedItems->push([
                    'product_id' => $item->product_id,
                    'product' => $item->product,
                    'quantity' => $item->quantity,
                    'unit_price' => $item->unit_price,
                    'subtotal' => $item->subtotal,
                    'modifiers' => $item->modifiers,
                    'observations' => $item->observations,
                    'order_item_ids' => [$item->id],
                ]);
            }
        }

        return $groupedItems;
    }

    /**
     * Mostrar lista de pedidos
     */
    public function index(Request $request)
    {
        $restaurantId = auth()->user()->restaurant_id;

        $query = Order::where('restaurant_id', $restaurantId)
            ->with(['table', 'user', 'items.product.category']);

        // Filtros
        if ($request->has('status') && $request->status !== '') {
            $statusFilter = $request->status;
            $statusMap = [
                // "Se toma el pedido" (incluye intermedios para que el usuario no vea más estados)
                'ABIERTO' => ['ABIERTO', 'ENVIADO', 'EN_PREPARACION', 'LISTO'],
                'ENTREGADO' => ['ENTREGADO'],
                'CERRADO' => ['CERRADO'],
            ];

            if (isset($statusMap[$statusFilter])) {
                $query->whereIn('status', $statusMap[$statusFilter]);
            } else {
                // fallback por compatibilidad
                $query->where('status', $statusFilter);
            }
        }

        if ($request->has('table_id') && $request->table_id !== '') {
            $query->where('table_id', $request->table_id);
        }

        // Búsqueda por texto (número de pedido, nombre de cliente, número de mesa)
        if ($request->filled('search')) {
            $searchTerm = trim($request->search);
            $query->where(function ($q) use ($searchTerm) {
                $q->where('number', 'LIKE', '%'.$searchTerm.'%')
                    ->orWhere('customer_name', 'LIKE', '%'.$searchTerm.'%')
                    ->orWhereHas('table', function ($tableQuery) use ($searchTerm) {
                        $tableQuery->where('number', 'LIKE', '%'.$searchTerm.'%');
                    })
                    ->orWhereHas('user', function ($userQuery) use ($searchTerm) {
                        $userQuery->where('name', 'LIKE', '%'.$searchTerm.'%');
                    });
                // Si el término es numérico, coincidir también por la parte numérica del pedido (ej: "048" con "ORD-2026-048" o "48")
                if (preg_match('/^\d+$/', $searchTerm)) {
                    $numericValue = (int) $searchTerm;
                    $q->orWhereRaw("CAST(SUBSTRING_INDEX(number, '-', -1) AS UNSIGNED) = ?", [$numericValue])
                        ->orWhere('number', $searchTerm);
                }
            });
        }

        $orders = $query->orderBy('created_at', 'desc')
            ->paginate(20)
            ->withQueryString();

        return view('orders.index', compact('orders'));
    }

    /**
     * Mostrar formulario de creación de pedido
     */
    public function create(Request $request, ?int $tableId = null)
    {
        Gate::authorize('create', Order::class);

        $restaurantId = auth()->user()->restaurant_id;

        // Si se especifica una mesa, verificar que esté OCUPADA
        if ($tableId) {
            $selectedTable = Table::findOrFail($tableId);

            // Verificar que la mesa pertenezca al restaurante del usuario
            if ($selectedTable->restaurant_id !== $restaurantId) {
                abort(403, 'No tienes acceso a esta mesa');
            }

            // Verificar que la mesa esté OCUPADA para poder tomar pedidos
            if ($selectedTable->status !== 'OCUPADA') {
                return redirect()->route('tables.index')
                    ->with('error', 'Solo se pueden tomar pedidos en mesas ocupadas. Por favor, cambia el estado de la mesa a OCUPADA primero.');
            }
        }

        // Solo mostrar mesas OCUPADAS para seleccionar
        $tables = Table::where('restaurant_id', $restaurantId)
            ->where('status', 'OCUPADA')
            ->with('sector')
            ->get();

        $products = app(\App\Services\SpecialMenuService::class)->applyPrices(app(\App\Services\SpecialMenuService::class)->restrict(Product::where('restaurant_id', $restaurantId)
            ->where('is_active', true), (int) $restaurantId)
            ->with(['category', 'modifiers'])
            ->get(), (int) $restaurantId)
            ->groupBy('category.name');

        $selectedTable = $tableId ? Table::find($tableId) : null;

        return view('orders.create', compact('tables', 'products', 'selectedTable'));
    }

    /**
     * Crear nuevo pedido
     */
    public function store(Request $request)
    {
        Gate::authorize('create', Order::class);

        $validated = $request->validate([
            'table_id' => 'required|exists:tables,id',
            'observations' => 'nullable|string',
            'idempotency_key' => 'nullable|string|max:26',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.variant_id' => 'nullable|integer',
            'items.*.quantity' => 'required|integer|min:1',
        ]);

        $table = Table::findOrFail($validated['table_id']);
        if ($table->status !== 'OCUPADA') {
            $msg = 'Solo se pueden tomar pedidos en mesas ocupadas. Por favor, cambia el estado de la mesa a OCUPADA primero.';
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => $msg], 422);
            }

            return back()->with('error', $msg)->withInput();
        }

        if ($table->restaurant_id !== auth()->user()->restaurant_id) {
            abort(403, 'No tienes acceso a esta mesa');
        }

        $validated['restaurant_id'] = auth()->user()->restaurant_id;
        $validated['user_id'] = auth()->id();

        $wantsJson = $request->wantsJson() || $request->ajax();

        try {
            $order = $this->orderService->createOrder($validated);

            $order->load(['table', 'items.product', 'items.modifiers']);

            // Impresión automática sin pedir permiso: enviar a la impresora configurada
            try {
                $printer = $this->printService->getPrinterForKitchenTicket($order->restaurant_id);
                if ($printer) {
                    $this->printService->printKitchenTicket($order, $printer);
                }
            } catch (\Throwable $e) {
                Log::warning('Error al imprimir ticket: '.$e->getMessage(), ['order_id' => $order->id]);
            }

            if ($wantsJson) {
                return response()->json([
                    'success' => true,
                    'message' => 'Pedido creado exitosamente',
                    'order_id' => $order->id,
                    'redirect' => route('orders.show', $order),
                    'kitchen_ticket_url' => route('orders.print.kitchen.auto', $order),
                ]);
            }

            return redirect()->route('orders.show', $order)
                ->with('success', 'Pedido creado exitosamente')
                ->with('kitchen_ticket_url', route('orders.print.kitchen.auto', $order));
        } catch (\Exception $e) {
            if ($wantsJson) {
                return response()->json(['success' => false, 'message' => \App\Support\MensajeError::seguro($e)], 422);
            }

            return back()->with('error', $e->getMessage())->withInput();
        }
    }

    /**
     * Mostrar pedido
     */
    public function show(Order $order)
    {
        Gate::authorize('view', $order);

        $order->load(['table', 'user', 'items.product.category', 'items.modifiers', 'payments']);

        // Agrupar items por producto
        $groupedItems = $this->groupOrderItems($order->items);

        $products = app(\App\Services\SpecialMenuService::class)->applyPrices(app(\App\Services\SpecialMenuService::class)->restrict(Product::where('restaurant_id', $order->restaurant_id)
            ->where('is_active', true), (int) $order->restaurant_id)
            ->with('category')
            ->get(), (int) $order->restaurant_id)
            ->sortBy(function ($p) {
                $c = $p->category->name ?? '';

                return $c.'|'.$p->name;
            })
            ->values();

        $discountTypes = DiscountType::where('restaurant_id', $order->restaurant_id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        return view('orders.show', compact('order', 'groupedItems', 'products', 'discountTypes'));
    }

    /**
     * Elimina un grupo de items (subitems) agrupados por producto en la vista.
     */
    public function removeItemGroup(Request $request, Order $order)
    {
        Gate::authorize('update', $order);

        $validated = $request->validate([
            'old_item_ids' => 'required|string',
        ]);

        $ids = array_values(array_filter(array_map('intval', preg_split('/[,\s]+/', (string) $validated['old_item_ids']))));

        if (empty($ids)) {
            return redirect()->route('orders.show', $order)->with('error', 'No se encontró ningún item válido para eliminar.');
        }

        $foundIds = OrderItem::where('order_id', $order->id)
            ->whereIn('id', $ids)
            ->pluck('id')
            ->all();

        if (empty($foundIds)) {
            return redirect()->route('orders.show', $order)->with('error', 'Los items no pertenecen a este pedido.');
        }

        $this->orderService->removeOrderItems($order, $foundIds);

        return redirect()->route('orders.show', $order)->with('success', 'Item(s) eliminado(s) correctamente.');
    }

    /**
     * Reemplaza un grupo de items (misma cantidad) por otro producto.
     */
    public function replaceItemGroup(Request $request, Order $order)
    {
        Gate::authorize('update', $order);

        $validated = $request->validate([
            'old_item_ids' => 'required|string',
            'new_product_id' => 'required|exists:products,id',
            'new_variant_id' => 'nullable|integer',
            'quantity' => 'required|integer|min:1',
            'observations' => 'nullable|string|max:1000',
        ]);

        $ids = array_values(array_filter(array_map('intval', preg_split('/[,\s]+/', (string) $validated['old_item_ids']))));
        if (empty($ids)) {
            return redirect()->route('orders.show', $order)->with('error', 'No se encontró ningún item válido para reemplazar.');
        }

        $foundItems = OrderItem::where('order_id', $order->id)
            ->whereIn('id', $ids)
            ->get();

        if ($foundItems->isEmpty()) {
            return redirect()->route('orders.show', $order)->with('error', 'Los items no pertenecen a este pedido.');
        }

        // Validación adicional: el producto debe pertenecer al mismo restaurante
        $product = Product::findOrFail($validated['new_product_id']);
        if ($product->restaurant_id !== $order->restaurant_id) {
            return redirect()->route('orders.show', $order)->with('error', 'El producto seleccionado no pertenece a este restaurante.');
        }

        try {
            DB::transaction(function () use ($order, $foundItems, $product, $validated) {
                // 1) Eliminar items antiguos (resta stock inversa)
                $this->orderService->removeOrderItems($order, $foundItems->pluck('id')->all());

                // 2) Agregar el producto nuevo con la cantidad elegida
                $itemData = [
                    'product_id' => $product->id,
                    'quantity' => (int) $validated['quantity'],
                    'observations' => $validated['observations'] ?? null,
                    'variant_id' => $validated['new_variant_id'] ?? null,
                ];

                $this->orderService->addItem($order, $itemData);
            });
        } catch (\Exception $e) {
            return redirect()->route('orders.show', $order)->with('error', \App\Support\MensajeError::seguro($e));
        }

        return redirect()->route('orders.show', $order)->with('success', 'Item(s) reemplazado(s) correctamente.');
    }

    /**
     * Agregar item al pedido
     */
    public function addItem(Request $request, Order $order)
    {
        Gate::authorize('update', $order);

        // Verificar que el pedido no esté cerrado
        if ($order->status === Order::STATUS_CERRADO || $order->status === Order::STATUS_CANCELADO) {
            if ($request->expectsJson() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'No se pueden agregar items a un pedido cerrado o cancelado',
                ], 422);
            }

            return back()->with('error', 'No se pueden agregar items a un pedido cerrado o cancelado');
        }

        $validated = $request->validate([
            'product_id' => 'required|exists:products,id',
            'variant_id' => 'nullable|integer',
            'quantity' => 'required|integer|min:1',
            'observations' => 'nullable|string',
            'modifiers' => 'nullable|array',
            'modifiers.*' => 'exists:product_modifiers,id',
        ]);

        try {
            $orderItem = $this->orderService->addItem($order, $validated);

            if ($request->expectsJson() || $request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Item agregado al pedido exitosamente',
                    'item_id' => $orderItem->id,
                ]);
            }

            return back()->with('success', 'Item agregado al pedido');
        } catch (\Exception $e) {
            // Si es un error de stock, retornar con el mensaje
            if (str_contains($e->getMessage(), 'Stock insuficiente')) {
                if ($request->expectsJson() || $request->wantsJson()) {
                    return response()->json([
                        'success' => false,
                        'message' => $e->getMessage(),
                    ], 422);
                }

                return back()
                    ->with('error', $e->getMessage())
                    ->withInput();
            }

            if ($request->expectsJson() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                ], 422);
            }

            // Re-lanzar otras excepciones
            throw $e;
        }
    }

    /**
     * Enviar pedido a cocina
     */
    public function sendToKitchen(Order $order)
    {
        Gate::authorize('update', $order);

        $this->orderService->sendToKitchen($order);

        return back()->with('success', 'Pedido enviado a cocina');
    }

    /**
     * Cerrar pedido y mostrar resumen
     */
    public function close(Order $order)
    {
        Gate::authorize('update', $order);

        // Cerrar el pedido
        $this->orderService->closeOrder($order);

        // Redirigir al resumen
        return redirect()->route('orders.summary', $order)
            ->with('success', 'Pedido cerrado exitosamente. Aquí está el resumen para el cliente.');
    }

    /**
     * Mostrar resumen del pedido para el cliente
     */
    public function summary(Order $order)
    {
        Gate::authorize('view', $order);

        $order->load([
            'restaurant',
            'table',
            'user',
            'items.product.category',
            'items.modifiers',
            'payments',
        ]);

        // Agrupar items por producto
        $groupedItems = $this->groupOrderItems($order->items);

        return view('orders.summary', compact('order', 'groupedItems'));
    }

    /**
     * Cambiar estado del pedido (mozo: → ENTREGADO) con lock optimista.
     */
    public function updateStatus(Request $request, Order $order)
    {
        Gate::authorize('update', $order);

        $validated = $request->validate([
            'status' => 'required|in:ENTREGADO,LISTO,ENVIADO,EN_PREPARACION,CANCELADO',
            'lock_version' => 'nullable|integer|min:0',
        ]);

        $target = OrderStatus::from($validated['status']);
        $from = $order->statusEnum() ?? OrderStatus::ABIERTO;

        try {
            if (! $from->canTransitionTo($target)) {
                throw new InvalidOrderTransition($from, $target);
            }

            if (array_key_exists('lock_version', $validated) && $validated['lock_version'] !== null) {
                $order->lock_version = (int) $validated['lock_version'];
                $order->saveWithVersion(['status' => $target->value]);
                $order->recordStatusChange($from, $target, auth()->user(), 'Cambio de estado (optimistic lock)');
            } else {
                $order->transitionTo($target, auth()->user(), 'Cambio de estado');
            }
        } catch (StaleOrderException $e) {
            return back()->with('error', $e->getMessage());
        } catch (InvalidOrderTransition $e) {
            return back()->with('error', $e->getMessage());
        }

        $order->load(['table']);

        if ($target === OrderStatus::ENTREGADO || $target === OrderStatus::LISTO) {
            if ($order->table) {
                return back()->with('success', "✅ Pedido #{$order->number} listo/entregado en Mesa {$order->table->number}")
                    ->with('order_delivered', [
                        'order_number' => $order->number,
                        'table_number' => $order->table->number,
                    ]);
            }

            return back()->with('success', "✅ Pedido #{$order->number} listo/entregado")
                ->with('order_delivered', [
                    'order_number' => $order->number,
                    'customer_name' => $order->customer_name ?? 'Cliente',
                ]);
        }

        return back()->with('success', "Estado del pedido actualizado a {$target->value}");
    }

    /**
     * Aplicar/quitar descuento sobre pedido abierto (ADMIN/GERENTE/ENCARGADO).
     */
    public function applyDiscount(Request $request, Order $order)
    {
        Gate::authorize('update', $order);

        if (! auth()->user()->canManageOrdersLikeAdmin()
            && ! in_array(auth()->user()->role ?? '', ['GERENTE', 'ENCARGADO'], true)) {
            abort(403, 'No tenés permiso para aplicar descuentos');
        }

        if (in_array($order->status, [Order::STATUS_CERRADO, Order::STATUS_CANCELADO], true)) {
            return back()->with('error', 'No se puede descontar un pedido cerrado o anulado.');
        }

        $validated = $request->validate([
            'discount_type_id' => 'nullable|exists:discount_types,id',
            'reason' => 'nullable|string|max:255',
            'lock_version' => 'nullable|integer|min:0',
        ]);

        $oldDiscount = (float) $order->discount;
        $newDiscount = 0.0;

        if (! empty($validated['discount_type_id'])) {
            $discountType = DiscountType::find($validated['discount_type_id']);
            if (! $discountType || $discountType->restaurant_id !== $order->restaurant_id) {
                return back()->with('error', 'Tipo de descuento inválido.');
            }
            $newDiscount = (float) $discountType->calculateDiscount($order->subtotal);
        }

        try {
            $payload = [
                'discount' => $newDiscount,
                'total' => (float) $order->subtotal - $newDiscount,
            ];
            if (Schema::hasColumn('orders', 'discount_cents')) {
                $payload['discount_cents'] = Money::fromDecimal($newDiscount)->cents;
                $payload['subtotal_cents'] = Money::fromDecimal($order->subtotal)->cents;
                $payload['total_cents'] = max(0, $payload['subtotal_cents'] - $payload['discount_cents']);
            }
            if (isset($validated['lock_version'])) {
                $order->lock_version = (int) $validated['lock_version'];
                $order->saveWithVersion($payload);
            } else {
                $order->update($payload);
            }
        } catch (StaleOrderException $e) {
            return back()->with('error', $e->getMessage());
        }

        AuditLog::record($order, 'discount.applied', [
            'discount' => $oldDiscount,
        ], [
            'discount' => $newDiscount,
            'discount_type_id' => $validated['discount_type_id'] ?? null,
        ], $validated['reason'] ?? 'Descuento en cuenta abierta');

        return back()->with('success', $newDiscount > 0
            ? 'Descuento aplicado: $'.number_format((float) $newDiscount, 2)
            : 'Descuento quitado.');
    }

    /**
     * Eliminar pedido.
     * ADMIN puede eliminar cualquier pedido en cualquier estado (con o sin pagos; los pagos se eliminan en cascada).
     * MOZO y CAJERO solo pueden eliminar en ABIERTO, EN_PREPARACION o CANCELADO y sin pagos.
     */
    public function destroy(Order $order)
    {
        Gate::authorize('delete', $order);

        $isAdmin = auth()->user()->canManageOrdersLikeAdmin();

        if (! $isAdmin) {
            if (! in_array($order->status, ['ABIERTO', 'EN_PREPARACION', 'CANCELADO'])) {
                return back()->with('error', 'Solo se pueden eliminar pedidos en estado ABIERTO, EN PREPARACIÓN o CANCELADO');
            }
            if ($order->payments()->count() > 0) {
                return back()->with('error', 'No se puede eliminar un pedido que tiene pagos asociados');
            }
        }

        try {
            $wasQuickOrder = ! $order->table_id;
            $this->orderService->deleteOrder($order, 'Eliminado desde panel');

            if ($wasQuickOrder && Route::has('orders.quick.index')) {
                return redirect()->route('orders.quick.index')
                    ->with('success', 'Pedido eliminado exitosamente');
            }

            return redirect()->route('orders.index')
                ->with('success', 'Pedido eliminado exitosamente');
        } catch (\Exception $e) {
            return back()->with('error', 'No pudimos eliminar el pedido. Reintentá o avisá al encargado.');
        }
    }

    /**
     * Mostrar lista de pedidos rápidos
     */
    public function quickOrder()
    {
        Gate::authorize('create', Order::class);

        $restaurantId = auth()->user()->restaurant_id;

        // Obtener sesión de caja activa
        $activeSession = CashRegisterSession::where('restaurant_id', $restaurantId)
            ->where('status', 'ABIERTA')
            ->first();

        // Obtener pedidos rápidos activos (sin mesa, no cerrados)
        $activeQuickOrders = Order::where('restaurant_id', $restaurantId)
            ->whereNull('table_id')
            ->whereNull('subsector_item_id')
            ->where('status', '!=', Order::STATUS_CERRADO)
            ->where('status', '!=', Order::STATUS_CANCELADO)
            ->with(['user', 'items'])
            ->orderBy('created_at', 'desc')
            ->get();

        // Obtener productos vendibles (no insumos) agrupados por categoría
        $products = app(\App\Services\SpecialMenuService::class)->applyPrices(app(\App\Services\SpecialMenuService::class)->restrict(Product::where('restaurant_id', $restaurantId)
            ->where('type', 'PRODUCT')
            ->where('is_active', true), (int) $restaurantId)
            ->with('category')
            ->orderBy('name')
            ->get(), (int) $restaurantId)
            ->groupBy(function ($product) {
                return $product->category ? $product->category->name : 'Sin Categoría';
            });

        return view('orders.quick-order', compact('activeSession', 'activeQuickOrders', 'products'));
    }

    /**
     * API: Obtener pedidos rápidos activos (JSON)
     */
    public function quickOrdersApi()
    {
        Gate::authorize('create', Order::class);

        $restaurantId = auth()->user()->restaurant_id;

        // Obtener pedidos rápidos activos (sin mesa, no cerrados)
        $activeQuickOrders = Order::where('restaurant_id', $restaurantId)
            ->whereNull('table_id')
            ->whereNull('subsector_item_id')
            ->where('status', '!=', Order::STATUS_CERRADO)
            ->where('status', '!=', Order::STATUS_CANCELADO)
            ->with(['user', 'items'])
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(function ($order) {
                return [
                    'id' => $order->id,
                    'number' => $order->number,
                    'customer_name' => $order->customer_name,
                    'user_name' => $order->user->name,
                    'items_count' => $order->items->count(),
                    'total' => $order->total,
                    'status' => $order->status,
                    'created_at' => $order->created_at->format('d/m/Y H:i'),
                ];
            });

        return response()->json([
            'success' => true,
            'orders' => $activeQuickOrders,
        ]);
    }

    /**
     * API: Obtener lista de nombres de clientes de pedidos rápidos abiertos
     */
    public function quickOrdersCustomersApi()
    {
        Gate::authorize('create', Order::class);

        $restaurantId = auth()->user()->restaurant_id;

        $customers = Order::where('restaurant_id', $restaurantId)
            ->whereNull('table_id')
            ->whereNull('subsector_item_id')
            ->where('status', '!=', Order::STATUS_CERRADO)
            ->where('status', '!=', Order::STATUS_CANCELADO)
            ->whereNotNull('customer_name')
            ->select('customer_name', 'id', 'number', 'total', 'status')
            ->distinct()
            ->orderBy('customer_name')
            ->get()
            ->map(function ($order) {
                return [
                    'id' => $order->id,
                    'number' => $order->number,
                    'customer_name' => $order->customer_name,
                    'total' => $order->total,
                    'status' => $order->status,
                ];
            });

        return response()->json([
            'success' => true,
            'customers' => $customers,
        ]);
    }

    /**
     * API: Obtener un pedido rápido por ID con sus items
     */
    public function quickOrderDetailsApi(Order $order)
    {
        Gate::authorize('view', $order);

        // Verificar que sea un pedido rápido
        if ($order->table_id !== null || $order->subsector_item_id !== null) {
            return response()->json([
                'success' => false,
                'message' => 'Este no es un pedido rápido',
            ], 404);
        }

        $order->load(['items.product.category', 'items.modifiers', 'user']);

        return response()->json([
            'success' => true,
            'order' => [
                'id' => $order->id,
                'number' => $order->number,
                'customer_name' => $order->customer_name,
                'observations' => $order->observations,
                'total' => $order->total,
                'status' => $order->status,
                'items' => $order->items->map(function ($item) {
                    return [
                        'product_id' => $item->product_id,
                        'product_name' => $item->product->name,
                        'quantity' => $item->quantity,
                        'unit_price' => $item->unit_price,
                        'subtotal' => $item->subtotal,
                        'observations' => $item->observations,
                        'modifiers' => $item->modifiers->pluck('id')->toArray(),
                    ];
                }),
            ],
        ]);
    }

    /**
     * Crear nuevo pedido rápido
     */
    public function storeQuickOrder(Request $request)
    {
        Gate::authorize('create', Order::class);

        $restaurantId = auth()->user()->restaurant_id;

        // Verificar sesión de caja activa
        $activeSession = CashRegisterSession::where('restaurant_id', $restaurantId)
            ->where('status', 'ABIERTA')
            ->first();

        if (! $activeSession) {
            return response()->json([
                'success' => false,
                'message' => 'Debes tener una sesión de caja abierta para realizar pedidos rápidos',
            ], 422);
        }

        $validated = $request->validate([
            'customer_name' => 'nullable|string|max:255',
            'observations' => 'nullable|string|max:500',
            'send_to_kitchen' => 'nullable|boolean',
            'idempotency_key' => 'nullable|string|max:26',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.variant_id' => 'nullable|integer',
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.observations' => 'nullable|string|max:500',
        ]);

        $customerName = ! empty(trim((string) ($validated['customer_name'] ?? '')))
            ? trim($validated['customer_name'])
            : 'Pedido en la barra';

        try {
            $orderData = [
                'restaurant_id' => $restaurantId,
                'user_id' => auth()->id(),
                'table_id' => null,
                'subsector_item_id' => null,
                'table_session_id' => null,
                'customer_name' => $customerName,
                'observations' => $validated['observations'] ?? null,
                'items' => $validated['items'],
                'idempotency_key' => $validated['idempotency_key'] ?? null,
            ];

            $order = $this->orderService->createOrder($orderData);

            // Recargar el pedido con sus relaciones
            $order->load(['items.product', 'items.modifiers']);

            $printMessage = '';
            $printOk = true;
            if ($request->boolean('send_to_kitchen')) {
                try {
                    $this->orderService->sendToKitchen($order);
                    $printMessage = ' Pedido enviado a cocina.';
                } catch (\Exception $e) {
                    Log::warning('Error al enviar pedido rápido a cocina: '.$e->getMessage());
                    $printMessage = ' Pedido creado. Error al enviar a cocina.';
                }
            }

            // Impresión automática sin pedir permiso: enviar a la impresora configurada
            try {
                $printer = $this->printService->getPrinterForKitchenTicket($restaurantId);
                if ($printer) {
                    $this->printService->printKitchenTicket($order, $printer);
                    $order->forceFill(['kitchen_printed_at' => now()])->saveQuietly();
                    $printMessage .= ' Ticket enviado a la impresora.';
                }
            } catch (\Throwable $e) {
                $printOk = false;
                Log::warning('Error al imprimir ticket: '.$e->getMessage(), ['order_id' => $order->id]);
                $printMessage .= ' Impresora falló: reintentá desde el ticket.';
                // El pedido ya está guardado: si la cola también falla, no puede volver como error.
                rescue(function () use ($order): void {
                    PrintKitchenTicket::dispatch($order->id)->onQueue('printing');
                });
            }

            // Para órdenes rápidas: imprimir automáticamente desde /orders/{id}/print/item/{itemId}/ticket/auto
            $itemTicketUrls = $order->items->map(fn ($item) => route('orders.print.item-ticket.auto', [$order, $item]))->values()->all();

            return response()->json([
                'success' => true,
                'message' => 'Pedido rápido creado exitosamente.'.$printMessage,
                'order_id' => $order->id,
                'order_number' => $order->number,
                'print_ok' => $printOk,
                'kitchen_ticket_url' => $itemTicketUrls ? $itemTicketUrls[0] : route('orders.print.kitchen.auto', $order),
                'item_ticket_urls' => $itemTicketUrls,
            ]);
        } catch (\Exception $e) {
            Log::error('Error al crear pedido rápido: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => $e instanceof \RuntimeException
                    ? $e->getMessage()
                    : 'No pudimos abrir el pedido. Reintentá en unos segundos.',
            ], 422);
        }
    }

    /**
     * Mostrar pedido rápido
     */
    public function showQuickOrder(Order $order)
    {
        Gate::authorize('view', $order);

        // Verificar que sea un pedido rápido (sin mesa)
        if ($order->table_id !== null || $order->subsector_item_id !== null) {
            abort(404, 'Este no es un pedido rápido');
        }

        $order->load(['user', 'items.product.category', 'items.modifiers', 'payments']);

        // Agrupar items por producto para mostrar en tabla
        $groupedItems = $this->groupOrderItems($order->items);

        // Items individuales para gestión de estados (sin agrupar)
        $individualItems = $order->items;

        // Obtener productos para el modal de agregar items
        $restaurantId = auth()->user()->restaurant_id;
        $products = app(\App\Services\SpecialMenuService::class)->applyPrices(app(\App\Services\SpecialMenuService::class)->restrict(Product::where('restaurant_id', $restaurantId)
            ->where('type', 'PRODUCT')
            ->where('is_active', true), (int) $restaurantId)
            ->with('category')
            ->orderBy('name')
            ->get(), (int) $restaurantId)
            ->groupBy(function ($product) {
                return $product->category ? $product->category->name : 'Sin Categoría';
            });

        return view('orders.quick-show', compact('order', 'products', 'groupedItems', 'individualItems'));
    }

    /**
     * Mostrar formulario para cerrar cuenta de pedido rápido
     */
    public function closeQuickOrder(Order $order)
    {
        Gate::authorize('update', $order);

        // Verificar que sea un pedido rápido
        if ($order->table_id !== null || $order->subsector_item_id !== null) {
            abort(404, 'Este no es un pedido rápido');
        }

        if ($order->status === Order::STATUS_CERRADO) {
            return redirect()->route('orders.quick.show', $order)
                ->with('error', 'Este pedido ya está cerrado');
        }

        // Verificar sesión de caja activa
        $restaurantId = auth()->user()->restaurant_id;
        $activeSession = CashRegisterSession::where('restaurant_id', $restaurantId)
            ->where('status', 'ABIERTA')
            ->first();

        if (! $activeSession) {
            return redirect()->route('orders.quick')
                ->with('error', 'Debes tener una sesión de caja abierta para cerrar pedidos');
        }

        $order->load(['items.product.category', 'items.modifiers', 'user']);

        // Agrupar items por producto
        $groupedItems = $this->groupOrderItems($order->items);

        $discountTypes = DiscountType::where('restaurant_id', $restaurantId)
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        return view('orders.quick-close', compact('order', 'activeSession', 'groupedItems', 'discountTypes'));
    }

    /**
     * Procesar pago y cerrar pedido rápido
     */
    public function processQuickPayment(Request $request, Order $order)
    {
        Gate::authorize('update', $order);

        // Verificar que sea un pedido rápido
        if ($order->table_id !== null || $order->subsector_item_id !== null) {
            abort(404, 'Este no es un pedido rápido');
        }

        if ($order->status === Order::STATUS_CERRADO) {
            return response()->json([
                'success' => false,
                'message' => 'Este pedido ya está cerrado',
            ], 422);
        }

        // Verificar sesión de caja activa
        $restaurantId = auth()->user()->restaurant_id;
        $activeSession = CashRegisterSession::where('restaurant_id', $restaurantId)
            ->where('status', 'ABIERTA')
            ->first();

        if (! $activeSession) {
            return response()->json([
                'success' => false,
                'message' => 'Debes tener una sesión de caja abierta para procesar pagos',
            ], 422);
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
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error de validación',
                'errors' => $e->errors(),
            ], 422);
        }

        try {
            return DB::transaction(function () use ($order, $validated, $activeSession, $restaurantId, $request) {
                // Aplicar descuento si se seleccionó un tipo
                if (! empty($validated['discount_type_id'])) {
                    $discountType = DiscountType::find($validated['discount_type_id']);
                    if ($discountType && $discountType->restaurant_id === $restaurantId) {
                        $order->discount = $discountType->calculateDiscount($order->subtotal);
                        $order->total = $order->subtotal - $order->discount;
                        $order->save();
                    }
                }

                // Calcular total
                $totalAmount = (float) $order->total;
                $totalPaid = (float) collect($validated['payments'])->sum('amount');

                // Validar que el total pagado sea mayor o igual al total
                if ($totalPaid < $totalAmount - 0.01) {
                    return response()->json([
                        'success' => false,
                        'message' => 'El total pagado ($'.number_format($totalPaid, 2).') es menor al total a pagar ($'.number_format($totalAmount, 2).'). Faltan $'.number_format($totalAmount - $totalPaid, 2),
                    ], 422);
                }

                // Vuelto: sólo en efectivo; se guarda lo aplicado (tendered_amount = lo entregado).
                try {
                    ['payments' => $pagosAplicados, 'change' => $change] = PaymentChange::aplicar($validated['payments'], $totalAmount);
                } catch (\DomainException $e) {
                    return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
                }

                // Registrar pagos
                foreach ($pagosAplicados as $paymentData) {
                    Payment::create([
                        'restaurant_id' => $restaurantId,
                        'order_id' => $order->id,
                        'cash_register_session_id' => $activeSession->id,
                        'user_id' => auth()->id(),
                        'payment_method' => $paymentData['payment_method'],
                        'amount' => $paymentData['amount'],
                        'tendered_amount' => $paymentData['tendered_amount'] ?? null,
                        'operation_number' => $paymentData['operation_number'] ?? null,
                        'notes' => $paymentData['notes'] ?? 'Pedido rápido - '.$order->customer_name,
                    ]);
                }

                // Cerrar el pedido
                $this->orderService->closeOrder($order, false);

                // Mensaje de éxito
                $successMessage = 'Pago procesado exitosamente. Pedido cerrado.';
                if ($change > 0.01) {
                    $successMessage .= ' Cambio: $'.number_format($change, 2).'.';
                }

                // Imprimir ticket si hay impresora
                $printUrl = null;
                try {
                    $printer = $this->printService->getPrinterByType($restaurantId, 'bar');
                    if (! $printer) {
                        $printer = Printer::where('restaurant_id', $restaurantId)
                            ->where('is_active', true)
                            ->first();
                    }
                    if ($printer) {
                        $this->printService->printTicket($order, $printer);
                        $printUrl = route('orders.print.ticket', $order);
                    }
                } catch (\Exception $printError) {
                    Log::warning('Error al imprimir ticket de pedido rápido: '.$printError->getMessage());
                }

                if ($request->expectsJson() || $request->wantsJson()) {
                    return response()->json([
                        'success' => true,
                        'message' => $successMessage,
                        'order_id' => $order->id,
                        'order_number' => $order->number,
                        'total' => $totalAmount,
                        'total_paid' => $totalPaid,
                        'change' => $change > 0.01 ? $change : 0,
                        'print_url' => $printUrl,
                    ]);
                }

                return redirect()->route('orders.quick.show', $order)
                    ->with('success', $successMessage);
            });
        } catch (\Exception $e) {
            Log::error('Error al procesar pago de pedido rápido: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Error al procesar el pago: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Crear y procesar pedido rápido (consumo inmediato)
     */
    public function processQuickOrder(Request $request)
    {
        Gate::authorize('create', Order::class);

        $restaurantId = auth()->user()->restaurant_id;

        $validated = $request->validate([
            'cash_register_session_id' => 'required|exists:cash_register_sessions,id',
            'customer_name' => 'required|string|min:2|max:255',
            'items' => 'required|array|min:1',
            'items.*.product_id' => [
                'required',
                'exists:products,id',
                function ($attribute, $value, $fail) use ($restaurantId) {
                    $product = Product::find($value);
                    if ($product && $product->restaurant_id !== $restaurantId) {
                        $fail('El producto seleccionado no pertenece a este restaurante.');
                    }
                    if ($product && ! $product->is_active) {
                        $fail('El producto seleccionado no está activo.');
                    }
                },
            ],
            'items.*.variant_id' => 'nullable|integer',
            'items.*.quantity' => 'required|integer|min:1|max:999',
            'items.*.observations' => 'nullable|string|max:500',
            'payments' => 'required|array|min:1',
            'payments.*.payment_method' => 'required|in:EFECTIVO,DEBITO,CREDITO,TRANSFERENCIA,QR,MIXTO',
            'payments.*.amount' => 'required|numeric|min:0.01',
            'payments.*.operation_number' => 'nullable|string|max:255',
            'payments.*.notes' => 'nullable|string|max:500',
            'print_ticket' => 'nullable|boolean',
        ]);

        try {
            Log::info('Iniciando procesamiento de pedido rápido', [
                'user_id' => auth()->id(),
                'restaurant_id' => auth()->user()->restaurant_id,
                'items_count' => count($validated['items']),
                'payments_count' => count($validated['payments']),
            ]);

            return DB::transaction(function () use ($validated, $request) {
                $restaurantId = auth()->user()->restaurant_id;
                $cashRegisterSession = CashRegisterSession::findOrFail($validated['cash_register_session_id']);

                // Verificar que la sesión esté abierta
                if ($cashRegisterSession->status !== 'ABIERTA') {
                    return response()->json([
                        'success' => false,
                        'message' => 'La sesión de caja no está abierta',
                    ], 422);
                }

                // Verificar que pertenezca al restaurante
                if ($cashRegisterSession->restaurant_id !== $restaurantId) {
                    abort(403, 'No tienes acceso a esta sesión de caja');
                }

                // Validar productos antes de crear el pedido
                foreach ($validated['items'] as $itemData) {
                    $product = Product::findOrFail($itemData['product_id']);
                    if ($product->restaurant_id !== $restaurantId) {
                        throw new \Exception("El producto '{$product->name}' no pertenece a este restaurante");
                    }
                    if (! $product->is_active) {
                        throw new \Exception("El producto '{$product->name}' no está activo");
                    }
                    // Validar stock (producto con has_stock o receta con insumos)
                    app(StockService::class)->ensureStockForSale($restaurantId, $product->id, (int) $itemData['quantity']);
                }

                // Crear pedido rápido atómico (sin mesa)
                $orderData = [
                    'restaurant_id' => $restaurantId,
                    'user_id' => auth()->id(),
                    'table_id' => null,
                    'subsector_item_id' => null,
                    'table_session_id' => null,
                    'customer_name' => $validated['customer_name'],
                    'observations' => 'Pedido rápido - Consumo inmediato',
                    'items' => $validated['items'],
                    'idempotency_key' => $validated['idempotency_key'] ?? null,
                ];

                $order = $this->orderService->createOrder($orderData);
                Log::info('Pedido creado', ['order_id' => $order->id, 'order_number' => $order->number]);

                $order->refresh();
                $order->calculateTotal();
                $order->refresh();

                // Validar que el pedido tenga items
                $itemsCount = $order->items()->count();
                if ($itemsCount === 0) {
                    Log::error('Pedido sin items', ['order_id' => $order->id]);
                    $order->update(['status' => Order::STATUS_CANCELADO]);
                    throw new \Exception('El pedido no tiene items. No se puede procesar.');
                }

                // Validar que el total del pedido sea mayor a 0
                if ($order->total <= 0) {
                    Log::error('Pedido con total inválido', [
                        'order_id' => $order->id,
                        'total' => $order->total,
                        'items_count' => $itemsCount,
                    ]);
                    $order->update(['status' => Order::STATUS_CANCELADO]);
                    throw new \Exception('El total del pedido debe ser mayor a 0.');
                }

                Log::info('Pedido validado correctamente', [
                    'order_id' => $order->id,
                    'items_count' => $itemsCount,
                    'total' => $order->total,
                ]);

                // Calcular total pagado
                $totalPaid = collect($validated['payments'])->sum(function ($payment) {
                    return (float) $payment['amount'];
                });

                // Validar que el total pagado sea válido
                if ($totalPaid <= 0) {
                    $order->update(['status' => Order::STATUS_CANCELADO]);

                    return response()->json([
                        'success' => false,
                        'message' => 'El total pagado debe ser mayor a 0.',
                    ], 422);
                }

                $change = $totalPaid - $order->total;

                // Validar que el pago sea suficiente
                if ($totalPaid < $order->total - 0.01) {
                    // Revertir pedido si el pago es insuficiente
                    $order->update(['status' => Order::STATUS_CANCELADO]);

                    return response()->json([
                        'success' => false,
                        'message' => 'El total pagado ($'.number_format($totalPaid, 2).') es menor al total a pagar ($'.number_format((float) $order->total, 2).'). Faltan $'.number_format((float) $order->total - $totalPaid, 2),
                    ], 422);
                }

                try {
                    $pagosAplicados = PaymentChange::aplicar($validated['payments'], (float) $order->total)['payments'];
                } catch (\DomainException $e) {
                    $order->update(['status' => Order::STATUS_CANCELADO]);

                    return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
                }

                // Registrar pagos
                foreach ($pagosAplicados as $index => $paymentData) {
                    try {
                        Payment::create([
                            'restaurant_id' => $restaurantId,
                            'order_id' => $order->id,
                            'cash_register_session_id' => $cashRegisterSession->id,
                            'user_id' => auth()->id(),
                            'payment_method' => $paymentData['payment_method'],
                            'amount' => $paymentData['amount'],
                            'tendered_amount' => $paymentData['tendered_amount'] ?? null,
                            'operation_number' => $paymentData['operation_number'] ?? null,
                            'notes' => $paymentData['notes'] ?? 'Pedido rápido - Consumo inmediato',
                        ]);
                        Log::debug('Pago registrado', [
                            'order_id' => $order->id,
                            'payment_index' => $index,
                            'method' => $paymentData['payment_method'],
                            'amount' => $paymentData['amount'],
                        ]);
                    } catch (\Exception $e) {
                        Log::error('Error al registrar pago', [
                            'order_id' => $order->id,
                            'payment_index' => $index,
                            'error' => \App\Support\MensajeError::seguro($e),
                        ]);
                        throw new \Exception('Error al registrar pago: '.$e->getMessage());
                    }
                }

                // Cerrar el pedido inmediatamente
                $order->update([
                    'status' => Order::STATUS_CERRADO,
                    'closed_at' => now(),
                ]);

                // Impresión automática sin pedir permiso: enviar a la impresora configurada
                $printMessage = '';
                try {
                    $printer = $this->printService->getPrinterForKitchenTicket($restaurantId);
                    if ($printer) {
                        $this->printService->printKitchenTicket($order, $printer);
                        $printMessage = ' Ticket enviado a la impresora.';
                    }
                } catch (\Throwable $e) {
                    Log::warning('Error al imprimir ticket: '.$e->getMessage(), ['order_id' => $order->id]);
                }

                $successMessage = 'Pedido rápido procesado exitosamente.';
                if ($change > 0.01) {
                    $successMessage .= ' Cambio: $'.number_format($change, 2).'.';
                }
                $successMessage .= $printMessage;

                if ($request->expectsJson() || $request->wantsJson()) {
                    return response()->json([
                        'success' => true,
                        'message' => $successMessage,
                        'order_id' => $order->id,
                        'order_number' => $order->number,
                        'total' => $order->total,
                        'total_paid' => $totalPaid,
                        'change' => $change > 0.01 ? $change : 0,
                        'kitchen_ticket_url' => route('orders.print.kitchen.auto', $order),
                        'print_url' => route('orders.print.kitchen.auto', $order),
                    ]);
                }

                return redirect()->route('cash-register.session', $cashRegisterSession)
                    ->with('success', $successMessage);
            });
        } catch (\Exception $e) {
            Log::error('Error al procesar pedido rápido', [
                'user_id' => auth()->id(),
                'restaurant_id' => auth()->user()->restaurant_id ?? null,
                'error' => \App\Support\MensajeError::seguro($e),
                'trace' => $e->getTraceAsString(),
            ]);

            if ($request->expectsJson() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $e instanceof \RuntimeException
                        ? $e->getMessage()
                        : 'No pudimos procesar el pedido. Reintentá en unos segundos.',
                ], 500);
            }

            return back()->with(
                'error',
                $e instanceof \RuntimeException
                    ? $e->getMessage()
                    : 'No pudimos procesar el pedido. Reintentá en unos segundos.'
            )->withInput();
        }
    }

    /**
     * Actualizar estado de un item del pedido
     */
    public function updateItemStatus(Request $request, OrderItem $item)
    {
        Gate::authorize('update', $item->order);

        $validated = $request->validate([
            'status' => 'required|in:EN_PREPARACION,LISTO,ENTREGADO',
        ]);

        try {
            $this->orderService->updateItemStatus($item, $validated['status']);

            // Actualizar estado del pedido si es necesario
            $order = $item->order->fresh();
            $allItemsDelivered = $order->items()
                ->where('status', '!=', 'ENTREGADO')
                ->count() === 0;

            $hasItemsInPreparation = $order->items()
                ->whereIn('status', ['EN_PREPARACION', 'LISTO'])
                ->count() > 0;

            // Si todos los items están entregados, marcar el pedido como ENTREGADO
            if ($allItemsDelivered && $order->status !== 'CERRADO') {
                $order->update(['status' => 'ENTREGADO']);
            }
            // Si hay items en preparación y el pedido está ABIERTO o ENVIADO, cambiar a EN_PREPARACION
            elseif ($hasItemsInPreparation && in_array($order->status, ['ABIERTO', 'ENVIADO'])) {
                $order->update(['status' => 'EN_PREPARACION']);
            }
            // Si el pedido está EN_PREPARACION y todos los items están LISTO o ENTREGADO, cambiar a LISTO
            elseif ($order->status === 'EN_PREPARACION') {
                $allItemsReadyOrDelivered = $order->items()
                    ->whereNotIn('status', ['LISTO', 'ENTREGADO'])
                    ->count() === 0;
                if ($allItemsReadyOrDelivered && ! $allItemsDelivered) {
                    $order->update(['status' => 'LISTO']);
                }
            }

            if ($request->expectsJson() || $request->wantsJson()) {
                // Calcular estadísticas
                $totalItems = $order->items->count();
                $completedItems = $order->items()->where('status', 'ENTREGADO')->count();

                return response()->json([
                    'success' => true,
                    'message' => 'Estado del item actualizado correctamente',
                    'item' => $item->fresh(['product']),
                    'order' => $order->fresh(),
                    'stats' => [
                        'total' => $totalItems,
                        'completed' => $completedItems,
                        'pending' => $totalItems - $completedItems,
                    ],
                ]);
            }

            return back()->with('success', 'Estado del item actualizado correctamente');
        } catch (\Exception $e) {
            if ($request->expectsJson() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Error al actualizar el estado: '.\App\Support\MensajeError::seguro($e),
                ], 500);
            }

            return back()->with('error', 'Error al actualizar el estado: '.$e->getMessage());
        }
    }
}
