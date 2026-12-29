@extends('layouts.app')

@section('title', '¿Dónde está todo?')

@php use App\Support\NavegacionPatuka; @endphp

@section('content')
@include('community._head', ['icon' => 'bi-signpost-2', 'title' => '¿Dónde está todo?',
    'subtitle' => 'Qué hay en cada parte del sistema, para qué sirve y cómo llegar. Lo que no ves es porque tu cuenta no tiene ese permiso.'])

<div class="card mb-4"><div class="card-header"><h5 class="mb-0">Cómo encontrar lo que necesitás</h5></div>
    <ul class="list-group list-group-flush">
        @foreach(array_filter(NavegacionPatuka::TAREAS, fn ($t) => NavegacionPatuka::puedeAbrir(auth()->user(), $t['ruta'])) as $t)
            <li class="list-group-item d-flex flex-wrap justify-content-between gap-2">
                <span class="fw-semibold">{{ $t['pregunta'] }}?</span>
                <span class="text-muted">{{ $t['donde'] }}</span>
            </li>
        @endforeach
    </ul>
</div>

@foreach(NavegacionPatuka::porGrupo(auth()->user()) as $grupo => $items)
<section class="mb-4" aria-labelledby="g-{{ Str::slug($grupo) }}">
    <h2 id="g-{{ Str::slug($grupo) }}" class="h5 mb-1">{{ $grupo }}</h2>
    <p class="text-muted small mb-2">{{ NavegacionPatuka::GRUPOS[$grupo] }}</p>
    <div class="row g-3">
        @foreach($items as $item)
            <div class="col-md-6 col-xl-4">
                <a href="{{ route($item['ruta']) }}" class="card h-100 text-decoration-none">
                    <div class="card-body">
                        <div class="fw-semibold">{{ $item['nombre'] }}</div>
                        <div class="small text-muted mt-1">{{ $item['descripcion'] }}</div>
                    </div>
                </a>
            </div>
        @endforeach
    </div>
</section>
@endforeach
@endsection
