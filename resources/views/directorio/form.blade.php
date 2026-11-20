@extends('layouts.app')

@section('title', $titulo)

@section('content')
@php $editando = $registro->exists; $url = $editando ? route('directorio.update', [$tipo, $registro->id]) : route('directorio.store', $tipo); @endphp
<h1 class="text-white page-hero-title mb-4"><i class="bi bi-people"></i> {{ $editando ? 'Editar' : 'Nuevo' }} {{ rtrim(strtolower($titulo), 's') }}</h1>

<form method="POST" action="{{ $url }}" class="card">
    @csrf
    @if($editando) @method('PUT') @endif
    <div class="card-body">
        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label" for="name">Nombre</label>
                <input class="form-control @error('name') is-invalid @enderror" id="name" name="name" value="{{ old('name', $registro->name) }}" required>
                @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            @if($tipo === 'proveedores')
                <div class="col-md-6">
                    <label class="form-label" for="contact_name">Persona de contacto</label>
                    <input class="form-control" id="contact_name" name="contact_name" value="{{ old('contact_name', $registro->contact_name) }}">
                </div>
            @endif
            <div class="col-md-4">
                <label class="form-label" for="phone">Teléfono</label>
                <input class="form-control" id="phone" name="phone" value="{{ old('phone', $registro->phone) }}">
            </div>
            <div class="col-md-4">
                <label class="form-label" for="email">Correo</label>
                <input class="form-control @error('email') is-invalid @enderror" type="email" id="email" name="email" value="{{ old('email', $registro->email) }}">
                @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            @if($tipo === 'proveedores')
                <div class="col-md-4">
                    <label class="form-label" for="address">Dirección</label>
                    <input class="form-control" id="address" name="address" value="{{ old('address', $registro->address) }}">
                </div>
                <div class="col-12">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="is_active" name="is_active" value="1" @checked(old('is_active', $registro->is_active ?? true))>
                        <label class="form-check-label" for="is_active">Activo</label>
                    </div>
                </div>
            @endif
            <div class="col-12">
                <label class="form-label" for="notes">Notas</label>
                <textarea class="form-control" id="notes" name="notes" rows="2">{{ old('notes', $registro->notes) }}</textarea>
            </div>
        </div>
        @include('partials.campos-personalizados', ['camposPersonalizados' => $camposPersonalizados, 'valoresCampos' => $valoresCampos])
    </div>
    <div class="card-footer d-flex justify-content-end gap-2">
        <a href="{{ route('directorio.index', $tipo) }}" class="btn btn-secondary">Cancelar</a>
        <button class="btn btn-primary">Guardar</button>
    </div>
</form>
@endsection
