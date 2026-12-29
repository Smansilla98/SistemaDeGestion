@extends('layouts.app')

@section('title', $workshop->name)

@php $money = fn ($c) => \App\Services\Finance\ActivityFinanceService::money((int) $c); @endphp

@section('content')
@include('community._head', ['icon' => 'bi-easel', 'title' => $workshop->name, 'back' => route('workshops.index'),
    'subtitle' => ($workshop->teacher?->name ?? 'Sin profe').($workshop->room ? ' · '.$workshop->room : '').' · '.(\App\Models\Workshop::STATUSES[$workshop->status] ?? $workshop->status).' · '.$workshop->feeLabel(),
    'actions' => ($canManage ? '<a href="'.route('workshops.edit', $workshop).'" class="btn btn-outline-light"><i class="bi bi-pencil"></i> Editar</a>' : '')
        .($canFinance ? ' <a href="'.route('finance.activity', ['workshop', $workshop->id]).'" class="btn btn-outline-light"><i class="bi bi-pie-chart"></i> Finanzas</a>' : '')])

@if($absences->isNotEmpty())
<div class="alert alert-warning">
    <strong><i class="bi bi-exclamation-triangle"></i> Para contactar:</strong>
    @foreach($absences as $a)
        {{ $a['contact']->name }} ({{ $a['absences'] }} faltas seguidas)@if($a['contact']->whatsappNumber()) — <a href="https://wa.me/{{ $a['contact']->whatsappNumber() }}" target="_blank" rel="noopener">WhatsApp</a>@endif{{ $loop->last ? '' : ' · ' }}
    @endforeach
</div>
@endif

<div class="row g-4">
    <div class="col-xl-7">
        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between">
                <h5 class="mb-0">Inscripciones</h5>
                <span class="small text-muted">{{ $enrollments->where('status', 'ACTIVA')->count() }}{{ $workshop->capacity ? ' de '.$workshop->capacity : '' }} lugares ocupados</span>
            </div>
            @if($canManage)
            <div class="card-body border-bottom">
                <form method="POST" action="{{ route('workshops.enroll', $workshop) }}" class="row g-2 align-items-end">
                    @csrf
                    <div class="col-md-5"><label class="form-label small">Contacto existente</label>
                        <select name="contact_id" class="form-select" aria-label="Persona"><option value="">— Persona nueva —</option>
                            @foreach($contacts as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select></div>
                    <div class="col-md-4"><label class="form-label small">o nombre nuevo</label><input name="new_name" class="form-control" placeholder="Nombre y apellido"></div>
                    <div class="col-md-3"><label class="form-label small">Teléfono</label><input name="new_phone" class="form-control"></div>
                    <div class="col-12"><button class="btn btn-primary btn-sm"><i class="bi bi-person-plus"></i> Inscribir</button>
                        <span class="small text-muted ms-2">Si no hay cupo queda en lista de espera; al liberarse un lugar pasa sola y se le avisa.</span></div>
                </form>
            </div>
            @endif
            <div class="table-responsive">
                <table class="table mb-0 align-middle">
                    <thead><tr><th>Persona</th><th>Estado</th>@if($workshop->fee_cents > 0)<th>Saldo</th>@endif<th></th></tr></thead>
                    <tbody>
                    @forelse($enrollments as $e)
                    <tr class="{{ $e->status === 'CANCELADA' ? 'text-muted' : '' }}">
                        <td>{{ $e->contact->name }} @if($e->contact->user_id)<i class="bi bi-person-check text-success" title="Tiene cuenta"></i>@endif
                            @if($e->contact->phone)<div class="small text-muted">{{ $e->contact->phone }}</div>@endif</td>
                        <td><span class="badge bg-{{ ['ACTIVA' => 'success', 'EN_ESPERA' => 'warning', 'CANCELADA' => 'secondary', 'FINALIZADA' => 'info'][$e->status] ?? 'secondary' }}">
                            {{ \App\Models\WorkshopEnrollment::LABELS[$e->status] ?? $e->status }}{{ $e->waitlist_position ? ' #'.$e->waitlist_position : '' }}</span></td>
                        @if($workshop->fee_cents > 0)<td>@isset($balances[$e->id]){{ $balances[$e->id]['pending_cents'] > 0 ? 'Debe '.$money($balances[$e->id]['pending_cents']) : 'Al día' }}@if($balances[$e->id]['installments_due'] > 1)<div class="small text-muted">{{ $balances[$e->id]['installments_due'] }} cuotas</div>@endif@endisset</td>@endif
                        <td class="text-end text-nowrap">
                            @if($canManage)
                            <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#enr-edit-{{ $e->id }}" aria-expanded="false" aria-controls="enr-edit-{{ $e->id }}">
                                <i class="bi bi-pencil"></i> Corregir</button>
                            @endif
                            @if($canManage && in_array($e->status, ['ACTIVA', 'EN_ESPERA'], true))
                            <form method="POST" action="{{ route('workshops.enrollments.cancel', [$workshop, $e]) }}" class="d-inline" onsubmit="return confirm('¿Cancelar esta inscripción?')">@csrf
                                <button class="btn btn-sm btn-outline-danger">Cancelar</button></form>
                            @endif
                        </td>
                    </tr>
                    @if($canManage)
                    <tr class="collapse" id="enr-edit-{{ $e->id }}">
                        <td colspan="4" class="bg-light">
                            <form method="POST" action="{{ route('workshops.enrollments.update', [$workshop, $e]) }}" class="row g-2 align-items-end">
                                @csrf @method('PUT')
                                <div class="col-md-4"><label class="form-label small">Nombre</label><input name="name" class="form-control form-control-sm" value="{{ $e->contact->name }}" required maxlength="255"></div>
                                <div class="col-md-3"><label class="form-label small">Teléfono</label><input name="phone" class="form-control form-control-sm" value="{{ $e->contact->phone }}" maxlength="40"></div>
                                <div class="col-md-5"><label class="form-label small">Email</label><input type="email" name="email" class="form-control form-control-sm" value="{{ $e->contact->email }}" maxlength="255"></div>
                                <div class="col-md-3"><label class="form-label small">Estado</label>
                                    <select name="status" class="form-select form-select-sm">
                                        @foreach(\App\Models\WorkshopEnrollment::LABELS as $value => $label)<option value="{{ $value }}" @selected($e->status === $value)>{{ $label }}</option>@endforeach
                                    </select></div>
                                <div class="col-md-3"><label class="form-label small">Fecha de inscripción</label><input type="date" name="enrolled_at" class="form-control form-control-sm" value="{{ $e->enrolled_at?->toDateString() }}"></div>
                                <div class="col-md-6"><label class="form-label small">Nota</label><input name="note" class="form-control form-control-sm" value="{{ $e->note }}" maxlength="255"></div>
                                <div class="col-12 d-flex flex-wrap gap-2 align-items-center">
                                    <button class="btn btn-primary btn-sm"><i class="bi bi-check2"></i> Guardar cambios</button>
                                    <span class="small text-muted">Los datos de la persona se corrigen también en Contactos. El saldo se ajusta desde <a href="{{ route('workshops.edit', $workshop) }}">el arancel</a> o los pagos en Finanzas.</span>
                                </div>
                            </form>
                            <form method="POST" action="{{ route('workshops.enrollments.destroy', [$workshop, $e]) }}" class="mt-2" onsubmit="return confirm('¿Borrar esta inscripción? Usalo sólo si se cargó por error.')">
                                @csrf @method('DELETE')
                                <button class="btn btn-link btn-sm text-danger p-0"><i class="bi bi-trash"></i> Borrar inscripción (cargada por error)</button>
                            </form>
                        </td>
                    </tr>
                    @endif
                    @empty
                    <tr><td colspan="4" class="text-center text-muted py-4">Sin inscripciones todavía.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h5 class="mb-0">Evaluaciones</h5></div>
            @if($canAttend)
            <div class="card-body border-bottom">
                <form method="POST" action="{{ route('workshops.evaluations.store', $workshop) }}" class="row g-2">
                    @csrf
                    <div class="col-md-4"><select name="contact_id" class="form-select" aria-label="Alumno/a" required><option value="">Alumno/a</option>
                        @foreach($enrollments->where('status', 'ACTIVA') as $e)<option value="{{ $e->contact_id }}">{{ $e->contact->name }}</option>@endforeach</select></div>
                    <div class="col-md-4"><input name="title" class="form-control" placeholder="Instancia (ej. Muestra final)" required></div>
                    <div class="col-md-2"><input name="grade" class="form-control" placeholder="Nota"></div>
                    <div class="col-md-2"><input type="date" name="evaluated_on" aria-label="Fecha" class="form-control" value="{{ today()->toDateString() }}" required></div>
                    <div class="col-md-10"><input name="comment" class="form-control" placeholder="Devolución (opcional)"></div>
                    <div class="col-md-2"><button class="btn btn-primary w-100">Guardar</button></div>
                </form>
            </div>
            @endif
            <ul class="list-group list-group-flush">
                @forelse($evaluations as $ev)
                <li class="list-group-item">
                    <div class="d-flex justify-content-between align-items-start gap-2">
                        <div><strong>{{ $ev->contact->name }}</strong> — {{ $ev->title }} @if($ev->grade)<span class="badge bg-primary">{{ $ev->grade }}</span>@endif
                            <span class="small text-muted">{{ $ev->evaluated_on->format('d/m/Y') }}</span>@if($ev->comment)<div class="small">{{ $ev->comment }}</div>@endif</div>
                        @if($canAttend)
                        <button type="button" class="btn btn-sm btn-outline-secondary flex-shrink-0" data-bs-toggle="collapse" data-bs-target="#ev-edit-{{ $ev->id }}" aria-expanded="false" aria-controls="ev-edit-{{ $ev->id }}"><i class="bi bi-pencil"></i> Corregir</button>
                        @endif
                    </div>
                    @if($canAttend)
                    <div class="collapse mt-2" id="ev-edit-{{ $ev->id }}">
                        <form method="POST" action="{{ route('workshops.evaluations.update', [$workshop, $ev]) }}" class="row g-2">
                            @csrf @method('PUT')
                            <div class="col-md-5"><input name="title" class="form-control form-control-sm" value="{{ $ev->title }}" required maxlength="255" aria-label="Instancia"></div>
                            <div class="col-md-3"><input name="grade" class="form-control form-control-sm" value="{{ $ev->grade }}" maxlength="30" placeholder="Nota" aria-label="Nota"></div>
                            <div class="col-md-4"><input type="date" name="evaluated_on" class="form-control form-control-sm" value="{{ $ev->evaluated_on->toDateString() }}" required aria-label="Fecha"></div>
                            <div class="col-12"><input name="comment" class="form-control form-control-sm" value="{{ $ev->comment }}" maxlength="2000" placeholder="Devolución (opcional)" aria-label="Devolución"></div>
                            <div class="col-12 d-flex gap-2"><button class="btn btn-primary btn-sm"><i class="bi bi-check2"></i> Guardar</button></div>
                        </form>
                        <form method="POST" action="{{ route('workshops.evaluations.destroy', [$workshop, $ev]) }}" class="mt-1" onsubmit="return confirm('¿Borrar esta evaluación?')">
                            @csrf @method('DELETE')
                            <button class="btn btn-link btn-sm text-danger p-0"><i class="bi bi-trash"></i> Borrar evaluación</button>
                        </form>
                    </div>
                    @endif
                </li>
                @empty
                <li class="list-group-item text-muted">Sin evaluaciones.</li>
                @endforelse
            </ul>
        </div>
    </div>

    <div class="col-xl-5">
        <div class="card">
            <div class="card-header"><h5 class="mb-0">Clases</h5>
                <div class="small text-muted">@foreach($workshop->schedules as $s){{ $s->label() }}{{ $loop->last ? '' : ' · ' }}@endforeach</div></div>
            @if($canManage)
            <div class="card-body border-bottom">
                <form method="POST" action="{{ route('workshops.sessions.generate', $workshop) }}" class="row g-2 align-items-end">
                    @csrf
                    <div class="col-5"><label class="form-label small">Desde</label><input type="date" name="from" class="form-control form-control-sm" value="{{ today()->toDateString() }}"></div>
                    <div class="col-5"><label class="form-label small">Hasta</label><input type="date" name="to" class="form-control form-control-sm" value="{{ today()->addWeeks(8)->toDateString() }}"></div>
                    <div class="col-2"><button class="btn btn-sm btn-primary w-100" title="Crear clases">+</button></div>
                </form>
            </div>
            @endif
            <ul class="list-group list-group-flush">
                @forelse($sessions as $s)
                <li class="list-group-item">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <strong class="{{ $s->status === 'CANCELADA' ? 'text-decoration-line-through text-muted' : '' }}">{{ $s->date->locale('es')->translatedFormat('D d/m') }} {{ substr($s->start_time, 0, 5) }}</strong>
                            @if($s->status === 'REPROGRAMADA')<span class="badge bg-info">Reprogramada{{ $s->original_date ? ' (era '.$s->original_date->format('d/m').')' : '' }}</span>@endif
                            @if($s->status === 'CANCELADA')<span class="badge bg-secondary">Suspendida</span>@endif
                            @if($s->present_count)<span class="small text-muted">· {{ $s->present_count }} presentes</span>@endif
                        </div>
                        <div class="d-flex gap-1">
                            @if($canAttend && $s->status !== 'CANCELADA')<a href="{{ route('workshops.attendance', [$workshop, $s]) }}" class="btn btn-sm btn-outline-primary" title="Asistencia"><i class="bi bi-check2-square"></i></a>@endif
                            @if($canManage && $s->status !== 'CANCELADA')
                            <button class="btn btn-sm btn-outline-secondary" type="button" data-bs-toggle="collapse" data-bs-target="#s{{ $s->id }}" title="Reprogramar o suspender" aria-label="Reprogramar o suspender"><i class="bi bi-three-dots"></i></button>
                            @elseif($canManage)
                            <form method="POST" action="{{ route('workshops.sessions.update', [$workshop, $s]) }}">@csrf<button name="action" value="reactivate" class="btn btn-sm btn-outline-secondary">Volver a programar</button></form>
                            @endif
                        </div>
                    </div>
                    @if($canManage && $s->status !== 'CANCELADA')
                    <div class="collapse mt-2" id="s{{ $s->id }}">
                        <form method="POST" action="{{ route('workshops.sessions.update', [$workshop, $s]) }}" class="row g-1">
                            @csrf
                            <div class="col-4"><input type="date" name="date" class="form-control form-control-sm" value="{{ $s->date->toDateString() }}"></div>
                            <div class="col-3"><input type="time" name="start_time" class="form-control form-control-sm" value="{{ substr($s->start_time, 0, 5) }}"></div>
                            <div class="col-3"><input type="time" name="end_time" class="form-control form-control-sm" value="{{ substr($s->end_time, 0, 5) }}"></div>
                            <div class="col-12"><input name="note" class="form-control form-control-sm" placeholder="Motivo (se envía en el aviso)"></div>
                            <div class="col-6"><button name="action" value="reschedule" class="btn btn-sm btn-primary w-100">Reprogramar</button></div>
                            <div class="col-6"><button name="action" value="cancel" class="btn btn-sm btn-outline-danger w-100">Suspender</button></div>
                        </form>
                    </div>
                    @endif
                </li>
                @empty
                <li class="list-group-item text-muted">No hay clases en estas semanas. @if($canManage)Con el taller abierto o en curso, las de las próximas {{ \App\Services\Community\WorkshopService::UPCOMING_WEEKS }} semanas se crean solas desde los horarios; para más adelante elegí el rango y tocá <strong>+</strong>.@endif</li>
                @endforelse
            </ul>
        </div>
    </div>
</div>

@if($canAttend)
<div class="card mt-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h5 class="mb-0">Consumo del espacio</h5>
        <a href="{{ route('market.products.index') }}" class="small">Productos y stock</a>
    </div>
    <div class="card-body border-bottom">
        @if($productosEspacio->isEmpty())
            <p class="text-muted mb-0">Todavía no hay productos del espacio ni del bar. Cargalos en <a href="{{ route('market.products.index') }}">Productos y stock</a>.</p>
        @else
        <form method="POST" action="{{ route('workshops.consumos.store', $workshop) }}" class="row g-2">
            @csrf
            <div class="col-md-5"><select name="producto" class="form-select" required aria-label="Producto">
                <option value="">Qué se consumió…</option>
                @foreach($productosEspacio as $p)<option value="{{ $p['key'] }}">{{ $p['origen_label'] }} · {{ $p['nombre'] }} (hay {{ rtrim(rtrim(number_format($p['cantidad'], 3, ',', '.'), '0'), ',') }} {{ $p['unidad'] }})</option>@endforeach
            </select></div>
            <div class="col-md-2"><input type="number" name="quantity" step="0.001" min="0.001" class="form-control" placeholder="Cantidad" required aria-label="Cantidad"></div>
            <div class="col-md-3"><input name="note" class="form-control" placeholder="Nota (opcional)" aria-label="Nota"></div>
            <div class="col-md-2"><button class="btn btn-primary w-100">Registrar</button></div>
        </form>
        @endif
    </div>
    <ul class="list-group list-group-flush">
        @forelse($consumos as $c)
            <li class="list-group-item d-flex justify-content-between small">
                <span>{{ $c['producto'] }} · {{ rtrim(rtrim(number_format($c['cantidad'], 3, ',', '.'), '0'), ',') }} {{ $c['unidad'] }}{{ $c['nota'] ? ' · '.$c['nota'] : '' }}</span>
                <span class="text-muted">{{ $c['fecha']?->format('d/m H:i') }}</span>
            </li>
        @empty
            <li class="list-group-item text-muted small">Sin consumos registrados en este taller.</li>
        @endforelse
    </ul>
</div>
@endif
@if($canDelete)
<div class="card border-danger mt-4">
    <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
            <strong class="text-danger">Eliminar taller</strong>
            <div class="small text-muted">Borra el taller con sus clases y horarios. Sólo si no tiene inscripciones, movimientos de finanzas ni consumos; si ya funcionó, cambiá el estado a Cerrado.</div>
        </div>
        <form method="POST" action="{{ route('workshops.destroy', $workshop) }}" onsubmit="return confirm('¿Eliminar «{{ $workshop->name }}»? No se puede deshacer.')">
            @csrf @method('DELETE')
            <button class="btn btn-outline-danger"><i class="bi bi-trash"></i> Eliminar taller</button>
        </form>
    </div>
</div>
@endif
@endsection
