@include('public.sections._open')
    <div class="wrap">
        @include('public.sections._heading')
        <div class="contact-grid">
            @if($info['address'])
                <a href="{{ $info['maps_url'] }}" target="_blank" rel="noopener"><i class="bi bi-geo-alt"></i><span>{{ $info['address'] }}<small>Cómo llegar</small></span></a>
            @endif
            @if($info['hours'])
                <div><i class="bi bi-clock"></i><span>{{ $info['hours'] }}<small>Horarios</small></span></div>
            @endif
            @if($info['whatsapp_url'])
                <a href="{{ $info['whatsapp_url'] }}" target="_blank" rel="noopener"><i class="bi bi-whatsapp"></i><span>WhatsApp<small>Consultas e inscripciones</small></span></a>
            @elseif($info['phone'])
                <a href="tel:{{ $info['phone'] }}"><i class="bi bi-telephone"></i><span>{{ $info['phone'] }}<small>Teléfono</small></span></a>
            @endif
            @if($info['instagram_url'])
                <a href="{{ $info['instagram_url'] }}" target="_blank" rel="noopener"><i class="bi bi-instagram"></i><span>{{ '@'.$info['instagram'] }}<small>Novedades y fotos</small></span></a>
            @endif
            @if($info['email'])
                <a href="mailto:{{ $info['email'] }}"><i class="bi bi-envelope"></i><span>{{ $info['email'] }}<small>Email</small></span></a>
            @endif
            @if(! $info['address'] && ! $info['hours'] && ! $info['whatsapp_url'] && ! $info['phone'] && ! $info['instagram_url'] && ! $info['email'])
                <div><i class="bi bi-chat-heart"></i><span>{{ ($s['empty'] ?? '') !== '' ? $s['empty'] : 'Muy pronto vas a encontrar acá cómo llegar y cómo escribirnos.' }}<small>Mientras tanto, acercate a cualquier actividad.</small></span></div>
            @endif
        </div>
    </div>
</section>
