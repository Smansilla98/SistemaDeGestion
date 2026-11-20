@extends('layouts.app')

@section('title', 'Instalación')

@section('content')
@php
    use App\Http\Controllers\Instalacion\InstallationSettingsController as Ajustes;
    // Agrupar conservando la clave de cada campo (groupBy de Collection la pierde).
    $grupos = [];
    foreach ($campos as $clave => $definicion) {
        $grupos[$definicion['grupo']][$clave] = $definicion;
    }
@endphp

<div class="row mb-4">
    <div class="col-12">
        <h1 class="text-white mb-2 page-hero-title">
            <i class="bi bi-sliders"></i> Instalación
        </h1>
        <p class="text-white-50 mb-0">
            Solo visible para superadmin. Marca, paleta, portada, módulos por defecto y datos legales de esta instalación.
            Los campos marcados como fijados por .env no se pueden cambiar desde acá: hay que editar esa variable.
        </p>
    </div>
</div>

@if(session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
@endif
@if($errors->any())
    <div class="alert alert-danger">Revisá los campos marcados en rojo.</div>
@endif

<div class="row g-4">
    <div class="col-xl-8">
        <form method="POST" action="{{ route('instalacion.update') }}" class="card">
            @csrf
            @method('PUT')
            <div class="card-body">
                @foreach($grupos as $grupo => $items)
                    <h5 class="mt-2 mb-3">{{ $grupo }}</h5>
                    <div class="row g-3 mb-3">
                        @foreach($items as $campo => $definicion)
                            @php
                                $nombre = Ajustes::nombreFormulario($campo);
                                $bloqueada = array_key_exists($campo, $bloqueados);
                                $valor = $valores[$campo];
                            @endphp
                            <div class="col-md-{{ $definicion['tipo'] === 'modulos' || $definicion['tipo'] === 'bool' ? '12' : '6' }}">
                                @if($definicion['tipo'] === 'bool')
                                    <div class="form-check form-switch">
                                        <input type="hidden" name="{{ $nombre }}" value="0">
                                        <input class="form-check-input" type="checkbox" role="switch" id="{{ $nombre }}" name="{{ $nombre }}" value="1" @checked($valor) @disabled($bloqueada)>
                                        <label class="form-check-label" for="{{ $nombre }}">{{ $definicion['label'] }}</label>
                                    </div>
                                @elseif($definicion['tipo'] === 'modulos')
                                    <label class="form-label fw-semibold">{{ $definicion['label'] }}</label>
                                    <div class="row g-2">
                                        @foreach($modulos as $clave => $modulo)
                                            <div class="col-md-6">
                                                <label class="border rounded p-2 d-flex gap-2 align-items-start w-100" style="cursor: pointer;">
                                                    <input class="form-check-input mt-1" type="checkbox" name="{{ $nombre }}[]" value="{{ $clave }}" @checked(in_array($clave, (array) $valor, true))>
                                                    <span>
                                                        <strong class="d-block">{{ $modulo['label'] }}</strong>
                                                        <span class="text-muted small">{{ $modulo['description'] }}</span>
                                                    </span>
                                                </label>
                                            </div>
                                        @endforeach
                                    </div>
                                    <div class="form-text">Se aplica a las organizaciones nuevas. Las existentes se administran en el Monitor de módulos.</div>
                                    @error($nombre)<div class="text-danger small">{{ $message }}</div>@enderror
                                @else
                                    <label class="form-label" for="{{ $nombre }}">
                                        {{ $definicion['label'] }}
                                        @if($bloqueada)
                                            <span class="badge bg-secondary ms-1">Fijado por .env ({{ $bloqueados[$campo] }})</span>
                                        @endif
                                    </label>
                                    @if($definicion['tipo'] === 'color')
                                        <input class="form-control form-control-color" type="color" id="{{ $nombre }}" name="{{ $nombre }}" value="{{ $valor }}" @disabled($bloqueada)>
                                    @else
                                        <input class="form-control" type="{{ $definicion['tipo'] === 'email' ? 'email' : 'text' }}" id="{{ $nombre }}" name="{{ $nombre }}" value="{{ $valor }}" @disabled($bloqueada)>
                                    @endif
                                    @error($nombre)<div class="text-danger small">{{ $message }}</div>@enderror
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endforeach
            </div>
            <div class="card-footer">
                <button type="submit" class="btn btn-primary">
                    <i class="bi bi-check2-circle"></i> Guardar ajustes
                </button>
            </div>
        </form>
    </div>

    <div class="col-xl-4">
        <div class="card mb-4">
            <div class="card-header"><h5 class="mb-0"><i class="bi bi-eye"></i> Vista previa</h5></div>
            <div class="card-body">
                <div class="p-3 rounded text-white mb-3" style="background: {{ $valores['brand.palette.primary'] }};">
                    <div class="fw-bold fs-5">{{ $valores['brand.name'] }}</div>
                    <div class="small opacity-75">{{ $valores['brand.tagline'] }}</div>
                    <div class="small opacity-75 mt-1">{{ $valores['brand.modules'] }}</div>
                </div>
                <div class="d-flex gap-2">
                    <span class="badge" style="background: {{ $valores['brand.palette.primary'] }};">Principal</span>
                    <span class="badge" style="background: {{ $valores['brand.palette.secondary'] }};">Secundario</span>
                    <span class="badge" style="background: {{ $valores['brand.palette.accent'] }};">Acento</span>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h5 class="mb-0"><i class="bi bi-clock-history"></i> Últimos cambios</h5></div>
            <div class="card-body">
                @forelse($historial as $entrada)
                    <div class="border-bottom pb-2 mb-2">
                        <div class="small text-muted">{{ $entrada->created_at?->format('d/m/Y H:i') }} · {{ $entrada->user?->name ?? 'Sistema' }}</div>
                        @foreach(array_keys((array) $entrada->new_values) as $campo)
                            <div class="small">{{ $campos[$campo]['label'] ?? $campo }}</div>
                        @endforeach
                    </div>
                @empty
                    <p class="text-muted mb-0">Todavía no hay cambios desde el panel.</p>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection
