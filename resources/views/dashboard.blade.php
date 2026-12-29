@extends('layouts.app')

@section('title', 'Página Principal')

@section('content')
<div class="row mb-4">
    <div class="col-12 d-flex justify-content-between align-items-center">
        <div>
            <div class="pos-encabezado">
                <span class="pos-encabezado__icono" aria-hidden="true"><i class="bi bi-grid"></i></span>
                <div>
                    <h1 class="text-white mb-1">Página Principal</h1>
                    <div class="pos-encabezado__sub">Resumen del día — {{ now()->translatedFormat('l j \d\e F, Y') }}</div>
                </div>
            </div>
        </div>
    </div>
</div>

@if($guiaInicial)
    @include('dashboard._guia-inicial')
@endif

@include('dashboard._enrollments')

<div class="page">
    @php
        $enlace = fn (string $ruta, string $permiso) => \App\Support\AccesoPantalla::permite(auth()->user(), $ruta, $permiso) ? route($ruta) : null;
        $kpisProps = [
            'mesasLibres' => $stats['mesas_libres'],
            'totalMesas' => $stats['total_tables'],
            'mesasOcupadas' => $stats['mesas_ocupadas'],
            'pedidosPendientes' => $stats['pedidos_pendientes'],
            'ventasSesionTexto' => number_format($stats['ventas_sesion'] ?? 0, 0, ',', '.'),
            'sesionAbierta' => (bool) ($stats['tiene_sesion_abierta'] ?? false),
            'bajoStock' => (int) ($stats['low_stock_products'] ?? 0),
            'urls' => [
                'mesas' => $enlace('tables.index', 'tables.view'),
                'pedidos' => $enlace('orders.index', 'orders.view'),
                'caja' => $enlace('cash-register.index', 'cash-register.view'),
                'stock' => $enlace('stock.index', 'stock.view'),
            ],
        ];
    @endphp
    <div class="sg pos-kpis" data-react-island="dashboard-kpis" data-react-props="{{ json_encode($kpisProps) }}">
        {{-- Sin JS la isla no se monta: se muestran las mismas tarjetas en HTML del servidor. --}}
        <noscript>
            <x-card :href="$enlace('tables.index', 'tables.view')" icon="bi-table" label="Mesas disponibles" :value="$stats['mesas_libres']" :subvalue="'de '.$stats['total_tables']">
                <x-badge tone="green" :dot="true">{{ $stats['mesas_ocupadas'] }} ocupadas</x-badge>
            </x-card>
            <x-card :href="$enlace('orders.index', 'orders.view')" icon="bi-receipt" label="Pedidos pendientes" :value="$stats['pedidos_pendientes']">
                <x-badge tone="teal">En curso ahora</x-badge>
            </x-card>
            <x-card :href="$enlace('cash-register.index', 'cash-register.view')" icon="bi-currency-dollar" label="Ventas de sesión" :value="'$'.number_format($stats['ventas_sesion'] ?? 0, 0, ',', '.')">
                <x-badge tone="green" :dot="true">
                    {{ ($stats['tiene_sesion_abierta'] ?? false) ? 'Caja abierta' : 'Caja cerrada' }}
                </x-badge>
            </x-card>
            <x-card :href="$enlace('stock.index', 'stock.view')" icon="bi-exclamation-triangle" label="Productos bajo stock" :value="$stats['low_stock_products'] ?? 0">
                <x-badge :tone="($stats['low_stock_products'] ?? 0) > 0 ? 'red' : 'green'">{{ ($stats['low_stock_products'] ?? 0) > 0 ? 'Requiere atención' : 'Todo en orden' }}</x-badge>
            </x-card>
        </noscript>
    </div>
    @push('react-entry')
        @viteReactRefresh
        @vite('resources/js/react/index.tsx')
    @endpush

    @if($ventasComparadas)
        @include('dashboard._ventas-comparadas')
    @endif


    @php
        $panelesProps = \App\Support\DashboardPanels::props(
            $recentOrders,
            $topProducts,
            $salesByWaiter,
            $incomeByMethod,
            $activeTables,
            $outOfStockProducts,
            $lowStockProducts,
            (int) auth()->user()->restaurant_id,
        );
    @endphp
    <div data-react-island="dashboard-paneles" data-react-props="{{ json_encode($panelesProps) }}"></div>
    {{-- Sin JavaScript la isla no se monta: se muestran los mismos paneles en HTML del servidor. --}}
    <noscript>
        <div class="dashboard-grid">
            <div class="card">
                <div class="ch">
                    <div class="ch-t">
                        <i class="bi bi-receipt"></i>
                        Pedidos recientes
                    </div>
                    <a href="{{ route('orders.index') }}" class="btn btn-o btn-sm">Ver todos</a>
                </div>
                @if($recentOrders->count() > 0)
                <div class="tw">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Número</th>
                                <th>Mesa o cliente</th>
                                <th>Mozo</th>
                                <th>Estado</th>
                                <th>Total</th>
                                <th>Fecha</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($recentOrders as $order)
                            <tr>
                                <td class="td-mono td-b">
                                    @if($order->table_id === null)
                                        <a href="{{ route('orders.quick.show', $order) }}" class="text-decoration-none" style="color: var(--teal-600);">{{ $order->number }}</a>
                                    @else
                                        <a href="{{ route('orders.show', $order) }}" class="text-decoration-none" style="color: var(--teal-600);">{{ $order->number }}</a>
                                    @endif
                                </td>
                                <td>
                                    @if($order->table)
                                        Mesa {{ $order->table->number }}
                                    @elseif($order->customer_name)
                                        <span class="text-muted">{{ $order->customer_name }}</span>
                                    @else
                                        <span class="text-muted">—</span>
                                    @endif
                                </td>
                                <td>{{ $order->user->name }}</td>
                                <td><span class="badge {{ $order->status === 'CERRADO' ? 'bg-gray' : ($order->status === 'LISTO' ? 'bg-blue' : 'bg-amber') }}">{{ \App\Support\DashboardPanels::estadoTexto((string) $order->status) }}</span></td>
                                <td class="td-amt">@money($order->total)</td>
                                <td class="td-mono text-sm">{{ $order->created_at->format('d/m/Y H:i') }}</td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @else
                <div class="empty">
                    <i class="bi bi-inbox"></i>
                    <div class="empty-t">Todavía no hay pedidos hoy</div>
                    <div class="empty-s">Aparecen acá apenas se toma el primero.</div>
                </div>
                @endif
            </div>

            <div class="card">
                <div class="ch">
                    <div class="ch-t">
                        <i class="bi bi-star"></i>
                        Top productos hoy
                    </div>
                </div>
                <div class="cb" style="padding: 12px 16px;">
                    @if($topProducts->count() > 0)
                        @foreach($topProducts as $index => $product)
                        <div class="top-product">
                            <div class="tp-rank @if($index == 1) r2 @elseif($index == 2) r3 @endif">{{ $index + 1 }}</div>
                            <div class="tp-name">{{ $product->name }}</div>
                            <div class="tp-count">×{{ $product->total_quantity }}</div>
                        </div>
                        @endforeach
                    @else
                    <div class="empty" style="padding: 20px;">
                        <div class="empty-t">Sin ventas todavía</div>
                    </div>
                    @endif
                </div>
            </div>
        </div>

        @if(isset($salesByWaiter) && $salesByWaiter->count() > 0 || isset($incomeByMethod) && $incomeByMethod->count() > 0)
        <div class="grid2 mt4">
            @if(isset($salesByWaiter) && $salesByWaiter->count() > 0)
            <div class="card">
                <div class="ch">
                    <div class="ch-t">
                        <i class="bi bi-person-badge"></i>
                        Ventas por mozo hoy
                    </div>
                </div>
                <div class="cb" style="padding: 0;">
                    @foreach($salesByWaiter as $index => $waiter)
                    <div style="display: flex; align-items: center; gap: 12px; padding: 14px 16px; border-bottom: 1px solid var(--gray-50);">
                        <div style="width: 24px; height: 24px; background: var(--teal-500); border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 10px; font-weight: 700; color: white;">{{ $index + 1 }}</div>
                        <div style="flex: 1;">
                            <div style="font-size: 13px; font-weight: 500; color: var(--gray-800);">{{ $waiter->name }}</div>
                            <div style="font-size: 11px; color: var(--gray-400);">{{ $waiter->payment_count }} pagos</div>
                        </div>
                        <span class="badge bg-teal font-mono">@money($waiter->total_sales)</span>
                    </div>
                    @endforeach
                </div>
            </div>
            @endif
            @if(isset($incomeByMethod) && $incomeByMethod->count() > 0)
            <div class="card">
                <div class="ch">
                    <div class="ch-t">
                        <i class="bi bi-wallet2"></i>
                        Cobros por medio de pago hoy
                    </div>
                </div>
                <div class="cb" style="padding: 0;">
                    @foreach($incomeByMethod as $method)
                    <div style="display: flex; align-items: center; gap: 12px; padding: 14px 16px; border-bottom: 1px solid var(--gray-50);">
                        <div style="display: flex; align-items: center; gap: 6px; flex: 1; font-size: 13px; color: var(--gray-700); font-weight: 500;">
                            @if($method->payment_method === 'EFECTIVO')<i class="bi bi-cash"></i>
                            @elseif($method->payment_method === 'DEBITO')<i class="bi bi-credit-card"></i>
                            @elseif($method->payment_method === 'CREDITO')<i class="bi bi-credit-card-2-front"></i>
                            @elseif($method->payment_method === 'TRANSFERENCIA')<i class="bi bi-bank"></i>
                            @elseif($method->payment_method === 'QR')<i class="bi bi-qr-code"></i>
                            @elseif($method->payment_method === 'MERCADOPAGO')<i class="bi bi-wallet2"></i>
                            @else<i class="bi bi-wallet2"></i>
                            @endif
                            {{ $method->payment_method }}
                        </div>
                        <span class="badge bg-green font-mono">@money($method->total)</span>
                    </div>
                    @endforeach
                </div>
            </div>
            @endif
        </div>
        @endif

        @if(isset($activeTables) && $activeTables->count() > 0)
        <div class="card mt4">
            <div class="ch">
                <div class="ch-t">
                    <i class="bi bi-table"></i>
                    Mesas Activas
                </div>
                <a href="{{ route('tables.index') }}" class="btn btn-o btn-sm">Ver todas</a>
            </div>
            <div class="cb">
                <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 12px;">
                    @foreach($activeTables as $table)
                    <div style="padding: 12px; border: 1px solid var(--gray-100); border-radius: var(--r-md);">
                        <div style="font-weight: 600; color: var(--gray-800);">Mesa {{ $table->number }}</div>
                        @if($table->currentSession && $table->currentSession->waiter)
                        <div class="text-sm text-muted">{{ $table->currentSession->waiter->name }}</div>
                        @endif
                        @if($table->sector)
                        <div class="text-sm text-muted">{{ $table->sector->name }}</div>
                        @endif
                        @if($table->currentSession && $table->currentSession->started_at)
                        <div class="text-sm text-muted">{{ $table->currentSession->started_at->format('H:i') }}</div>
                        @endif
                    </div>
                    @endforeach
                </div>
            </div>
        </div>
        @endif

        @if($outOfStockProducts->count() > 0 || $lowStockProducts->count() > 0)
        <div class="grid2 mt4">
            @if($outOfStockProducts->count() > 0)
            <div class="card" style="border-left: 4px solid var(--red-500);">
                <div class="ch">
                    <div class="ch-t">
                        <i class="bi bi-exclamation-triangle-fill" style="color: var(--red-500);"></i>
                        Productos sin stock
                    </div>
                    <span class="badge bg-red">{{ $outOfStockProducts->count() }}</span>
                </div>
                <div class="cb">
                    @foreach($outOfStockProducts as $product)
                    <div style="display: flex; justify-content: space-between; align-items: center; padding: 8px 0; border-bottom: 1px solid var(--gray-50);">
                        <div>
                            <div class="font-600">{{ $product->name }}</div>
                            <small class="text-muted">{{ $product->category->name ?? 'Sin categoría' }}</small>
                        </div>
                        <span class="badge bg-red">Sin stock</span>
                    </div>
                    @endforeach
                </div>
            </div>
            @endif
            @if($lowStockProducts->count() > 0)
            <div class="card" style="border-left: 4px solid var(--amber-500);">
                <div class="ch">
                    <div class="ch-t">
                        <i class="bi bi-exclamation-circle" style="color: var(--amber-500);"></i>
                        Productos con stock bajo
                    </div>
                    <span class="badge bg-amber">{{ $lowStockProducts->count() }}</span>
                </div>
                <div class="cb">
                    @foreach($lowStockProducts as $product)
                    @php $currentStock = $product->getCurrentStock(auth()->user()->restaurant_id); @endphp
                    <div style="display: flex; justify-content: space-between; align-items: center; padding: 8px 0; border-bottom: 1px solid var(--gray-50);">
                        <div>
                            <div class="font-600">{{ $product->name }}</div>
                            <small class="text-muted">Stock: {{ $currentStock }} (mín: {{ $product->stock_minimum }})</small>
                        </div>
                        <span class="badge bg-amber">{{ $currentStock }}</span>
                    </div>
                    @endforeach
                </div>
            </div>
            @endif
        </div>
        @endif
    </noscript>
</div>

@endsection
