@extends('layouts.app')

@section('title', 'Conur TV · Operador')

@section('content')
@include('community._head', ['icon' => 'bi-person-badge', 'title' => $operador->name, 'back' => route('radio.operadores.index')])

<div class="row g-4">
    <div class="col-lg-5"><div class="card"><div class="card-body">
        <h6>Datos</h6>
        <form method="POST" action="{{ route('radio.operadores.update', $operador) }}" class="d-grid gap-2">@csrf @method('PUT')
            <input name="name" class="form-control" value="{{ old('name', $operador->name) }}" required maxlength="150">
            <input name="phone" class="form-control" value="{{ old('phone', $operador->phone) }}" maxlength="40" placeholder="Teléfono">
            <div>
                <label class="form-label small">Cuenta de la app</label>
                <select name="user_id" class="form-select">
                    <option value="">Sin cuenta (sólo recibe WhatsApp)</option>
                    @foreach($usuarios as $u)
                        <option value="{{ $u->id }}" @selected(old('user_id', $operador->user_id) == $u->id)>{{ $u->name }} ({{ $u->username }})</option>
                    @endforeach
                </select>
                <div class="form-text text-white-50">El teléfono se usa para los WhatsApp: con código de área, ej. 11 5555-4444.</div>
            </div>
            <textarea name="notes" class="form-control" rows="2" placeholder="Notas">{{ old('notes', $operador->notes) }}</textarea>
            <div class="form-check"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="act" @checked($operador->is_active)>
                <label class="form-check-label" for="act">Activo</label></div>
            @if($canUpdate)<button class="btn btn-primary">Guardar</button>@endif
        </form>
    </div></div></div>

    <div class="col-lg-7"><div class="card"><div class="card-body">
        <h6>Disponibilidad semanal</h6>
        <p class="small text-muted">Sin ventanas = disponible siempre. Con ventanas, sólo se agenda dentro de ellas.</p>
        <ul class="list-group mb-3">
            @forelse($operador->availabilities as $v)
                <li class="list-group-item d-flex justify-content-between align-items-center">
                    <span>{{ \App\Models\RadioProgram::DIAS[$v->weekday] }} de {{ substr($v->starts_at, 0, 5) }} a {{ substr($v->ends_at, 0, 5) }}</span>
                    @if($canUpdate)
                    <form method="POST" action="{{ route('radio.operadores.disponibilidad.destroy', [$operador, $v]) }}">@csrf @method('DELETE')
                        <button class="btn btn-sm btn-link text-danger">Quitar</button></form>
                    @endif
                </li>
            @empty
                <li class="list-group-item text-muted">Sin ventanas cargadas.</li>
            @endforelse
        </ul>
        @if($canUpdate)
        <form method="POST" action="{{ route('radio.operadores.disponibilidad.store', $operador) }}" class="row g-2 align-items-end">@csrf
            <div class="col-md-4"><label class="form-label small">Día</label>
                <select name="weekday" class="form-select">@foreach(\App\Models\RadioProgram::DIAS as $n => $label)<option value="{{ $n }}">{{ $label }}</option>@endforeach</select></div>
            <div class="col-md-3"><label class="form-label small">Desde</label><input type="time" name="starts_at" class="form-control" required></div>
            <div class="col-md-3"><label class="form-label small">Hasta</label><input type="time" name="ends_at" class="form-control" required></div>
            <div class="col-md-2"><button class="btn btn-outline-primary w-100">Agregar</button></div>
        </form>
        @endif
    </div></div></div>
</div>
@endsection
