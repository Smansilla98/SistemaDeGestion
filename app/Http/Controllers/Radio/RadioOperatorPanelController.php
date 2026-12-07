<?php

declare(strict_types=1);

namespace App\Http\Controllers\Radio;

use App\Http\Controllers\Concerns\OrganizationContext;
use App\Http\Controllers\Controller;
use App\Models\RadioNotification;
use App\Services\Radio\RadioPanelService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** Panel propio del operador de radio: sólo lo suyo de Conur TV (permiso radio.panel). */
class RadioOperatorPanelController extends Controller
{
    use OrganizationContext;

    public function index(RadioPanelService $panel): View
    {
        $this->requirePermission('radio.panel');

        return view('radio.panel', $panel->resumen($this->user()));
    }

    public function leerAviso(RadioNotification $aviso): RedirectResponse
    {
        $this->requirePermission('radio.panel');
        abort_unless((int) $aviso->user_id === (int) $this->user()->id, 404);

        $aviso->update(['read_at' => $aviso->read_at ?? now()]);

        return redirect()->route('radio.panel')->with('success', 'Aviso marcado como leído.');
    }
}
