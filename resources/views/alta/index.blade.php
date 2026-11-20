@extends('layouts.auth')

@section('title', 'Alta de la instalación')
@section('subtitle', 'Elegí el tipo de negocio y creá el administrador. Después podés ajustar marca y módulos desde el panel.')
@section('card-width', '720px')

@section('content')
<form method="POST" action="{{ route('alta.store') }}">
    @csrf

    @if(config('app.install_token') !== '')
        <div class="mb-3">
            <label class="form-label" for="token">Token de instalación</label>
            <input class="form-control" type="password" id="token" name="token" required>
            @error('token')<div class="text-danger small">{{ $message }}</div>@enderror
        </div>
    @endif

    <h6 class="mb-2">¿Qué tipo de negocio es?</h6>
    <div class="row g-2 mb-3">
        @foreach($plantillas as $clave => $p)
            <div class="col-md-6">
                <label class="border rounded p-2 d-flex gap-2 align-items-start w-100" style="cursor: pointer;">
                    <input class="form-check-input mt-1" type="radio" name="plantilla" value="{{ $clave }}" @checked(old('plantilla') === $clave) required>
                    <span>
                        <strong class="d-block">{{ $p['nombre'] }}</strong>
                        <span class="small text-muted">{{ $p['descripcion'] }}</span>
                    </span>
                </label>
            </div>
        @endforeach
    </div>
    @error('plantilla')<div class="text-danger small mb-2">{{ $message }}</div>@enderror

    <h6 class="mb-2">Administrador</h6>
    <div class="row g-2">
        <div class="col-md-6">
            <label class="form-label" for="nombre">Nombre</label>
            <input class="form-control" id="nombre" name="nombre" value="{{ old('nombre') }}" required>
            @error('nombre')<div class="text-danger small">{{ $message }}</div>@enderror
        </div>
        <div class="col-md-6">
            <label class="form-label" for="usuario">Usuario</label>
            <input class="form-control" id="usuario" name="usuario" value="{{ old('usuario') }}" required>
            @error('usuario')<div class="text-danger small">{{ $message }}</div>@enderror
        </div>
        <div class="col-md-6">
            <label class="form-label" for="email">Correo</label>
            <input class="form-control" type="email" id="email" name="email" value="{{ old('email') }}" required>
            @error('email')<div class="text-danger small">{{ $message }}</div>@enderror
        </div>
        <div class="col-md-3">
            <label class="form-label" for="clave">Clave</label>
            <input class="form-control" type="password" id="clave" name="clave" required>
            @error('clave')<div class="text-danger small">{{ $message }}</div>@enderror
        </div>
        <div class="col-md-3">
            <label class="form-label" for="clave_confirmation">Repetir clave</label>
            <input class="form-control" type="password" id="clave_confirmation" name="clave_confirmation" required>
        </div>
    </div>

    <button type="submit" class="btn btn-primary w-100 mt-4">Crear la instalación</button>
</form>
@endsection
