@extends('layouts.app')

@section('title', 'Conur TV · Planilla de programas')

@section('content')
@include('community._head', ['icon' => 'bi-list-ul', 'title' => 'Planilla de programas', 'back' => route('radio.index'),
    'subtitle' => 'Qué se emite, quién lo conduce, cuánto dura y qué necesita. Con día y hora preferidos, el generador lo agenda solo.',
    'actions' => $canCreate ? '<a class="btn btn-primary btn-sm" href="'.route('radio.programas.create').'"><i class="bi bi-plus-lg"></i> Nuevo programa</a>' : null])

<div class="card"><div class="table-responsive">
<table class="table table-hover align-middle mb-0">
    <thead><tr><th>Programa</th><th>Conductor</th><th>Duración</th><th>Operadores</th><th>Día y hora preferidos</th><th>Estudio</th><th>Estado</th><th></th></tr></thead>
    <tbody>
    @forelse($programas as $p)
        <tr class="{{ $p->is_active ? '' : 'text-muted' }}">
            <td class="fw-semibold">
                @if($p->color)<span class="d-inline-block rounded-circle me-1" style="width:10px;height:10px;background:{{ $p->color }}"></span>@endif
                {{ $p->name }}
            </td>
            <td>{{ $p->host ?: '—' }}</td>
            <td>{{ $p->duration_minutes }} min</td>
            <td>{{ $p->operators_needed }} · <span class="small text-muted">{{ $p->operators->pluck('name')->implode(', ') ?: 'sin asignar' }}</span></td>
            <td>{{ $p->weekday ? \App\Models\RadioProgram::DIAS[$p->weekday].' '.substr((string) $p->preferred_start, 0, 5) : 'a mano' }}</td>
            <td>{{ $p->requires_studio ? 'Sí' : 'No' }}</td>
            <td>{!! $p->is_active ? '<span class="badge text-bg-success">Activo</span>' : '<span class="badge text-bg-secondary">Inactivo</span>' !!}</td>
            <td class="text-end text-nowrap">
                @if($canUpdate)<a class="btn btn-sm btn-outline-primary" href="{{ route('radio.programas.edit', $p) }}">Editar</a>@endif
                @if($canDelete)
                <form method="POST" action="{{ route('radio.programas.destroy', $p) }}" class="d-inline" onsubmit="return confirm('¿Eliminar «{{ $p->name }}» de la planilla?')">@csrf @method('DELETE')
                    <button class="btn btn-sm btn-link text-danger">Eliminar</button></form>
                @endif
            </td>
        </tr>
    @empty
        <tr><td colspan="8" class="text-muted text-center py-4">Todavía no hay programas cargados.</td></tr>
    @endforelse
    </tbody>
</table>
</div></div>
@endsection
