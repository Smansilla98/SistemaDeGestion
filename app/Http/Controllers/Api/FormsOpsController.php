<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Core\ApiResponse;
use App\Models\FormSource;
use App\Models\FormSourceRow;
use App\Models\User;
use App\Services\Forms\FormImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * API de la app para formularios externos (Google Forms vinculados a una planilla).
 * Reglas de importación, validación de links y deduplicación viven en FormImportService;
 * acá sólo se traduce a JSON y se acota a la organización del usuario.
 */
final class FormsOpsController extends ApiController
{
    private const ROW_STATUSES = ['IMPORTADA', 'ERROR', 'OMITIDA'];

    public function __construct(private readonly FormImportService $service) {}

    public function index(Request $request): JsonResponse
    {
        $rid = $this->orgId($request->user());
        $sources = $this->sourcesQuery($rid)->latest()->get();

        return ApiResponse::success($sources->map(fn (FormSource $s) => $this->sourceRow($s))->values()->all());
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $source = $this->find($request->user(), $id);
        if ($source === null) {
            return ApiResponse::error('Formulario no encontrado', 404, 'NOT_FOUND');
        }
        $data = $request->validate(['estado' => ['nullable', Rule::in(self::ROW_STATUSES)]]);

        $rows = $source->rows()
            ->when($data['estado'] ?? null, fn ($q, $estado) => $q->where('status', $estado))
            ->latest('id')->paginate(30);

        return ApiResponse::success([
            'source' => $this->sourceRow($source),
            // Aditivo: datos para editar el mapeo de columnas desde la app.
            'mapping' => [
                'headers' => array_values((array) $source->headers),
                'fields' => FormSource::FIELDS,
                'current' => (array) ($source->mapping ?? []),
            ],
            'counts' => $source->rows()->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status')->all(),
            'rows' => collect($rows->items())->map(fn (FormSourceRow $r) => $this->rowData($r))->values()->all(),
            'rows_meta' => [
                'current_page' => $rows->currentPage(),
                'last_page' => $rows->lastPage(),
                'per_page' => $rows->perPage(),
                'total' => $rows->total(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $rid = $this->orgId($user);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'target' => ['required', Rule::in(array_keys(FormSource::TARGETS))],
            'sheet_url' => ['required', 'url', 'max:500', function (string $attr, mixed $value, \Closure $fail) {
                try {
                    FormImportService::csvUrl((string) $value); // misma regla que la web
                } catch (ValidationException $e) {
                    $fail(collect($e->errors())->flatten()->first() ?? 'Link de planilla no válido.');
                }
            }],
            'contact_kind' => ['nullable', 'string', 'max:20'],
            'tags' => ['nullable', 'string', 'max:255'],
            'auto_sync' => ['nullable', 'boolean'],
        ]);

        // Primero se baja la planilla: si no se puede leer, no queda una fuente a medio crear.
        $table = $this->service->fetchSheet($data['sheet_url']);
        if ($table['headers'] === []) {
            throw ValidationException::withMessages(['sheet_url' => 'La planilla está vacía.']);
        }

        $source = DB::transaction(function () use ($data, $rid, $user, $table) {
            $source = FormSource::query()->create([
                'restaurant_id' => $rid,
                'name' => $data['name'],
                'target' => $data['target'],
                'sheet_url' => $data['sheet_url'],
                'contact_kind' => $data['contact_kind'] ?? null,
                'tags' => $data['tags'] ?? null,
                'auto_sync' => (bool) ($data['auto_sync'] ?? false),
                'is_active' => true,
                'created_by' => $user->id,
            ]);
            $this->service->storeDataset($source, $table);

            return $source;
        });

        return ApiResponse::success($this->sourceRow($source->fresh()), 201, 'Formulario creado. Revisá el mapeo de columnas desde la web antes de importar.');
    }

    public function sync(Request $request, int $id): JsonResponse
    {
        $source = $this->find($request->user(), $id);
        if ($source === null) {
            return ApiResponse::error('Formulario no encontrado', 404, 'NOT_FOUND');
        }
        if (! $source->sheet_url) {
            throw ValidationException::withMessages(['sheet_url' => 'Este formulario no tiene link de planilla. Subí el archivo desde la web.']);
        }

        $r = $this->service->sync($source);
        $summary = "Importadas: {$r['imported']} · para revisar: {$r['errors']} · omitidas: {$r['skipped']}.";

        return ApiResponse::success(['imported' => $r['imported'], 'errors' => $r['errors'], 'skipped' => $r['skipped'],
            'source' => $this->sourceRow($source->fresh())], 200, $summary);
    }

    /** Edita la fuente con la misma validación que la web (link de Google, taller/categoría de la organización). */
    public function update(Request $request, int $id): JsonResponse
    {
        $source = $this->find($request->user(), $id);
        if ($source === null) {
            return ApiResponse::error('Formulario no encontrado', 404, 'NOT_FOUND');
        }
        $source->update($this->service->validatedSource($request->all(), (int) $source->restaurant_id));

        return ApiResponse::success($this->sourceRow($this->find($request->user(), $id)) + [
            'workshop_id' => $source->workshop_id,
            'activity_category_id' => $source->activity_category_id,
            'contact_kind' => $source->contact_kind,
            'tags' => $source->tags,
        ], 200, 'Formulario actualizado.');
    }

    /** Guarda qué columna va a cada campo e importa lo pendiente. */
    public function mapping(Request $request, int $id): JsonResponse
    {
        $source = $this->find($request->user(), $id);
        if ($source === null) {
            return ApiResponse::error('Formulario no encontrado', 404, 'NOT_FOUND');
        }
        $r = $this->service->saveMapping($source, $request->all());

        return ApiResponse::success(['imported' => $r['imported'], 'errors' => $r['errors'], 'skipped' => $r['skipped'],
            'mapping' => $source->fresh()->mapping, 'source' => $this->sourceRow($this->find($request->user(), $id))], 200,
            "Importadas: {$r['imported']} · para revisar: {$r['errors']} · omitidas: {$r['skipped']}.");
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $source = $this->find($request->user(), $id);
        if ($source === null) {
            return ApiResponse::error('Formulario no encontrado', 404, 'NOT_FOUND');
        }
        $source->delete(); // los contactos, inscripciones y actividades ya importados se conservan

        return ApiResponse::success(null, 200, 'Formulario quitado. Lo que ya se importó se conserva.');
    }

    private function orgId(User $user): int
    {
        return (int) $user->restaurant_id;
    }

    /** Sólo formularios de la organización del usuario: lo ajeno responde 404. */
    private function find(User $user, int $id): ?FormSource
    {
        return $this->sourcesQuery($this->orgId($user))->whereKey($id)->first();
    }

    private function sourcesQuery(int $rid)
    {
        return FormSource::withoutGlobalScopes()->where('restaurant_id', $rid)
            ->withCount(['rows as imported_count' => fn ($q) => $q->where('status', 'IMPORTADA'),
                'rows as error_count' => fn ($q) => $q->where('status', 'ERROR')]);
    }

    /** @return array<string, mixed> */
    private function sourceRow(FormSource $s): array
    {
        return [
            'id' => $s->id,
            'name' => $s->name,
            'target' => $s->target,
            'target_label' => $s->targetLabel(),
            'sheet_url' => $s->sheet_url,
            'is_active' => (bool) $s->is_active,
            'auto_sync' => (bool) $s->auto_sync,
            'last_synced_at' => $s->last_synced_at?->toIso8601String(),
            'last_error' => $s->last_error,
            'pending_count' => $this->service->pendingCount($s),
            'imported_count' => (int) ($s->imported_count ?? $s->rows()->where('status', 'IMPORTADA')->count()),
            'error_count' => (int) ($s->error_count ?? $s->rows()->where('status', 'ERROR')->count()),
        ];
    }

    /** @return array<string, mixed> */
    private function rowData(FormSourceRow $r): array
    {
        return [
            'id' => $r->id,
            'status' => $r->status,
            'message' => $r->message,
            'contact_id' => $r->contact_id,
            'data' => $r->data,
        ];
    }
}
