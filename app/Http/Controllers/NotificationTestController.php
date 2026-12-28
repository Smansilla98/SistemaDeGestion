<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\OrganizationContext;
use App\Models\User;
use App\Services\Community\OrganizationDirectory;
use App\Services\NotificationSamples;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Probador de notificaciones (administración): manda un aviso de ejemplo de cada tipo a una
 * persona del equipo para revisar campana, mail y push en la app. Ruta con role:ADMIN,GERENTE
 * (el superadmin pasa siempre).
 */
class NotificationTestController extends Controller
{
    use OrganizationContext;

    public function __construct(private readonly NotificationSamples $samples, private readonly OrganizationDirectory $directory) {}

    public function index(): View
    {
        return view('notifications.test', [
            'catalog' => $this->samples->catalog(),
            'people' => $this->people(),
            'results' => session('notification_test_results'),
            'recipientName' => session('notification_test_recipient'),
        ]);
    }

    public function send(Request $request): RedirectResponse
    {
        $people = $this->people();
        $data = $request->validate([
            'user_id' => ['required', 'integer', Rule::in($people->keys()->all())],
            'keys' => ['required', 'array', 'min:1'],
            'keys.*' => ['string', Rule::in($this->samples->allKeys())],
            'ignore_preferences' => ['nullable', 'boolean'],
            'email' => ['nullable', 'boolean'],
        ], ['keys.required' => 'Elegí al menos un tipo de aviso.', 'user_id.in' => 'Elegí una persona del equipo.']);

        /** @var User $to */
        $to = $people->get((int) $data['user_id']);
        $results = $this->samples->send($to, $this->org(), array_values($data['keys']),
            (bool) ($data['ignore_preferences'] ?? false), (bool) ($data['email'] ?? false));

        $sent = collect($results)->whereNull('skipped')->count();

        return redirect()->route('notifications.test')
            ->with('notification_test_results', $results)
            ->with('notification_test_recipient', $to->name)
            ->with('success', "Se generaron {$sent} de ".count($results)." avisos para {$to->name}.");
    }

    /** @return Collection<int, User> personas activas de la organización, por id */
    private function people()
    {
        return $this->directory->members($this->org())->map(fn ($m) => $m['user'])
            ->push($this->user())->unique('id')->sortBy('name')->keyBy('id');
    }
}
