<?php

namespace App\Http\Controllers\Radio;

use App\Http\Controllers\Concerns\OrganizationContext;
use App\Http\Controllers\Controller;
use App\Models\RadioSetting;
use App\Models\User;
use App\Services\Radio\RadioNotifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Configuración de avisos de Conur TV: qué disparadores salen por app y/o WhatsApp por defecto,
 * y quién es el operador general (el que precarga y envía los WhatsApp).
 */
class RadioConfigController extends Controller
{
    use OrganizationContext;

    public function edit(RadioNotifier $avisos): View
    {
        $this->requirePermission('radio.view');
        $org = $this->org();

        return view('radio.configuracion', [
            'disparadores' => $avisos->disparadoresDelLocal($org),
            'config' => config('radio.disparadores'),
            'canales' => config('radio.canales'),
            'setting' => RadioSetting::query()->where('restaurant_id', $org)->first(),
            'usuarios' => User::query()->where('restaurant_id', $org)->orderBy('name')->get(),
            'canUpdate' => $this->can('radio.update'),
        ]);
    }

    public function update(Request $request, RadioNotifier $avisos): RedirectResponse
    {
        $this->requirePermission('radio.update');
        $org = $this->org();

        $data = $request->validate([
            'triggers' => ['nullable', 'array'],
            'triggers.*' => ['array'],
            'triggers.*.*' => ['nullable', 'in:app,whatsapp'],
            'general_user_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('restaurant_id', $org)],
        ]);

        RadioSetting::query()->updateOrCreate(
            ['restaurant_id' => $org],
            [
                'triggers' => $avisos->normalizarDisparadores((array) ($data['triggers'] ?? []), $org),
                'general_user_id' => $data['general_user_id'] ?? null,
            ],
        );

        return back()->with('success', 'Configuración de avisos guardada. Las emisiones nuevas la usan por defecto.');
    }
}
