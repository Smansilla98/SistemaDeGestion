{{--
  Modo día/noche por usuario. "Noche" invierte el blanco y el negro de toda la pantalla
  (el panel es blanco y negro, así que queda negro con letras blancas); el giro de tono
  deja los colores de marca y de estado (verde, rojo, ámbar) en su lugar. Fotos, videos,
  mapas y vistas embebidas se vuelven a invertir para que se vean como son.
  Va en el <head> para aplicarse antes de pintar: sin destello blanco al cargar.
--}}
@php
    $temaGuardado = auth()->check() ? (auth()->user()->theme ?? 'dia') : null;
@endphp
<script>
(function () {
    var d = document.documentElement, t = @json($temaGuardado);
    try {
        if (t) { localStorage.setItem('patuka-tema', t); } else { t = localStorage.getItem('patuka-tema'); }
    } catch (e) {}
    d.setAttribute('data-tema', t === 'noche' ? 'noche' : 'dia');

    window.patukaTema = function (forzar) {
        var nuevo = forzar || (d.getAttribute('data-tema') === 'noche' ? 'dia' : 'noche');
        d.setAttribute('data-tema', nuevo);
        try { localStorage.setItem('patuka-tema', nuevo); } catch (e) {}
        var meta = document.querySelector('meta[name="theme-color"]');
        if (meta) { meta.setAttribute('content', nuevo === 'noche' ? '#050505' : (meta.dataset.dia || meta.content)); }
        @auth
        var token = document.querySelector('meta[name="csrf-token"]');
        fetch(@json(route('preferences.theme')), {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token ? token.content : '' },
            body: JSON.stringify({ theme: nuevo })
        }).catch(function () {});
        @endauth
        return nuevo;
    };

    document.addEventListener('DOMContentLoaded', function () {
        var meta = document.querySelector('meta[name="theme-color"]');
        if (meta) {
            meta.dataset.dia = meta.content;
            if (d.getAttribute('data-tema') === 'noche') { meta.content = '#050505'; }
        }
    });
})();
</script>
<style>
    html[data-tema="noche"] {
        background: #fff;
        filter: invert(1) hue-rotate(180deg);
    }
    /* Lo que es imagen real se des-invierte. El logo no: así el negro pasa a blanco. */
    html[data-tema="noche"] :is(img, video, canvas, iframe, embed, object, picture, input[type="color"], [style*="background-image"], .tema-conservar):not(.brand-logo-img, .tema-invertir, picture img, .tema-conservar *) {
        filter: invert(1) hue-rotate(180deg);
    }
    /* Sombras: invertidas serían halos claros; en noche se apagan. */
    html[data-tema="noche"] :is(.card, .dropdown-menu, .modal-content, .shadow, .shadow-sm, .shadow-lg, .swal2-popup) {
        box-shadow: none !important;
    }
    .tema-ico-dia { display: none; }
    html[data-tema="noche"] .tema-ico-dia { display: inline-block; }
    html[data-tema="noche"] .tema-ico-noche { display: none; }
</style>
