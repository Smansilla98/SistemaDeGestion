@extends('layouts.app')

@section('title', 'Editar emisión · Conur TV')

@section('content')
@include('community._head', ['icon' => 'bi-pencil-square', 'title' => 'Editar emisión',
    'subtitle' => 'Si cambia el operador o el horario, se avisa a quienes corresponde según los disparadores.',
    'actions' => '<a class="btn btn-outline-light btn-sm" href="'.route('radio.index', ['desde' => $slot->starts_at->toDateString()]).'"><i class="bi bi-arrow-left"></i> Volver a la grilla</a>'])

@if($errors->has('conflictos'))
    <div class="alert alert-danger">
        <strong>No se puede guardar, hay cruces:</strong>
        <ul class="mb-0">@foreach($errors->get('conflictos') as $m)<li>{{ $m }}</li>@endforeach</ul>
    </div>
@endif

<div class="card"><div class="card-body">
<form method="POST" action="{{ route('radio.slots.update', $slot) }}">@csrf @method('PUT')
    <div class="row g-2">
        <div class="col-md-4">
            <label class="form-label small">Programa</label>
            <select name="radio_program_id" class="form-select" required>
                @foreach($programas as $p)
                    <option value="{{ $p->id }}" @selected(old('radio_program_id', $slot->radio_program_id) == $p->id)>{{ $p->name }} ({{ $p->duration_minutes }} min)</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-2"><label class="form-label small">Fecha</label>
            <input type="date" name="date" class="form-control" required value="{{ old('date', $slot->starts_at->toDateString()) }}"></div>
        <div class="col-md-2"><label class="form-label small">Inicio</label>
            <input type="time" name="time" class="form-control" required value="{{ old('time', $slot->starts_at->format('H:i')) }}"></div>
        <div class="col-md-4">
            <label class="form-label small">Operadores</label>
            @php $elegidos = collect(old('operator_ids', $slot->operators->pluck('id')->all()))->map(fn ($v) => (int) $v)->all(); @endphp
            <select name="operator_ids[]" class="form-select" multiple required size="4">
                @foreach($operadores as $op)
                    <option value="{{ $op->id }}" @selected(in_array($op->id, $elegidos, true))>{{ $op->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-12"><label class="form-label small">Notas</label>
            <input name="notes" class="form-control" maxlength="500" value="{{ old('notes', $slot->notes) }}"></div>
    </div>

    <h6 class="mt-4 mb-2">Avisos de esta emisión</h6>
    <p class="small text-muted mb-2">Vienen precargados desde la configuración del local. Cambiarlos acá vale sólo para esta emisión.</p>
    @include('radio._disparadores', ['valores' => old('triggers', $disparadores)])

    <div class="d-flex justify-content-end gap-2 mt-3">
        <button class="btn btn-primary">Guardar cambios</button>
    </div>
</form>
</div></div>
@endsection
