<?php

namespace App\Services\Mesas;

use App\Models\DiscountType;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Table;
use App\Services\PaymentMethodConfigurationService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Cobro y cierre de mesa: pedidos activos y totales para cobrar, resumen de pedidos cerrados,
 * recibo consolidado de la sesión y altura del ticket térmico.
 */
class CierreMesaService
{
    public function __construct(
        private PaymentMethodConfigurationService $paymentMethods
    ) {}

    /** Pedidos activos (no cerrados ni cancelados) de la sesión actual de la mesa. */
    public function pedidosActivos(Table $table): Collection
    {
        return Order::where('table_id', $table->id)
            ->where('table_session_id', $table->current_session_id)
            ->where('status', '!=', Order::STATUS_CERRADO)
            ->where('status', '!=', Order::STATUS_CANCELADO)
            ->with(['items.product.category', 'items.modifiers'])
            ->get();
    }

    /**
     * Totales y detalle consolidado de los pedidos activos, para la pantalla de cobro.
     *
     * @return array{totalAmount: mixed, totalSubtotal: mixed, totalDiscount: mixed, allItems: Collection, discountTypes: Collection, activeMethods: Collection}
     */
    public function resumenCobro(Table $table, Collection $activeOrders): array
    {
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

        return compact('totalAmount', 'totalSubtotal', 'totalDiscount', 'allItems', 'discountTypes', 'activeMethods');
    }

    /** Pedidos cerrados más recientes de la mesa (hasta 10) y su total. */
    public function resumenCerrados(Table $table): array
    {
        // Obtener los pedidos que se cerraron (los más recientes de esta mesa)
        $closedOrders = Order::where('table_id', $table->id)
            ->where('status', Order::STATUS_CERRADO)
            ->whereNotNull('closed_at')
            ->with(['items.product.category', 'items.modifiers', 'user', 'payments'])
            ->orderBy('closed_at', 'desc')
            ->limit(10) // Últimos 10 pedidos cerrados
            ->get();

        $totalAmount = $closedOrders->sum('total');

        return compact('closedOrders', 'totalAmount');
    }

    /**
     * Datos del recibo consolidado de la sesión (de la sesión en curso o de la última cerrada).
     *
     * @return array{closedOrders: mixed, consolidatedItems: mixed, totalAmount: mixed, totalSubtotal: mixed, totalDiscount: mixed, payments: mixed}
     */
    public function datosReciboConsolidado(Table $table): array
    {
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

        return compact(
            'closedOrders',
            'consolidatedItems',
            'totalAmount',
            'totalSubtotal',
            'totalDiscount',
            'payments'
        );
    }

    /**
     * Altura del ticket térmico (72mm) según contenido: cada ítem = 1 línea, con "c/u" si quantity > 1,
     * y 2 líneas por pago más 3 de encabezado.
     */
    public function alturaTicketPt(Collection $consolidatedItems, Collection $payments, float $widthPt): float
    {
        // Estimar líneas de contenido: cada ítem = 1 línea; si quantity > 1 suma línea "c/u"
        $itemLines = $consolidatedItems->sum(fn ($i) => 1 + (((int) ($i['quantity'] ?? 0) > 1) ? 1 : 0));
        $paymentLines = $payments->count() > 0 ? $payments->count() * 2 + 3 : 0;
        $contentLines = $itemLines + $paymentLines;

        $basePt = 260;    // cabecera, datos mesa, totales, pie
        $perLinePt = 22;  // altura por línea de ítem/texto

        return max($widthPt, min($basePt + (int) $contentLines * $perLinePt, 1700)); // máx ~600mm
    }
}
