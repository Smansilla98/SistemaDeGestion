@extends('layouts.app')

@section('title', 'Preferencias de avisos')

@section('content')
@include('community._head', ['icon' => 'bi-sliders', 'title' => 'Preferencias de avisos', 'back' => route('notifications.index'),
    'subtitle' => 'Elegí qué avisos querés recibir en la app y cuáles también por correo.'])
@if(in_array(auth()->user()->role, ['ADMIN', 'GERENTE', 'SUPERADMIN'], true))
<div class="mb-3"><a href="{{ route('notifications.test') }}" class="btn btn-outline-primary btn-sm"><i class="bi bi-send me-1" aria-hidden="true"></i> Probar notificaciones</a>
    <span class="small text-muted ms-2">Genera un aviso de ejemplo de cada tipo para revisar campana, correo y push.</span></div>
@endif
<form method="POST" action="{{ route('notifications.preferences.save') }}" class="card" style="max-width: 720px">
    @csrf
    <table class="table mb-0 align-middle">
        <thead><tr><th>Tipo de aviso</th><th class="text-center">En la app</th><th class="text-center">Por correo</th></tr></thead>
        <tbody>
        @foreach($categories as $key => $label)
        <tr>
            <td>{{ $label }}</td>
            <td class="text-center"><input type="checkbox" class="form-check-input" name="in_app[{{ $key }}]" value="1" @checked($prefs[$key]['in_app'])></td>
            <td class="text-center"><input type="checkbox" class="form-check-input" name="email[{{ $key }}]" value="1" @checked($prefs[$key]['email'])></td>
        </tr>
        @endforeach
        </tbody>
    </table>
    <div class="card-body"><button class="btn btn-primary">Guardar</button></div>
</form>
@endsection
