{{-- Un campo del formulario de una sección, según su tipo. $f = definición, $value = valor guardado, $sid = id de la sección. --}}
@php
    $key = $f['key'];
    $id = "f-{$sid}-{$key}";
    $useOld = old('_section') === $sid;
    $val = $useOld ? old($key, $value) : $value;
@endphp
@switch($f['type'])
    @case('contact_info')
        @php
            $c = $useOld ? (array) old('contact', []) : [
                'address' => $info['address'], 'hours' => $info['hours'], 'whatsapp' => $info['whatsapp'],
                'instagram' => $info['instagram'], 'phone' => $info['phone'], 'email' => $info['email'],
            ];
            $contactFields = [
                'address' => ['Dirección', 'Ej.: Av. Siempreviva 742, Lanús', 'geo-alt', 'text'],
                'hours' => ['Horarios', 'Ej.: Mar a dom de 17 a 23 h', 'clock', 'text'],
                'whatsapp' => ['WhatsApp', 'Ej.: 54 9 11 2233 4455 (con código de país)', 'whatsapp', 'tel'],
                'instagram' => ['Instagram', 'Ej.: patuka.ec', 'instagram', 'text'],
                'phone' => ['Teléfono', 'Solo se muestra si no hay WhatsApp', 'telephone', 'tel'],
                'email' => ['Email', 'Ej.: hola@patuka.com.ar', 'envelope', 'email'],
            ];
        @endphp
        <fieldset class="mb-3 p-3 border rounded-3">
            <legend class="form-label fs-6 mb-2 float-none w-auto px-1">{{ $f['label'] }}</legend>
            <div class="form-text mt-0 mb-2">Completá los que quieras; la web muestra solo los que tengan algo. Son los mismos de Configuración → Web pública.</div>
            @foreach($contactFields as $ck => [$clabel, $cph, $cicon, $ctype])
                <div class="mb-2">
                    <label class="form-label small mb-1" for="{{ $id }}-{{ $ck }}"><i class="bi bi-{{ $cicon }}"></i> {{ $clabel }}</label>
                    <input type="{{ $ctype }}" class="form-control" id="{{ $id }}-{{ $ck }}" name="contact[{{ $ck }}]" value="{{ $c[$ck] ?? '' }}" placeholder="{{ $cph }}" maxlength="255">
                    @if($useOld)@error("contact.$ck")<div class="text-danger small">{{ $message }}</div>@enderror @endif
                </div>
            @endforeach
        </fieldset>
        @break

    @case('bool')
        <div class="form-check form-switch mb-3">
            <input type="hidden" name="{{ $key }}" value="0">
            <input class="form-check-input" type="checkbox" role="switch" id="{{ $id }}" name="{{ $key }}" value="1" @checked($val)>
            <label class="form-check-label" for="{{ $id }}">{{ $f['label'] }}</label>
        </div>
        @break

    @case('select')
        <div class="mb-3">
            <label class="form-label" for="{{ $id }}">{{ $f['label'] }}</label>
            <select class="form-select" id="{{ $id }}" name="{{ $key }}">
                @foreach($f['options'] as $optKey => $optLabel)
                    <option value="{{ $optKey }}" @selected((string) $val === (string) $optKey)>{{ $optLabel }}</option>
                @endforeach
            </select>
        </div>
        @break

    @case('textarea')
        <div class="mb-3">
            <label class="form-label" for="{{ $id }}">{{ $f['label'] }}</label>
            <textarea class="form-control" id="{{ $id }}" name="{{ $key }}" rows="{{ ($f['max'] ?? 0) > 1000 ? 7 : 3 }}" maxlength="{{ $f['max'] ?? 4000 }}">{{ $val }}</textarea>
            <div class="form-text">{{ $f['help'] ?? '' }} Admite **negrita**, *cursiva*, listas con guiones y [texto](enlace).</div>
        </div>
        @break

    @case('image')
        <div class="mb-3">
            <label class="form-label" for="{{ $id }}">{{ $f['label'] }}</label>
            @if($value)
                <div class="d-flex align-items-center gap-3 mb-2">
                    <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($value) }}" alt="" class="pp-thumb">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="{{ $id }}-rm" name="{{ $key }}_remove" value="1">
                        <label class="form-check-label" for="{{ $id }}-rm">Quitar la foto</label>
                    </div>
                </div>
            @endif
            <input type="file" class="form-control" id="{{ $id }}" name="{{ $key }}" accept="image/jpeg,image/png,image/webp">
            <div class="form-text">JPG, PNG o WebP hasta 8 MB. Se achica sola a 2000 px.{{ $value ? ' Subir otra reemplaza la actual.' : '' }}</div>
        </div>
        @break

    @case('images')
        <div class="mb-3">
            <label class="form-label" for="{{ $id }}">{{ $f['label'] }} <span class="text-muted small">({{ count($value ?: []) }}/{{ $f['max_items'] ?? 12 }})</span></label>
            @if(count($value ?: []))
                <div class="pp-gallery mb-2">
                    @foreach($value as $n => $path)
                        <label class="pp-gallery__item" title="Destildá para quitarla">
                            <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($path) }}" alt="">
                            <input type="checkbox" name="{{ $key }}_keep[]" value="{{ $path }}" checked>
                        </label>
                    @endforeach
                </div>
                <div class="form-text mb-2">Destildá las fotos que quieras quitar.</div>
            @endif
            @if(count($value ?: []) < ($f['max_items'] ?? 12))
                <input type="file" class="form-control" id="{{ $id }}" name="{{ $key }}[]" accept="image/jpeg,image/png,image/webp" multiple>
                <div class="form-text">Podés elegir varias a la vez.</div>
            @endif
        </div>
        @break

    @case('repeater')
        @php
            $rows = $useOld ? array_values((array) old($key, [])) : array_values($value ?: []);
            $max = $f['max_items'] ?? 8;
            $blank = max(0, min(2, $max - count($rows)));
            for ($b = 0; $b < $blank; $b++) { $rows[] = []; }
        @endphp
        <fieldset class="mb-3">
            <legend class="form-label fs-6 mb-2">{{ $f['label'] }}</legend>
            <div class="pp-rows">
                @foreach($rows as $n => $row)
                    <div class="pp-row">
                        @foreach($f['fields'] as $sub)
                            @php $subVal = $row[$sub['key']] ?? ''; @endphp
                            @if($sub['type'] === 'icon')
                                <select class="form-select pp-row__icon" name="{{ $key }}[{{ $n }}][{{ $sub['key'] }}]" aria-label="{{ $sub['label'] }}">
                                    <option value="">Sin ícono</option>
                                    @foreach(\App\Support\PublicPage::ICONS as $icon => $iconLabel)
                                        <option value="{{ $icon }}" @selected($subVal === $icon)>{{ $iconLabel }}</option>
                                    @endforeach
                                </select>
                            @else
                                <input type="text" class="form-control" name="{{ $key }}[{{ $n }}][{{ $sub['key'] }}]" value="{{ $subVal }}" placeholder="{{ $sub['label'] }}" aria-label="{{ $sub['label'] }}" maxlength="{{ $sub['max'] ?? 300 }}">
                            @endif
                        @endforeach
                    </div>
                @endforeach
            </div>
            <div class="form-text">Para quitar un ítem, borrale el texto. Hasta {{ $max }}. Al guardar aparecen filas vacías nuevas.</div>
        </fieldset>
        @break

    @default {{-- text, url --}}
        <div class="mb-3">
            <label class="form-label" for="{{ $id }}">{{ $f['label'] }}</label>
            <input type="{{ $f['type'] === 'url' ? 'text' : 'text' }}" class="form-control" id="{{ $id }}" name="{{ $key }}" value="{{ $val }}" maxlength="{{ $f['max'] ?? 500 }}" @if($f['type'] === 'url') inputmode="url" placeholder="#seccion, /ruta o https://…" @endif>
            @if(!empty($f['help']))<div class="form-text">{{ $f['help'] }}</div>@endif
        </div>
@endswitch
@if($useOld)@error($key)<div class="text-danger small mb-3">{{ $message }}</div>@enderror @endif
