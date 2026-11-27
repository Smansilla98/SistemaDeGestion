@extends('layouts.app')

@section('title', 'Sectores y tareas fijas')

@section('content')
@include('community._head', ['icon' => 'bi-gear', 'title' => 'Sectores y tareas fijas', 'back' => route('tareas.index'),
    'subtitle' => 'Los sectores son fijos. Asigná quién es responsable y qué se hace cada día.'])

<div class="card mb-4" style="max-width: 640px"><div class="card-header"><h5 class="mb-0">Nuevo sector</h5></div>
    <div class="card-body">
        <form method="POST" action="{{ route('tareas.areas.store') }}" class="d-flex gap-2">
            @csrf
            <input name="nombre" class="form-control" placeholder="Ej. Sonido, Bandas, Cocina" required aria-label="Nombre del sector">
            <button class="btn btn-primary">Agregar</button>
        </form>
    </div>
</div>

@forelse($areas as $area)
<div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <h5 class="mb-0">{{ $area->nombre }} @unless($area->activo)<span class="badge text-bg-secondary">Inactivo</span>@endunless</h5>
        <form method="POST" action="{{ route('tareas.areas.update', $area) }}" class="d-flex gap-2 align-items-center">
            @csrf @method('PUT')
            <input name="nombre" class="form-control form-control-sm" value="{{ $area->nombre }}" required aria-label="Nombre">
            <div class="form-check mb-0"><input type="hidden" name="activo" value="0"><input type="checkbox" class="form-check-input" name="activo" value="1" id="act{{ $area->id }}" @checked($area->activo)><label class="form-check-label small" for="act{{ $area->id }}">Activo</label></div>
            <button class="btn btn-sm btn-outline-secondary">Guardar</button>
        </form>
    </div>
    <div class="card-body row g-4">
        <div class="col-lg-4">
            <h6>Responsables</h6>
            <form method="POST" action="{{ route('tareas.areas.responsables', $area) }}">
                @csrf @method('PUT')
                @foreach($usuarios as $u)
                    <div class="form-check"><input class="form-check-input" type="checkbox" name="user_ids[]" value="{{ $u->id }}" id="r{{ $area->id }}_{{ $u->id }}" @checked($area->responsables->contains('id', $u->id))><label class="form-check-label" for="r{{ $area->id }}_{{ $u->id }}">{{ $u->name }} <span class="small text-muted">{{ $u->role }}</span></label></div>
                @endforeach
                <button class="btn btn-sm btn-primary mt-2">Guardar responsables</button>
            </form>
        </div>
        <div class="col-lg-8">
            <h6>Tareas fijas</h6>
            <ul class="list-group mb-3">
                @forelse($area->plantillas as $p)
                    <li class="list-group-item d-flex justify-content-between align-items-center {{ $p->activo ? '' : 'text-muted' }}">
                        <span>{{ $p->titulo }} <span class="small text-muted">· {{ $p->dias ? collect($p->dias)->sort()->map(fn ($d) => $dias[$d])->join(' ') : 'todos los días' }}</span></span>
                        <form method="POST" action="{{ route('tareas.plantillas.toggle', $p) }}">@csrf @method('PUT')<button class="btn btn-sm btn-outline-secondary">{{ $p->activo ? 'Desactivar' : 'Activar' }}</button></form>
                    </li>
                @empty
                    <li class="list-group-item text-muted">Sin tareas fijas todavía.</li>
                @endforelse
            </ul>
            <form method="POST" action="{{ route('tareas.plantillas.store', $area) }}" class="row g-2 align-items-end">
                @csrf
                <div class="col-md-6"><input name="titulo" class="form-control" placeholder="Ej. Probar micrófonos" required aria-label="Tarea fija"></div>
                <div class="col-12">
                    <div class="small text-muted mb-1">Días (si no marcás ninguno, es todos los días)</div>
                    @foreach($dias as $num => $nombre)
                        <div class="form-check form-check-inline"><input class="form-check-input" type="checkbox" name="dias[]" value="{{ $num }}" id="d{{ $area->id }}_{{ $num }}"><label class="form-check-label" for="d{{ $area->id }}_{{ $num }}">{{ $nombre }}</label></div>
                    @endforeach
                </div>
                <div class="col-12"><button class="btn btn-sm btn-outline-primary">Agregar tarea fija</button></div>
            </form>
        </div>
    </div>
</div>
@empty
<p class="text-muted">Todavía no hay sectores. Creá el primero arriba.</p>
@endforelse
@endsection
