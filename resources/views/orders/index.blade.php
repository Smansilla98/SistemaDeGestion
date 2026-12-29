@extends('layouts.app')

@section('title', 'Pedidos')

@section('content')
<div class="row mb-4">
    <div class="col-12 d-flex justify-content-between align-items-center">
        <div>
            <h1 class="text-white mb-2"><i class="bi bi-receipt" aria-hidden="true"></i> Pedidos</h1>
            <p class="mb-0">Todos los pedidos del local: buscá, filtrá y abrí el detalle.</p>
        </div>
        <div class="btn-group">
            @can('create', App\Models\Order::class)
            <x-button href="{{ route('orders.create') }}" icon="bi-plus-lg">Nuevo pedido</x-button>
            @endcan
            @if(in_array(auth()->user()->role, ['SUPERADMIN', 'ADMIN', 'GERENTE', 'ENCARGADO', 'CAJERO']))
            @php
                $activeSession = \App\Models\CashRegisterSession::where('restaurant_id', auth()->user()->restaurant_id)
                    ->where('status', 'ABIERTA')
                    ->first();
            @endphp
            @if($activeSession)
            <x-button href="{{ route('orders.quick-order') }}" variant="success" icon="bi-lightning-charge">Pedido rápido</x-button>
            @endif
            @endif
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <form method="GET" action="{{ route('orders.index') }}" class="row g-3" id="filterForm">
            <div class="col-md-4">
                <div class="input-group">
                    <span class="input-group-text"><i class="bi bi-search"></i></span>
                    <input type="text" 
                           name="search" 
                           class="form-control" 
                           placeholder="Número, cliente o mesa"
                           aria-label="Buscar pedidos" 
                           value="{{ request('search') }}"
                           id="searchInput"
                           data-tutorial="orders-search">
                </div>
            </div>
            <div class="col-md-2">
                <select name="status" class="form-select" aria-label="Filtrar por estado" data-tutorial="orders-status-filter">
                    <option value="">Todos los estados</option>
                    <option value="ABIERTO" {{ request('status') === 'ABIERTO' ? 'selected' : '' }}>En curso</option>
                    <option value="ENTREGADO" {{ request('status') === 'ENTREGADO' ? 'selected' : '' }}>Entregado</option>
                    <option value="CERRADO" {{ request('status') === 'CERRADO' ? 'selected' : '' }}>Cerrado</option>
                </select>
            </div>
            <div class="col-md-2">
                <select name="table_id" class="form-select" aria-label="Filtrar por mesa">
                    <option value="">Todas las mesas</option>
                    @foreach($mesas as $mesa)<option value="{{ $mesa->id }}" @selected((string) request('table_id') === (string) $mesa->id)>Mesa {{ $mesa->number }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-4">
                <button type="submit" class="btn btn-primary">
                    <i class="bi bi-funnel"></i> Filtrar
                </button>
                <a href="{{ route('orders.index') }}" class="btn btn-secondary">
                    <i class="bi bi-x-circle"></i> Limpiar
                </a>
            </div>
        </form>
    </div>
    <div class="card-body">
        <div class="table-responsive rtbl-cards">
            <table class="table table-hover" data-tutorial="orders-table">
                <thead>
                    <tr>
                        <th>Número</th>
                        <th>Mesa o cliente</th>
                        <th>Mozo</th>
                        <th>Estado</th>
                        <th>Ítems</th>
                        <th>Total</th>
                        <th>Fecha</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($orders as $order)
                    <tr>
                        <td data-label="Número"><strong>{{ $order->number }}</strong></td>
                        <td data-label="Mesa o cliente">
                            @if($order->table)
                                Mesa {{ $order->table->number }}
                            @elseif($order->customer_name)
                                <span class="badge bg-info">{{ $order->customer_name }}</span>
                            @else
                                <span class="text-muted">-</span>
                            @endif
                        </td>
                        <td data-label="Mozo">{{ $order->user->name }}</td>
                        <td data-label="Estado">
                            @php
                                $displayStatus = $order->status === 'CERRADO'
                                    ? 'Cerrado'
                                    : ($order->status === 'ENTREGADO' ? 'Entregado' : 'En curso');
                                $badgeTone = in_array($order->status, ['CERRADO', 'ENTREGADO'], true) ? 'green' : 'gray';
                            @endphp
                            <x-badge :tone="$badgeTone">{{ $displayStatus }}</x-badge>
                        </td>
                        <td data-label="Ítems">{{ $order->items->count() }}</td>
                        <td data-label="Total"><strong>@money($order->total)</strong></td>
                        <td data-label="Fecha">{{ $order->created_at->format('d/m/Y H:i') }}</td>
                        <td data-label="" class="rtbl-actions">
                            <div class="btn-group btn-group-sm" role="group">
                                <a href="{{ route('orders.show', $order) }}" class="btn btn-outline-primary" title="Ver" aria-label="Ver pedido {{ $order->number }}" data-tutorial="orders-action-view">
                                    <i class="bi bi-eye" aria-hidden="true"></i>
                                </a>
                                @can('delete', $order)
                                <form action="{{ route('orders.destroy', $order) }}" method="POST" class="d-inline" id="deleteOrderForm{{ $order->id }}">
                                    @csrf
                                    @method('DELETE')
                                    <button type="button" 
                                            class="btn btn-outline-danger" 
                                            onclick="confirmDeleteOrder({{ $order->id }}, {{ Js::from($order->number) }})"
                                            title="Eliminar"
                                            aria-label="Eliminar pedido {{ $order->number }}">
                                        <i class="bi bi-trash" aria-hidden="true"></i>
                                    </button>
                                </form>
                                @endcan
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="8" class="text-center text-muted py-4">No hay pedidos con estos filtros.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="mt-3">
            {{ $orders->links() }}
        </div>
    </div>
</div>

@push('scripts')
<script>
// Búsqueda con debounce para mejorar rendimiento
let searchTimeout;
document.getElementById('searchInput')?.addEventListener('input', function() {
    clearTimeout(searchTimeout);
    const searchValue = this.value.trim();
    
    // Si el campo está vacío o tiene al menos 2 caracteres, buscar
    if (searchValue === '' || searchValue.length >= 2) {
        searchTimeout = setTimeout(() => {
            document.getElementById('filterForm').submit();
        }, 500); // Esperar 500ms después de que el usuario deje de escribir
    }
});

// Permitir búsqueda con Enter
document.getElementById('searchInput')?.addEventListener('keypress', function(e) {
    if (e.key === 'Enter') {
        e.preventDefault();
        clearTimeout(searchTimeout);
        document.getElementById('filterForm').submit();
    }
});

function confirmDeleteOrder(orderId, orderNumber) {
    Swal.fire({
        icon: 'warning',
        title: '¿Eliminar Pedido?',
        html: `
            <p>¿Estás seguro de eliminar el pedido <strong>#${orderNumber}</strong>?</p>
            <p class="text-danger small mt-2"><strong>Esta acción no se puede deshacer.</strong></p>
        `,
        showCancelButton: true,
        confirmButtonColor: '#dc3545',
        cancelButtonColor: '#6c757d',
        confirmButtonText: '<i class="bi bi-trash"></i> Sí, eliminar',
        cancelButtonText: 'Cancelar',
        reverseButtons: true
    }).then((result) => {
        if (result.isConfirmed) {
            // Mostrar loading
            Swal.fire({
                title: 'Eliminando...',
                allowOutsideClick: false,
                allowEscapeKey: false,
                didOpen: () => {
                    Swal.showLoading();
                }
            });
            
            // Enviar formulario
            document.getElementById('deleteOrderForm' + orderId).submit();
        }
    });
}
</script>
@endpush
@endsection

