@extends('layouts.app')

@section('title', 'Avisos · Conur TV')

@section('content')
@include('community._head', ['icon' => 'bi-bell', 'title' => 'Avisos a operadores',
    'subtitle' => 'Cada aviso sale por la app (push y bandeja), por WhatsApp (enlace con el mensaje listo), o por ambos. Lo que configurás acá queda precargado en las emisiones nuevas.',
    'actions' => '<a class="btn btn-outline-light btn-sm" href="'.route('radio.index').'"><i class="bi bi-calendar3"></i> Grilla</a>'])

@if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif

<div class="card mb-4"><div class="card-body">
<form method="POST" action="{{ route('radio.configuracion.update') }}">@csrf @method('PUT')
    <div class="row g-2 mb-3">
        <div class="col-md-6">
            <label class="form-label small">Operador general (precarga y envía los WhatsApp)</label>
            <select name="general_user_id" class="form-select" @disabled(! $canUpdate)>
                <option value="">Sin definir</option>
                @foreach($usuarios as $u)
                    <option value="{{ $u->id }}" @selected((int) optional($setting)->general_user_id === (int) $u->id)>{{ $u->name }}</option>
                @endforeach
            </select>
        </div>
    </div>

    @include('radio._disparadores', ['valores' => $disparadores])

    @if($canUpdate)
        <div class="d-flex justify-content-end mt-3"><button class="btn btn-primary">Guardar avisos</button></div>
    @endif
</form>
</div></div>

<div class="small text-muted">
    Recordatorios: 24 h y 1 h antes de cada emisión, con un comando que corre cada 10 minutos. Un mismo aviso nunca se crea dos veces.
    Teléfonos: se normalizan a formato internacional (+54 9…). Sin código de área el enlace de WhatsApp no sirve.
</div>
@endsection
