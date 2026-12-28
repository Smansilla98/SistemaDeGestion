@extends('layouts.auth')

@section('title', 'Ingresar')

@section('content')
<form method="POST" action="{{ route('login') }}" id="loginForm">
    @csrf

    <div class="mb-3">
        <label for="username" class="form-label">
            <i class="bi bi-person" aria-hidden="true"></i> Usuario
        </label>
        <input type="text" 
               class="form-control @error('username') is-invalid @enderror" 
               id="username" 
               name="username" 
               value="{{ old('username') }}" 
               placeholder="Tu usuario"
               required 
               autofocus
               autocomplete="username">
        @error('username')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>

    <div class="mb-3">
        <label for="password" class="form-label">
            <i class="bi bi-lock" aria-hidden="true"></i> Contraseña
        </label>
        <input type="password" 
               class="form-control @error('password') is-invalid @enderror" 
               id="password" 
               name="password" 
               placeholder="••••••••"
               required
               autocomplete="current-password">
        @error('password')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>

    <div class="mb-3 form-check">
        <input type="checkbox" class="form-check-input" id="remember" name="remember">
        <label class="form-check-label" for="remember">
            Mantener la sesión iniciada en este equipo
        </label>
    </div>

    <button type="submit" class="btn btn-primary w-100 mb-2">
        <i class="bi bi-box-arrow-in-right" aria-hidden="true"></i> Ingresar
    </button>
</form>

@if(config('auth.registro_publico'))
<div class="text-center mt-2">
    <a href="{{ route('register') }}" class="text-decoration-none" style="color: var(--conurbania-primary);">
        <i class="bi bi-person-plus"></i> Crear cuenta
    </a>
</div>
@endif

@push('scripts')
<script>
document.getElementById('loginForm').addEventListener('submit', function(e) {
    const submitBtn = this.querySelector('button[type="submit"]');
    const originalText = submitBtn.innerHTML;
    
    submitBtn.disabled = true;
    submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Ingresando…';
});
</script>
@endpush
@endsection

