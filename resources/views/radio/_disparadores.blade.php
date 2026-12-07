{{-- Grilla de disparadores: una fila por aviso, una columna por canal. $valores = [disparador => [canales]]. --}}
<div class="table-responsive">
<table class="table table-sm mb-0 align-middle text-white" style="--bs-table-bg: transparent; color: #e9ecef;">
    <thead>
        <tr>
            <th class="small text-white">Aviso</th>
            @foreach(config('radio.canales') as $canal => $label)
                <th class="small text-center">{{ $label }}</th>
            @endforeach
        </tr>
    </thead>
    <tbody>
    @foreach(config('radio.disparadores') as $disparador => $cfg)
        <tr>
            <td class="small text-white">
                <input type="hidden" name="triggers[{{ $disparador }}][]" value="">
                {{ $cfg['etiqueta'] }}
            </td>
            @foreach(config('radio.canales') as $canal => $label)
                <td class="text-center">
                    <input type="checkbox" class="form-check-input" name="triggers[{{ $disparador }}][]" value="{{ $canal }}"
                        @checked(in_array($canal, $valores[$disparador] ?? [], true))>
                </td>
            @endforeach
        </tr>
    @endforeach
    </tbody>
</table>
</div>
