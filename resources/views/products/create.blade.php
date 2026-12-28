@extends('layouts.app')

@section('title', $type === 'INSUMO' ? 'Nuevo Insumo' : 'Nuevo Producto')

@section('content')
<div class="row mb-4">
    <div class="col-12">
        <a href="{{ route('products.index', ['type' => $type]) }}" class="btn btn-secondary mb-2">
            <i class="bi bi-arrow-left"></i> Volver
        </a>
        <h1 class="text-white mb-2">
            <i class="bi bi-plus-circle"></i> 
            {{ $type === 'INSUMO' ? 'Nuevo Insumo' : 'Nuevo Producto' }}
        </h1>
    </div>
</div>

<div class="row">
    <div class="col-md-8">
        <div class="card">
            <div class="card-body">
                <form action="{{ route('products.store') }}" method="POST" id="productForm" enctype="multipart/form-data">
                    @csrf
                    <input type="hidden" name="type" value="{{ $type }}">
                    @include('products._similares')

                    @if($type === 'PRODUCT')
                    <div class="mb-3">
                        <label for="category_id" class="form-label">Categoría *</label>
                        <select class="form-select @error('category_id') is-invalid @enderror" id="category_id" name="category_id" required>
                            <option value="">Seleccionar categoría</option>
                            @foreach($categories as $category)
                            <option value="{{ $category->id }}" {{ old('category_id') == $category->id ? 'selected' : '' }}>
                                {{ $category->name }}
                            </option>
                            @endforeach
                        </select>
                        @error('category_id')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                    @endif

                    <div class="mb-3">
                        <label for="name" class="form-label">Nombre *</label>
                        <input type="text" class="form-control @error('name') is-invalid @enderror" id="name" name="name" value="{{ old('name') }}" required>
                        @error('name')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="mb-3">
                        <label for="description" class="form-label">Descripción</label>
                        <textarea class="form-control @error('description') is-invalid @enderror" id="description" name="description" rows="3">{{ old('description') }}</textarea>
                        @error('description')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="mb-3">
                        <label for="image" class="form-label">Foto (opcional)</label>
                        <input type="file" class="form-control @error('image') is-invalid @enderror" id="image" name="image" accept="image/jpeg,image/png,image/webp">
                        <div class="form-text">JPG, PNG o WebP de hasta 4 MB. Se ve en el pedido rápido.</div>
                        @error('image')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    @if($type === 'PRODUCT')
                    @can('managePricing', App\Models\Product::class)
                    @include('products._pricing-fields')
                    @else
                    @include('products._sale-price-field')
                    @endcan
                    @else
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="unit" class="form-label">Unidad de Medida *</label>
                            <select class="form-select @error('unit') is-invalid @enderror" id="unit" name="unit" required>
                                <option value="">Seleccionar unidad</option>
                                <option value="unidad" {{ old('unit') == 'unidad' ? 'selected' : '' }}>Unidad</option>
                                <option value="caja" {{ old('unit') == 'caja' ? 'selected' : '' }}>Caja</option>
                                <option value="paquete" {{ old('unit') == 'paquete' ? 'selected' : '' }}>Paquete</option>
                                <option value="kg" {{ old('unit') == 'kg' ? 'selected' : '' }}>Kilogramo (kg)</option>
                                <option value="litro" {{ old('unit') == 'litro' ? 'selected' : '' }}>Litro (L)</option>
                                <option value="metro" {{ old('unit') == 'metro' ? 'selected' : '' }}>Metro (m)</option>
                                <option value="rollo" {{ old('unit') == 'rollo' ? 'selected' : '' }}>Rollo</option>
                                <option value="otro" {{ old('unit') == 'otro' ? 'selected' : '' }}>Otro</option>
                            </select>
                            @error('unit')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                        <div class="col-md-6 mb-3" id="unit_other_group" style="display: none;">
                            <label for="unit_other" class="form-label">Especificar unidad</label>
                            <input type="text" class="form-control" id="unit_other" name="unit_other" value="{{ old('unit_other') }}" placeholder="Ej: bolsa, botella, etc.">
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="unit_cost" class="form-label">Costo Unitario *</label>
                        <div class="input-group">
                            <span class="input-group-text">$</span>
                            <input type="number" step="0.01" class="form-control @error('unit_cost') is-invalid @enderror" id="unit_cost" name="unit_cost" value="{{ old('unit_cost') }}" required min="0">
                        </div>
                        @error('unit_cost')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                        <small class="text-muted">Costo de compra por unidad</small>
                    </div>

                    <div class="mb-3">
                        <label for="supplier_id" class="form-label">Proveedor</label>
                        <select class="form-select @error('supplier_id') is-invalid @enderror" id="supplier_id" name="supplier_id">
                            <option value="">Sin proveedor</option>
                            @foreach($suppliers as $supplier)
                            <option value="{{ $supplier->id }}" {{ old('supplier_id') == $supplier->id ? 'selected' : '' }}>
                                {{ $supplier->name }}
                            </option>
                            @endforeach
                        </select>
                        @error('supplier_id')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                        <small class="text-muted">Opcional: Proveedor habitual de este insumo</small>
                    </div>
                    @endif

                    <div class="mb-3 form-check">
                        <input type="checkbox" class="form-check-input" id="has_stock" name="has_stock" {{ old('has_stock') ? 'checked' : '' }}>
                        <label class="form-check-label" for="has_stock">
                            Maneja stock
                        </label>
                    </div>

                    <div class="mb-3" id="stock_minimum_group" style="display: none;">
                        <label for="stock_minimum" class="form-label">Stock Mínimo</label>
                        <input type="number" class="form-control @error('stock_minimum') is-invalid @enderror" id="stock_minimum" name="stock_minimum" value="{{ old('stock_minimum', 0) }}" min="0">
                        @error('stock_minimum')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                        <small class="text-muted">Cantidad mínima antes de generar alerta</small>
                    </div>

                    <div class="mb-3 form-check">
                        <input type="checkbox" class="form-check-input" id="is_active" name="is_active" {{ old('is_active', true) ? 'checked' : '' }}>
                        <label class="form-check-label" for="is_active">
                            Activo
                        </label>
                    </div>

                    <div class="d-grid gap-2 d-md-flex justify-content-md-end">
                        <a href="{{ route('products.index', ['type' => $type]) }}" class="btn btn-secondary">Cancelar</a>
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-check-circle"></i> Crear {{ $type === 'INSUMO' ? 'Insumo' : 'Producto' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
document.getElementById('has_stock').addEventListener('change', function() {
    const stockMinimumGroup = document.getElementById('stock_minimum_group');
    stockMinimumGroup.style.display = this.checked ? 'block' : 'none';
    if (this.checked) {
        document.getElementById('stock_minimum').required = true;
    } else {
        document.getElementById('stock_minimum').required = false;
    }
});

@if($type === 'INSUMO')
// Manejar unidad "otro"
document.getElementById('unit').addEventListener('change', function() {
    const unitOtherGroup = document.getElementById('unit_other_group');
    const unitOtherInput = document.getElementById('unit_other');
    
    if (this.value === 'otro') {
        unitOtherGroup.style.display = 'block';
        unitOtherInput.required = true;
    } else {
        unitOtherGroup.style.display = 'none';
        unitOtherInput.required = false;
        unitOtherInput.value = '';
    }
});

// Si se selecciona "otro", usar el valor del input
document.getElementById('productForm').addEventListener('submit', function(e) {
    const unitSelect = document.getElementById('unit');
    const unitOther = document.getElementById('unit_other');
    
    if (unitSelect.value === 'otro' && unitOther.value) {
        // Crear un input hidden con el valor personalizado
        const hiddenInput = document.createElement('input');
        hiddenInput.type = 'hidden';
        hiddenInput.name = 'unit';
        hiddenInput.value = unitOther.value;
        this.appendChild(hiddenInput);
        
        // Deshabilitar el select para que no se envíe
        unitSelect.disabled = true;
    }
});
@endif
</script>
@endpush
@endsection
