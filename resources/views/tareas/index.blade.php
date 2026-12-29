@extends('layouts.app')

@section('title', 'Tareas por sector')

@php
    $badge = fn ($estado) => match ($estado) { 'HECHA' => 'success', 'NO_HECHA' => 'danger', default => 'secondary' };
@endphp

@section('content')
@include('community._head', ['icon' => 'bi-check2-square', 'title' => 'Tareas por sector',
    'subtitle' => 'Cada sector carga lo suyo. Lo que no se hizo queda escrito, con quién y por qué.',
    'actions' => $puedeAdministrar ? '<a href="'.route('tareas.configurar').'" class="btn btn-outline-light"><i class="bi bi-gear"></i> Sectores y tareas fijas</a>' : null])

<form class="row g-2 align-items-end mb-3" method="GET" action="{{ route('tareas.index') }}">
    <div class="col-auto"><label class="form-label small mb-0" for="fecha">Día</label><input type="date" id="fecha" name="fecha" class="form-control" value="{{ $fecha->toDateString() }}" onchange="this.form.submit()"></div>
    <div class="col-auto"><a href="{{ route('tareas.index') }}" class="btn btn-outline-secondary">Hoy</a></div>
</form>

@if($areas->isEmpty())
    <div class="alert alert-info">No tenés sectores asignados. Si sos responsable de un sector, te lo tiene que asignar el admin.</div>
@endif

@if($encargado && $resumen->isNotEmpty())
<div class="card mb-4"><div class="card-header"><h5 class="mb-0">Cumplimiento del día</h5></div>
    <div class="table-responsive" tabindex="0" role="region" aria-label="Tareas"><table class="table mb-0 align-middle">
        <thead><tr><th>Sector</th><th class="text-end">Tareas</th><th class="text-end">Hechas</th><th class="text-end">No hechas</th><th class="text-end">Pendientes</th><th class="text-end">Incumplidas</th></tr></thead>
        <tbody>
        @foreach($resumen as $r)
            <tr>
                <td class="fw-semibold">{{ $r['area']->nombre }}<div class="small text-muted fw-normal">{{ $r['area']->responsables->pluck('name')->join(', ') ?: 'Sin responsable' }}</div></td>
                <td class="text-end">{{ $r['total'] }}</td>
                <td class="text-end text-success">{{ $r['hechas'] }}</td>
                <td class="text-end text-danger">{{ $r['no_hechas'] }}</td>
                <td class="text-end">{{ $r['pendientes'] }}</td>
                <td class="text-end {{ $r['vencidas'] > 0 ? 'fw-bold text-danger' : '' }}">{{ $r['vencidas'] }}</td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
</div>

@if($incumplidas->isNotEmpty())
<div class="card mb-4 border-danger"><div class="card-header"><h5 class="mb-0">Lo que quedó sin hacer</h5></div>
    <ul class="list-group list-group-flush">
        @foreach($incumplidas as $t)
            <li class="list-group-item">
                <span class="fw-semibold">{{ $t->titulo }}</span> · {{ $t->area->nombre }} · {{ $t->fecha->format('d/m') }}
                @if($t->estaVencida())<span class="badge text-bg-danger ms-1">Vencida</span>@endif
                @if($t->estado === 'NO_HECHA')<span class="badge text-bg-danger ms-1">No hecha</span>@endif
                @if($t->motivo)<div class="small">Motivo: {{ $t->motivo }}</div>@endif
                @if($t->resueltaPor)<div class="small text-muted">Marcó {{ $t->resueltaPor->name }} · {{ $t->resuelta_at?->format('d/m H:i') }}</div>@endif
            </li>
        @endforeach
    </ul>
</div>
@endif
@endif

@foreach($areas as $area)
<div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h5 class="mb-0">{{ $area->nombre }}</h5>
        <span class="small text-muted">Responsables: {{ $area->responsables->pluck('name')->join(', ') ?: 'sin asignar' }}</span>
    </div>
    <ul class="list-group list-group-flush">
        @forelse($porArea[$area->id] ?? [] as $t)
            <li class="list-group-item">
                <div class="d-flex justify-content-between flex-wrap gap-2 align-items-start">
                    <div>
                        <span class="fw-semibold">{{ $t->titulo }}</span>
                        @if($t->event)<span class="badge text-bg-light border ms-1">{{ $t->event->name }}</span>@endif
                        @if($t->fecha->lt($fecha))<span class="small text-muted ms-1">del {{ $t->fecha->format('d/m') }}</span>@endif
                        <span class="badge text-bg-{{ $badge($t->estado) }} ms-1">{{ $estados[$t->estado] }}</span>
                        @if($t->estaVencida())<span class="badge text-bg-danger ms-1">Incumplida</span>@endif
                        @if($t->estado !== 'PENDIENTE' && $t->resueltaPor)
                            <div class="small text-muted">{{ $t->resueltaPor->name }} · {{ $t->resuelta_at?->format('d/m H:i') }}</div>
                        @endif
                        @if($t->motivo)<div class="small">Motivo: {{ $t->motivo }}</div>@endif
                    </div>
                    <div class="d-flex gap-1 flex-wrap align-items-start">
                        @if($t->estado === 'PENDIENTE')
                            <form method="POST" action="{{ route('tareas.resolver', $t) }}">@csrf @method('PUT')<input type="hidden" name="estado" value="HECHA"><button class="btn btn-sm btn-success"><i class="bi bi-check2"></i> Hecha</button></form>
                            <form method="POST" action="{{ route('tareas.resolver', $t) }}" class="d-flex gap-1">@csrf @method('PUT')<input type="hidden" name="estado" value="NO_HECHA">
                                <input name="motivo" class="form-control form-control-sm" style="width: 200px" placeholder="Motivo (opcional)" aria-label="Motivo">
                                <button class="btn btn-sm btn-outline-danger">No hecha</button></form>
                        @else
                            <form method="POST" action="{{ route('tareas.resolver', $t) }}">@csrf @method('PUT')<input type="hidden" name="estado" value="PENDIENTE"><button class="btn btn-sm btn-outline-secondary">Reabrir</button></form>
                        @endif
                    </div>
                </div>
                @if($t->historial->isNotEmpty())
                <details class="small mt-2"><summary class="text-muted">Historial ({{ $t->historial->count() }})</summary>
                    <ul class="mb-0 ps-3">
                        @foreach($t->historial as $h)
                            <li>{{ $h->created_at?->format('d/m H:i') }} · {{ $h->user?->name ?? 'Sistema' }} · {{ match($h->accion) { 'CREADA' => 'cargada', 'HECHA' => 'marcada hecha', 'NO_HECHA' => 'marcada no hecha', 'REABIERTA' => 'reabierta', default => $h->accion } }}{{ $h->detalle ? ' · '.$h->detalle : '' }}</li>
                        @endforeach
                    </ul>
                </details>
                @endif
            </li>
        @empty
            <li class="list-group-item text-muted">Nada cargado para este día.</li>
        @endforelse
        </ul>
</div>
@endforeach

@if($puedeCrearPuntual && $areas->isNotEmpty())
<div class="card" style="max-width: 860px"><div class="card-header"><h5 class="mb-0">Nueva tarea</h5></div>
    <div class="card-body">
        <form method="POST" action="{{ route('tareas.store') }}" class="row g-2">
            @csrf
            <div class="col-md-3"><select name="area_trabajo_id" class="form-select" required aria-label="Sector">@foreach($areas as $a)<option value="{{ $a->id }}">{{ $a->nombre }}</option>@endforeach</select></div>
            <div class="col-md-4"><input name="titulo" class="form-control" placeholder="Qué hay que hacer" required aria-label="Tarea"></div>
            <div class="col-md-2"><input type="date" name="fecha" class="form-control" value="{{ $fecha->toDateString() }}" required aria-label="Fecha"></div>
            <div class="col-md-3"><select name="event_id" class="form-select" aria-label="Evento"><option value="">Sin evento</option>@foreach($eventos as $e)<option value="{{ $e->id }}">{{ $e->name }} · {{ $e->date?->format('d/m') }}</option>@endforeach</select></div>
            <div class="col-12"><button class="btn btn-primary">Cargar tarea</button></div>
        </form>
    </div>
</div>
@endif
@endsection
