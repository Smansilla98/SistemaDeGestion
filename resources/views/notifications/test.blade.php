@extends('layouts.app')

@section('title', 'Probar notificaciones')

@section('content')
@include('community._head', ['icon' => 'bi-bell', 'title' => 'Probar notificaciones', 'back' => route('notifications.preferences'),
    'subtitle' => 'Genera un aviso de ejemplo de cada tipo para revisar la campana, el correo y el push en la app.'])

@if($results)
<div class="card mb-4">
    <div class="card-header"><h5 class="mb-0">Resultado para {{ $recipientName }}</h5></div>
    <div class="table-responsive">
        <table class="table mb-0 align-middle">
            <thead><tr><th>Aviso</th><th class="text-center">Campana</th><th class="text-center">Correo</th><th class="text-center">Push</th><th>Nota</th></tr></thead>
            <tbody>
            @foreach($results as $r)
            <tr>
                <td>{{ $r['label'] }}</td>
                <td class="text-center">@if($r['in_app'])<i class="bi bi-check-circle-fill text-success" aria-label="Enviado"></i>@else<span class="text-muted">—</span>@endif</td>
                <td class="text-center">@if($r['email'])<i class="bi bi-check-circle-fill text-success" aria-label="Enviado"></i>@else<span class="text-muted">—</span>@endif</td>
                <td class="text-center">@if($r['push'] > 0)<span class="badge text-bg-success">{{ $r['push'] }} {{ $r['push'] === 1 ? 'celular' : 'celulares' }}</span>@else<span class="text-muted">—</span>@endif</td>
                <td class="small text-muted">{{ $r['skipped'] }}</td>
            </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    <div class="card-body small text-muted">
        «Push —» en un aviso enviado significa que la persona no tiene la app instalada con la sesión iniciada. Los push salen por la cola: si no llegan en un minuto, revisá que el worker esté corriendo.
    </div>
</div>
@endif

<form method="POST" action="{{ route('notifications.test.send') }}" class="card" style="max-width: 820px">
    @csrf
    <div class="card-body">
        <div class="row g-3 mb-3">
            <div class="col-md-6">
                <label class="form-label" for="nt-user">¿A quién se lo mando?</label>
                <select id="nt-user" name="user_id" class="form-select" required>
                    @foreach($people as $p)
                        <option value="{{ $p->id }}" @selected((int) old('user_id', auth()->id()) === $p->id)>{{ $p->name }}{{ $p->id === auth()->id() ? ' (yo)' : '' }} — {{ \App\Models\User::roleLabels()[$p->role] ?? $p->role }}</option>
                    @endforeach
                </select>
                <div class="form-text">Para ver lo que recibe un rol (profe, mozo, cocina), elegí a alguien con ese rol o probá con tu cuenta.</div>
                @error('user_id')<div class="text-danger small">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-6">
                <div class="form-check mt-md-4">
                    <input class="form-check-input" type="checkbox" name="ignore_preferences" value="1" id="nt-force" @checked(old('ignore_preferences', true))>
                    <label class="form-check-label" for="nt-force">Mandar aunque la persona los tenga apagados</label>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="email" value="1" id="nt-mail" @checked(old('email'))>
                    <label class="form-check-label" for="nt-mail">También por correo</label>
                </div>
            </div>
        </div>

        @error('keys')<div class="alert alert-danger py-2">{{ $message }}</div>@enderror
        @php $checked = old('keys', array_merge(array_keys($catalog['configurables']), array_keys($catalog['operativos']))); @endphp
        <fieldset class="mb-3">
            <legend class="h6">Avisos configurables <span class="text-muted small fw-normal">(los de Preferencias de avisos)</span></legend>
            <div class="row">
                @foreach($catalog['configurables'] as $key => $label)
                <div class="col-md-6"><div class="form-check">
                    <input class="form-check-input" type="checkbox" name="keys[]" value="{{ $key }}" id="nt-{{ $key }}" data-nt-key @checked(in_array($key, $checked, true))>
                    <label class="form-check-label" for="nt-{{ $key }}">{{ $label }}</label>
                </div></div>
                @endforeach
            </div>
        </fieldset>
        <fieldset class="mb-3">
            <legend class="h6">Avisos de la barra <span class="text-muted small fw-normal">(llegan siempre, usan el último pedido y un producto real)</span></legend>
            <div class="row">
                @foreach($catalog['operativos'] as $key => $label)
                <div class="col-md-6"><div class="form-check">
                    <input class="form-check-input" type="checkbox" name="keys[]" value="{{ $key }}" id="nt-{{ Str::slug($key) }}" data-nt-key @checked(in_array($key, $checked, true))>
                    <label class="form-check-label" for="nt-{{ Str::slug($key) }}">{{ $label }}</label>
                </div></div>
                @endforeach
            </div>
        </fieldset>
        <div class="d-flex flex-wrap gap-2">
            <button class="btn btn-primary"><i class="bi bi-send me-1" aria-hidden="true"></i> Generar avisos</button>
            <button type="button" class="btn btn-outline-secondary" data-nt-all="1">Marcar todos</button>
            <button type="button" class="btn btn-outline-secondary" data-nt-all="0">Desmarcar todos</button>
        </div>
        <p class="small text-muted mt-3 mb-0">Cada aviso empieza con «Prueba ·» y lleva el enlace a la pantalla real: al tocarlo en el celular se comprueba también a dónde abre la app.</p>
    </div>
</form>
<script>
document.querySelectorAll('[data-nt-all]').forEach((b) => b.addEventListener('click', () => {
    document.querySelectorAll('[data-nt-key]').forEach((c) => { c.checked = b.dataset.ntAll === '1'; });
}));
</script>
@endsection
