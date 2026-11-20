{{-- Campos personalizados del producto (plantilla + instalación). Se llena desde CamposService. --}}
@if($camposPersonalizados->isNotEmpty())
    <hr class="my-3">
    <h6 class="mb-2"><i class="bi bi-ui-checks"></i> Datos adicionales</h6>
    <div class="row g-3 mb-3">
        @foreach($camposPersonalizados as $campo)
            @php
                $valor = old('campos.'.$campo->clave, $valoresCampos[$campo->clave] ?? null);
                $nombre = 'campos['.$campo->clave.']';
            @endphp
            <div class="col-md-6">
                @if($campo->tipo === 'booleano')
                    <input type="hidden" name="{{ $nombre }}" value="0">
                    <div class="form-check mt-4">
                        <input class="form-check-input @error($campo->clave) is-invalid @enderror" type="checkbox" id="campo_{{ $campo->clave }}" name="{{ $nombre }}" value="1" @checked($valor)>
                        <label class="form-check-label" for="campo_{{ $campo->clave }}">{{ $campo->etiqueta }}</label>
                    </div>
                @elseif($campo->tipo === 'lista')
                    <label class="form-label" for="campo_{{ $campo->clave }}">{{ $campo->etiqueta }}@if($campo->reglas['requerido'] ?? false) <span class="text-danger">*</span>@endif</label>
                    <select class="form-select @error($campo->clave) is-invalid @enderror" id="campo_{{ $campo->clave }}" name="{{ $nombre }}">
                        <option value="">—</option>
                        @foreach($campo->opciones ?? [] as $opcion)
                            <option value="{{ $opcion }}" @selected((string) $valor === (string) $opcion)>{{ $opcion }}</option>
                        @endforeach
                    </select>
                @else
                    <label class="form-label" for="campo_{{ $campo->clave }}">{{ $campo->etiqueta }}@if($campo->reglas['requerido'] ?? false) <span class="text-danger">*</span>@endif</label>
                    <input class="form-control @error($campo->clave) is-invalid @enderror" type="{{ $campo->tipo === 'numero' ? 'number' : ($campo->tipo === 'fecha' ? 'date' : 'text') }}" @if($campo->tipo === 'numero') step="any" @endif id="campo_{{ $campo->clave }}" name="{{ $nombre }}" value="{{ $valor }}">
                @endif
                @error($campo->clave)<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
            </div>
        @endforeach
    </div>
@endif
