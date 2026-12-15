<?php

declare(strict_types=1);

namespace App\Services\Community;

use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\Contact;
use App\Models\User;
use App\Services\Notifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Envía una comunicación de difusión. Sólo llega a contactos activos que aceptaron recibir
 * comunicaciones (accepts_marketing): con cuenta, como aviso en la app; con email y si la
 * campaña lo pide, por correo. Cada destinatario queda registrado.
 */
final class CampaignService
{
    public function __construct(private readonly ContactService $contacts, private readonly Notifier $notifier) {}

    public function recipientsQuery(Campaign $campaign)
    {
        return $this->contacts->query((int) $campaign->restaurant_id, ($campaign->audience ?? []) + ['marketing' => true]);
    }

    /** @return array<string, list<mixed>> */
    public static function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'], 'body' => ['required', 'string', 'max:5000'], 'link' => ['nullable', 'url', 'max:255'],
            'send_email' => ['nullable', 'boolean'],
            'kind' => ['nullable', 'array'], 'kind.*' => [Rule::in(array_keys(Contact::KINDS))],
            'tag_id' => ['nullable', 'array'], 'tag_id.*' => ['integer'], 'group_id' => ['nullable', 'array'], 'group_id.*' => ['integer'],
            'workshop_id' => ['nullable', 'array'], 'workshop_id.*' => ['integer'],
        ];
    }

    /** @param  array<string, mixed>  $data  validado con rules() */
    public function createDraft(int $restaurantId, User $by, array $data, bool $sendEmail): Campaign
    {
        return Campaign::query()->create([
            'restaurant_id' => $restaurantId, 'created_by' => $by->id, 'title' => $data['title'], 'body' => $data['body'],
            'link' => $data['link'] ?? null, 'send_email' => $sendEmail,
            'audience' => array_filter(['kind' => $data['kind'] ?? null, 'tag_id' => $data['tag_id'] ?? null,
                'group_id' => $data['group_id'] ?? null, 'workshop_id' => $data['workshop_id'] ?? null]),
        ]);
    }

    /**
     * Envía una sola vez: la fila de la campaña se bloquea mientras se envía, así un segundo envío
     * simultáneo (doble toque, web y app a la vez) espera y encuentra la campaña ya ENVIADA.
     *
     * @return int destinatarios alcanzados
     */
    public function send(Campaign $campaign): int
    {
        return DB::transaction(function () use ($campaign) {
            $locked = Campaign::query()->withoutGlobalScopes()->whereKey($campaign->id)->lockForUpdate()->first();
            if ($locked === null || $locked->status !== 'BORRADOR') {
                throw ValidationException::withMessages(['campaign' => 'Esta comunicación ya se envió.']);
            }
            $count = $this->deliver($locked);
            $campaign->setRawAttributes($locked->getAttributes(), true);

            return $count;
        });
    }

    private function deliver(Campaign $campaign): int
    {
        $count = 0;
        $this->recipientsQuery($campaign)->with('user')->chunkById(200, function ($chunk) use ($campaign, &$count) {
            /** @var Contact $contact */
            foreach ($chunk as $contact) {
                $channels = [];
                if ($contact->user && $this->notifier->send($contact->user, 'difusion', $campaign->title, $campaign->body,
                    $campaign->link, "campaign:{$campaign->id}", (int) $campaign->restaurant_id)) {
                    $channels[] = 'app';
                }
                if ($campaign->send_email && filled($contact->email)) {
                    try {
                        Mail::raw($campaign->body.($campaign->link ? "\n\n".$campaign->link : '')."\n\nRecibís este correo porque aceptaste novedades. Para dejar de recibirlas, respondé este correo.",
                            fn ($m) => $m->to($contact->email)->subject($campaign->title));
                        $channels[] = 'email';
                    } catch (Throwable $e) {
                        Log::warning('Campaña: falló el correo', ['contact_id' => $contact->id, 'error' => $e->getMessage()]);
                    }
                }
                CampaignRecipient::query()->updateOrCreate(['campaign_id' => $campaign->id, 'contact_id' => $contact->id], ['channels' => implode(',', $channels)]);
                $count++;
            }
        });

        $campaign->update(['status' => 'ENVIADA', 'sent_at' => now(), 'recipients_count' => $count]);

        return $count;
    }
}
