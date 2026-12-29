<?php

namespace App\Http\Controllers\Event;

use App\Http\Controllers\Controller;
use App\Models\ActivityCategory;
use App\Models\Event;
use App\Models\Product;
use App\Models\RecurringActivity;
use App\Models\Stock;
use App\Models\User;
use App\Services\Community\AgendaService;
use App\Services\Events\EventStockAlerts;
use App\Services\ModuleLicenseService;
use App\Services\PermissionService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class EventController extends Controller
{
    /**
     * Mostrar calendario de eventos
     */
    public function index(Request $request)
    {
        Gate::authorize('viewAny', Event::class);

        // Donde está la Agenda, el calendario es ella (una sola pantalla): se abre en el mes pedido, filtrada en eventos.
        if (self::agendaAvailable($request->user())) {
            $month = Carbon::create((int) $request->get('year', now()->year), (int) $request->get('month', now()->month), 1);

            return redirect()->route('agenda.index', ['vista' => 'mes', 'desde' => $month->toDateString(), 'tipo' => ['Evento', 'Etapa']]);
        }

        $restaurantId = auth()->user()->restaurant_id;

        // Obtener mes y año de la solicitud (por defecto: mes actual)
        $year = $request->get('year', now()->year);
        $month = $request->get('month', now()->month);

        $startDate = Carbon::create($year, $month, 1)->startOfMonth();
        $endDate = $startDate->copy()->endOfMonth();

        // Obtener eventos del mes
        $events = Event::where('restaurant_id', $restaurantId)
            ->whereBetween('date', [$startDate, $endDate])
            ->with(['products', 'creator'])
            ->orderBy('date')
            ->orderBy('time')
            ->get();

        // Obtener actividades recurrentes y generar instancias para el mes
        $recurringActivities = RecurringActivity::where('restaurant_id', $restaurantId)
            ->where('is_active', true)
            ->get();

        $recurringInstances = [];
        foreach ($recurringActivities as $activity) {
            $instances = $activity->getInstancesForDateRange($startDate, $endDate);
            foreach ($instances as $instance) {
                $recurringInstances[] = $instance;
            }
        }

        // Agrupar eventos por día
        $eventsByDay = [];
        foreach ($events as $event) {
            $day = $event->date->format('Y-m-d');
            if (! isset($eventsByDay[$day])) {
                $eventsByDay[$day] = [];
            }
            $eventsByDay[$day][] = [
                'type' => 'event',
                'data' => $event,
            ];
        }

        // Agregar actividades recurrentes al calendario
        foreach ($recurringInstances as $instance) {
            $day = $instance['date'];
            if (! isset($eventsByDay[$day])) {
                $eventsByDay[$day] = [];
            }
            $eventsByDay[$day][] = [
                'type' => 'recurring',
                'data' => $instance,
            ];
        }

        // Clases de los talleres: el calendario muestra también lo que ya está cargado en Talleres.
        $user = auth()->user();
        if (app(ModuleLicenseService::class)->enabledForUser($user, 'workshops')
            && app(PermissionService::class)->allowed($user, 'workshops.view')) {
            $classes = app(AgendaService::class)->between(
                $user, (int) $restaurantId, $startDate->toImmutable(), $endDate->toImmutable(), ['types' => ['Clase']]
            );
            foreach ($classes as $day => $items) {
                foreach ($items as $item) {
                    $eventsByDay[$day][] = ['type' => 'class', 'data' => $item];
                }
            }
        }
        foreach ($eventsByDay as $day => $items) {
            usort($eventsByDay[$day], fn ($a, $b) => strcmp($this->sortTime($a), $this->sortTime($b)));
        }

        // Calcular días del mes para el calendario
        $firstDayOfWeek = $startDate->dayOfWeek; // 0 = domingo, 6 = sábado
        $daysInMonth = $startDate->daysInMonth;

        // Mes anterior y siguiente
        $prevMonth = $startDate->copy()->subMonth();
        $nextMonth = $startDate->copy()->addMonth();

        // Verificar alertas de stock para eventos futuros
        $stockAlerts = app(EventStockAlerts::class)->forEvents((int) $restaurantId, $events->where('status', Event::STATUS_PROGRAMADO));

        return view('events.index', compact(
            'events',
            'eventsByDay',
            'year',
            'month',
            'startDate',
            'endDate',
            'firstDayOfWeek',
            'daysInMonth',
            'prevMonth',
            'nextMonth',
            'stockAlerts'
        ));
    }

    /** @param  array{type: string, data: mixed}  $item */
    private function sortTime(array $item): string
    {
        $time = match ($item['type']) {
            'event' => $item['data']->time,
            'recurring' => $item['data']['time'] ?? null,
            default => $item['data']['time'] ?? null,
        };

        return $time ? substr((string) $time, 0, 5) : '';
    }

    /**
     * Mostrar formulario de creación
     */
    public function create(Request $request)
    {
        Gate::authorize('create', Event::class);

        $restaurantId = auth()->user()->restaurant_id;

        // Obtener productos con stock y calcular stock actual
        $stockActual = Stock::cantidades((int) $restaurantId);
        $products = Product::where('restaurant_id', $restaurantId)
            ->where('has_stock', true)
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->map(function ($product) use ($stockActual) {
                $product->current_stock = $stockActual[$product->id] ?? 0;

                return $product;
            });

        // Fecha preseleccionada si viene por query
        $selectedDate = $request->get('date');

        $categories = ActivityCategory::query()->where('restaurant_id', $restaurantId)->orderBy('name')->get();

        return view('events.create', compact('products', 'selectedDate', 'categories'));
    }

    /**
     * Crear nuevo evento
     */
    public function store(Request $request)
    {
        Gate::authorize('create', Event::class);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'date' => 'required|date',
            'time' => 'nullable|date_format:H:i',
            'expected_attendance' => 'nullable|integer|min:0',
            'activity_category_id' => ['nullable', 'integer', Rule::exists('activity_categories', 'id')->where('restaurant_id', auth()->user()->restaurant_id)],
            'time_slot' => 'nullable|string|max:20',
            'responsible' => 'nullable|string|max:150',
            'sound_tech' => 'nullable|string|max:80',
            'room_setup' => 'nullable|string|max:40',
            'entry' => 'nullable|string|max:120',
            'flyer' => 'nullable|string|max:255',
            'contact_info' => 'nullable|string|max:255',
            'to_confirm' => 'nullable|boolean',
            'products' => 'nullable|array',
            'products.*.product_id' => 'required|exists:products,id',
            'products.*.expected_quantity' => 'required|integer|min:1',
            'products.*.notes' => 'nullable|string',
        ]);

        $restaurantId = auth()->user()->restaurant_id;

        // Crear evento
        $event = Event::create([
            'restaurant_id' => $restaurantId,
            'created_by' => auth()->id(),
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'date' => $validated['date'],
            'time' => $validated['time'] ?? null,
            'expected_attendance' => $validated['expected_attendance'] ?? null,
            'activity_category_id' => $validated['activity_category_id'] ?? null,
            'status' => Event::STATUS_PROGRAMADO,
            'time_slot' => $validated['time_slot'] ?? null,
            'responsible' => $validated['responsible'] ?? null,
            'sound_tech' => $validated['sound_tech'] ?? null,
            'room_setup' => $validated['room_setup'] ?? null,
            'entry' => $validated['entry'] ?? null,
            'flyer' => $validated['flyer'] ?? null,
            'contact_info' => $validated['contact_info'] ?? null,
            'to_confirm' => (bool) ($validated['to_confirm'] ?? false),
        ]);

        // Asociar productos con cantidades esperadas
        if (isset($validated['products']) && is_array($validated['products'])) {
            foreach ($validated['products'] as $productData) {
                $event->products()->attach($productData['product_id'], [
                    'expected_quantity' => $productData['expected_quantity'],
                    'notes' => $productData['notes'] ?? null,
                ]);
            }
        }

        return redirect()->route('events.index', [
            'year' => Carbon::parse($validated['date'])->year,
            'month' => Carbon::parse($validated['date'])->month,
        ])
            ->with('success', 'Evento creado exitosamente');
    }

    /**
     * Mostrar evento
     */
    public function show(Event $event)
    {
        Gate::authorize('view', $event);

        $event->load(['products', 'creator', 'eventProducts.product']);

        $restaurantId = auth()->user()->restaurant_id;

        // Obtener stock actual de productos relacionados
        $productStocks = [];
        foreach ($event->products as $product) {
            $stock = Stock::where('restaurant_id', $restaurantId)
                ->where('product_id', $product->id)
                ->first();
            $productStocks[$product->id] = $stock ? $stock->quantity : 0;
        }

        return view('events.show', compact('event', 'productStocks'));
    }

    /**
     * Mostrar formulario de edición
     */
    public function edit(Event $event)
    {
        Gate::authorize('update', $event);

        $restaurantId = auth()->user()->restaurant_id;

        $stockActual = Stock::cantidades((int) $restaurantId);
        $products = Product::where('restaurant_id', $restaurantId)
            ->where('has_stock', true)
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->map(function ($product) use ($stockActual) {
                $product->current_stock = $stockActual[$product->id] ?? 0;

                return $product;
            });

        $event->load('products');

        $categories = ActivityCategory::query()->where('restaurant_id', $restaurantId)->orderBy('name')->get();

        return view('events.edit', compact('event', 'products', 'categories'));
    }

    /**
     * Actualizar evento
     */
    public function update(Request $request, Event $event)
    {
        Gate::authorize('update', $event);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'date' => 'required|date',
            'time' => 'nullable|date_format:H:i',
            'expected_attendance' => 'nullable|integer|min:0',
            'status' => 'required|in:PROGRAMADO,EN_CURSO,FINALIZADO,CANCELADO',
            'activity_category_id' => ['nullable', 'integer', Rule::exists('activity_categories', 'id')->where('restaurant_id', auth()->user()->restaurant_id)],
            'time_slot' => 'nullable|string|max:20',
            'responsible' => 'nullable|string|max:150',
            'sound_tech' => 'nullable|string|max:80',
            'room_setup' => 'nullable|string|max:40',
            'entry' => 'nullable|string|max:120',
            'flyer' => 'nullable|string|max:255',
            'contact_info' => 'nullable|string|max:255',
            'to_confirm' => 'nullable|boolean',
            'products' => 'nullable|array',
            'products.*.product_id' => 'required|exists:products,id',
            'products.*.expected_quantity' => 'required|integer|min:1',
            'products.*.notes' => 'nullable|string',
        ]);

        // Actualizar evento
        $event->update([
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'date' => $validated['date'],
            'time' => $validated['time'] ?? null,
            'expected_attendance' => $validated['expected_attendance'] ?? null,
            'activity_category_id' => $validated['activity_category_id'] ?? null,
            'status' => $validated['status'],
            'time_slot' => $validated['time_slot'] ?? null,
            'responsible' => $validated['responsible'] ?? null,
            'sound_tech' => $validated['sound_tech'] ?? null,
            'room_setup' => $validated['room_setup'] ?? null,
            'entry' => $validated['entry'] ?? null,
            'flyer' => $validated['flyer'] ?? null,
            'contact_info' => $validated['contact_info'] ?? null,
            'to_confirm' => (bool) ($validated['to_confirm'] ?? false),
        ]);

        // Sincronizar productos
        if (isset($validated['products']) && is_array($validated['products'])) {
            $syncData = [];
            foreach ($validated['products'] as $productData) {
                $syncData[$productData['product_id']] = [
                    'expected_quantity' => $productData['expected_quantity'],
                    'notes' => $productData['notes'] ?? null,
                ];
            }
            $event->products()->sync($syncData);
        } else {
            $event->products()->detach();
        }

        return redirect()->route('events.show', $event)
            ->with('success', 'Evento actualizado exitosamente');
    }

    /**
     * Eliminar evento
     */
    public function destroy(Event $event)
    {
        Gate::authorize('delete', $event);

        if ($event->tieneHistorialDeDinero()) {
            return back()->with('error', 'No se puede eliminar: el evento tiene movimientos de finanzas o pagos de reparto. Cambiá el estado a Cancelado en su lugar.');
        }

        $event->delete();

        return redirect()->route('events.index')
            ->with('success', 'Evento eliminado exitosamente');
    }

    /** La persona ve la Agenda (permiso y módulo contratado): ahí se muestran los eventos. */
    public static function agendaAvailable(?User $user): bool
    {
        if ($user === null || ! app(PermissionService::class)->allowed($user, 'agenda.view')) {
            return false;
        }
        $licenses = app(ModuleLicenseService::class);
        $module = $licenses->moduleForWebRoute('agenda.index');

        return $module === null || $licenses->enabledForUser($user, $module);
    }
}
