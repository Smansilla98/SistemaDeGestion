{{--
    Buscador de módulos (Ctrl+K / ⌘K).
    Los módulos salen del propio menú lateral (ya filtrado por permisos y licencias);
    acá solo se suman accesos directos a pantallas internas de Patuka, con el mismo control
    (permiso + módulo licenciado + Route::has).
--}}
@php
    $csUser = auth()->user();
    $csPerm = $perm ?? app(\App\Services\PermissionService::class);
    $csCan = fn (string $p) => $csPerm && $csPerm->allowed($csUser, $p);
    $csEventos = ($canEvents ?? false) && \Illuminate\Support\Facades\Gate::allows('create', \App\Models\Event::class);
    $csAcciones = [
        // [etiqueta, ruta, ícono, visible, palabras clave]
        ['Nuevo taller', 'workshops.create', 'bi-easel', ($canWorkshops ?? false) && $csCan('workshops.create'), 'crear taller curso clase'],
        ['Nuevo evento', 'events.create', 'bi-calendar-plus', $csEventos, 'crear evento show fecha agenda'],
        ['Nueva actividad recurrente', 'recurring-activities.create', 'bi-calendar-repeat', ($canRecurring ?? false) && $csCan('recurring-activities.create'), 'actividad fija semanal'],
        ['Nuevo contacto', 'contacts.create', 'bi-person-plus', ($canContacts ?? false) && $csCan('contacts.create'), 'crear persona alumno publico'],
        ['Nueva comunicación', 'campaigns.create', 'bi-megaphone', ($canCampaigns ?? false), 'campaña difusion mail whatsapp'],
        ['Nuevo pedido', 'orders.create', 'bi-plus-circle', ($canOrders ?? false) && $csCan('orders.create'), 'comanda mesa barra'],
        ['Nuevo producto', 'products.create', 'bi-box-seam', ($canProducts ?? false) && $csCan('products.create'), 'crear producto carta precio'],
        ['Notificaciones', 'notifications.index', 'bi-bell', true, 'avisos alertas'],
        ['Preferencias de avisos', 'notifications.preferences', 'bi-sliders', true, 'notificaciones configuracion'],
        ['Probar notificaciones', 'notifications.test', 'bi-send', in_array(auth()->user()?->role, ['ADMIN', 'GERENTE', 'SUPERADMIN'], true), 'notificaciones prueba push avisos probar'],
    ];
    $csItems = [];
    foreach ($csAcciones as [$label, $ruta, $icono, $visible, $claves]) {
        if (! $visible || ! \Illuminate\Support\Facades\Route::has($ruta)) {
            continue;
        }
        $csItems[] = ['label' => $label, 'href' => route($ruta), 'icon' => $icono, 'group' => 'Acciones', 'keywords' => $claves];
    }
@endphp
<div class="tb-search" data-cmd-search>
    <label class="visually-hidden" for="cmdSearchInput">Buscar módulo</label>
    <i class="bi bi-search tb-search__icon" aria-hidden="true"></i>
    <input type="search" id="cmdSearchInput" class="tb-search__input" placeholder="Buscar módulo…" autocomplete="off"
           data-cmd-search-input role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="cmdSearchResults">
    <kbd class="tb-search__kbd" aria-hidden="true" data-cmd-search-kbd>Ctrl K</kbd>
    <div class="tb-search__results" id="cmdSearchResults" role="listbox" aria-label="Resultados" data-cmd-search-results hidden></div>
    <script type="application/json" data-cmd-search-data>@json($csItems)</script>
</div>
<button type="button" class="btn btn-g btn-sm tb-search-toggle" data-cmd-search-toggle aria-label="Buscar módulo" title="Buscar (Ctrl K)">
    <i class="bi bi-search" aria-hidden="true"></i>
</button>
