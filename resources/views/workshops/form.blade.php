@extends('layouts.app')

@section('title', $workshop->exists ? 'Editar taller' : 'Nuevo taller')

@section('content')
@include('community._head', ['icon' => 'bi-easel', 'title' => $workshop->exists ? 'Editar: '.$workshop->name : 'Nuevo taller',
    'back' => $workshop->exists ? route('workshops.show', $workshop) : route('workshops.index')])

<form method="POST" action="{{ $workshop->exists ? route('workshops.update', $workshop) : route('workshops.store') }}">
    @csrf
    @if($workshop->exists) @method('PUT') @endif
    <div class="card mb-4"><div class="card-body row g-3">
        <div class="col-md-8"><label class="form-label" for="ws-name">Nombre</label><input id="ws-name" name="name" class="form-control" required value="{{ old('name', $workshop->name) }}"></div>
        <div class="col-md-4"><label class="form-label" for="ws-status">Estado</label>
            <select id="ws-status" name="status" class="form-select">@foreach(\App\Models\Workshop::STATUSES as $k => $l)<option value="{{ $k }}" @selected(old('status', $workshop->status) === $k)>{{ $l }}</option>@endforeach</select></div>
        <div class="col-12"><label class="form-label" for="ws-description">Descripción</label><textarea id="ws-description" name="description" rows="3" class="form-control">{{ old('description', $workshop->description) }}</textarea></div>
        @php $teacherSel = old('teacher', $workshop->teacher_contact_id ? 'c:'.$workshop->teacher_contact_id : ''); @endphp
        <div class="col-md-6"><label class="form-label" for="ws-teacher">Profe / responsable</label>
            <select id="ws-teacher" name="teacher" class="form-select" data-new-teacher-toggle>
                <option value="">Sin asignar</option>
                @foreach($teachers as $t)<option value="{{ $t['value'] }}" @selected($teacherSel === $t['value'])>{{ $t['label'] }} — {{ $t['hint'] }}</option>@endforeach
                <option value="new" @selected($teacherSel === 'new')>+ Agregar profe nuevo…</option>
            </select>
            <div class="form-text">Profes y artistas de Contactos y cuentas con rol Profesor o Artista. Si tiene cuenta, ve sus talleres y toma asistencia.</div>
            @error('teacher')<div class="text-danger small">{{ $message }}</div>@enderror</div>
        <div class="col-12" id="ws-new-teacher" @if($teacherSel !== 'new') hidden @endif>
            <div class="border rounded p-3">
                <p class="fw-semibold mb-2">Profe nuevo</p>
                <div class="row g-2">
                    <div class="col-md-5"><label class="form-label" for="ws-nt-name">Nombre y apellido</label><input id="ws-nt-name" name="new_teacher_name" class="form-control" maxlength="255" value="{{ old('new_teacher_name') }}">
                        @error('new_teacher_name')<div class="text-danger small">{{ $message }}</div>@enderror</div>
                    <div class="col-md-4"><label class="form-label" for="ws-nt-email">Email</label><input id="ws-nt-email" type="email" name="new_teacher_email" class="form-control" maxlength="255" value="{{ old('new_teacher_email') }}" placeholder="Opcional"></div>
                    <div class="col-md-3"><label class="form-label" for="ws-nt-phone">Teléfono</label><input id="ws-nt-phone" name="new_teacher_phone" class="form-control" maxlength="40" value="{{ old('new_teacher_phone') }}" placeholder="Opcional"></div>
                </div>
                <div class="form-text">Queda en Contactos como profe. Si ya hay alguien con ese email o teléfono, se usa esa ficha en lugar de crear otra.</div>
            </div>
        </div>
        <div class="col-md-6"><label class="form-label" for="ws-room">Lugar / sala</label><input id="ws-room" name="room" class="form-control" value="{{ old('room', $workshop->room) }}"></div>
        <div class="col-md-3"><label class="form-label" for="ws-capacity">Cupo</label><input id="ws-capacity" type="number" min="1" name="capacity" class="form-control" value="{{ old('capacity', $workshop->capacity) }}" placeholder="Sin límite"></div>
        <div class="col-md-3"><label class="form-label" for="ws-min_students">Mínimo de alumnos</label><input id="ws-min_students" type="number" min="1" name="min_students" class="form-control" value="{{ old('min_students', $workshop->min_students) }}" placeholder="Ej. 5"><div class="form-text">Por debajo de este número el docente no dicta.</div></div>
        @php
            $months = $workshop->months();
            $aligned = $months !== null && $workshop->starts_on->copy()->addMonthsNoOverflow($months)->subDay()->isSameDay($workshop->ends_on);
            $durationSel = (string) old('duration', $workshop->ends_on === null ? '' : ($aligned && $months <= 12 ? $months : 'fechas'));
        @endphp
        <div class="col-12"><hr class="my-1"><h2 class="h6 mb-0">Duración y cuota</h2></div>
        <div class="col-md-4"><label class="form-label" for="ws-starts_on">Empieza</label><input id="ws-starts_on" type="date" name="starts_on" class="form-control" value="{{ old('starts_on', $workshop->starts_on?->toDateString()) }}">
            @error('starts_on')<div class="text-danger small">{{ $message }}</div>@enderror</div>
        <div class="col-md-4"><label class="form-label" for="ws-duration">Cuánto dura</label>
            <select id="ws-duration" name="duration" class="form-select">
                <option value="" @selected($durationSel === '')>Sin fecha de fin</option>
                @foreach(range(1, 12) as $n)<option value="{{ $n }}" @selected($durationSel === (string) $n)>{{ $n === 1 ? '1 mes' : ($n === 12 ? '12 meses (anual)' : $n.' meses') }}</option>@endforeach
                <option value="fechas" @selected($durationSel === 'fechas')>Otra: pongo la fecha de fin</option>
            </select>
            @error('duration')<div class="text-danger small">{{ $message }}</div>@enderror</div>
        <div class="col-md-4"><label class="form-label" for="ws-ends_on">Termina</label><input id="ws-ends_on" type="date" name="ends_on" class="form-control" value="{{ old('ends_on', $workshop->ends_on?->toDateString()) }}">
            @error('ends_on')<div class="text-danger small">{{ $message }}</div>@enderror</div>
        <div class="col-md-4"><label class="form-label" for="ws-fee_type">Cómo se cobra</label>
            <select id="ws-fee_type" name="fee_type" class="form-select">@foreach(\App\Models\Workshop::FEE_TYPES as $k => $l)<option value="{{ $k }}" @selected(old('fee_type', $workshop->fee_type) === $k)>{{ $l }}</option>@endforeach</select></div>
        <div class="col-md-4"><label class="form-label" for="ws-fee"><span id="ws-fee-label">Cuota</span> ($)</label><input id="ws-fee" name="fee" inputmode="decimal" class="form-control" value="{{ old('fee', $workshop->fee_cents ? number_format($workshop->fee_cents / 100, 2, ',', '.') : '') }}" placeholder="0">
            <div class="form-text" id="ws-fee-hint" aria-live="polite"></div></div>
        <div class="col-md-4" id="ws-billing"><label class="form-label" for="ws-billing_from">Llevar la cuenta desde</label><input id="ws-billing_from" type="date" name="billing_from" class="form-control" value="{{ old('billing_from', $workshop->billing_from?->toDateString()) }}">
            <div class="form-text">Opcional. Las cuotas y los pagos anteriores a esa fecha no se cuentan.</div></div>
        @if($workshop->exists && $workshop->fee_cents > 0)
        <div class="col-12"><div class="form-check"><input type="checkbox" class="form-check-input" id="ws-fee_fix" name="fee_fix" value="1" @checked(old('fee_fix'))>
            <label class="form-check-label" for="ws-fee_fix">El importe anterior estaba mal cargado: corregir también las cuotas pasadas</label></div>
            <div class="form-text">Sin marcar, un importe nuevo vale para las cuotas que empiecen desde hoy.</div></div>
        @endif
        <div class="col-md-6"><label class="form-label" for="ws-activity_category_id">Categoría</label>
            <select id="ws-activity_category_id" name="activity_category_id" class="form-select"><option value="">Sin categoría</option>
                @foreach($categories as $c)<option value="{{ $c->id }}" @selected((int) old('activity_category_id', $workshop->activity_category_id) === $c->id)>{{ $c->name }}</option>@endforeach
            </select>
            <div class="form-text">Se administran desde Agenda → Categorías.</div></div>
        @if($rules->isNotEmpty())
        <div class="col-md-6"><label class="form-label" for="ws-distribution_rule_id">Reparto de lo recaudado</label>
            <select id="ws-distribution_rule_id" name="distribution_rule_id" class="form-select"><option value="">Sin regla</option>
                @foreach($rules as $r)<option value="{{ $r->id }}" @selected((int) old('distribution_rule_id', $workshop->distribution_rule_id) === $r->id)>{{ $r->name }} — {{ $r->summary() }}</option>@endforeach
            </select></div>
        @endif
    </div></div>

    <div class="card mb-4">
        <div class="card-header"><h5 class="mb-0">Horarios semanales</h5></div>
        <div class="card-body">
            @php $rows = $schedules->map(fn ($s) => ['weekday' => $s->weekday, 'start_time' => substr($s->start_time, 0, 5), 'end_time' => substr($s->end_time, 0, 5)])->values()->all(); @endphp
            @for($i = 0; $i < max(3, count($rows) + 1); $i++)
            <div class="row g-2 mb-2">
                <div class="col-5"><select name="schedules[{{ $i }}][weekday]" aria-label="Día, horario {{ $i + 1 }}" class="form-select"><option value="">Día</option>
                    @foreach(\App\Models\WorkshopSchedule::WEEKDAYS as $n => $d)<option value="{{ $n }}" @selected(($rows[$i]['weekday'] ?? null) === $n)>{{ $d }}</option>@endforeach</select></div>
                <div class="col-3"><input type="time" name="schedules[{{ $i }}][start_time]" aria-label="Desde, horario {{ $i + 1 }}" class="form-control" value="{{ $rows[$i]['start_time'] ?? '' }}"></div>
                <div class="col-3"><input type="time" name="schedules[{{ $i }}][end_time]" aria-label="Hasta, horario {{ $i + 1 }}" class="form-control" value="{{ $rows[$i]['end_time'] ?? '' }}"></div>
            </div>
            @endfor
            <div class="form-text">Cambiar un horario no borra las clases ya creadas ni su asistencia.</div>
        </div>
    </div>
    <button class="btn btn-primary">Guardar</button>
</form>
<script>
(() => {
    const sel = document.querySelector('[data-new-teacher-toggle]');
    const box = document.getElementById('ws-new-teacher');
    if (!sel || !box) return;
    const sync = () => {
        const nuevo = sel.value === 'new';
        box.hidden = !nuevo;
        box.querySelector('#ws-nt-name').required = nuevo;
        if (nuevo) box.querySelector('#ws-nt-name').focus();
    };
    sel.addEventListener('change', sync);
})();
(() => {
    const el = (id) => document.getElementById(id);
    const desde = el('ws-starts_on'), dura = el('ws-duration'), hasta = el('ws-ends_on'), tipo = el('ws-fee_type'), cuota = el('ws-fee');
    const iso = (d) => d.toISOString().slice(0, 10);
    // Mismo cálculo que el servidor: suma meses sin pasarse de fin de mes y resta un día.
    const fin = (texto, meses) => {
        const [a, m, d] = texto.split('-').map(Number);
        const ultimo = new Date(Date.UTC(a, m - 1 + meses + 1, 0)).getUTCDate();
        const f = new Date(Date.UTC(a, m - 1 + meses, Math.min(d, ultimo)));
        f.setUTCDate(f.getUTCDate() - 1);
        return iso(f);
    };
    const importe = () => {
        const t = cuota.value.trim();
        return Number(t.includes(',') || /^\d{1,3}(\.\d{3})+$/.test(t) ? t.replaceAll('.', '').replace(',', '.') : t) || 0;
    };
    const sync = () => {
        const meses = Number(dura.value) || 0;
        hasta.readOnly = dura.value !== 'fechas';
        if (dura.value === '') hasta.value = '';
        else if (meses) hasta.value = desde.value ? fin(desde.value, meses) : '';
        desde.required = dura.value !== '' && dura.value !== 'fechas';
        const mensual = tipo.value === 'MENSUAL';
        el('ws-fee-label').textContent = mensual ? 'Cuota por mes' : 'Pago único';
        el('ws-billing').hidden = !mensual;
        const v = importe();
        el('ws-fee-hint').textContent = !v || !meses ? ''
            : mensual ? `${meses} ${meses === 1 ? 'cuota' : 'cuotas'}: ${pesos(v * meses)} en total` : `Equivale a ${pesos(v / meses)} por mes`;
    };
    [desde, dura, tipo].forEach((c) => c.addEventListener('change', sync));
    cuota.addEventListener('input', sync);
    sync();
})();
</script>
@endsection
