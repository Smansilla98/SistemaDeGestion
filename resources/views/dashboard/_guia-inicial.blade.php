{{-- Configurá tu local en 5 pasos. Se oculta sola al completar todo, o con «Ocultar» (queda en este navegador). --}}
@php
    $hechos = collect($guiaInicial)->where('hecho', true)->count();
    $total = count($guiaInicial);
    $siguiente = collect($guiaInicial)->firstWhere('hecho', false);
@endphp
<section class="card guia-inicial mb-4" data-guia-inicial="{{ auth()->user()->restaurant_id }}" aria-labelledby="guiaInicialTitulo">
    <div class="ch">
        <div>
            <h2 class="ch-t mb-1" id="guiaInicialTitulo"><i class="bi bi-flag" aria-hidden="true"></i> Configurá tu local en {{ $total }} pasos</h2>
            <div class="guia-inicial__avance">
                <div class="progress" role="progressbar" aria-label="Avance de la configuración" aria-valuenow="{{ $hechos }}" aria-valuemin="0" aria-valuemax="{{ $total }}">
                    <div class="progress-bar" style="width: {{ $total ? round($hechos / $total * 100) : 0 }}%"></div>
                </div>
                <span>{{ $hechos }} de {{ $total }} listos</span>
            </div>
        </div>
        <button type="button" class="btn btn-o btn-sm" data-guia-ocultar>Ocultar</button>
    </div>
    <ol class="guia-inicial__pasos">
        @foreach($guiaInicial as $i => $paso)
            <li class="{{ $paso['hecho'] ? 'is-hecho' : '' }} {{ $siguiente && $siguiente['clave'] === $paso['clave'] ? 'is-siguiente' : '' }}">
                <span class="guia-inicial__num" aria-hidden="true">
                    @if($paso['hecho'])<i class="bi bi-check-lg"></i>@else{{ $i + 1 }}@endif
                </span>
                <div class="guia-inicial__texto">
                    <strong>{{ $paso['titulo'] }}</strong>
                    <span>{{ $paso['detalle'] }}</span>
                </div>
                @if($paso['hecho'])
                    <span class="badge bg-green">Listo</span>
                @else
                    <a href="{{ $paso['url'] }}" class="btn btn-sm {{ $siguiente && $siguiente['clave'] === $paso['clave'] ? 'btn-primary' : 'btn-outline-primary' }}">{{ $paso['accion'] }}</a>
                @endif
            </li>
        @endforeach
    </ol>
</section>
<script>
(function () {
    const guia = document.querySelector('[data-guia-inicial]');
    if (!guia) return;
    const clave = 'guia-inicial-oculta-' + guia.dataset.guiaInicial;
    if (localStorage.getItem(clave) === '1') { guia.remove(); return; }
    guia.querySelector('[data-guia-ocultar]').addEventListener('click', () => {
        localStorage.setItem(clave, '1');
        guia.remove();
    });
})();
</script>
