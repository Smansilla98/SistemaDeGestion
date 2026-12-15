<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Paridad;

use App\Core\ApiResponse;
use App\Http\Controllers\Api\ApiController;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\Contact;
use App\Models\ContactGroup;
use App\Models\ContactTag;
use App\Models\Workshop;
use App\Services\Community\CampaignService;
use App\Services\Community\ContactService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Comunicaciones (difusión a contactos que aceptaron novedades) y grupos de contactos desde la app.
 * Audiencia, envío único y registro de destinatarios viven en CampaignService/ContactService.
 */
final class CampaignOpsController extends ApiController
{
    public function __construct(private readonly CampaignService $service) {}

    public function index(Request $request): JsonResponse
    {
        $page = Campaign::query()->withoutGlobalScopes()->where('restaurant_id', (int) $request->user()->restaurant_id)
            ->latest()->paginate(20)->through(fn (Campaign $c) => $this->row($c));

        return ApiResponse::paginated($page);
    }

    /** Opciones de audiencia para el formulario: tipos de contacto, etiquetas, grupos y talleres. */
    public function options(Request $request): JsonResponse
    {
        $rid = (int) $request->user()->restaurant_id;

        return ApiResponse::success([
            'kinds' => Contact::KINDS,
            'tags' => ContactTag::query()->withoutGlobalScopes()->where('restaurant_id', $rid)->orderBy('name')->get(['id', 'name'])
                ->map(fn ($t) => ['id' => $t->id, 'name' => $t->name])->values()->all(),
            'groups' => ContactGroup::query()->withoutGlobalScopes()->where('restaurant_id', $rid)->orderBy('name')->get(['id', 'name'])
                ->map(fn ($g) => ['id' => $g->id, 'name' => $g->name])->values()->all(),
            'workshops' => Workshop::query()->withoutGlobalScopes()->where('restaurant_id', $rid)->orderBy('name')->get(['id', 'name'])
                ->map(fn ($w) => ['id' => $w->id, 'name' => $w->name])->values()->all(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $campaign = $this->service->createDraft((int) $user->restaurant_id, $user, $request->validate(CampaignService::rules()), $request->boolean('send_email'));

        return ApiResponse::success($this->row($campaign->fresh()) + ['recipients_preview' => $this->service->recipientsQuery($campaign)->count()], 201,
            'Borrador guardado. Revisá los destinatarios y enviá.');
    }

    /** Borrador: destinatarios que recibirían; enviada: destinatarios registrados con sus canales. */
    public function show(Request $request, int $id): JsonResponse
    {
        $campaign = $this->find($request, $id);
        if ($campaign === null) {
            return $this->notFound();
        }
        $sent = $campaign->status !== 'BORRADOR';
        if ($sent) {
            $page = $campaign->recipients()->with('contact')->paginate(50);
            $recipients = collect($page->items())->map(fn (CampaignRecipient $r) => [
                'contact_id' => $r->contact_id, 'name' => $r->contact?->name,
                'channels' => array_values(array_filter(explode(',', (string) $r->channels))),
            ])->values()->all();
        } else {
            $page = $this->service->recipientsQuery($campaign)->orderBy('name')->paginate(50);
            $recipients = collect($page->items())->map(fn (Contact $c) => [
                'contact_id' => $c->id, 'name' => $c->name, 'email' => $c->email, 'has_account' => $c->user_id !== null,
            ])->values()->all();
        }

        return ApiResponse::success($this->row($campaign) + [
            'recipients' => $recipients,
            'recipients_meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
        ]);
    }

    /** Envía una sola vez (lock en el servicio + Idempotency-Key en la ruta). Reenviar responde 422. */
    public function send(Request $request, int $id): JsonResponse
    {
        $campaign = $this->find($request, $id);
        if ($campaign === null) {
            return $this->notFound();
        }
        $count = $this->service->send($campaign);

        return ApiResponse::success($this->row($campaign->fresh()), 200, "Comunicación enviada a {$count} contactos.");
    }

    public function groups(Request $request): JsonResponse
    {
        $rows = ContactGroup::query()->withoutGlobalScopes()->where('restaurant_id', (int) $request->user()->restaurant_id)
            ->withCount('contacts')->orderBy('name')->get();

        return ApiResponse::success($rows->map(fn (ContactGroup $g) => [
            'id' => $g->id, 'name' => $g->name, 'description' => $g->description, 'contacts_count' => (int) $g->contacts_count,
        ])->values()->all());
    }

    public function storeGroup(Request $request): JsonResponse
    {
        $rid = (int) $request->user()->restaurant_id;
        $group = ContactGroup::query()->create($request->validate(ContactService::groupRules($rid)) + ['restaurant_id' => $rid]);

        return ApiResponse::success(['id' => $group->id, 'name' => $group->name, 'description' => $group->description, 'contacts_count' => 0], 201, 'Grupo creado.');
    }

    public function addToGroup(Request $request, ContactService $contacts): JsonResponse
    {
        $data = $request->validate(ContactService::addToGroupRules());
        $result = $contacts->addToGroup((int) $request->user()->restaurant_id, (int) $data['group_id'], array_map('intval', $data['contact_ids']));
        if ($result === null) {
            return ApiResponse::error('Grupo no encontrado', 404, 'NOT_FOUND');
        }
        [$group, $count] = $result;

        return ApiResponse::success(['group_id' => $group->id, 'added' => $count, 'contacts_count' => $group->contacts()->count()], 200,
            $count.' contactos agregados a «'.$group->name.'».');
    }

    private function find(Request $request, int $id): ?Campaign
    {
        return Campaign::query()->withoutGlobalScopes()->where('restaurant_id', (int) $request->user()->restaurant_id)->find($id);
    }

    private function notFound(): JsonResponse
    {
        return ApiResponse::error('Comunicación no encontrada', 404, 'NOT_FOUND');
    }

    /** @return array<string, mixed> */
    private function row(Campaign $c): array
    {
        return [
            'id' => $c->id,
            'title' => $c->title,
            'body' => $c->body,
            'link' => $c->link,
            'send_email' => (bool) $c->send_email,
            'audience' => $c->audience ?? [],
            'status' => $c->status,
            'sent_at' => $c->sent_at?->toIso8601String(),
            'recipients_count' => (int) $c->recipients_count,
            'created_at' => $c->created_at?->toIso8601String(),
        ];
    }
}
