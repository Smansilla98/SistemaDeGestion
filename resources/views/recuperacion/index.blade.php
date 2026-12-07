@extends('layouts.app')

@section('title', 'Recuperar pedidos')

@section('content')
<div class="row mb-4">
    <div class="col-12">
        <h1 class="text-white mb-2 page-hero-title"><i class="bi bi-clock-history"></i> Recuperar pedidos a un momento</h1>
        <p class="text-white-50 mb-0">
            Solo superadmin. Muestra los pedidos que estaban abiertos en la fecha y hora elegida y hoy están cerrados o cancelados
            (por ejemplo, por una puesta a punto). Se restauran sólo los que no tienen pagos, y no se toca el stock.
        </p>
    </div>
</div>

@if(session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
@endif
@if($errors->any())
    <div class="alert alert-danger">{{ $errors->first() }}</div>
@endif

<div class="card mb-4"><div class="card-body">
    <form method="GET" action="{{ route('recuperacion.index') }}" class="row g-2 align-items-end">
        <div class="col-md-4">
            <label class="form-label small">Local</label>
            <select name="restaurant_id" class="form-select">
                @foreach($restaurantes as $r)
                    <option value="{{ $r->id }}" @selected($r->id === $restaurantId)>{{ $r->name ?? ('Local #'.$r->id) }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-4">
            <label class="form-label small">Fecha y hora de referencia</label>
            <input type="datetime-local" name="at" class="form-control" value="{{ $at?->format('Y-m-d\TH:i') }}" required>
        </div>
        <div class="col-md-2"><button class="btn btn-primary w-100">Ver</button></div>
    </form>
</div></div>

@if($at)
<form method="POST" action="{{ route('recuperacion.restore') }}">@csrf
    <input type="hidden" name="restaurant_id" value="{{ $restaurantId }}">
    <input type="hidden" name="at" value="{{ $at->format('Y-m-d H:i:s') }}">

    <div class="card mb-4">
        <div class="card-header d-flex justify-content-between align-items-center">
            <strong>Pedidos a recuperar al {{ $at->format('d/m/Y H:i') }}</strong>
            <span class="small text-muted">{{ $filas->count() }} encontrado(s)</span>
        </div>
        <div class="table-responsive">
        <table class="table table-sm mb-0 align-middle">
            <thead><tr><th></th><th>Pedido</th><th>Cliente / mesa</th><th>Estaba</th><th>Hoy</th><th>Cambió</th><th>Motivo</th><th>Estado</th></tr></thead>
            <tbody>
            @forelse($filas as $f)
                <tr>
                    <td>
                        @if($f['recuperable'])
                            <input type="checkbox" class="form-check-input" name="order_ids[]" value="{{ $f['id'] }}">
                        @endif
                    </td>
                    <td>#{{ $f['id'] }} {{ $f['number'] }}</td>
                    <td>{{ $f['customer_name'] ?? '—' }} @if($f['table_id'])<span class="small text-muted">· mesa {{ $f['table_id'] }}</span>@endif</td>
                    <td>{{ $f['en_t'] }}</td>
                    <td>{{ $f['hoy'] }}</td>
                    <td class="small">{{ $f['cambio_at'] ? \Carbon\Carbon::parse($f['cambio_at'])->format('d/m H:i:s') : '—' }}</td>
                    <td class="small">{{ $f['motivo'] ?? '—' }}</td>
                    <td class="small">
                        @if($f['recuperable'])
                            <span class="badge text-bg-success">recuperable</span>
                        @else
                            <span class="badge text-bg-secondary">no</span> {{ $f['motivo_bloqueo'] }}
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="8" class="text-muted small">Ningún pedido estaba abierto en ese momento y hoy está cerrado o cancelado.</td></tr>
            @endforelse
            </tbody>
        </table>
        </div>
        @if($filas->contains('recuperable', true))
        <div class="card-footer text-end">
            <button class="btn btn-warning" onclick="return confirm('¿Restaurar los pedidos marcados al estado de ese momento?')">Restaurar seleccionados</button>
        </div>
        @endif
    </div>
</form>

<div class="card mb-4">
    <div class="card-header"><strong>Cambios de estado desde ese momento</strong> <span class="small text-muted">(hasta 300, más recientes primero)</span></div>
    <div class="table-responsive">
    <table class="table table-sm mb-0">
        <thead><tr><th>Cuándo</th><th>Pedido</th><th>Cambio</th><th>Motivo</th><th>Usuario</th></tr></thead>
        <tbody>
        @forelse($lineaTiempo as $c)
            <tr>
                <td class="small">{{ \Carbon\Carbon::parse($c['at'])->format('d/m H:i:s') }}</td>
                <td>#{{ $c['order_id'] }} {{ $c['number'] }}</td>
                <td>{{ $c['from'] ?? '—' }} → {{ $c['to'] }}</td>
                <td class="small">{{ $c['reason'] ?? '—' }}</td>
                <td class="small">{{ $c['user'] ?? '—' }}</td>
            </tr>
        @empty
            <tr><td colspan="5" class="text-muted small">Sin cambios desde ese momento.</td></tr>
        @endforelse
        </tbody>
    </table>
    </div>
</div>
@endif
@endsection
