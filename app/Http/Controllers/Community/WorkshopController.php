<?php

namespace App\Http\Controllers\Community;

use App\Exceptions\StockInsuficienteException;
use App\Http\Controllers\Concerns\OrganizationContext;
use App\Http\Controllers\Controller;
use App\Models\ActivityCategory;
use App\Models\Contact;
use App\Models\DistributionRule;
use App\Models\MarketProduct;
use App\Models\Product;
use App\Models\Stock;
use App\Models\StockMovement;
use App\Models\Workshop;
use App\Models\WorkshopAttendance;
use App\Models\WorkshopEnrollment;
use App\Models\WorkshopEvaluation;
use App\Models\WorkshopSchedule;
use App\Models\WorkshopSession;
use App\Services\Community\ContactService;
use App\Services\Community\TeacherDirectory;
use App\Services\Community\WorkshopService;
use App\Services\Finance\ActivityFinanceService;
use App\Services\Finance\RentabilidadTallerService;
use App\Services\Market\MarketStockService;
use App\Services\Stock\StockEspacioService;
use App\Services\StockService;
use App\Support\OrdenPorLista;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class WorkshopController extends Controller
{
    use OrganizationContext;

    public function __construct(private readonly WorkshopService $service, private readonly TeacherDirectory $teachers) {}

    public function index(Request $request): View
    {
        $q = Workshop::query()->where('restaurant_id', $this->org())->with(['teacher', 'schedules'])
            ->withCount([
                'enrollments as active_count' => fn ($e) => $e->where('status', WorkshopEnrollment::ACTIVA),
                'enrollments as waiting_count' => fn ($e) => $e->where('status', WorkshopEnrollment::EN_ESPERA),
            ])->orderByRaw(OrdenPorLista::sql('status', ['ABIERTO', 'EN_CURSO', 'PROPUESTA', 'CERRADO', 'FINALIZADO']))->orderBy('name');
        if ($this->isTeacherOnly()) {
            $q->whereHas('teacher', fn ($t) => $t->where('user_id', $this->user()->id));
        }
        if ($request->filled('status')) {
            $q->where('status', $request->string('status')->toString());
        }
        if ($request->filled('categoria')) {
            $q->where('activity_category_id', $request->integer('categoria'));
        }

        return view('workshops.index', ['workshops' => $q->with('category')->get(), 'canFinance' => $this->can('finance.view'),
            'canCreate' => $this->can('workshops.create'),
            'categories' => ActivityCategory::query()->where('restaurant_id', $this->org())->orderBy('name')->get()]);
    }

    public function create(): View
    {
        $this->requirePermission('workshops.create');

        return view('workshops.form', $this->formData(new Workshop(['status' => 'ABIERTO'])));
    }

    public function store(Request $request): RedirectResponse
    {
        $this->requirePermission('workshops.create');
        $workshop = Workshop::query()->create($this->validated($request) + ['restaurant_id' => $this->org()]);
        $this->syncSchedules($workshop, $request);
        $n = $this->service->syncUpcomingSessions($workshop);

        return redirect()->route('workshops.show', $workshop)->with('success', 'Taller creado.'.$this->sessionsNote($workshop, $n));
    }

    public function edit(Workshop $workshop): View
    {
        $this->ensureOrg($workshop);
        $this->requirePermission('workshops.update');

        return view('workshops.form', $this->formData($workshop));
    }

    public function update(Request $request, Workshop $workshop): RedirectResponse
    {
        $this->ensureOrg($workshop);
        $this->requirePermission('workshops.update');
        $data = $this->validated($request);
        $workshop->update($data + $this->feeHistory($workshop, $data['fee_cents'], $request->boolean('fee_fix')));
        $this->syncSchedules($workshop, $request);
        $n = $this->service->syncUpcomingSessions($workshop);
        $entraron = collect($this->service->promoteWaitlist($workshop))->map(fn (WorkshopEnrollment $e) => $e->contact?->name)->filter()->implode(', ');

        return redirect()->route('workshops.show', $workshop)->with('success', 'Taller actualizado.'.$this->sessionsNote($workshop, $n)
            .($entraron !== '' ? " Pasaron de la lista de espera a inscriptos: {$entraron}." : ''));
    }

    public function show(Workshop $workshop, ActivityFinanceService $finance): View
    {
        $this->authorizeView($workshop);
        $workshop->load(['teacher', 'schedules', 'distributionRule']);

        return view('workshops.show', [
            'workshop' => $workshop,
            'enrollments' => $workshop->enrollments()->with('contact')->orderByRaw(OrdenPorLista::sql('status', ['ACTIVA', 'EN_ESPERA', 'FINALIZADA', 'CANCELADA']))
                ->orderBy('waitlist_position')->get(),
            'sessions' => $workshop->sessions()->withCount(['attendances as present_count' => fn ($q) => $q->whereIn('status', ['PRESENTE', 'TARDE'])])
                ->whereBetween('date', [today()->subDays(21), today()->addDays(35)])->get(),
            'evaluations' => $workshop->evaluations()->with('contact')->latest('evaluated_on')->get(),
            'absences' => $this->service->consecutiveAbsences($workshop),
            'balances' => $finance->enrollmentBalances($workshop),
            'contacts' => $this->can('workshops.update') ? Contact::query()->where('restaurant_id', $this->org())->where('is_active', true)->orderBy('name')->get(['id', 'name', 'kind']) : collect(),
            'canManage' => $this->can('workshops.update'),
            'canAttend' => $this->can('workshops.attendance'),
            'canFinance' => $this->can('finance.view'),
            'canDelete' => $this->can('workshops.delete'),
            'consumos' => $this->can('workshops.attendance') ? $this->consumosDelTaller($workshop) : collect(),
            'productosEspacio' => $this->can('workshops.attendance')
                ? app(StockEspacioService::class)->filas($this->org())
                    ->filter(fn (array $f) => $f['activo'] && in_array($f['origen'], [StockEspacioService::ORIGEN_ESPACIO, StockEspacioService::ORIGEN_BAR], true))
                    ->values()
                : collect(),
        ]);
    }

    /** Rentabilidad por taller: cuánto le queda al espacio, con colores y franjas semanales. */
    public function rentabilidad(RentabilidadTallerService $rentabilidad): View
    {
        $this->requirePermission('finance.view');

        return view('workshops.rentabilidad', [
            'datos' => $rentabilidad->calcular($this->org()),
            'dias' => [1 => 'Lunes', 2 => 'Martes', 3 => 'Miércoles', 4 => 'Jueves', 5 => 'Viernes', 6 => 'Sábado', 7 => 'Domingo'],
        ]);
    }

    /**
     * Consumo del espacio durante un taller. El producto llega como «market:ID» (stock del espacio de Feria)
     * o «bar:ID» (insumo o producto del bar). Ambos descuentan del stock real y quedan asociados al taller.
     */
    public function storeConsumo(Request $request, Workshop $workshop, MarketStockService $stock, StockService $stockBar): RedirectResponse
    {
        $this->ensureOrg($workshop);
        $this->requirePermission('workshops.attendance');

        $data = $request->validate([
            'producto' => ['required', 'string', 'regex:/^(market|bar):[0-9]+$/'],
            'quantity' => ['required', 'numeric', 'gt:0', 'max:100000'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);
        [$tipo, $id] = explode(':', $data['producto']);

        try {
            if ($tipo === 'market') {
                $producto = MarketProduct::query()->where('restaurant_id', $this->org())->findOrFail((int) $id);
                $stock->consumoTaller($producto, (float) $data['quantity'], $this->user(), $workshop, $data['note'] ?? null);
                $nombre = $producto->name;
                $quedan = MarketStockService::qty((float) $producto->fresh()->stock_quantity).' '.$producto->unit;
            } else {
                if ((float) $data['quantity'] !== (float) (int) $data['quantity']) {
                    throw ValidationException::withMessages(['quantity' => 'Para productos del bar la cantidad tiene que ser un número entero.']);
                }
                $producto = Product::query()->where('restaurant_id', $this->org())->findOrFail((int) $id);
                $stockBar->recordMovement([
                    'restaurant_id' => $this->org(),
                    'product_id' => $producto->id,
                    'user_id' => $this->user()->id,
                    'type' => 'SALIDA',
                    'quantity' => (int) $data['quantity'],
                    'reason' => $data['note'] ?: 'Consumo en taller: '.$workshop->name,
                    'reference' => 'taller:'.$workshop->id,
                ]);
                $nombre = $producto->name;
                $quedan = (int) Stock::query()->where('restaurant_id', $this->org())->where('product_id', $producto->id)->value('quantity').' '.($producto->unit ?: 'unidad');
            }
        } catch (StockInsuficienteException $e) {
            return back()->withErrors(['quantity' => $e->getMessage()])->withInput();
        }

        return back()->with('success', 'Consumo registrado: '.$nombre.'. Quedan '.$quedan.'.');
    }

    /** Consumos de un taller: del espacio (Feria) y del bar, en una sola lista. */
    private function consumosDelTaller(Workshop $workshop): Collection
    {
        $espacio = $workshop->consumos()->with('product')->latest('id')->limit(10)->get()->map(fn ($m) => [
            'producto' => $m->product?->name, 'cantidad' => abs((float) $m->quantity), 'unidad' => $m->product?->unit,
            'nota' => $m->note, 'fecha' => $m->created_at,
        ]);
        $bar = StockMovement::query()->where('restaurant_id', $this->org())->where('reference', 'taller:'.$workshop->id)
            ->where('type', 'SALIDA')->with('product')->latest('id')->limit(10)->get()->map(fn ($m) => [
                'producto' => $m->product?->name, 'cantidad' => abs((float) $m->quantity), 'unidad' => $m->product?->unit ?: 'unidad',
                'nota' => $m->reason, 'fecha' => $m->created_at,
            ]);

        return $espacio->concat($bar)->sortByDesc('fecha')->take(10)->values();
    }

    /**
     * Borra el taller con sus horarios, clases, evaluaciones y asistencias (cascada de la base).
     * No se borra si tiene historial: inscripciones, movimientos de finanzas, repartos o consumos de
     * stock. Esos registros no tienen cascada (o perderían el historial de cobros y de stock), así que
     * el taller se cierra en lugar de eliminarse.
     */
    public function destroy(Workshop $workshop): RedirectResponse
    {
        $this->ensureOrg($workshop);
        $this->requirePermission('workshops.delete');

        $tieneHistorial = $workshop->enrollments()->exists()
            || $workshop->entries()->exists()
            || $workshop->payouts()->exists()
            || $workshop->consumos()->exists()
            || StockMovement::query()->where('restaurant_id', $this->org())->where('reference', 'taller:'.$workshop->id)->exists();
        if ($tieneHistorial) {
            return back()->with('error', 'No se puede eliminar: tiene inscripciones, movimientos de finanzas o consumos de stock. Cambiá el estado a Cerrado en su lugar.');
        }

        $nombre = $workshop->name;
        $workshop->delete();

        return redirect()->route('workshops.index')->with('success', "Taller «{$nombre}» eliminado.");
    }

    // ── Inscripciones ─────────────────────────────────────────────────────────

    public function enroll(Request $request, Workshop $workshop): RedirectResponse
    {
        $this->ensureOrg($workshop);
        $this->requirePermission('workshops.update');
        $data = $request->validate(['contact_id' => ['nullable', 'integer'], 'new_name' => ['nullable', 'string', 'max:255'],
            'new_phone' => ['nullable', 'string', 'max:40'], 'new_email' => ['nullable', 'email', 'max:255'], 'note' => ['nullable', 'string', 'max:255']]);

        if (! empty($data['contact_id'])) {
            $contact = Contact::query()->where('restaurant_id', $this->org())->findOrFail($data['contact_id']);
        } else {
            $request->validate(['new_name' => ['required']], ['new_name.required' => 'Elegí un contacto o escribí el nombre de la persona.']);
            // Si ya existe (mismo email o teléfono; sin ninguno, mismo nombre) se inscribe a esa persona.
            $contact = app(ContactService::class)->findOrCreate($this->org(), $data['new_name'], $data['new_email'] ?? null, $data['new_phone'] ?? null, 'ALUMNO');
        }
        $enrollment = $this->service->enroll($workshop, $contact, $data['note'] ?? null, null, 'cargada por '.$this->user()->name);

        return back()->with('success', $enrollment->status === WorkshopEnrollment::ACTIVA
            ? "{$contact->name} quedó inscripto/a."
            : "El taller está completo: {$contact->name} quedó en lista de espera (lugar {$enrollment->waitlist_position}).");
    }

    public function cancelEnrollment(Workshop $workshop, WorkshopEnrollment $enrollment): RedirectResponse
    {
        $this->ensureOrg($workshop);
        $this->requirePermission('workshops.update');
        abort_unless($enrollment->workshop_id === $workshop->id, 404);
        $promoted = $this->service->cancel($enrollment);

        return back()->with('success', 'Inscripción cancelada.'.($promoted ? " {$promoted->contact->name} pasó de la lista de espera a inscripto/a." : ''));
    }

    /** Corrige una inscripción mal cargada: datos de la persona, estado, fecha y nota. */
    public function updateEnrollment(Request $request, Workshop $workshop, WorkshopEnrollment $enrollment): RedirectResponse
    {
        $this->ensureOrg($workshop);
        $this->requirePermission('workshops.update');
        abort_unless($enrollment->workshop_id === $workshop->id, 404);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'], 'phone' => ['nullable', 'string', 'max:40'], 'email' => ['nullable', 'email', 'max:255'],
            'status' => ['required', Rule::in(array_keys(WorkshopEnrollment::LABELS))],
            'enrolled_at' => ['nullable', 'date'], 'note' => ['nullable', 'string', 'max:255'],
        ]);

        $extra = $this->service->correctEnrollment($workshop, $enrollment, $data);

        return back()->with('success', "Inscripción de {$data['name']} corregida.".$extra);
    }

    /** Borra una inscripción cargada por error (sin pagos registrados). */
    public function destroyEnrollment(Workshop $workshop, WorkshopEnrollment $enrollment): RedirectResponse
    {
        $this->ensureOrg($workshop);
        $this->requirePermission('workshops.update');
        abort_unless($enrollment->workshop_id === $workshop->id, 404);
        if ($workshop->entries()->whereNull('voided_at')->where('workshop_enrollment_id', $enrollment->id)->exists()) {
            return back()->with('error', 'Esta inscripción tiene pagos registrados: anulalos primero desde Finanzas o cancelala.');
        }
        // Se borra sin avisar a la persona: fue un error de carga, no una baja.
        $name = $enrollment->contact?->name;
        $promoted = $this->service->removeEnrollment($enrollment);

        return back()->with('success', "Se borró la inscripción de {$name}.".($promoted ? " {$promoted->contact->name} pasó de la lista de espera a inscripto/a." : ''));
    }

    // ── Clases ────────────────────────────────────────────────────────────────

    public function generateSessions(Request $request, Workshop $workshop): RedirectResponse
    {
        $this->ensureOrg($workshop);
        $this->requirePermission('workshops.update');
        $data = $request->validate(['from' => ['required', 'date'], 'to' => ['required', 'date', 'after_or_equal:from']]);
        $n = $this->service->generateSessions($workshop, CarbonImmutable::parse($data['from']), CarbonImmutable::parse($data['to']));

        return back()->with('success', $n > 0 ? "Se crearon {$n} clases." : 'No había clases nuevas para crear en ese período.');
    }

    public function updateSession(Request $request, Workshop $workshop, WorkshopSession $session): RedirectResponse
    {
        $this->ensureOrg($workshop);
        $this->requirePermission('workshops.update');
        abort_unless($session->workshop_id === $workshop->id, 404);
        $data = $request->validate([
            'action' => ['required', Rule::in(['reschedule', 'cancel', 'reactivate'])],
            'date' => ['required_if:action,reschedule', 'nullable', 'date'],
            'start_time' => ['required_if:action,reschedule', 'nullable', 'date_format:H:i'],
            'end_time' => ['required_if:action,reschedule', 'nullable', 'date_format:H:i', 'after:start_time'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);
        if ($data['action'] === 'cancel') {
            $this->service->cancelSession($session, $data['note'] ?? null);

            return back()->with('success', 'Clase suspendida. Se avisó a las personas inscriptas.');
        }
        if ($data['action'] === 'reactivate') {
            $this->service->reactivateSession($session);

            return back()->with('success', 'La clase vuelve a estar programada. Se avisó a las personas inscriptas.');
        }
        $this->service->reschedule($session, $data['date'], $data['start_time'], $data['end_time'], $data['note'] ?? null);

        return back()->with('success', 'Clase reprogramada. Se avisó a las personas inscriptas.');
    }

    public function attendance(Workshop $workshop, WorkshopSession $session): View
    {
        $this->authorizeAttendance($workshop, $session);

        return view('workshops.attendance', [
            'workshop' => $workshop, 'session' => $session,
            'enrollments' => $workshop->enrollments()->where('status', WorkshopEnrollment::ACTIVA)->with('contact')->get()->sortBy('contact.name'),
            'current' => $session->attendances()->pluck('status', 'contact_id'),
            'statuses' => WorkshopAttendance::STATUSES,
        ]);
    }

    public function storeAttendance(Request $request, Workshop $workshop, WorkshopSession $session): RedirectResponse
    {
        $this->authorizeAttendance($workshop, $session);
        $data = $request->validate(['status' => ['required', 'array'], 'status.*' => [Rule::in(array_keys(WorkshopAttendance::STATUSES))]]);
        $alerts = $this->service->recordAttendance($session, $data['status'], $this->user());

        return redirect()->route('workshops.show', $workshop)->with('success', 'Asistencia guardada.'.($alerts > 0 ? ' Hay alumnos con varias faltas seguidas: se avisó a la coordinación.' : ''));
    }

    public function storeEvaluation(Request $request, Workshop $workshop): RedirectResponse
    {
        $this->authorizeAttendance($workshop, null);
        $data = $request->validate([
            'contact_id' => ['required', 'integer', Rule::exists('workshop_enrollments', 'contact_id')->where('workshop_id', $workshop->id)],
            'title' => ['required', 'string', 'max:255'], 'grade' => ['nullable', 'string', 'max:30'],
            'comment' => ['nullable', 'string', 'max:2000'], 'evaluated_on' => ['required', 'date'],
        ]);
        WorkshopEvaluation::query()->create($data + ['workshop_id' => $workshop->id, 'recorded_by' => $this->user()->id]);

        return back()->with('success', 'Evaluación registrada.');
    }

    /** Corrige una evaluación cargada con un error (instancia, nota, fecha o devolución). */
    public function updateEvaluation(Request $request, Workshop $workshop, WorkshopEvaluation $evaluation): RedirectResponse
    {
        $this->authorizeAttendance($workshop, null);
        abort_unless($evaluation->workshop_id === $workshop->id, 404);
        $evaluation->update($request->validate([
            'title' => ['required', 'string', 'max:255'], 'grade' => ['nullable', 'string', 'max:30'],
            'comment' => ['nullable', 'string', 'max:2000'], 'evaluated_on' => ['required', 'date'],
        ]));

        return back()->with('success', 'Evaluación corregida.');
    }

    public function destroyEvaluation(Workshop $workshop, WorkshopEvaluation $evaluation): RedirectResponse
    {
        $this->authorizeAttendance($workshop, null);
        abort_unless($evaluation->workshop_id === $workshop->id, 404);
        $evaluation->delete();

        return back()->with('success', 'Evaluación borrada.');
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    private function authorizeView(Workshop $workshop): void
    {
        $this->ensureOrg($workshop);
        $this->requirePermission('workshops.view');
        if ($this->isTeacherOnly()) {
            abort_unless($workshop->isTaughtBy($this->user()), 403, 'Sólo ves los talleres que dictás.');
        }
    }

    private function authorizeAttendance(Workshop $workshop, ?WorkshopSession $session): void
    {
        $this->authorizeView($workshop);
        $this->requirePermission('workshops.attendance');
        abort_if($session !== null && $session->workshop_id !== $workshop->id, 404);
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'], 'description' => ['nullable', 'string', 'max:5000'],
            'teacher_contact_id' => ['nullable', 'integer', Rule::exists('contacts', 'id')->where('restaurant_id', $this->org())],
            'teacher' => ['nullable', 'string', 'max:30'],
            'new_teacher_name' => ['nullable', 'required_if:teacher,new', 'string', 'max:255'],
            'new_teacher_email' => ['nullable', 'email', 'max:255'],
            'new_teacher_phone' => ['nullable', 'string', 'max:40'],
            'room' => ['nullable', 'string', 'max:255'], 'capacity' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'min_students' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'fee' => ['nullable', 'string', 'max:20'],
            'fee_type' => ['nullable', Rule::in(array_keys(Workshop::FEE_TYPES))], 'billing_from' => ['nullable', 'date'],
            'duration' => ['nullable', 'string', 'regex:/^(fechas|[1-9]|1[0-9]|2[0-4])$/'],
            'starts_on' => ['nullable', 'date'], 'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'status' => ['required', Rule::in(array_keys(Workshop::STATUSES))],
            'distribution_rule_id' => ['nullable', 'integer', Rule::exists('distribution_rules', 'id')->where('restaurant_id', $this->org())],
            'activity_category_id' => ['nullable', 'integer', Rule::exists('activity_categories', 'id')->where('restaurant_id', $this->org())],
            'schedules' => ['nullable', 'array', 'max:14'],
            'schedules.*.weekday' => ['nullable', 'integer', 'between:1,7'],
            'schedules.*.start_time' => ['nullable', 'date_format:H:i'],
            'schedules.*.end_time' => ['nullable', 'date_format:H:i'],
        ], ['new_teacher_name.required_if' => 'Escribí el nombre del profe nuevo.']);
        $data['fee_cents'] = ActivityFinanceService::toCents($data['fee'] ?? 0);
        $data = $this->withDuration($request, $data);
        if ($request->has('teacher')) {
            $choice = (string) ($data['teacher'] ?? '');
            $data['teacher_contact_id'] = $choice === 'new'
                ? $this->teachers->createNew($this->org(), (string) $data['new_teacher_name'], $data['new_teacher_email'] ?? null, $data['new_teacher_phone'] ?? null)->id
                : $this->teachers->resolve($this->org(), $choice);
        }
        unset($data['fee'], $data['duration'], $data['schedules'], $data['teacher'], $data['new_teacher_name'], $data['new_teacher_email'], $data['new_teacher_phone']);

        return $data;
    }

    /**
     * Duración elegida en meses: calcula la fecha de fin. «Según las fechas» respeta la que se cargó
     * y vacío es un taller sin fecha de fin.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function withDuration(Request $request, array $data): array
    {
        $data['fee_type'] ??= Workshop::PAGO_MENSUAL;
        if ($request->has('duration')) {
            $duration = (string) ($data['duration'] ?? '');
            if ($duration === '') {
                $data['ends_on'] = null;
            } elseif ($duration !== 'fechas') {
                if (empty($data['starts_on'])) {
                    throw ValidationException::withMessages(['starts_on' => 'Para calcular cuándo termina hace falta la fecha de inicio.']);
                }
                $data['ends_on'] = CarbonImmutable::parse($data['starts_on'])->addMonthsNoOverflow((int) $duration)->subDay()->toDateString();
            }
        }
        if ($data['fee_type'] === Workshop::PAGO_UNICO && $data['fee_cents'] > 0 && (empty($data['starts_on']) || empty($data['ends_on']))) {
            throw ValidationException::withMessages(['duration' => 'Con un solo pago hace falta saber cuánto dura: elegí la duración y la fecha de inicio.']);
        }

        return $data;
    }

    /**
     * Cambio de arancel: el anterior queda para las cuotas que ya empezaron, salvo que se esté
     * corrigiendo un error de carga.
     *
     * @return array{fee_history?: list<array{fee_cents: int, until: string}>|null}
     */
    private function feeHistory(Workshop $workshop, int $newFeeCents, bool $fix): array
    {
        if ((int) $workshop->fee_cents === $newFeeCents) {
            return [];
        }
        if ($fix) {
            return ['fee_history' => null];
        }

        return ['fee_history' => [...array_values($workshop->fee_history ?? []), ['fee_cents' => (int) $workshop->fee_cents, 'until' => today()->toDateString()]]];
    }

    private function sessionsNote(Workshop $workshop, int $created): string
    {
        if ($created > 0) {
            return " Se crearon {$created} clases de las próximas semanas.";
        }

        $waiting = ! in_array($workshop->status, WorkshopService::ACTIVE_STATUSES, true) && $workshop->schedules()->exists();

        return $waiting ? ' Cuando abra la inscripción se crean solas las clases de sus horarios.' : '';
    }

    private function syncSchedules(Workshop $workshop, Request $request): void
    {
        $rows = collect($request->input('schedules', []))
            ->filter(fn ($r) => ! empty($r['weekday']) && ! empty($r['start_time']) && ! empty($r['end_time']) && $r['end_time'] > $r['start_time']);
        // Se conservan los horarios que no cambiaron (las clases reprogramadas siguen ligadas
        // a su horario original); los quitados se borran y las clases ya creadas quedan.
        $keep = [];
        foreach ($rows as $r) {
            $keep[] = WorkshopSchedule::query()->firstOrCreate([
                'workshop_id' => $workshop->id, 'weekday' => (int) $r['weekday'],
                'start_time' => $r['start_time'].':00', 'end_time' => $r['end_time'].':00',
            ])->id;
        }
        $workshop->schedules()->whereNotIn('id', $keep)->delete();
    }

    private function formData(Workshop $workshop): array
    {
        return [
            'workshop' => $workshop,
            'teachers' => $this->teachers->options($this->org(), $workshop->teacher_contact_id),
            'rules' => DistributionRule::query()->where('restaurant_id', $this->org())->orderBy('name')->get(),
            'categories' => ActivityCategory::query()->where('restaurant_id', $this->org())->orderBy('name')->get(),
            'schedules' => $workshop->exists ? $workshop->schedules()->get() : collect(),
        ];
    }
}
