@extends('layouts.app')

@section('title', $titulo)

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4">
    <h1 class="text-white page-hero-title mb-0"><i class="bi bi-people"></i> {{ $titulo }}</h1>
    <a href="{{ route('directorio.create', $tipo) }}" class="btn btn-primary"><i class="bi bi-plus-circle"></i> Nuevo</a>
</div>

@if(session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
@endif

<div class="card">
    <div class="card-body p-0">
        <table class="table mb-0">
            <thead><tr><th>Nombre</th><th>Teléfono</th><th>Correo</th><th></th></tr></thead>
            <tbody>
            @forelse($registros as $r)
                <tr>
                    <td>{{ $r->name }}</td>
                    <td>{{ $r->phone }}</td>
                    <td>{{ $r->email }}</td>
                    <td class="text-end">
                        <a href="{{ route('directorio.edit', [$tipo, $r->id]) }}" class="btn btn-sm btn-outline-primary">Editar</a>
                        <form method="POST" action="{{ route('directorio.destroy', [$tipo, $r->id]) }}" class="d-inline" onsubmit="return confirm('¿Eliminar este registro?')">
                            @csrf @method('DELETE')
                            <button class="btn btn-sm btn-outline-danger">Eliminar</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="4" class="text-muted">Todavía no hay registros.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
