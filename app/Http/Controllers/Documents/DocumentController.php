<?php

namespace App\Http\Controllers\Documents;

use App\Http\Controllers\Concerns\OrganizationContext;
use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\Entrepreneur;
use App\Services\Documents\DocumentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentController extends Controller
{
    use OrganizationContext;

    public function __construct(private readonly DocumentService $service) {}

    public function index(Request $request): View
    {
        $this->requirePermission('documents.view');
        $q = $this->service->listQuery($this->user(), $this->org(), $request->filled('category') ? $request->string('category')->toString() : null)
            ->with(['entrepreneur', 'versions']);

        return view('documents.index', ['documents' => $q->paginate(30)->withQueryString(), 'canManage' => $this->service->canManage($this->user()),
            'canCreate' => $this->can('documents.create')]);
    }

    public function create(): View
    {
        $this->requirePermission('documents.create');

        return view('documents.create', ['entrepreneurs' => Entrepreneur::query()->where('restaurant_id', $this->org())->orderBy('business_name')->get(['id', 'business_name'])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->requirePermission('documents.create');
        $data = $request->validate(DocumentService::storeRules($this->org()));
        $document = $this->service->create($this->org(), $this->user(), $data, $request->file('file'), $request->boolean('publish'));

        return redirect()->route('documents.show', $document)->with('success', 'Documento guardado.');
    }

    public function show(Document $document): View
    {
        $this->ensureOrg($document);
        abort_unless($this->service->canView($this->user(), $document), 403);

        return view('documents.show', ['document' => $document->load(['entrepreneur', 'versions.uploader']), 'canManage' => $this->service->canManage($this->user())]);
    }

    public function update(Request $request, Document $document): RedirectResponse
    {
        $this->ensureOrg($document);
        abort_unless($this->service->canManage($this->user()), 403);
        $sent = $this->service->updateDocument($document, $request->validate(DocumentService::updateRules()));

        return back()->with('success', 'Documento actualizado.'.($sent ? " Se avisó a {$sent} personas." : ''));
    }

    public function storeVersion(Request $request, Document $document): RedirectResponse
    {
        $this->ensureOrg($document);
        abort_unless($this->service->canManage($this->user()), 403);
        $request->validate(DocumentService::versionRules());
        $v = $this->service->addVersion($document, $request->file('file'), $this->user(), $request->input('note'));

        return back()->with('success', "Versión {$v->version} subida.");
    }

    public function download(Document $document, DocumentVersion $version): StreamedResponse
    {
        $this->ensureOrg($document);
        abort_unless($version->document_id === $document->id && $this->service->canView($this->user(), $document), 404);
        abort_unless(Storage::disk(DocumentService::DISK)->exists($version->path), 404, 'El archivo ya no está disponible.');

        return Storage::disk(DocumentService::DISK)->download($version->path, $version->original_name);
    }
}
