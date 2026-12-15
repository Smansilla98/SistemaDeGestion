<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Paridad;

use App\Core\ApiResponse;
use App\Http\Controllers\Api\ApiController;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\User;
use App\Services\Documents\DocumentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/**
 * API de la app para documentos con versiones. Alcance, validaciones y publicación viven en
 * DocumentService (los mismos que la web): gestión ve todo; el resto, lo publicado para
 * miembros y lo de su emprendimiento. Lo de otra organización responde 404.
 */
final class DocumentOpsController extends ApiController
{
    public function __construct(private readonly DocumentService $service) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'category' => ['nullable', Rule::in(array_keys(Document::CATEGORIES))],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $page = $this->service->listQuery($user, (int) $user->restaurant_id, $data['category'] ?? null)
            ->with(['entrepreneur' => fn ($q) => $q->withoutGlobalScopes(), 'versions'])
            ->paginate((int) ($data['per_page'] ?? 30))
            ->through(fn (Document $d) => $this->row($d));

        return ApiResponse::paginated($page, null, [
            'can_manage' => $this->service->canManage($user),
            'categories' => Document::CATEGORIES,
            'visibilities' => Document::VISIBILITIES,
        ]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $document = $this->find($user, $id);
        if ($document === null) {
            return $this->notFound();
        }
        if (! $this->service->canView($user, $document)) {
            return ApiResponse::error('No tenés acceso a este documento', 403, 'FORBIDDEN');
        }
        $document->load(['entrepreneur' => fn ($q) => $q->withoutGlobalScopes(), 'versions.uploader']);

        return ApiResponse::success($this->row($document) + [
            'can_manage' => $this->service->canManage($user),
            'versions' => $document->versions->map(fn (DocumentVersion $v) => $this->versionRow($document, $v) + [
                'uploaded_by' => $v->uploader?->name,
            ])->values()->all(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $rid = (int) $user->restaurant_id;
        $data = $request->validate(DocumentService::storeRules($rid));
        $document = $this->service->create($rid, $user, $data, $request->file('file'), $request->boolean('publish'));

        return ApiResponse::success($this->row($document->fresh(['entrepreneur', 'versions'])), 201, 'Documento guardado.');
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $document = $this->find($user, $id);
        if ($document === null) {
            return $this->notFound();
        }
        if (! $this->service->canManage($user)) {
            return ApiResponse::error('No tenés permiso para editar documentos', 403, 'FORBIDDEN');
        }
        $sent = $this->service->updateDocument($document, $request->validate(DocumentService::updateRules()));

        return ApiResponse::success($this->row($document->fresh(['entrepreneur', 'versions'])) + ['notified' => $sent], 200,
            'Documento actualizado.'.($sent ? " Se avisó a {$sent} personas." : ''));
    }

    public function storeVersion(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $document = $this->find($user, $id);
        if ($document === null) {
            return $this->notFound();
        }
        if (! $this->service->canManage($user)) {
            return ApiResponse::error('No tenés permiso para subir versiones', 403, 'FORBIDDEN');
        }
        $request->validate(DocumentService::versionRules());
        $version = $this->service->addVersion($document, $request->file('file'), $user, $request->input('note'));

        return ApiResponse::success($this->versionRow($document, $version), 201, "Versión {$version->version} subida.");
    }

    /** Descarga binaria autorizada por JWT; misma regla que la web (canView, si no 404). */
    public function download(Request $request, int $id, int $version): Response
    {
        $user = $request->user();
        $document = $this->find($user, $id);
        $model = $document?->versions()->whereKey($version)->first();
        if ($document === null || $model === null || ! $this->service->canView($user, $document)) {
            return $this->notFound();
        }
        if (! Storage::disk(DocumentService::DISK)->exists($model->path)) {
            return ApiResponse::error('El archivo ya no está disponible.', 404, 'FILE_MISSING');
        }

        return Storage::disk(DocumentService::DISK)->download($model->path, $model->original_name);
    }

    private function find(User $user, int $id): ?Document
    {
        return Document::query()->withoutGlobalScopes()->where('restaurant_id', (int) $user->restaurant_id)->find($id);
    }

    private function notFound(): JsonResponse
    {
        return ApiResponse::error('Documento no encontrado', 404, 'NOT_FOUND');
    }

    /** @return array<string, mixed> */
    private function row(Document $d): array
    {
        $latest = $d->relationLoaded('versions') ? $d->versions->first() : $d->latestVersion();

        return [
            'id' => $d->id,
            'title' => $d->title,
            'description' => $d->description,
            'category' => $d->category,
            'category_label' => Document::CATEGORIES[$d->category] ?? $d->category,
            'visibility' => $d->visibility,
            'visibility_label' => Document::VISIBILITIES[$d->visibility] ?? $d->visibility,
            'status' => $d->status,
            'published_at' => $d->published_at?->toIso8601String(),
            'updated_at' => $d->updated_at?->toIso8601String(),
            'entrepreneur' => $d->entrepreneur ? ['id' => $d->entrepreneur->id, 'name' => $d->entrepreneur->business_name] : null,
            'versions_count' => $d->relationLoaded('versions') ? $d->versions->count() : $d->versions()->count(),
            'latest_version' => $latest ? $this->versionRow($d, $latest) : null,
        ];
    }

    /** @return array<string, mixed> */
    private function versionRow(Document $d, DocumentVersion $v): array
    {
        return [
            'id' => $v->id,
            'version' => (int) $v->version,
            'original_name' => $v->original_name,
            'mime' => $v->mime,
            'size' => (int) $v->size,
            'note' => $v->note,
            'created_at' => $v->created_at?->toIso8601String(),
            'download_url' => url("/api/documents/{$d->id}/versions/{$v->id}/download"),
        ];
    }
}
