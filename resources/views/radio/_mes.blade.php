{{-- Calendario mensual de Conur TV: emisiones y la agenda general del espacio en el mismo día. --}}
@php
    $inicio = $desde->startOfWeek();
    $fin = $hasta->endOfWeek()->startOfDay();
    $hoy = today()->toDateString();
    $maximo = 4;
    $semanaUrl = fn ($dia) => route('radio.index', array_filter(['desde' => $dia, 'operador' => $operadorFiltro?->id]));
@endphp
<div class="card radio-mes mb-3">
    <div class="table-responsive">
        <table class="table table-bordered mb-0 radio-mes__grilla">
            <thead>
                <tr>@foreach(['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'] as $d)<th class="text-center small text-uppercase">{{ $d }}</th>@endforeach</tr>
            </thead>
            <tbody>
            @for($semana = $inicio; $semana->lte($fin); $semana = $semana->addWeek())
                <tr>
                @for($i = 0; $i < 7; $i++)
                    @php
                        $dia = $semana->addDays($i);
                        $clave = $dia->toDateString();
                        $dentroDelMes = $dia->month === $desde->month;
                        $items = $calendario->get($clave, collect());
                    @endphp
                    <td class="radio-mes__dia {{ $dentroDelMes ? '' : 'is-out' }} {{ $clave === $hoy ? 'is-today' : '' }}">
                        <div class="radio-mes__numero">{{ $dia->day }}</div>
                        @foreach($items->take($maximo) as $it)
                            @php $tag = $it['url'] ? 'a' : 'div'; @endphp
                            <{{ $tag }} @if($it['url']) href="{{ $it['url'] }}" @endif
                                class="radio-chip radio-chip--{{ \Illuminate\Support\Str::slug($it['type']) }} {{ $it['cancelled'] ? 'is-cancelled' : '' }}"
                                title="{{ $it['kind'] }}: {{ $it['title'] }}{{ $it['time'] ? ' · '.$it['time'] : '' }}{{ $it['detail'] ? ' · '.$it['detail'] : '' }}">
                                @if($it['time'])<span class="radio-chip__hora">{{ $it['time'] }}</span>@endif
                                {{ \Illuminate\Support\Str::limit($it['title'], 24) }}
                            </{{ $tag }}>
                        @endforeach
                        @if($items->count() > $maximo)
                            <a class="radio-mes__mas" href="{{ $semanaUrl($clave) }}">+{{ $items->count() - $maximo }} más</a>
                        @endif
                        <a class="radio-mes__semana" href="{{ $semanaUrl($clave) }}" aria-label="Ver la semana del {{ $dia->format('d/m') }} en la grilla"></a>
                    </td>
                @endfor
                </tr>
            @endfor
            </tbody>
        </table>
    </div>
</div>
<p class="small text-muted mb-4">
    Emisiones de Conur TV junto con talleres, eventos, etapas, actividades, entregas y avisos del espacio.
    Tocá un día para verlo en la grilla. Con un operador elegido sólo se ven sus emisiones.
</p>

@push('styles')
<style>
.radio-mes__grilla { table-layout: fixed; width: 100%; }
.radio-mes__grilla th { background: var(--ds-canvas); color: var(--ds-ink-muted); font-size: var(--ds-text-xs); }
.radio-mes__dia { position: relative; vertical-align: top !important; height: 118px; padding: 6px !important; overflow: hidden; }
.radio-mes__dia.is-out { background: var(--ds-canvas); color: var(--ds-ink-faint); }
.radio-mes__dia.is-today { box-shadow: inset 0 0 0 2px var(--ds-brand); }
.radio-mes__numero { font-weight: 700; font-size: var(--ds-text-sm); color: var(--ds-ink); margin-bottom: 2px; }
.radio-mes__semana { position: absolute; inset: 0; }
.radio-mes__mas { position: relative; z-index: 1; display: block; font-size: var(--ds-text-xs); margin-top: 3px; }
.radio-chip { position: relative; z-index: 1; display: block; font-size: .72rem; line-height: 1.25; margin-top: 3px; padding: 2px 5px;
    border-radius: var(--ds-radius-sm); border-left: 3px solid var(--ds-ink-faint); background: var(--ds-canvas); color: var(--ds-ink);
    text-decoration: none; overflow: hidden; white-space: nowrap; text-overflow: ellipsis; }
a.radio-chip:hover { background: var(--ds-border); }
.radio-chip--emision { background: var(--ds-brand); border-left-color: var(--ds-brand-strong); color: #fff; }
.radio-chip--evento { border-left-color: var(--ds-ink); }
.radio-chip--etapa { border-left-color: var(--ds-ink-muted); }
.radio-chip--clase { border-left-color: var(--ds-info); }
.radio-chip--aviso { background: var(--ds-warning-soft); border-left-color: var(--ds-warning); }
.radio-chip--entrega { background: var(--ds-success-soft); border-left-color: var(--ds-success); }
.radio-chip.is-cancelled { text-decoration: line-through; opacity: .55; }
.radio-chip__hora { font-weight: 700; }
@media (max-width: 767.98px) {
    .radio-mes__dia { height: 60px; padding: 3px !important; }
    .radio-chip { display: inline-block; width: 8px; height: 8px; padding: 0; margin: 1px; border: 0; border-radius: 50%; font-size: 0; }
    .radio-chip__hora, .radio-mes__mas { display: none; }
}
</style>
@endpush
