<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Core\ApiResponse;
use App\Models\Contact;
use App\Models\ContactGroup;
use App\Models\ContactTag;
use App\Services\Community\ContactService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Contactos de la organización (misma lógica y validaciones que la web). */
final class ContactOpsController extends ApiController
{
    public function index(Request $request, ContactService $service): JsonResponse
    {
        $restaurantId = $this->requireRestaurantId($request);
        if ($restaurantId instanceof JsonResponse) {
            return $restaurantId;
        }

        $filters = $request->only(['q', 'kind', 'tag_id', 'group_id', 'marketing']);
        $page = $service->query($restaurantId, $filters)->with(['tags:id,name', 'groups:id,name'])
            ->orderBy('name')->paginate(min(100, max(1, $request->integer('per_page', 30))));

        return ApiResponse::success([
            'data' => collect($page->items())->map(fn (Contact $c) => $this->presentar($c))->values()->all(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $contacto = $this->buscar($request, $id);
        if ($contacto instanceof JsonResponse) {
            return $contacto;
        }

        return ApiResponse::success($this->presentar($contacto->load(['tags:id,name', 'groups:id,name'])));
    }

    public function store(Request $request): JsonResponse
    {
        $restaurantId = $this->requireRestaurantId($request);
        if ($restaurantId instanceof JsonResponse) {
            return $restaurantId;
        }

        $data = $this->validar($request, $restaurantId);
        $contacto = Contact::query()->create($data + ['restaurant_id' => $restaurantId]);
        $this->sincronizar($contacto, $request, $restaurantId);

        return ApiResponse::success($this->presentar($contacto->load(['tags:id,name', 'groups:id,name'])), 201, 'Contacto creado');
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $contacto = $this->buscar($request, $id);
        if ($contacto instanceof JsonResponse) {
            return $contacto;
        }

        $data = $this->validar($request, (int) $contacto->restaurant_id, $contacto);
        $contacto->update($data);
        $this->sincronizar($contacto, $request, (int) $contacto->restaurant_id);

        return ApiResponse::success($this->presentar($contacto->fresh(['tags:id,name', 'groups:id,name'])), 200, 'Contacto actualizado');
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $contacto = $this->buscar($request, $id);
        if ($contacto instanceof JsonResponse) {
            return $contacto;
        }
        $contacto->delete();

        return ApiResponse::success(null, 200, 'Contacto eliminado');
    }

    /** @return Contact|JsonResponse */
    private function buscar(Request $request, int $id)
    {
        $restaurantId = $this->requireRestaurantId($request);
        if ($restaurantId instanceof JsonResponse) {
            return $restaurantId;
        }

        $contacto = Contact::query()->where('restaurant_id', $restaurantId)->find($id);

        return $contacto ?? ApiResponse::error('Contacto no encontrado', 404, 'NOT_FOUND');
    }

    private function validar(Request $request, int $restaurantId, ?Contact $actual = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'kind' => ['required', Rule::in(array_keys(Contact::KINDS))],
            'alias' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'document' => ['nullable', 'string', 'max:30'],
            'birth_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'accepts_marketing' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $data['accepts_marketing'] = $request->boolean('accepts_marketing');
        $data['is_active'] = $request->boolean('is_active', true);
        if ($data['accepts_marketing'] && ! $actual?->accepts_marketing) {
            $data['marketing_consent_at'] = now();
        }

        return $data;
    }

    private function sincronizar(Contact $contacto, Request $request, int $restaurantId): void
    {
        $nombres = collect(is_array($request->input('tags')) ? $request->input('tags') : [])
            ->map(fn ($t) => trim((string) $t))->filter()->unique();
        $contacto->tags()->sync($nombres->map(fn ($n) => ContactTag::query()->firstOrCreate(
            ['restaurant_id' => $restaurantId, 'name' => mb_substr($n, 0, 60)])->id)->all());

        $contacto->groups()->sync(ContactGroup::query()->where('restaurant_id', $restaurantId)
            ->whereIn('id', array_map('intval', (array) $request->input('group_ids', [])))->pluck('id')->all());
    }

    private function presentar(Contact $c): array
    {
        return [
            'id' => $c->id, 'name' => $c->name, 'alias' => $c->alias, 'kind' => $c->kind, 'kind_label' => $c->kindLabel(),
            'email' => $c->email, 'phone' => $c->phone, 'document' => $c->document,
            'birth_date' => optional($c->birth_date)->toDateString(), 'notes' => $c->notes,
            'accepts_marketing' => (bool) $c->accepts_marketing, 'is_active' => (bool) $c->is_active,
            'tags' => $c->relationLoaded('tags') ? $c->tags->pluck('name')->values()->all() : [],
            'groups' => $c->relationLoaded('groups') ? $c->groups->map(fn ($g) => ['id' => $g->id, 'name' => $g->name])->values()->all() : [],
        ];
    }

    private function requireRestaurantId(Request $request): int|JsonResponse
    {
        $rid = $request->user()?->restaurant_id;
        if (! $rid) {
            return ApiResponse::error('Usuario sin restaurante asignado', 403, 'NO_RESTAURANT');
        }

        return (int) $rid;
    }
}
