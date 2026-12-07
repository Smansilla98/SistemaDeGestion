@extends('layouts.app')

@section('title', 'Conur TV · Programa')

@section('content')
@include('community._head', ['icon' => 'bi-mic', 'title' => $programa->exists ? 'Editar programa' : 'Nuevo programa', 'back' => route('radio.programas.index')])

<div class="card"><div class="card-body">
<form method="POST" action="{{ $accion }}" class="row g-3">@csrf @method($metodo)
    <div class="col-md-6"><label class="form-label">Nombre del programa</label><input name="name" class="form-control" value="{{ old('name', $programa->name) }}" required maxlength="150"></div>
    <div class="col-md-6"><label class="form-label">Conductor</label><input name="host" class="form-control" value="{{ old('host', $programa->host) }}" maxlength="150"></div>
    <div class="col-12"><label class="form-label">Descripción</label><textarea name="description" class="form-control" rows="2">{{ old('description', $programa->description) }}</textarea></div>

    <div class="col-md-3"><label class="form-label">Duración (min)</label><input type="number" name="duration_minutes" class="form-control" min="15" max="360" value="{{ old('duration_minutes', $programa->duration_minutes) }}" required></div>
    <div class="col-md-3"><label class="form-label">Operadores necesarios</label><input type="number" name="operators_needed" class="form-control" min="1" max="5" value="{{ old('operators_needed', $programa->operators_needed) }}" required></div>
    <div class="col-md-3">
        <label class="form-label">Día preferido</label>
        <select name="weekday" class="form-select">
            <option value="">Sin día (se agenda a mano)</option>
            @foreach(\App\Models\RadioProgram::DIAS as $n => $label)
                <option value="{{ $n }}" @selected((string) old('weekday', $programa->weekday) === (string) $n)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-md-3"><label class="form-label">Hora preferida</label><input type="time" name="preferred_start" class="form-control" value="{{ old('preferred_start', substr((string) $programa->preferred_start, 0, 5)) }}"></div>

    <div class="col-md-6">
        <label class="form-label">Operadores que pueden conducirlo</label>
        <select name="operator_ids[]" class="form-select" multiple size="5">
            @foreach($operadores as $op)
                <option value="{{ $op->id }}" @selected(in_array($op->id, array_map('intval', (array) old('operator_ids', $elegidos))))>{{ $op->name }}</option>
            @endforeach
        </select>
        <div class="form-text">Para el generador, se toman en el orden de la lista. Mantené ctrl/cmd para elegir varios.</div>
    </div>
    <div class="col-md-6 d-flex flex-column gap-2 pt-4">
        <div class="form-check"><input class="form-check-input" type="checkbox" name="requires_studio" value="1" id="estudio" @checked(old('requires_studio', $programa->requires_studio))>
            <label class="form-check-label" for="estudio">Se emite desde el estudio del espacio (no puede cruzarse con actividades del espacio)</label></div>
        <div class="form-check"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="activo" @checked(old('is_active', $programa->is_active))>
            <label class="form-check-label" for="activo">Activo (aparece en el tablero y en la generación)</label></div>
        <div><label class="form-label">Color en el tablero</label><input type="color" name="color" class="form-control form-control-color" value="{{ old('color', $programa->color ?? '#1e8081') }}"></div>
    </div>

    <div class="col-12"><button class="btn btn-primary">Guardar programa</button></div>
</form>
</div></div>
@endsection
