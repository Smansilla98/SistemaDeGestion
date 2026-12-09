@extends('layouts.app')

@section('title', 'Conur TV · Operador')

@section('content')
@include('community._head', ['icon' => 'bi-person-badge', 'title' => $operador->name, 'back' => route('radio.operadores.index')])

<div class="row g-4">
    <div class="col-lg-5"><div class="card"><div class="card-body">
        <h6>Datos</h6>
        <form method="POST" action="{{ route('radio.operadores.update', $operador) }}" class="d-grid gap-2">@csrf @method('PUT')
            <input name="name" class="form-control" value="{{ old('name', $operador->name) }}" required maxlength="150">
            <input name="phone" class="form-control" value="{{ old('phone', $operador->phone) }}" maxlength="40" placeholder="Teléfono">
            <div>
                <label class="form-label small">Cuenta de la app</label>
                <select name="user_id" class="form-select">
                    <option value="">Sin cuenta (sólo recibe WhatsApp)</option>
                    @foreach($usuarios as $u)
                        <option value="{{ $u->id }}" @selected(old('user_id', $operador->user_id) == $u->id)>{{ $u->name }} ({{ $u->username }})</option>
                    @endforeach
                </select>
                <div class="form-text">El teléfono se usa para los WhatsApp: con código de área, ej. 11 5555-4444.</div>
            </div>
            <textarea name="notes" class="form-control" rows="2" placeholder="Notas">{{ old('notes', $operador->notes) }}</textarea>
            @if($canPagos)
            <div>
                <label class="form-label small" for="op-tarifa">Tarifa por hora propia</label>
                <input id="op-tarifa" type="number" name="hourly_rate" class="form-control" min="0" step="1"
                    value="{{ old('hourly_rate', $operador->hourly_rate !== null ? (int) $operador->hourly_rate : '') }}"
                    placeholder="Vacío = la del espacio (${{ number_format($tarifaLocal, 0, ',', '.') }})">
            </div>
            @endif
            <div class="form-check"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="act" @checked($operador->is_active)>
                <label class="form-check-label" for="act">Activo</label></div>
            @if($canUpdate)<button class="btn btn-primary">Guardar</button>@endif
        </form>
    </div></div>

    @if($canCuentas)
    <div class="card mt-4"><div class="card-body">
        <h6><i class="bi bi-key"></i> Cuenta de acceso</h6>
        @if($operador->user)
            <p class="small mb-2">Entra como <strong>{{ $operador->user->username }}</strong>
                ({{ \App\Models\User::roleLabels()[$operador->user->role] ?? $operador->user->role }}).</p>
            @if(in_array($operador->user->role, \App\Models\User::RADIO_ROLES, true))
            <form method="POST" action="{{ route('radio.operadores.cuenta.update', $operador) }}" class="d-grid gap-2">@csrf @method('PUT')
                <input type="password" name="password" class="form-control" placeholder="Nueva contraseña (mín. 8)" minlength="8" required autocomplete="new-password">
                <input type="password" name="password_confirmation" class="form-control" placeholder="Repetir contraseña" minlength="8" required autocomplete="new-password">
                <button class="btn btn-outline-primary">Cambiar contraseña</button>
            </form>
            @endif
        @else
            <p class="small text-muted mb-2">Creá su usuario para que vea su panel, sus emisiones, sus horas y sus pagos.</p>
            <form method="POST" action="{{ route('radio.operadores.cuenta.store', $operador) }}" class="d-grid gap-2">@csrf
                <input name="username" class="form-control" placeholder="Usuario" value="{{ old('username') }}" required maxlength="255" autocomplete="off">
                <input type="password" name="password" class="form-control" placeholder="Contraseña (mín. 8)" minlength="8" required autocomplete="new-password">
                <input type="password" name="password_confirmation" class="form-control" placeholder="Repetir contraseña" minlength="8" required autocomplete="new-password">
                @if(count($rolesCuenta) > 1)
                <select name="role" class="form-select" aria-label="Perfil">
                    @foreach($rolesCuenta as $rol)<option value="{{ $rol }}">{{ \App\Models\User::roleLabels()[$rol] }}</option>@endforeach
                </select>
                @else
                <input type="hidden" name="role" value="{{ $rolesCuenta[0] }}">
                @endif
                @if($errors->any())<div class="small text-danger">{{ $errors->first() }}</div>@endif
                <button class="btn btn-primary">Crear cuenta y vincular</button>
            </form>
        @endif
    </div></div>
    @endif
    </div>

    <div class="col-lg-7"><div class="card"><div class="card-body">
        <h6>Disponibilidad semanal</h6>
        <p class="small text-muted">Sin ventanas = disponible siempre. Con ventanas, sólo se agenda dentro de ellas.</p>
        <ul class="list-group mb-3">
            @forelse($operador->availabilities as $v)
                <li class="list-group-item d-flex justify-content-between align-items-center">
                    <span>{{ \App\Models\RadioProgram::DIAS[$v->weekday] }} de {{ substr($v->starts_at, 0, 5) }} a {{ substr($v->ends_at, 0, 5) }}</span>
                    @if($canUpdate)
                    <form method="POST" action="{{ route('radio.operadores.disponibilidad.destroy', [$operador, $v]) }}">@csrf @method('DELETE')
                        <button class="btn btn-sm btn-link text-danger">Quitar</button></form>
                    @endif
                </li>
            @empty
                <li class="list-group-item text-muted">Sin ventanas cargadas.</li>
            @endforelse
        </ul>
        @if($canUpdate)
        <form method="POST" action="{{ route('radio.operadores.disponibilidad.store', $operador) }}" class="row g-2 align-items-end">@csrf
            <div class="col-md-4"><label class="form-label small">Día</label>
                <select name="weekday" class="form-select">@foreach(\App\Models\RadioProgram::DIAS as $n => $label)<option value="{{ $n }}">{{ $label }}</option>@endforeach</select></div>
            <div class="col-md-3"><label class="form-label small">Desde</label><input type="time" name="starts_at" class="form-control" required></div>
            <div class="col-md-3"><label class="form-label small">Hasta</label><input type="time" name="ends_at" class="form-control" required></div>
            <div class="col-md-2"><button class="btn btn-outline-primary w-100">Agregar</button></div>
        </form>
        @endif
    </div></div></div>
</div>
@endsection
