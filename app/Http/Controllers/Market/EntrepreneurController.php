<?php

namespace App\Http\Controllers\Market;

use App\Http\Controllers\Concerns\OrganizationContext;
use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Models\Document;
use App\Models\Entrepreneur;
use App\Models\EntrepreneurGroup;
use App\Services\Documents\DocumentService;
use App\Services\Market\ConsignmentService;
use App\Services\Market\MarketCatalogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class EntrepreneurController extends Controller
{
    use OrganizationContext;

    public function __construct(private readonly MarketCatalogService $catalog) {}

    public function index(Request $request): View
    {
        $this->requirePermission('market.view');
        $q = Entrepreneur::query()->where('restaurant_id', $this->org())->with('groups')->withCount('products')->orderBy('business_name');
        if (($own = $this->ownEntrepreneurId()) !== null) {
            $q->whereKey($own);
        }
        if ($request->filled('group_id')) {
            $q->whereHas('groups', fn ($g) => $g->whereKey((int) $request->input('group_id')));
        }

        return view('market.entrepreneurs.index', [
            'entrepreneurs' => $q->get(),
            'groups' => EntrepreneurGroup::query()->where('restaurant_id', $this->org())->withCount('entrepreneurs')->orderBy('name')->get(),
            'canCreate' => $this->can('market.create'),
        ]);
    }

    public function create(): View
    {
        $this->requirePermission('market.create');

        return view('market.entrepreneurs.form', $this->formData(new Entrepreneur(['is_active' => true])));
    }

    public function store(Request $request): RedirectResponse
    {
        $this->requirePermission('market.create');
        $entrepreneur = $this->catalog->createEntrepreneur($this->org(), $this->validated($request), $this->groupIds($request));

        return redirect()->route('market.entrepreneurs.show', $entrepreneur)->with('success', 'Emprendedor creado.');
    }

    public function show(Entrepreneur $entrepreneur, ConsignmentService $consignments): View
    {
        $this->authorizeEntrepreneur($entrepreneur);

        return view('market.entrepreneurs.show', [
            'entrepreneur' => $entrepreneur->load(['contact', 'groups']),
            'products' => $entrepreneur->products()->orderBy('name')->get(),
            'consignments' => $entrepreneur->consignments()->latest('received_on')->get()->map(fn ($c) => ['c' => $c, 'b' => $consignments->balance($c)]),
            'documents' => Document::query()->where('restaurant_id', $this->org())->where('entrepreneur_id', $entrepreneur->id)->with('versions')->latest()->get(),
            'canEdit' => $this->can('market.update'),
            'canDocs' => $this->can('documents.create'),
        ]);
    }

    public function edit(Entrepreneur $entrepreneur): View
    {
        $this->ensureOrg($entrepreneur);
        $this->requirePermission('market.update');

        return view('market.entrepreneurs.form', $this->formData($entrepreneur));
    }

    public function update(Request $request, Entrepreneur $entrepreneur): RedirectResponse
    {
        $this->ensureOrg($entrepreneur);
        $this->requirePermission('market.update');
        $this->catalog->updateEntrepreneur($entrepreneur, $this->validated($request), $this->groupIds($request));

        return redirect()->route('market.entrepreneurs.show', $entrepreneur)->with('success', 'Emprendedor actualizado.');
    }

    public function storeGroup(Request $request): RedirectResponse
    {
        $this->requirePermission('market.create');
        $data = $request->validate(['name' => ['required', 'string', 'max:255', Rule::unique('entrepreneur_groups')->where('restaurant_id', $this->org())],
            'description' => ['nullable', 'string', 'max:255']]);
        EntrepreneurGroup::query()->create($data + ['restaurant_id' => $this->org()]);

        return back()->with('success', 'Grupo de emprendedores creado.');
    }

    public function brandManual(Entrepreneur $entrepreneur, DocumentService $documents): RedirectResponse
    {
        $this->ensureOrg($entrepreneur);
        $this->requirePermission('documents.create');
        $version = $documents->generateBrandManual($entrepreneur, $this->user());

        return redirect()->route('documents.show', $version->document_id)->with('success', "Manual de marca generado (versión {$version->version}).");
    }

    private function authorizeEntrepreneur(Entrepreneur $entrepreneur): void
    {
        $this->ensureOrg($entrepreneur);
        $this->requirePermission('market.view');
        $own = $this->ownEntrepreneurId();
        abort_if($own !== null && $own !== $entrepreneur->id, 403, 'Sólo ves tu propio emprendimiento.');
    }

    private function validated(Request $request): array
    {
        return $this->catalog->entrepreneurFields($request->validate(MarketCatalogService::entrepreneurRules($this->org())), $request->boolean('is_active', true));
    }

    private function groupIds(Request $request): array
    {
        return (array) $request->input('group_ids', []);
    }

    private function formData(Entrepreneur $entrepreneur): array
    {
        return [
            'entrepreneur' => $entrepreneur,
            'contacts' => Contact::query()->where('restaurant_id', $this->org())->where('is_active', true)->orderByRaw("kind = 'EMPRENDEDOR' DESC")->orderBy('name')->get(['id', 'name', 'kind']),
            'groups' => EntrepreneurGroup::query()->where('restaurant_id', $this->org())->orderBy('name')->get(),
        ];
    }
}
