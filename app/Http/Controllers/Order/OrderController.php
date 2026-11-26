<?php

namespace App\Http\Controllers\Order;

use App\Domain\Money\Money;
use App\Enums\OrderStatus;
use App\Exceptions\InvalidOrderTransition;
use App\Exceptions\StaleOrderException;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\DiscountType;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Table;
use App\Services\OrderService;
use App\Services\Pedidos\AgrupadorItemsPedido;
use App\Services\Pedidos\ItemsPedidoService;
use App\Services\PrintService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

class OrderController extends Controller
{
    public function __construct(
        private OrderService $orderService,
        private PrintService $printService,
        private AgrupadorItemsPedido $agrupador,
        private ItemsPedidoService $itemsPedido
    ) {}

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
            ->get();

        $products = Product::where('restaurant_id', $restaurantId)
            ->where('is_active', true)
            ->with(['category', 'modifiers'])
            ->get()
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
            } catch (\Exception $e) {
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
                return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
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
        $groupedItems = $this->agrupador->agrupar($order->items);

        $products = Product::where('restaurant_id', $order->restaurant_id)
            ->where('is_active', true)
            ->with('category')
            ->get()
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

        $error = $this->itemsPedido->quitarGrupo($order, (string) $validated['old_item_ids']);

        if ($error !== null) {
            return redirect()->route('orders.show', $order)->with('error', $error);
        }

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

        $error = $this->itemsPedido->reemplazarGrupo($order, $validated);

        if ($error !== null) {
            return redirect()->route('orders.show', $order)->with('error', $error);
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
        $groupedItems = $this->agrupador->agrupar($order->items);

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
     * Actualizar estado de un item del pedido
     */
    public function updateItemStatus(Request $request, OrderItem $item)
    {
        Gate::authorize('update', $item->order);

        $validated = $request->validate([
            'status' => 'required|in:EN_PREPARACION,LISTO,ENTREGADO',
        ]);

        try {
            $order = $this->itemsPedido->actualizarEstadoItem($item, $validated['status']);

            if ($request->expectsJson() || $request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Estado del item actualizado correctamente',
                    'item' => $item->fresh(['product']),
                    'order' => $order->fresh(),
                    'stats' => $this->itemsPedido->estadisticas($order),
                ]);
            }

            return back()->with('success', 'Estado del item actualizado correctamente');
        } catch (\Exception $e) {
            if ($request->expectsJson() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Error al actualizar el estado: '.$e->getMessage(),
                ], 500);
            }

            return back()->with('error', 'Error al actualizar el estado: '.$e->getMessage());
        }
    }
}
