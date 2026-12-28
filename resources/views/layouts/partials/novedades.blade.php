{{-- Cartel de novedades: aparece una vez por versión y se puede volver a abrir desde el menú del usuario. --}}
@php $novedades = \App\Support\Novedades::ultima(auth()->user()); @endphp
@if($novedades)
<div class="modal fade" id="novedadesModal" tabindex="-1" aria-labelledby="novedadesTitulo" aria-hidden="true" data-novedades="{{ $novedades['id'] }}">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content novedades">
            <div class="modal-header">
                <div>
                    <h2 class="modal-title" id="novedadesTitulo"><i class="bi bi-stars" aria-hidden="true"></i> {{ $novedades['titulo'] }}</h2>
                    @if($novedades['fecha'])<small>{{ $novedades['fecha'] }}</small>@endif
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar novedades"></button>
            </div>
            <div class="modal-body">
                <ul class="novedades__lista">
                    @foreach($novedades['items'] as $item)
                        <li>
                            <span class="novedades__icono" aria-hidden="true"><i class="bi {{ $item['icono'] }}"></i></span>
                            <div>
                                <strong>{{ $item['titulo'] }}</strong>
                                <p>{{ $item['texto'] }}</p>
                                @if($item['url'] && $item['accion'])
                                    <a href="{{ $item['url'] }}" class="novedades__link">{{ $item['accion'] }} <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-primary" data-bs-dismiss="modal">Entendido</button>
            </div>
        </div>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const el = document.getElementById('novedadesModal');
    if (!el || !window.bootstrap) return;
    const clave = 'novedades-vistas';
    const modal = bootstrap.Modal.getOrCreateInstance(el);
    el.addEventListener('hidden.bs.modal', () => { try { localStorage.setItem(clave, el.dataset.novedades); } catch (e) {} });
    document.querySelectorAll('[data-abrir-novedades]').forEach((b) => b.addEventListener('click', (e) => { e.preventDefault(); modal.show(); }));
    const desactivado = new URLSearchParams(location.search).get('novedades') === '0' || new URLSearchParams(location.search).get('tutorial') === '0';
    let vista = null;
    try { vista = localStorage.getItem(clave); } catch (e) {}
    if (!desactivado && vista !== el.dataset.novedades) {
        setTimeout(() => { if (!document.querySelector('.modal.show, .swal2-container')) modal.show(); }, 600);
    }
});
</script>
@endif
