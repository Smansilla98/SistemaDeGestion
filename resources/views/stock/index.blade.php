@extends('layouts.app')

@section('title', 'Control de Stock')
@section('breadcrumbs')
    <x-ds.breadcrumbs :items="[['label' => 'Inicio', 'url' => route('dashboard')], ['label' => 'Stock']]" />
@endsection

@section('content')
<div class="row mb-4">
    <div class="col-12">
        <h1 class="text-white mb-2" style="font-weight: 700; font-size: 2.5rem;"><i class="bi bi-inboxes"></i> Control de Stock</h1>
    </div>
</div>

@if(count($lowStockAlerts) > 0)
<div class="alert alert-warning mb-4">
    <h5><i class="bi bi-exclamation-triangle"></i> Alertas de Stock Bajo</h5>
    <ul class="mb-0">
        @foreach($lowStockAlerts as $alert)
        <li>
            <strong>{{ $alert['product_name'] }}</strong>: 
            Stock actual: {{ $alert['current_stock'] }} | 
            Mínimo: {{ $alert['minimum_stock'] }}
        </li>
        @endforeach
    </ul>
</div>
@endif

<div class="card mb-4">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="d-flex align-items-center gap-2 flex-grow-1">
            <h5 class="mb-0">Productos con Stock</h5>
            <form method="GET" action="{{ route('stock.index') }}" class="d-flex gap-2 ms-2">
                <input type="text" name="search" class="form-control form-control-sm" style="max-width: 200px;" placeholder="Buscar producto..." aria-label="Buscar producto" value="{{ old('search', request('search')) }}">
                <button type="submit" class="btn btn-sm btn-outline-secondary" aria-label="Buscar"><i class="bi bi-search"></i></button>
            </form>
        </div>
        @if(in_array(auth()->user()->role, ['SUPERADMIN', 'ADMIN', 'GERENTE', 'ENCARGADO'], true))
        <a href="{{ route('stock.reset.index') }}" class="btn btn-sm btn-outline-danger">
            <i class="bi bi-flag"></i> Puesta a punto
        </a>
        @endif
        <a href="{{ route('stock.movements') }}" class="btn btn-sm btn-outline-primary">
            <i class="bi bi-list-ul"></i> Ver Movimientos
        </a>
    </div>
    <div class="card-body">
        <div class="table-responsive rtbl-cards">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th>Producto</th>
                        <th>Categoría</th>
                        <th>Stock Actual</th>
                        <th>Stock Mínimo</th>
                        <th>Estado</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($products as $product)
                    <tr class="{{ $product->is_low_stock ? 'table-warning' : '' }}">
                        <td data-label="Producto"><strong>{{ $product->name }}</strong></td>
                        <td data-label="Categoría">
                            @if($product->category)
                                {{ $product->category->name }}
                            @else
                                <span class="text-muted">Sin categoría</span>
                            @endif
                        </td>
                        <td data-label="Stock Actual">
                            <span class="badge bg-{{ $product->current_stock < $product->stock_minimum ? 'danger' : 'success' }}">
                                {{ $product->current_stock }}
                            </span>
                        </td>
                        <td data-label="Stock Mínimo">{{ $product->stock_minimum }}</td>
                        <td data-label="Estado">
                            @if($product->is_low_stock)
                            <x-badge tone="amber">Stock Bajo</x-badge>
                            @else
                            <x-badge tone="green">Normal</x-badge>
                            @endif
                        </td>
                        <td data-label="" class="rtbl-actions">
                            @if($product->is_active)
                            <x-button size="sm" type="button" icon="bi-plus-circle" onclick="openMovementModal({{ $product->id }}, {{ Js::from($product->name) }}, {{ (int) $product->current_stock }})">
                                Movimiento
                            </x-button>
                            @else
                            <span class="badge bg-secondary" title="{{ \App\Models\Product::MENSAJE_INACTIVO_STOCK }}">Inactivo</span>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="text-center text-muted">No hay productos con stock configurado</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($products->hasPages())
        <div class="d-flex justify-content-center mt-3">
            {{ $products->links() }}
        </div>
        @endif
    </div>
</div>

<!-- Modal para movimiento (fuera del loop) -->
<div class="modal fade" id="movementModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form id="movementForm" action="{{ route('stock.store-movement') }}" method="POST">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title" id="movementModalTitle">Registrar Movimiento</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="product_id" id="movementProductId">

                    <p class="mb-3 small text-muted">Stock actual: <strong id="movementCurrent">0</strong> unidades</p>

                    <div class="mb-3">
                        <label for="movementType" class="form-label">¿Qué pasó?</label>
                        <select class="form-select" id="movementType" name="type" required>
                            <option value="ENTRADA">Sumar: entró mercadería</option>
                            <option value="SALIDA">Restar: salió, se rompió o se consumió</option>
                            @if(auth()->user()->role !== \App\Models\User::ROLE_MOZO)
                            <option value="AJUSTE">Corregir conteo: dejar el stock en lo que contaste</option>
                            @endif
                        </select>
                    </div>

                    <div class="mb-3">
                        <label for="movementQuantity" class="form-label" id="movementQuantityLabel">Unidades que suman</label>
                        <input type="number" class="form-control" id="movementQuantity" name="quantity" required min="1" step="1">
                    </div>

                    <div class="alert alert-light border mb-3 small" id="movementPreview" role="status"></div>

                    <div class="mb-3">
                        <label for="movementReason" class="form-label">Motivo</label>
                        <input type="text" class="form-control" id="movementReason" name="reason" placeholder="Opcional (ej: conteo de fin de mes)">
                    </div>

                    <div class="mb-3">
                        <label for="movementReference" class="form-label">Referencia</label>
                        <input type="text" class="form-control" id="movementReference" name="reference" placeholder="Opcional">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary" id="movementSubmit">
                        <i class="bi bi-check-circle"></i> Registrar
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

@push('scripts')
<script>
let movementCurrentStock = 0;

const MOVEMENT_LABELS = {
    ENTRADA: 'Unidades que suman',
    SALIDA: 'Unidades que restan',
    AJUSTE: 'Cuántas unidades hay contadas (el stock queda en este número)',
};

// Muestra cómo queda el stock antes de confirmar.
function updateMovementPreview() {
    const type = document.getElementById('movementType').value;
    const quantityInput = document.getElementById('movementQuantity');
    const quantity = quantityInput.value === '' ? null : parseInt(quantityInput.value, 10);
    const preview = document.getElementById('movementPreview');
    const submit = document.getElementById('movementSubmit');

    document.getElementById('movementQuantityLabel').textContent = MOVEMENT_LABELS[type];
    quantityInput.min = type === 'AJUSTE' ? 0 : 1;

    if (quantity === null || Number.isNaN(quantity)) {
        preview.textContent = 'Escribí la cantidad para ver cómo queda el stock.';
        preview.className = 'alert alert-light border mb-3 small';
        submit.disabled = false;
        return;
    }

    let resultado;
    if (type === 'ENTRADA') resultado = movementCurrentStock + quantity;
    else if (type === 'SALIDA') resultado = movementCurrentStock - quantity;
    else resultado = quantity;

    const diferencia = resultado - movementCurrentStock;
    const cambio = diferencia === 0 ? 'sin cambios' : (diferencia > 0 ? '+' + diferencia : String(diferencia));

    if (resultado < 0) {
        preview.textContent = `No alcanza: hay ${movementCurrentStock} y querés restar ${quantity}.`;
        preview.className = 'alert alert-danger mb-3 small';
        submit.disabled = true;
        return;
    }

    preview.innerHTML = `Stock actual <strong>${movementCurrentStock}</strong> → queda en <strong>${resultado}</strong> (${cambio}).`;
    preview.className = 'alert alert-light border mb-3 small';
    submit.disabled = false;
}

function openMovementModal(productId, productName, currentStock) {
    movementCurrentStock = currentStock ?? 0;
    document.getElementById('movementCurrent').textContent = movementCurrentStock;
    // Establecer valores del modal
    document.getElementById('movementProductId').value = productId;
    document.getElementById('movementModalTitle').textContent = 'Movimiento - ' + productName;
    
    // Resetear el formulario
    document.getElementById('movementForm').reset();
    document.getElementById('movementProductId').value = productId; // Restaurar el product_id después del reset
    
    // Resetear valores por defecto
    document.getElementById('movementType').value = 'ENTRADA';
    document.getElementById('movementQuantity').value = '';
    document.getElementById('movementReason').value = '';
    document.getElementById('movementReference').value = '';
    updateMovementPreview();
    
    // Mostrar el modal
    const modal = new bootstrap.Modal(document.getElementById('movementModal'));
    modal.show();
}

document.getElementById('movementType').addEventListener('change', updateMovementPreview);
document.getElementById('movementQuantity').addEventListener('input', updateMovementPreview);

// Manejar el submit del formulario
document.getElementById('movementForm').addEventListener('submit', function(e) {
    e.preventDefault();
    
    const form = this;
    const formData = new FormData(form);
    const submitButton = form.querySelector('button[type="submit"]');
    const originalText = submitButton.innerHTML;
    
    // Deshabilitar botón y mostrar loading
    submitButton.disabled = true;
    submitButton.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Registrando...';
    
    fetch(form.action, {
        method: 'POST',
        body: formData,
        headers: {
            'X-Requested-With': 'XMLHttpRequest',
            'Accept': 'application/json',
        }
    })
    .then(response => {
        if (response.redirected) {
            // Si hay una redirección, seguirla
            window.location.href = response.url;
            return;
        }
        return response.json().catch(() => ({}));
    })
    .then(data => {
        if (data.success || data.message) {
            // Cerrar el modal
            const modal = bootstrap.Modal.getInstance(document.getElementById('movementModal'));
            modal.hide();
            
            // Mostrar mensaje de éxito
            Swal.fire({
                icon: 'success',
                title: 'Movimiento Registrado',
                text: data.message || 'El movimiento de stock se ha registrado correctamente.',
                timer: 2000,
                showConfirmButton: false
            }).then(() => {
                // Recargar la página para actualizar los datos
                window.location.reload();
            });
        } else {
            throw new Error(data.message || 'Error al registrar el movimiento');
        }
    })
    .catch(error => {
        // Restaurar botón
        submitButton.disabled = false;
        submitButton.innerHTML = originalText;
        
        // Mostrar error
        Swal.fire({
            icon: 'error',
            title: 'Error',
            text: error.message || 'Ocurrió un error al registrar el movimiento. Por favor, intenta nuevamente.',
        });
    });
});
</script>
@endpush
@endsection

