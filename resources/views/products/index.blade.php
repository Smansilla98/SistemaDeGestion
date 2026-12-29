@extends('layouts.app')

@section('title', 'Productos')
@section('breadcrumbs')
    <x-ds.breadcrumbs :items="[['label' => 'Inicio', 'url' => route('dashboard')], ['label' => 'Productos']]" />
@endsection

@section('content')
<div class="row mb-4">
    <div class="col-12 d-flex justify-content-between align-items-center">
        <div>
            <h1 class="text-white mb-2">
                <i class="bi bi-box-seam"></i> 
                {{ $selectedType === 'INSUMO' ? 'Insumos' : 'Productos' }}
            </h1>
        </div>
        <div class="btn-group flex-wrap">
            <x-button href="{{ route('products.export-revision') }}" variant="outline" icon="bi-file-earmark-excel">Exportar listado (Excel)</x-button>
            <x-button href="{{ route('products.export-json') }}" variant="outline" icon="bi-filetype-json">Exportar JSON</x-button>
        </div>
        @can('create', App\Models\Product::class)
        <div class="btn-group flex-wrap">
            @can('managePricing', App\Models\Product::class)
            <x-button href="{{ route('products.bulk-pricing') }}" variant="outline" icon="bi-grid-3x3">Editar precios</x-button>
            @endcan
            <x-button href="{{ route('products.agrupar-variantes') }}" variant="outline" icon="bi-diagram-3">Agrupar en variantes</x-button>
            <x-button href="{{ route('products.create', ['type' => 'PRODUCT']) }}" icon="bi-plus-lg">Nuevo producto</x-button>
            <x-button href="{{ route('products.create', ['type' => 'INSUMO']) }}" variant="success" icon="bi-plus-lg">Nuevo insumo</x-button>
        </div>
        @endcan
    </div>
</div>

@can('create', App\Models\Product::class)
    @if($selectedType !== 'INSUMO')
        @php $sugerenciaVariantes = app(\App\Services\AgrupadorVariantes::class)->sugerencias((int) auth()->user()->restaurant_id)->first(); @endphp
        @if($sugerenciaVariantes)
            <div class="alert alert-info d-flex flex-wrap align-items-center justify-content-between gap-2" role="status" data-sugerencia-variantes>
                <span>
                    <i class="bi bi-lightbulb" aria-hidden="true"></i>
                    <strong>{{ count($sugerenciaVariantes['productos']) }} productos parecen sabores de «{{ $sugerenciaVariantes['base'] }}».</strong>
                    Agrupalos en uno solo para que la carta quede más limpia.
                </span>
                <a href="{{ route('products.agrupar-variantes') }}" class="btn btn-primary btn-sm">Ver y agrupar</a>
            </div>
        @endif
    @endif
@endcan

<div class="card mb-4">
    <div class="card-header">
        <form method="GET" action="{{ route('products.index') }}" class="row g-3">
            <div class="col-md-3">
                <select name="type" class="form-select" aria-label="Filtrar por tipo" onchange="this.form.submit()">
                    <option value="PRODUCT" {{ $selectedType === 'PRODUCT' ? 'selected' : '' }}>Productos a la venta</option>
                    <option value="INSUMO" {{ $selectedType === 'INSUMO' ? 'selected' : '' }}>Insumos</option>
                </select>
            </div>
            @if($selectedType === 'PRODUCT')
            <div class="col-md-3">
                <select name="category_id" class="form-select" aria-label="Filtrar por categoría" onchange="this.form.submit()">
                    <option value="">Todas las categorías</option>
                    @foreach($categories as $category)
                    <option value="{{ $category->id }}" {{ request('category_id') == $category->id ? 'selected' : '' }}>
                        {{ $category->name }}
                    </option>
                    @endforeach
                </select>
            </div>
            @endif
            <div class="col-md-{{ $selectedType === 'PRODUCT' ? '4' : '7' }}">
                <input type="text" name="search" class="form-control" placeholder="Buscar {{ $selectedType === 'INSUMO' ? 'insumo' : 'producto' }} por nombre" aria-label="Buscar por nombre" value="{{ request('search') }}">
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-primary w-100">Buscar</button>
            </div>
        </form>
    </div>
    <div class="card-body">
        @php
            $puedeElegir = $selectedType !== 'INSUMO' && auth()->user()->can('create', App\Models\Product::class);
            $hayFiltro = request()->filled('search') || request()->filled('category_id');
        @endphp
        @if($puedeElegir && $products->total() > 0)
        <form method="GET" action="{{ route('products.edicion-masiva') }}" id="formElegidos"></form>
        <div class="em-ayuda">
            <span><i class="bi bi-check2-square" aria-hidden="true"></i> Tildá los productos que quieras cambiar juntos.</span>
            @if($hayFiltro && $products->total() > 1 && $products->total() <= \App\Services\EdicionMasivaProductos::MAXIMO)
            <a class="btn btn-outline-primary btn-sm" href="{{ route('products.edicion-masiva', request()->only(['search', 'category_id'])) }}">
                <i class="bi bi-pencil-square" aria-hidden="true"></i> Editar los {{ $products->total() }} de esta búsqueda
            </a>
            @endif
        </div>
        @endif
        <div class="table-responsive rtbl-cards">
            <table class="table table-hover">
                <thead>
                    <tr>
                        @if($puedeElegir)
                        <th class="em-col"><input type="checkbox" class="form-check-input" id="elegirTodos" aria-label="Elegir todos los productos de esta página"></th>
                        @endif
                        <th>Nombre</th>
                        @if($selectedType === 'PRODUCT')
                        <th>Categoría</th>
                        @can('managePricing', App\Models\Product::class)
                        <th>Costo</th>
                        @endcan
                        <th>Precio</th>
                        @can('managePricing', App\Models\Product::class)
                        <th>Ganancia</th>
                        @endcan
                        @else
                        <th>Unidad</th>
                        <th>Costo unitario</th>
                        <th>Proveedor</th>
                        @endif
                        <th>Stock</th>
                        <th>Estado</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($products as $product)
                    <tr>
                        @if($puedeElegir)
                        <td data-label="Elegir" class="em-col"><input type="checkbox" class="form-check-input" name="ids[]" value="{{ $product->id }}" form="formElegidos" data-elegir aria-label="Elegir {{ $product->name }}"></td>
                        @endif
                        <td data-label="Nombre">
                            <strong>{{ $product->name }}</strong>
                            @if($product->description)
                            <br><small class="text-muted">{{ \Illuminate\Support\Str::limit($product->description, 50) }}</small>
                            @endif
                        </td>
                        @if($product->type === 'PRODUCT')
                        <td data-label="Categoría">{{ $product->category->name ?? '-' }}</td>
                        @can('managePricing', App\Models\Product::class)
                        <td data-label="Costo">
                            @if($product->cost_price !== null)
                                ${{ number_format($product->cost_price, 2) }}
                            @else
                                <span class="text-muted text-nowrap">Sin cargar</span>
                            @endif
                        </td>
                        @endcan
                        <td data-label="Precio"><strong>${{ number_format($product->price, 2) }}</strong></td>
                        @can('managePricing', App\Models\Product::class)
                        <td data-label="Ganancia">
                            @if($product->profit_margin !== null)
                                <x-badge tone="{{ $product->profit_margin >= 0 ? 'green' : 'red' }}">
                                    {{ number_format($product->profit_margin, 2) }}%
                                </x-badge>
                            @else
                                <span class="text-muted">—</span>
                            @endif
                        </td>
                        @endcan
                        @else
                        <td data-label="Unidad">{{ $product->unit ?? '-' }}</td>
                        <td data-label="Costo unitario"><strong>${{ number_format($product->unit_cost ?? 0, 2) }}</strong></td>
                        <td data-label="Proveedor">{{ $product->supplier->name ?? '-' }}</td>
                        @endif
                        <td data-label="Stock">
                            @if($product->has_stock)
                                @php
                                    $currentStock = $product->getCurrentStock(auth()->user()->restaurant_id);
                                    $isLowStock = $currentStock <= $product->stock_minimum;
                                    $isOutOfStock = $currentStock <= 0;
                                @endphp
                                <div class="d-flex align-items-center gap-2 flex-wrap">
                                    <span class="badge bg-{{ $isOutOfStock ? 'danger' : ($isLowStock ? 'warning' : 'success') }} fs-6">
                                        {{ $currentStock }}
                                    </span>
                                    @if($isOutOfStock)
                                        <span class="badge bg-danger" title="Sin stock">
                                            <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i> Sin stock
                                        </span>
                                    @elseif($isLowStock)
                                        <span class="badge bg-warning text-dark" title="Stock bajo">
                                            <i class="bi bi-exclamation-circle-fill" aria-hidden="true"></i> Stock bajo
                            </span>
                                    @endif
                                    @if($product->stock_minimum > 0)
                                        <small class="text-muted">mín. {{ $product->stock_minimum }}</small>
                                    @endif
                                </div>
                            @else
                                <span class="text-muted">No lleva stock</span>
                            @endif
                        </td>
                        <td data-label="Estado">
                            <span class="badge bg-{{ $product->is_active ? 'success' : 'secondary' }}">
                                {{ $product->is_active ? 'Activo' : 'Inactivo' }}
                            </span>
                        </td>
                        <td data-label="" class="rtbl-actions">
                            <div class="btn-group btn-group-sm">
                                <a href="{{ route('products.show', $product) }}" class="btn btn-outline-primary" aria-label="Ver {{ $product->name }}" title="Ver">
                                    <i class="bi bi-eye"></i>
                                </a>
                                @can('update', $product)
                                <a href="{{ route('products.edit', $product) }}" class="btn btn-outline-secondary" aria-label="Editar {{ $product->name }}" title="Editar">
                                    <i class="bi bi-pencil"></i>
                                </a>
                                @endcan
                                @can('create', App\Models\Product::class)
                                <form action="{{ route('products.duplicate', $product) }}" method="POST" class="d-inline">
                                    @csrf
                                    <button type="submit" class="btn btn-outline-secondary" title="Duplicar">
                                        <i class="bi bi-copy"></i>
                                    </button>
                                </form>
                                @endcan
                                @can('delete', $product)
                                <form action="{{ route('products.destroy', $product) }}" method="POST" class="d-inline" id="deleteProductForm{{ $product->id }}">
                                    @csrf
                                    @method('DELETE')
                                    <button type="button" 
                                            class="btn btn-outline-danger" 
                                            onclick="confirmDeleteProduct({{ $product->id }}, {{ Js::from($product->name) }})"
                                            title="Eliminar">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </form>
                                @endcan
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="{{ $selectedType === 'PRODUCT' ? (auth()->user()->can('managePricing', App\Models\Product::class) ? 8 : 6) + ($puedeElegir ? 1 : 0) : 7 }}" class="text-center text-muted">
                            No hay {{ $selectedType === 'INSUMO' ? 'insumos' : 'productos' }}
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="mt-3">
            {{ $products->links() }}
        </div>
    </div>
</div>

@if($puedeElegir)
<div class="em-barra" id="barraElegidos" role="region" aria-label="Productos elegidos" hidden>
    <strong aria-live="polite" data-cuantos></strong>
    <button type="button" class="btn btn-outline-secondary" data-limpiar>Limpiar</button>
    <button type="submit" form="formElegidos" class="btn btn-primary"><i class="bi bi-pencil-square" aria-hidden="true"></i> Editar juntos</button>
</div>
@endif

@push('scripts')
<script>
(() => {
    const barra = document.getElementById('barraElegidos');
    if (!barra) return;
    const casillas = [...document.querySelectorAll('[data-elegir]')];
    const todos = document.getElementById('elegirTodos');
    const actualizar = () => {
        const n = casillas.filter((c) => c.checked).length;
        barra.hidden = n === 0;
        barra.querySelector('[data-cuantos]').textContent = n === 1 ? '1 producto elegido' : `${n} productos elegidos`;
        if (todos) {
            todos.checked = n > 0 && n === casillas.length;
            todos.indeterminate = n > 0 && n < casillas.length;
        }
    };
    const marcar = (valor) => { casillas.forEach((c) => { c.checked = valor; }); actualizar(); };
    casillas.forEach((c) => c.addEventListener('change', actualizar));
    todos?.addEventListener('change', () => marcar(todos.checked));
    barra.querySelector('[data-limpiar]').addEventListener('click', () => marcar(false));
    // Al volver atrás, el navegador puede restaurar las casillas tildadas.
    window.addEventListener('pageshow', actualizar);
})();

function confirmDeleteProduct(productId, productName) {
    Swal.fire({
        icon: 'warning',
        title: '¿Eliminar Producto?',
        html: `
            <p>¿Estás seguro de eliminar el producto <strong>${productName}</strong>?</p>
            <div class="alert alert-warning mt-3">
                <small><i class="bi bi-info-circle"></i> Esta acción eliminará el producto permanentemente. Si tiene pedidos asociados, se mantendrán en el historial.</small>
            </div>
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
            document.getElementById('deleteProductForm' + productId).submit();
        }
    });
}
</script>
@endpush
@endsection

