@extends('layouts.app')

@section('title', 'Productos y stock')

@php
    $money = fn ($c) => \App\Services\Finance\ActivityFinanceService::money((int) $c);
    $fmt = fn ($n) => rtrim(rtrim(number_format((float) $n, 3, ',', '.'), '0'), ',');
    $bajos = $filas->where('bajo', true)->count();
@endphp

@section('content')
@include('community._head', ['icon' => 'bi-basket', 'title' => 'Productos y stock',
    'subtitle' => 'Todo el stock en un solo lugar: del espacio, del bar y de los emprendedores. Cada movimiento queda registrado.',
    'actions' => '<a href="'.route('products.create').'" class="btn btn-outline-light"><i class="bi bi-cup-hot"></i> Nuevo producto del bar</a>'])

@if($bajos > 0)
<div class="alert alert-warning py-2"><i class="bi bi-exclamation-triangle"></i> {{ $bajos }} {{ $bajos === 1 ? 'producto está' : 'productos están' }} bajo mínimo.
    <a href="{{ route('market.products.index', ['bajo' => 1]) }}">Ver solo esos</a></div>
@endif

<div class="card mb-3"><div class="card-body py-3">
    <form class="row g-2 align-items-end">
        <div class="col-md-3"><input name="q" class="form-control" placeholder="Buscar producto" value="{{ $filtros['q'] }}" aria-label="Buscar"></div>
        <div class="col-md-2"><select name="origen" class="form-select" aria-label="Origen">
            <option value="">Todo el stock</option>
            <option value="espacio" @selected($filtros['origen'] === 'espacio')>Espacio</option>
            <option value="bar" @selected($filtros['origen'] === 'bar')>Bar</option>
            <option value="emprendedor" @selected($filtros['origen'] === 'emprendedor')>Emprendedores</option>
        </select></div>
        <div class="col-md-3"><select name="entrepreneur_id" class="form-select" aria-label="Emprendedor"><option value="">Todos los emprendedores</option>@foreach($entrepreneurs as $e)<option value="{{ $e->id }}" @selected((int) $filtros['entrepreneur_id'] === $e->id)>{{ $e->business_name }}</option>@endforeach</select></div>
        <div class="col-md-2 form-check"><input type="checkbox" class="form-check-input" name="bajo" value="1" id="bajo" @checked($filtros['bajo'])><label for="bajo" class="form-check-label">Solo bajo mínimo</label></div>
        <div class="col-md-2"><button class="btn btn-primary w-100"><i class="bi bi-funnel"></i> Filtrar</button></div>
    </form>
</div></div>

<div class="card mb-4"><div class="table-responsive rtbl-cards"><table class="table mb-0 align-middle">
    <thead><tr><th>Producto</th><th>Origen</th><th class="text-end">Stock</th><th class="text-end">Mínimo</th><th>Cargar movimiento</th><th></th></tr></thead>
    <tbody>
    @forelse($filas as $f)
    <tr class="{{ $f['activo'] ? '' : 'text-muted' }}">
        <td data-label="Producto">
            <a href="{{ $f['ficha_url'] }}" class="fw-semibold text-decoration-none">{{ $f['nombre'] }}</a>
            <div class="small text-muted">{{ $f['categoria'] }}@if($f['precio'] !== null) · mi precio {{ $money($f['precio']) }}/{{ $f['unidad'] }}@endif</div>
        </td>
        <td data-label="Origen"><span class="badge text-bg-{{ $f['origen'] === 'bar' ? 'info' : ($f['origen'] === 'espacio' ? 'primary' : 'secondary') }}">{{ $f['origen_label'] }}</span></td>
        <td data-label="Stock" class="text-end tabular-nums {{ $f['bajo'] ? 'text-danger fw-bold' : '' }}">{{ $fmt($f['cantidad']) }} {{ $f['unidad'] }}</td>
        <td data-label="Mínimo" class="text-end">
            @if($canUpdate)
            <form method="POST" action="{{ $f['minimo_url'] }}" class="d-inline-flex gap-1 justify-content-end">
                @csrf @method('PUT')
                <input type="number" step="{{ $f['decimales'] ? '0.001' : '1' }}" min="0" name="{{ $f['minimo_campo'] }}" value="{{ $f['minimo'] !== null ? $fmt($f['minimo']) : '' }}" class="form-control form-control-sm text-end" style="width:90px" aria-label="Mínimo de {{ $f['nombre'] }}" placeholder="—">
                <button class="btn btn-sm btn-outline-secondary" title="Guardar mínimo" aria-label="Guardar mínimo de {{ $f['nombre'] }}"><i class="bi bi-check2"></i></button>
            </form>
            @else
                {{ $f['minimo'] !== null ? $fmt($f['minimo']).' '.$f['unidad'] : '—' }}
            @endif
        </td>
        <td data-label="Movimiento" class="mp-mov">
            @if($canUpdate && $f['activo'])
            <form method="POST" action="{{ $f['movimiento_url'] }}" class="d-flex gap-1 flex-wrap">
                @csrf
                @if($f['kind'] === 'bar')<input type="hidden" name="product_id" value="{{ $f['id'] }}">@endif
                <select name="type" class="form-select form-select-sm" style="max-width: 170px" aria-label="Tipo de movimiento">
                    @foreach($f['tipos'] as $valor => $texto)<option value="{{ $valor }}">{{ $texto }}</option>@endforeach
                </select>
                <input type="number" step="{{ $f['decimales'] ? '0.001' : '1' }}" min="{{ $f['kind'] === 'bar' ? '0' : '0.001' }}" name="quantity" class="form-control form-control-sm" style="width: 100px" placeholder="Cant." required aria-label="Cantidad">
                <button class="btn btn-sm btn-primary">Registrar</button>
            </form>
            @endif
        </td>
        <td data-label="" class="text-end rtbl-actions">@if($canUpdate)<a href="{{ $f['editar_url'] }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-pencil"></i> Editar</a>@endif</td>
    </tr>
    @empty
    <tr><td colspan="6" class="text-center text-muted py-5">No hay productos con esos filtros.</td></tr>
    @endforelse
    </tbody>
</table></div></div>

@if($canCreate)
<div class="card" style="max-width: 900px"><div class="card-header"><h5 class="mb-0">Nuevo producto</h5></div><div class="card-body">
    <form method="POST" action="{{ route('market.products.store') }}" class="row g-2">
        @csrf
        <div class="col-md-4"><input name="name" class="form-control" placeholder="Nombre" required></div>
        <div class="col-md-3"><select name="entrepreneur_id" class="form-select" aria-label="De quién es"><option value="">De la organización</option>@foreach($entrepreneurs as $e)<option value="{{ $e->id }}">{{ $e->business_name }}</option>@endforeach</select></div>
        <div class="col-md-2"><input name="category" class="form-control" placeholder="Categoría"></div>
        <div class="col-md-3"><select name="unit" aria-label="Unidad" class="form-select"><option>unidad</option><option>kg</option><option>g</option><option>litro</option><option>docena</option><option>bolsón</option><option>frasco</option></select></div>
        <div class="col-md-3"><input name="price" class="form-control" placeholder="Mi precio de venta $" required aria-label="Mi precio de venta"></div>
        <div class="col-md-3"><input name="entrepreneur_price" class="form-control" placeholder="Precio del emprendedor $" aria-label="Precio del emprendedor"></div>
        <div class="col-md-3"><input name="min_stock" type="number" step="0.001" min="0" class="form-control" placeholder="Stock mínimo (alerta)"></div>
        <div class="col-md-2"><button class="btn btn-primary w-100">Crear</button></div>
    </form>
</div></div>
@endif
@endsection
