{{-- Ventas de hoy contra el mismo día de la semana pasada, hasta la misma hora. --}}
@php
    $v = $ventasComparadas;
    $plata = fn (float $n) => '$'.number_format($n, 0, ',', '.');
    $tono = fn (?float $p) => $p === null ? 'gray' : ($p >= 0 ? 'green' : 'red');
    $texto = function (?float $p) use ($v) {
        if ($p === null) {
            return 'Sin datos del '.$v['dia_comparado'].' pasado';
        }
        $flecha = $p >= 0 ? '▲' : '▼';

        return $flecha.' '.number_format(abs($p), 1, ',', '.').'% vs. '.$v['dia_comparado'].' pasado';
    };
@endphp
<section class="sg mt4" aria-label="Ventas de hoy comparadas con la semana pasada" data-ventas-comparadas>
    <x-card :href="route('reports.index')" icon="bi-cash-coin" label="Vendido hoy" :value="$plata($v['hoy']['total'])">
        <x-badge :tone="$tono($v['variacion_total'])">{{ $texto($v['variacion_total']) }}</x-badge>
    </x-card>
    <x-card :href="route('reports.index')" icon="bi-receipt-cutoff" label="Ticket promedio" :value="$plata($v['hoy']['promedio'])">
        <x-badge :tone="$tono($v['variacion_promedio'])">{{ $texto($v['variacion_promedio']) }}</x-badge>
    </x-card>
    <x-card :href="route('reports.index')" icon="bi-check2-circle" label="Pedidos cobrados" :value="$v['hoy']['tickets']" :subvalue="'vs. '.$v['semana_pasada']['tickets'].' el '.$v['dia_comparado'].' pasado'">
        <x-badge tone="teal">Hasta las {{ now()->format('H:i') }}</x-badge>
    </x-card>
</section>
