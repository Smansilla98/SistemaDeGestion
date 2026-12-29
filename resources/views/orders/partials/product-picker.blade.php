{{--
  Selector de productos compartido (mesa + pedido rápido).
  Params:
    $products — agrupados por categoría
    $searchId — id del input de búsqueda
    $addFn — nombre de función global JS: addFn(productId, name, price)
    $colClass — clases de columna Bootstrap
    $sectionClass — clase de sección de categoría
    $layout — 'lista' (tarjetas con botón) o 'mosaico' (fotos grandes para tablet: se toca toda la tarjeta)
    $showDescription — en 'mosaico', muestra la descripción corta debajo del nombre
--}}
@php
    $searchId = $searchId ?? 'productSearch';
    $addFn = $addFn ?? 'addProduct';
    $colClass = $colClass ?? 'col-md-4 mb-3';
    $sectionClass = $sectionClass ?? 'category-section';
    $showSearch = $showSearch ?? true;
    $layout = $layout ?? 'lista';
    $showDescription = $showDescription ?? false;
    $restaurantId = auth()->user()->restaurant_id;
@endphp

<div class="product-picker" data-product-picker data-search-id="{{ $searchId }}">
    @if($showSearch)
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <h5 class="mb-0">Seleccionar Productos</h5>
        <div class="input-group" style="max-width: 400px;">
            <span class="input-group-text"><i class="bi bi-search" aria-hidden="true"></i></span>
            <input type="text"
                   class="form-control"
                   id="{{ $searchId }}"
                   placeholder="Buscar producto..."
                   autocomplete="off">
        </div>
    </div>
    @endif

    @php $stockActual = \App\Models\Stock::cantidades((int) $restaurantId); @endphp
    @if($layout === 'mosaico')
    <div class="pp-cats" role="toolbar" aria-label="Filtrar por categoría">
        <button type="button" class="pp-cat is-activa" data-pp-cat="" aria-pressed="true">Todo</button>
        @foreach($products as $categoryName => $categoryProducts)
            <button type="button" class="pp-cat" data-pp-cat="{{ strtolower($categoryName) }}" aria-pressed="false">{{ $categoryName }}</button>
        @endforeach
    </div>
    @foreach($products as $categoryName => $categoryProducts)
    <section class="mb-4 {{ $sectionClass }}" data-category-name="{{ strtolower($categoryName) }}" aria-label="{{ $categoryName }}">
        <h3 class="pp-cat-titulo">{{ $categoryName }}</h3>
        <div class="pp-grid">
            @foreach($categoryProducts as $product)
                @php
                    $currentStock = $product->has_stock ? ($stockActual[$product->id] ?? 0) : null;
                    $isOutOfStock = $currentStock !== null && $currentStock <= 0;
                    $isLowStock = $currentStock !== null && $currentStock > 0 && $currentStock <= $product->stock_minimum;
                    $foto = $product->imageUrl();
                    $precioTexto = \App\Support\PreciosVariantes::etiqueta($product, (int) $restaurantId);
                    $nVariantes = \App\Support\PreciosVariantes::cantidad($product, (int) $restaurantId);
                @endphp
                <div class="product-item" data-product-name="{{ strtolower($product->name) }}" data-name="{{ strtolower($product->name) }}" data-category-name="{{ strtolower($categoryName) }}">
                    <button type="button" class="pp-tile {{ $isOutOfStock ? 'is-agotado' : '' }}"
                            onclick="{{ $addFn }}({{ $product->id }}, @js($product->name), {{ (float) $product->price }})"
                            {{ $isOutOfStock ? 'disabled' : '' }}
                            aria-label="Agregar {{ $product->name }}, {{ $nVariantes ? $nVariantes.' opciones, '.$precioTexto : $precioTexto }}{{ $isOutOfStock ? ', sin stock' : '' }}">
                        <span class="pp-tile__img" aria-hidden="true">
                            @if($foto)
                                <img src="{{ $foto }}" alt="" loading="lazy" decoding="async">
                            @else
                                <span class="pp-tile__inicial">{{ mb_strtoupper(mb_substr($product->name, 0, 1)) }}</span>
                            @endif
                            @if($isOutOfStock)
                                <span class="pp-tile__badge bg-danger">Sin stock</span>
                            @elseif($isLowStock)
                                <span class="pp-tile__badge bg-amber">Quedan {{ $currentStock }}</span>
                            @endif
                        </span>
                        <span class="pp-tile__nombre">{{ $product->name }}</span>
                        @if($showDescription && $product->description)<span class="pp-tile__desc">{{ \Illuminate\Support\Str::limit($product->description, 60) }}</span>@endif
                        <span class="pp-tile__precio">{{ $precioTexto }}</span>
                        @if($nVariantes)<span class="pp-tile__opciones">{{ $nVariantes }} opciones</span>@endif
                    </button>
                </div>
            @endforeach
        </div>
    </section>
    @endforeach
    @else
    @foreach($products as $categoryName => $categoryProducts)
    <div class="mb-4 {{ $sectionClass }}" data-category-name="{{ strtolower($categoryName) }}">
        <div class="d-flex align-items-center mb-2 border-bottom pb-2">
            <h6 class="mb-0">{{ $categoryName }}</h6>
            <span class="badge pp-contador ms-2">{{ $categoryProducts->count() }}</span>
        </div>
        <div class="row g-2">
            @foreach($categoryProducts as $product)
                @php
                    $currentStock = $product->has_stock ? ($stockActual[$product->id] ?? 0) : null;
                    $isOutOfStock = $currentStock !== null && $currentStock <= 0;
                    $isLowStock = $currentStock !== null && $currentStock > 0 && $currentStock <= $product->stock_minimum;
                    $precioTexto = \App\Support\PreciosVariantes::etiqueta($product, (int) $restaurantId);
                    $nVariantes = \App\Support\PreciosVariantes::cantidad($product, (int) $restaurantId);
                @endphp
                <div class="{{ $colClass }} product-item"
                     data-product-name="{{ strtolower($product->name) }}"
                     data-name="{{ strtolower($product->name) }}"
                     data-category-name="{{ strtolower($categoryName) }}">
                    <div class="card h-100 {{ $isOutOfStock ? 'border-danger' : ($isLowStock ? 'border-warning' : '') }}">
                        <div class="card-body">
                            <div class="d-flex align-items-start justify-content-between gap-2 mb-1">
                                <h6 class="card-title mb-0">{{ $product->name }}</h6>
                                @if($isOutOfStock)
                                    <span class="badge bg-danger">Sin stock</span>
                                @elseif($isLowStock)
                                    <span class="badge bg-warning text-dark">Stock {{ $currentStock }}</span>
                                @endif
                            </div>
                            @if($product->description)
                                <p class="card-text text-muted small mb-2">{{ \Illuminate\Support\Str::limit($product->description, 60) }}</p>
                            @endif
                            <p class="card-text mb-2 pp-precio"><strong>{{ $precioTexto }}</strong>@if($nVariantes) <span class="pp-opciones">· {{ $nVariantes }} opciones</span>@endif</p>
                            <button type="button"
                                    class="btn btn-sm btn-primary pp-agregar"
                                    onclick="{{ $addFn }}({{ $product->id }}, @js($product->name), {{ (float) $product->price }})"
                                    {{ $isOutOfStock ? 'disabled' : '' }}
                                    aria-label="Agregar {{ $product->name }}">
                                <i class="bi bi-plus" aria-hidden="true"></i> Agregar
                            </button>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
    @endforeach
    @endif
</div>

@once
@push('scripts')
<script>
(function () {
    document.querySelectorAll('[data-product-picker]').forEach(function (picker) {
        const searchId = picker.getAttribute('data-search-id');
        const input = searchId ? document.getElementById(searchId) : null;

        // Mosaico: chips de categoría (muestran una sola categoría o todas).
        picker.querySelectorAll('[data-pp-cat]').forEach(function (chip) {
            chip.addEventListener('click', function () {
                const cat = chip.getAttribute('data-pp-cat');
                picker.querySelectorAll('[data-pp-cat]').forEach(function (c) {
                    c.classList.toggle('is-activa', c === chip);
                    c.setAttribute('aria-pressed', c === chip ? 'true' : 'false');
                });
                if (input) input.value = '';
                picker.querySelectorAll('.category-section, .category-section-modal').forEach(function (section) {
                    section.querySelectorAll('.product-item').forEach(function (item) { item.style.display = ''; });
                    section.style.display = !cat || section.dataset.categoryName === cat ? '' : 'none';
                });
            });
        });

        if (!input) return;

        input.addEventListener('input', function () {
            const term = this.value.toLowerCase().trim();
            picker.querySelectorAll('.category-section, .category-section-modal').forEach(function (section) {
                let visible = false;
                section.querySelectorAll('.product-item').forEach(function (item) {
                    const name = item.dataset.productName || item.dataset.name || '';
                    const cat = item.dataset.categoryName || '';
                    const show = !term || name.includes(term) || cat.includes(term);
                    item.style.display = show ? '' : 'none';
                    if (show) visible = true;
                });
                section.style.display = visible ? '' : 'none';
            });
        });
    });
})();
</script>
@endpush
@endonce
