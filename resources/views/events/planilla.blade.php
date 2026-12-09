@extends('layouts.app')

@section('title', 'Planilla semanal de eventos')

@section('content')
@php
    $n = 0;
    $nombresDia = config('agenda_planilla.dias');
    $valor = fn ($ev, string $campo) => $ev ? ($campo === 'tipo' ? $ev->category?->name : ($campo === 'time' ? ($ev->time ? substr((string) $ev->time, 0, 5) : '') : $ev->{$campo})) : '';
@endphp
@include('community._head', ['icon' => 'bi-table', 'title' => 'Planilla semanal', 'back' => route('events.index', ['year' => $desde->year, 'month' => $desde->month]),
    'subtitle' => 'La agenda de la semana como en el Excel: una fila por evento. Completá las filas vacías para crear y guardá todo junto.',
    'actions' => '<a class="btn btn-outline-light btn-sm" href="'.route('events.planilla.importar').'"><i class="bi bi-upload"></i> Importar Excel</a>'
        .'<a class="btn btn-outline-light btn-sm" href="'.route('events.planilla.exportar', ['year' => $desde->year, 'month' => $desde->month]).'"><i class="bi bi-file-earmark-excel"></i> Exportar mes</a>'])

<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <a class="btn btn-sm btn-secondary" href="{{ route('events.planilla', ['desde' => $desde->subWeek()->toDateString()]) }}"><i class="bi bi-chevron-left"></i> Semana anterior</a>
    <strong class="text-white">{{ $desde->format('d/m') }} – {{ $hasta->format('d/m/Y') }}</strong>
    <a class="btn btn-sm btn-secondary" href="{{ route('events.planilla', ['desde' => $desde->addWeek()->toDateString()]) }}">Semana siguiente <i class="bi bi-chevron-right"></i></a>
    <a class="btn btn-sm btn-outline-light" href="{{ route('events.planilla', ['desde' => $desde->toDateString(), 'copiar' => 1]) }}" title="Propone los eventos de la semana anterior en los mismos días (no se guardan hasta que toques Guardar)">
        <i class="bi bi-copy"></i> Copiar semana anterior</a>
</div>

@if($copiando)
    <div class="alert alert-info">Se propusieron los eventos de la semana anterior (filas en azul). Revisalos, borrá el nombre de los que no van y guardá.</div>
@endif
@if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

<form method="POST" action="{{ route('events.planilla.guardar') }}" id="planilla-semana">@csrf
<input type="hidden" name="desde" value="{{ $desde->toDateString() }}">

<div class="card">
    <div class="table-responsive planilla-wrap">
        <table class="table table-sm align-middle mb-0 planilla">
            <thead><tr>
                <th class="planilla-dia">Día</th><th>HS</th><th class="planilla-evento">Evento</th><th>Tipo</th><th>Horario</th>
                <th>Responsable</th><th>Sonidista</th><th>Salón</th><th>Entrada</th><th>Flyer</th><th>Conv.</th>
                <th>Redes / contacto</th><th class="planilla-detalle">Detalles</th>
                <th title="Fecha a confirmar">A conf.</th><th title="Cancelar el evento">Canc.</th>
            </tr></thead>
            @foreach($dias as $fecha => $d)
                @php
                    $filas = $d['eventos']->map(fn ($e) => ['ev' => $e, 'id' => $e->id, 'propuesta' => false])
                        ->concat($d['propuestas']->map(fn ($e) => ['ev' => $e, 'id' => null, 'propuesta' => true]))
                        ->push(['ev' => null, 'id' => null, 'propuesta' => false]);
                    $libre = $d['eventos']->isEmpty();
                @endphp
                <tbody data-dia="{{ $fecha }}">
                @foreach($filas as $i => $f)
                    @php $ev = $f['ev']; $k = $n++; @endphp
                    <tr class="{{ $f['propuesta'] ? 'planilla-propuesta' : '' }} {{ $ev === null ? 'planilla-nueva' : '' }}">
                        <td class="planilla-dia">
                            @if($i === 0)
                                <strong>{{ ucfirst(mb_strtolower($nombresDia[$d['fecha']->dayOfWeekIso])) }} {{ $d['fecha']->format('d/m') }}</strong>
                                <div><span class="badge {{ $libre ? 'text-bg-success' : 'text-bg-danger' }}">{{ $libre ? 'Libre' : 'Completo' }}</span></div>
                            @endif
                            <input type="hidden" name="rows[{{ $k }}][date]" value="{{ $fecha }}">
                            @if($f['id'])<input type="hidden" name="rows[{{ $k }}][id]" value="{{ $f['id'] }}">@endif
                        </td>
                        <td><input type="time" name="rows[{{ $k }}][time]" class="form-control form-control-sm" value="{{ $valor($ev, 'time') }}" aria-label="Hora"></td>
                        <td class="planilla-evento"><input name="rows[{{ $k }}][name]" class="form-control form-control-sm" maxlength="255" value="{{ $ev?->name }}" placeholder="{{ $ev ? '' : 'Nuevo evento…' }}" aria-label="Evento"></td>
                        <td><input name="rows[{{ $k }}][tipo]" class="form-control form-control-sm" list="dl-tipos" maxlength="60" value="{{ $valor($ev, 'tipo') }}" aria-label="Tipo de evento"></td>
                        <td><select name="rows[{{ $k }}][time_slot]" class="form-select form-select-sm" aria-label="Horario">
                            <option value="">Según la hora</option>
                            @foreach($listas['franjas'] as $o)<option @selected($ev?->time_slot === $o)>{{ $o }}</option>@endforeach
                        </select></td>
                        <td><input name="rows[{{ $k }}][responsible]" class="form-control form-control-sm" list="dl-responsables" maxlength="150" value="{{ $ev?->responsible }}" aria-label="Responsable"></td>
                        <td><input name="rows[{{ $k }}][sound_tech]" class="form-control form-control-sm" list="dl-sonidistas" maxlength="80" value="{{ $ev?->sound_tech }}" aria-label="Sonidista"></td>
                        <td><input name="rows[{{ $k }}][room_setup]" class="form-control form-control-sm" list="dl-salones" maxlength="40" value="{{ $ev?->room_setup }}" aria-label="Salón / escenario"></td>
                        <td><input name="rows[{{ $k }}][entry]" class="form-control form-control-sm" list="dl-entradas" maxlength="120" value="{{ $ev?->entry }}" aria-label="Entrada"></td>
                        <td><input name="rows[{{ $k }}][flyer]" class="form-control form-control-sm" maxlength="255" value="{{ $ev?->flyer }}" aria-label="Flyer"></td>
                        <td><input type="number" min="0" name="rows[{{ $k }}][expected_attendance]" class="form-control form-control-sm" value="{{ $ev?->expected_attendance }}" aria-label="Convocatoria aproximada"></td>
                        <td><input name="rows[{{ $k }}][contact_info]" class="form-control form-control-sm" maxlength="255" value="{{ $ev?->contact_info }}" aria-label="Redes / contacto"></td>
                        <td class="planilla-detalle"><input name="rows[{{ $k }}][description]" class="form-control form-control-sm" value="{{ $ev?->description }}" aria-label="Detalles"></td>
                        <td class="text-center"><input type="checkbox" class="form-check-input" name="rows[{{ $k }}][to_confirm]" value="1" @checked($ev?->to_confirm) aria-label="A confirmar"></td>
                        <td class="text-center">
                            @if($f['id'])<input type="checkbox" class="form-check-input planilla-cancelar" name="rows[{{ $k }}][cancel]" value="1" aria-label="Cancelar evento">@endif
                        </td>
                    </tr>
                @endforeach
                <tr class="planilla-mas"><td colspan="15">
                    <button type="button" class="btn btn-sm btn-link p-0" data-agregar="{{ $fecha }}"><i class="bi bi-plus"></i> Otra fila el {{ $d['fecha']->format('d/m') }}</button>
                </td></tr>
                </tbody>
            @endforeach
        </table>
    </div>
</div>

<div class="d-flex justify-content-end gap-2 mt-3 planilla-acciones">
    <a href="{{ route('events.index', ['year' => $desde->year, 'month' => $desde->month]) }}" class="btn btn-secondary">Volver al calendario</a>
    <button class="btn btn-primary"><i class="bi bi-save"></i> Guardar semana</button>
</div>
</form>

<datalist id="dl-tipos">@foreach($tipos as $t)<option value="{{ $t }}">@endforeach</datalist>
<datalist id="dl-salones">@foreach($listas['salones'] as $t)<option value="{{ $t }}">@endforeach</datalist>
<datalist id="dl-sonidistas">@foreach($sugerencias['sound_tech'] as $t)<option value="{{ $t }}">@endforeach</datalist>
<datalist id="dl-responsables">@foreach($sugerencias['responsible'] as $t)<option value="{{ $t }}">@endforeach</datalist>
<datalist id="dl-entradas">@foreach($sugerencias['entry'] as $t)<option value="{{ $t }}">@endforeach</datalist>

@push('styles')
<style>
    .planilla { min-width: 1900px; font-size: .85rem; }
    .planilla th { white-space: nowrap; }
    .planilla td { padding: .2rem .25rem; }
    .planilla .planilla-dia { min-width: 110px; position: sticky; left: 0; background: #fff; z-index: 1; }
    .planilla .planilla-evento { min-width: 220px; }
    .planilla .planilla-detalle { min-width: 220px; }
    .planilla td input[type=time] { min-width: 92px; }
    .planilla td input[type=number] { width: 72px; }
    .planilla td [name$="[tipo]"] { min-width: 170px; }
    .planilla td [name$="[time_slot]"] { min-width: 140px; }
    .planilla td [name$="[responsible]"] { min-width: 120px; }
    .planilla td [name$="[sound_tech]"], .planilla td [name$="[room_setup]"] { min-width: 115px; }
    .planilla td [name$="[entry]"], .planilla td [name$="[flyer]"] { min-width: 105px; }
    .planilla td [name$="[contact_info]"] { min-width: 160px; }
    .planilla tbody + tbody { border-top: 2px solid #c9d3dd; }
    .planilla .planilla-nueva input:not(:focus), .planilla .planilla-nueva select:not(:focus) { background: #fafbfc; }
    .planilla .planilla-propuesta td { background: #e8f1ff; }
    .planilla .planilla-mas td { padding: .1rem .5rem .4rem; border-bottom: 0; }
    .planilla tr:has(.planilla-cancelar:checked) td:not(:last-child) { text-decoration: line-through; opacity: .5; }
    .planilla-acciones { position: sticky; bottom: .5rem; }
</style>
@endpush

@push('scripts')
<script>
(() => {
    const form = document.getElementById('planilla-semana');
    let siguiente = {{ $n }};
    form.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-agregar]');
        if (!btn) return;
        const tbody = btn.closest('tbody');
        const nuevas = tbody.querySelectorAll('tr.planilla-nueva');
        const modelo = nuevas[nuevas.length - 1];
        if (!modelo) return;
        const fila = modelo.cloneNode(true);
        const k = siguiente++;
        fila.querySelector('.planilla-dia').querySelectorAll(':scope > strong, :scope > div').forEach((el) => el.remove());
        fila.querySelectorAll('[name]').forEach((el) => {
            el.name = el.name.replace(/rows\[\d+\]/, `rows[${k}]`);
            if (el.type === 'hidden') return;
            if (el.type === 'checkbox') el.checked = false; else el.value = '';
        });
        btn.closest('tr').before(fila);
        fila.querySelector('[name$="[name]"]').focus();
    });
})();
</script>
@endpush
@endsection
