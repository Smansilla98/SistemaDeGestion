{{-- Campos de la planilla de agenda del espacio (los mismos que el Excel). --}}
@php $ev = $event ?? null; $l = config('agenda_planilla'); @endphp
<div class="row">
    <div class="col-md-4 mb-3">
        <label for="time_slot" class="form-label">Horario</label>
        <select name="time_slot" id="time_slot" class="form-select">
            <option value="">Según la hora</option>
            @foreach($l['franjas'] as $o)<option @selected(old('time_slot', $ev?->time_slot) === $o)>{{ $o }}</option>@endforeach
        </select>
    </div>
    <div class="col-md-4 mb-3">
        <label for="responsible" class="form-label">Responsable</label>
        <input id="responsible" name="responsible" class="form-control" maxlength="150" value="{{ old('responsible', $ev?->responsible) }}">
    </div>
    <div class="col-md-4 mb-3">
        <label for="sound_tech" class="form-label">Sonidista</label>
        <input id="sound_tech" name="sound_tech" class="form-control" maxlength="80" list="ev-sonidistas" value="{{ old('sound_tech', $ev?->sound_tech) }}">
        <datalist id="ev-sonidistas">@foreach($l['sonidistas'] as $o)<option value="{{ $o }}">@endforeach</datalist>
    </div>
    <div class="col-md-4 mb-3">
        <label for="room_setup" class="form-label">Salón / escenario</label>
        <input id="room_setup" name="room_setup" class="form-control" maxlength="40" list="ev-salones" value="{{ old('room_setup', $ev?->room_setup) }}">
        <datalist id="ev-salones">@foreach($l['salones'] as $o)<option value="{{ $o }}">@endforeach</datalist>
    </div>
    <div class="col-md-4 mb-3">
        <label for="entry" class="form-label">Entrada</label>
        <input id="entry" name="entry" class="form-control" maxlength="120" placeholder="si, a la gorra, $ 5000…" value="{{ old('entry', $ev?->entry) }}">
    </div>
    <div class="col-md-4 mb-3">
        <label for="flyer" class="form-label">Flyer</label>
        <input id="flyer" name="flyer" class="form-control" maxlength="255" placeholder="Link o estado" value="{{ old('flyer', $ev?->flyer) }}">
    </div>
    <div class="col-md-8 mb-3">
        <label for="contact_info" class="form-label">Redes / contacto</label>
        <input id="contact_info" name="contact_info" class="form-control" maxlength="255" value="{{ old('contact_info', $ev?->contact_info) }}">
    </div>
    <div class="col-md-4 mb-3 d-flex align-items-end">
        <div class="form-check">
            <input type="hidden" name="to_confirm" value="0">
            <input class="form-check-input" type="checkbox" name="to_confirm" value="1" id="to_confirm" @checked(old('to_confirm', $ev?->to_confirm))>
            <label class="form-check-label" for="to_confirm">Fecha a confirmar</label>
        </div>
    </div>
</div>
