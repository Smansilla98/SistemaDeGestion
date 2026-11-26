<?php

namespace App\Http\Controllers\Table;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Sector;
use App\Models\Table;
use App\Models\TableSession;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class TableController extends Controller
{
    public function __construct(
        private \App\Services\Mesas\SalonMesasService $salon,
        private \App\Services\Mesas\EstadoMesaService $estadoMesa,
    ) {}

    /**
     * Mostrar lista de mesas
     */
    public function index(Request $request)
    {
        $datos = $this->salon->listadoMesas(auth()->user(), request()->query('sort', session('tables_sort')));

        // El orden elegido por el usuario se recuerda en la sesión
        session(['tables_sort' => $datos['tableSort']]);

        return view('tables.index', $datos);
    }

    /**
     * Mostrar layout visual de mesas
     */
    public function layout(Request $request, ?int $sectorId = null)
    {
        return view('tables.layout', $this->salon->datosPlano(auth()->user()->restaurant_id, $sectorId));
    }

    /**
     * Crear nueva mesa
     */
    public function store(Request $request)
    {
        Gate::authorize('create', Table::class);

        $validated = $request->validate([
            'sector_id' => 'required|exists:sectors,id',
            'number' => 'required|string|max:255',
            'capacity' => 'required|integer|min:1',
            'position_x' => 'nullable|integer',
            'position_y' => 'nullable|integer',
        ]);

        $validated['restaurant_id'] = auth()->user()->restaurant_id;
        $validated['status'] = 'LIBRE';

        $table = Table::create($validated);

        return redirect()->route('tables.index')
            ->with('success', 'Mesa creada exitosamente');
    }

    /**
     * Mostrar formulario de edición
     */
    public function edit(Table $table)
    {
        Gate::authorize('update', $table);

        $restaurantId = auth()->user()->restaurant_id;
        $sectors = Sector::where('restaurant_id', $restaurantId)
            ->where('is_active', true)
            ->get();

        return view('tables.edit', compact('table', 'sectors'));
    }

    /**
     * Actualizar mesa
     */
    public function update(Request $request, Table $table)
    {
        Gate::authorize('update', $table);

        $validated = $request->validate([
            'sector_id' => 'required|exists:sectors,id',
            'number' => 'required|string|max:255',
            'capacity' => 'required|integer|min:1',
            'position_x' => 'nullable|integer',
            'position_y' => 'nullable|integer',
            'status' => 'required|in:'.implode(',', Table::getStatuses()),
        ]);

        $table->update($validated);

        return redirect()->route('tables.index')
            ->with('success', 'Mesa actualizada exitosamente');
    }

    /**
     * Eliminar mesa
     */
    public function destroy(Table $table)
    {
        Gate::authorize('delete', $table);

        // Verificar que no tenga pedidos activos
        if ($table->current_order_id) {
            return back()->with('error', 'No se puede eliminar una mesa con pedido activo');
        }

        // Verificar que no tenga sesión activa
        if ($table->current_session_id) {
            $session = TableSession::find($table->current_session_id);
            if ($session && $session->isOpen()) {
                return back()->with('error', 'No se puede eliminar una mesa con sesión abierta. Cerrá la sesión primero.');
            }
        }

        // Verificar que no tenga pedidos asociados (históricos)
        $hasOrders = Order::where('table_id', $table->id)->exists();
        if ($hasOrders) {
            // Aunque tenga pedidos históricos, permitir eliminación pero advertir
            // (opcional: podrías requerir confirmación adicional aquí)
        }

        $table->delete();

        return redirect()->route('tables.index')
            ->with('success', 'Mesa eliminada exitosamente');
    }

    /**
     * Actualizar layout de mesas (posiciones)
     */
    public function updateLayout(Request $request)
    {
        // Acomodar el plano es tarea de quien arma el salón (los mismos roles que crean mesas).
        Gate::authorize('create', Table::class);

        $validated = $request->validate([
            'sector_id' => 'required|exists:sectors,id',
            'tables' => 'required|array',
            'tables.*.id' => 'required|exists:tables,id',
            'tables.*.position_x' => 'required|integer|min:0',
            'tables.*.position_y' => 'required|integer|min:0',
            'fixtures' => 'nullable|array',
            'fixtures.*.id' => 'required_with:fixtures|string|max:50',
            'fixtures.*.position_x' => 'required_with:fixtures|integer|min:0',
            'fixtures.*.position_y' => 'required_with:fixtures|integer|min:0',
            'subsectors' => 'nullable|array',
            'subsectors.*.id' => 'required_with:subsectors|exists:sectors,id',
            'subsectors.*.position_x' => 'required_with:subsectors|integer|min:0',
            'subsectors.*.position_y' => 'required_with:subsectors|integer|min:0',
        ]);

        $this->salon->guardarPlano($validated);

        return response()->json(['success' => true, 'message' => 'Layout actualizado exitosamente']);
    }

    /**
     * Actualizar estado de mesa con cantidad de personas
     */
    public function updateStatus(Request $request, Table $table)
    {
        Gate::authorize('update', $table);

        $validated = $request->validate([
            'status' => 'required|in:'.implode(',', Table::getStatuses()),
            'guests_count' => 'nullable|integer|min:0|max:'.$table->capacity,
            'waiter_id' => 'required_if:status,OCUPADA|nullable|exists:users,id', // OBLIGATORIO si pasa a OCUPADA
        ]);

        $error = $this->estadoMesa->cambiarEstado($table, $validated, (int) auth()->id());

        if ($error !== null) {
            return $this->backToTables($request)->with('error', $error);
        }

        return $this->backToTables($request)
            ->with('success', 'Estado de mesa actualizado exitosamente');
    }

    /**
     * Mostrar resumen y modal de pago antes de cerrar mesa
     */
    /**
     * Vuelve a la pantalla de mesas desde la que se operó (lista o plano).
     * Solo acepta rutas internas de /tables para no abrir redirecciones a otros sitios.
     */
    private function backToTables(Request $request): \Illuminate\Http\RedirectResponse
    {
        $to = (string) $request->input('return_to', '');

        return preg_match('#^/tables(/|\?|$)#', $to) === 1
            ? redirect()->to($to)
            : redirect()->route('tables.index');
    }
}
