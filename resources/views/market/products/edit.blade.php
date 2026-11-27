@extends('layouts.app')

@section('title', 'Editar '.$product->name)

@section('content')
@include('community._head', ['icon' => 'bi-pencil-square', 'title' => 'Editar '.$product->name, 'back' => route('market.products.index'),
    'subtitle' => $product->entrepreneur ? 'De '.$product->entrepreneur->business_name : 'Del espacio'])

<div class="card" style="max-width: 760px"><div class="card-body">
    <form method="POST" action="{{ route('market.products.update', $product) }}" class="row g-3">
        @csrf @method('PUT')
        <div class="col-12"><label class="form-label" for="p_name">Nombre</label><input id="p_name" name="name" class="form-control" value="{{ old('name', $product->name) }}" required></div>
        <div class="col-md-6"><label class="form-label" for="p_cat">Categoría</label><input id="p_cat" name="category" class="form-control" value="{{ old('category', $product->category) }}"></div>
        <div class="col-md-6"><label class="form-label" for="p_unit">Unidad</label><input id="p_unit" name="unit" class="form-control" value="{{ old('unit', $product->unit) }}" required placeholder="unidad, kg, docena…"></div>
        <div class="col-md-6"><label class="form-label" for="p_price">Mi precio de venta ($)</label><input id="p_price" name="price" class="form-control" value="{{ old('price', number_format($product->price_cents / 100, 2, ',', '.')) }}" required></div>
        <div class="col-md-6"><label class="form-label" for="p_eprice">Precio del emprendedor ($)</label><input id="p_eprice" name="entrepreneur_price" class="form-control" value="{{ old('entrepreneur_price', $product->entrepreneur_price_cents !== null ? number_format($product->entrepreneur_price_cents / 100, 2, ',', '.') : '') }}"></div>
        <div class="col-md-6"><label class="form-label" for="p_min">Stock mínimo (alerta)</label><input id="p_min" type="number" step="0.001" min="0" name="min_stock" class="form-control" value="{{ old('min_stock', $product->min_stock) }}" placeholder="Sin alerta"><div class="form-text">Cuando el stock llega a este número, se avisa.</div></div>
        <div class="col-md-6 d-flex align-items-end"><div class="form-check"><input type="hidden" name="is_active" value="0"><input type="checkbox" class="form-check-input" name="is_active" value="1" id="p_act" @checked(old('is_active', $product->is_active))><label class="form-check-label" for="p_act">Activo (se puede usar en talleres y ventas)</label></div></div>
        <div class="col-12 d-flex gap-2">
            <button class="btn btn-primary">Guardar cambios</button>
            <a href="{{ route('market.products.show', $product) }}" class="btn btn-outline-secondary">Ver movimientos</a>
        </div>
    </form>
</div></div>
@endsection
