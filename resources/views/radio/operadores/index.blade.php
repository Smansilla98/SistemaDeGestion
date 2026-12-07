@extends('layouts.app')

@section('title', 'Conur TV · Operadores')

@section('content')
@include('community._head', ['icon' => 'bi-people', 'title' => 'Operadores de radio', 'back' => route('radio.index'),
    'subtitle' => 'Quién opera o conduce. Si cargás ventanas de disponibilidad, sólo se los agenda dentro de esos horarios.'])

<div class="row g-4">
    <div class="col-lg-8"><div class="card"><ul class="list-group list-group-flush">
        @forelse($operadores as $op)
            <li class="list-group-item d-flex justify-content-between align-items-center gap-2">
                <div>
                    <a href="{{ route('radio.operadores.edit', $op) }}" class="fw-semibold">{{ $op->name }}</a>
                    @unless($op->is_active)<span class="badge text-bg-secondary ms-1">Inactivo</span>@endunless
                    <div class="small text-muted">
                        {{ $op->phone ?: 'Sin teléfono' }} ·
                        {{ $op->availabilities->isEmpty() ? 'Disponible siempre' : $op->availabilities->count().' ventanas de disponibilidad' }}
                    </div>
                </div>
                @if($canDelete)
                <form method="POST" action="{{ route('radio.operadores.destroy', $op) }}" onsubmit="return confirm('¿Eliminar a {{ $op->name }}?')">@csrf @method('DELETE')
                    <button class="btn btn-sm btn-link text-danger">Eliminar</button></form>
                @endif
            </li>
        @empty
            <li class="list-group-item text-muted text-center py-4">Todavía no hay operadores.</li>
        @endforelse
    </ul></div></div>
    @if($canCreate)
    <div class="col-lg-4"><div class="card"><div class="card-body">
        <h6>Nuevo operador</h6>
        <form method="POST" action="{{ route('radio.operadores.store') }}" class="d-grid gap-2">@csrf
            <input name="name" class="form-control" placeholder="Nombre" required maxlength="150">
            <input name="phone" class="form-control" placeholder="Teléfono" maxlength="40">
            <textarea name="notes" class="form-control" rows="2" placeholder="Notas"></textarea>
            <input type="hidden" name="is_active" value="1">
            <button class="btn btn-primary">Agregar</button>
        </form>
    </div></div></div>
    @endif
</div>
@endsection
