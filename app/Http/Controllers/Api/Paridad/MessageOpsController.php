<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Paridad;

use App\Core\ApiResponse;
use App\Http\Controllers\Api\ApiController;
use App\Models\NotificationPreference;
use App\Models\User;
use App\Models\UserMessage;
use App\Services\Community\MessageService;
use App\Services\Community\OrganizationDirectory;
use App\Services\Notifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Mensajes entre personas de la organización y preferencias de avisos de la propia cuenta.
 * El envío y la validación de destinatarios viven en MessageService (el mismo que la web).
 */
final class MessageOpsController extends ApiController
{
    /** Personas a las que se puede escribir: miembros activos de la organización, salvo uno mismo. */
    public function recipients(Request $request, OrganizationDirectory $directory): JsonResponse
    {
        $user = $request->user();
        $people = $directory->members((int) $user->restaurant_id)
            ->reject(fn ($m) => $m['user']->id === $user->id)
            ->sortBy(fn ($m) => $m['user']->name)
            ->map(fn ($m) => ['id' => $m['user']->id, 'name' => $m['user']->name, 'role' => $m['role'],
                'role_label' => User::roleLabels()[$m['role']] ?? $m['role']])
            ->values()->all();

        return ApiResponse::success($people);
    }

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate(['folder' => ['nullable', Rule::in(['inbox', 'sent'])], 'per_page' => ['nullable', 'integer', 'min:1', 'max:100']]);
        $sent = ($data['folder'] ?? 'inbox') === 'sent';

        $q = UserMessage::query()->withoutGlobalScopes()->where('restaurant_id', (int) $user->restaurant_id)
            ->with(['sender', 'recipient'])->latest();
        $sent ? $q->where('sender_id', $user->id) : $q->where('recipient_id', $user->id);

        $page = $q->paginate((int) ($data['per_page'] ?? 25))->through(fn (UserMessage $m) => $this->row($m, $user));

        return ApiResponse::paginated($page, null, [
            'folder' => $sent ? 'sent' : 'inbox',
            'unread' => UserMessage::query()->withoutGlobalScopes()->where('restaurant_id', (int) $user->restaurant_id)
                ->where('recipient_id', $user->id)->whereNull('read_at')->count(),
        ]);
    }

    /** Ver un mensaje propio (enviado o recibido). Si lo recibió y no lo leyó, queda leído. */
    public function show(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $message = UserMessage::query()->withoutGlobalScopes()->where('restaurant_id', (int) $user->restaurant_id)
            ->where(fn ($q) => $q->where('sender_id', $user->id)->orWhere('recipient_id', $user->id))
            ->find($id);
        if ($message === null) {
            return ApiResponse::error('Mensaje no encontrado', 404, 'NOT_FOUND');
        }
        if ((int) $message->recipient_id === (int) $user->id && $message->read_at === null) {
            $message->update(['read_at' => now()]);
        }

        return ApiResponse::success($this->row($message->load(['sender', 'recipient']), $user) + ['body' => $message->body]);
    }

    public function store(Request $request, MessageService $service): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate(['recipient_id' => ['required', 'integer'], 'subject' => ['nullable', 'string', 'max:255'], 'body' => ['required', 'string', 'max:5000']]);
        $message = $service->send($user, (int) $user->restaurant_id, (int) $data['recipient_id'], $data['subject'] ?? null, $data['body']);

        return ApiResponse::success($this->row($message->load(['sender', 'recipient']), $user) + ['body' => $message->body], 201, 'Mensaje enviado.');
    }

    public function preferences(Request $request, Notifier $notifier): JsonResponse
    {
        $user = $request->user();

        return ApiResponse::success(collect(Notifier::CATEGORIES)->map(fn (string $label, string $key) => [
            'category' => $key, 'label' => $label,
        ] + $notifier->preference($user, $key))->values()->all());
    }

    /**
     * Guarda las preferencias. Acepta `preferences: [{category, in_app, email}]`; las categorías
     * que no vienen conservan su valor (a diferencia del formulario web, que manda todas).
     */
    public function savePreferences(Request $request, Notifier $notifier): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'preferences' => ['required', 'array', 'min:1'],
            'preferences.*.category' => ['required', 'string', Rule::in(array_keys(Notifier::CATEGORIES))],
            'preferences.*.in_app' => ['required', 'boolean'],
            'preferences.*.email' => ['required', 'boolean'],
        ]);
        foreach ($data['preferences'] as $pref) {
            NotificationPreference::query()->updateOrCreate(
                ['user_id' => $user->id, 'category' => $pref['category']],
                ['in_app' => (bool) $pref['in_app'], 'email' => (bool) $pref['email']],
            );
        }

        return $this->preferences($request, $notifier)->setStatusCode(200);
    }

    /** @return array<string, mixed> */
    private function row(UserMessage $m, User $me): array
    {
        return [
            'id' => $m->id,
            'subject' => $m->subject,
            'preview' => mb_strimwidth((string) $m->body, 0, 120, '…'),
            'sender' => $m->sender ? ['id' => $m->sender->id, 'name' => $m->sender->name] : null,
            'recipient' => $m->recipient ? ['id' => $m->recipient->id, 'name' => $m->recipient->name] : null,
            'direction' => (int) $m->sender_id === (int) $me->id ? 'sent' : 'received',
            'read_at' => $m->read_at?->toIso8601String(),
            'created_at' => $m->created_at?->toIso8601String(),
        ];
    }
}
