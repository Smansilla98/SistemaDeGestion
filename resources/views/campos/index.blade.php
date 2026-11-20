@extends('layouts.app')

@section('title', 'Campos personalizados')

@section('content')
<div class="row mb-4">
    <div class="col-12">
        <h1 class="text-white mb-2 page-hero-title"><i class="bi bi-ui-checks"></i> Campos personalizados</h1>
        <p class="text-white-50 mb-0">Agregá datos propios a productos y talleres. Los campos de la plantilla de tu negocio también aparecen acá.</p>
    </div>
</div>

@if(session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
@endif

<div class="row g-4">
    <div class="col-xl-7">
        @foreach($entidades as $clave => $nombre)
            <div class="card mb-4">
                <div class="card-header"><h5 class="mb-0">{{ $nombre }}</h5></div>
                <div class="card-body p-0">
                    <table class="table mb-0">
                        <thead><tr><th>Campo</th><th>Tipo</th><th>Origen</th><th>Estado</th><th></th></tr></thead>
                        <tbody>
                        @forelse(($definiciones[$clave] ?? collect()) as $campo)
                            <tr>
                                <td><strong>{{ $campo->etiqueta }}</strong><div class="small text-muted">{{ $campo->clave }}</div></td>
                                <td>{{ $campo->tipo }}</td>
                                <td>{{ $campo->ambito === 'PLANTILLA' ? 'Plantilla' : 'Propio' }}</td>
                                <td>{!! $campo->activo ? '<span class="badge bg-success">Activo</span>' : '<span class="badge bg-secondary">Desactivado</span>' !!}</td>
                                <td class="text-end">
                                    @if($campo->activo)
                                        <form method="POST" action="{{ route('campos.desactivar', $campo) }}" class="d-inline">
                                            @csrf
                                            <button class="btn btn-sm btn-outline-danger">Desactivar</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-muted">Sin campos todavía.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        @endforeach
    </div>

    <div class="col-xl-5">
        <form method="POST" action="{{ route('campos.store') }}" class="card">
            @csrf
            <div class="card-header"><h5 class="mb-0"><i class="bi bi-plus-circle"></i> Nuevo campo</h5></div>
            <div class="card-body">
                <div class="mb-3">
                    <label class="form-label" for="entidad">Dónde aparece</label>
                    <select class="form-select" id="entidad" name="entidad" required>
                        @foreach($entidades as $clave => $nombre)<option value="{{ $clave }}">{{ $nombre }}</option>@endforeach
                    </select>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-md-6">
                        <label class="form-label" for="etiqueta">Etiqueta</label>
                        <input class="form-control" id="etiqueta" name="etiqueta" required maxlength="120" placeholder="Ej: Talle">
                        @error('etiqueta')<div class="text-danger small">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="clave">Clave interna</label>
                        <input class="form-control" id="clave" name="clave" required pattern="[a-z][a-z0-9_]{0,63}" placeholder="talle">
                        @error('clave')<div class="text-danger small">{{ $message }}</div>@enderror
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="tipo">Tipo</label>
                    <select class="form-select" id="tipo" name="tipo">
                        @foreach($tipos as $t)<option value="{{ $t }}">{{ $t }}</option>@endforeach
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="opciones">Opciones (una por línea, sólo para tipo lista)</label>
                    <textarea class="form-control" id="opciones" name="opciones" rows="3"></textarea>
                    @error('opciones')<div class="text-danger small">{{ $message }}</div>@enderror
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-6"><label class="form-label" for="minimo">Mínimo (número)</label><input class="form-control" id="minimo" name="minimo" type="number" step="any"></div>
                    <div class="col-6"><label class="form-label" for="maximo">Máximo (número)</label><input class="form-control" id="maximo" name="maximo" type="number" step="any"></div>
                </div>
                <div class="form-check mb-3">
                    <input class="form-check-input" type="checkbox" id="requerido" name="requerido" value="1">
                    <label class="form-check-label" for="requerido">Obligatorio</label>
                </div>
                <div class="mb-3">
                    <div class="form-label">Se muestra en</div>
                    @foreach($contextos as $c)
                        <div class="form-check form-check-inline">
                            <input class="form-check-input" type="checkbox" id="ctx_{{ $c }}" name="visible_en[]" value="{{ $c }}" @checked(in_array($c, ['formulario', 'listado'], true))>
                            <label class="form-check-label" for="ctx_{{ $c }}">{{ $c }}</label>
                        </div>
                    @endforeach
                </div>
            </div>
            <div class="card-footer"><button class="btn btn-primary">Guardar campo</button></div>
        </form>
    </div>
</div>
@endsection
