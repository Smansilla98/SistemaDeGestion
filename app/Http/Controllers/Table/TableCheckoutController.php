<?php

namespace App\Http\Controllers\Table;

use App\Http\Controllers\Controller;
use App\Models\Table;
use App\Services\Mesas\CierreMesaService;
use App\Services\Mesas\EstadoMesaService;
use App\Services\TableService;
use App\Support\MensajeErrorSeguro;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;

/**
 * Cobro y cierre de mesas: pantalla de cobro, pago, resumen de cierre y recibos.
 * La lógica vive en App\Services\Mesas (CierreMesaService, EstadoMesaService) y en TableService.
 */
class TableCheckoutController extends Controller
{
    public function __construct(
        private TableService $tableService,
        private CierreMesaService $cierre,
        private EstadoMesaService $estadoMesa
    ) {}

    /**
     * Mostrar resumen y modal de pago antes de cerrar mesa
     */
    public function showCloseTable(Table $table)
    {
        Gate::authorize('update', $table);

        // Auto-reparación: mesas OCUPADAS sin sesión y pedidos huérfanos quedaban
        // imposibles de cerrar. Se reusa/crea la sesión y se adoptan esos pedidos.
        $sessionId = $this->tableService->ensureSessionForClose($table);
        $table->refresh();

        if (! $sessionId) {
            return back()->with('error', $table->status === 'OCUPADA'
                ? 'La mesa no tiene pedidos abiertos para cerrar'
                : 'La mesa no está ocupada');
        }

        // Obtener todos los pedidos activos de la mesa
        $activeOrders = $this->cierre->pedidosActivos($table);

        if ($activeOrders->isEmpty()) {
            // Si no hay pedidos, solo liberar la mesa
            $this->estadoMesa->liberar($table);

            return redirect()->route('tables.index')
                ->with('success', 'Mesa liberada exitosamente');
        }

        $resumen = $this->cierre->resumenCobro($table, $activeOrders);

        return view('tables.close-payment', ['table' => $table, 'activeOrders' => $activeOrders] + $resumen);
    }

    /**
     * Procesar pago y cerrar mesa
     */
    public function processPayment(Request $request, Table $table)
    {
        Gate::authorize('update', $table);

        // Helper para devolver respuesta JSON o HTML según el tipo de petición
        $respond = function ($success, $message, $data = null) use ($request) {
            if ($request->expectsJson() || $request->wantsJson()) {
                return response()->json([
                    'success' => $success,
                    'message' => $message,
                    'data' => $data,
                ], $success ? 200 : 422);
            }

            return $success
                ? redirect()->back()->with('success', $message)
                : redirect()->back()->with('error', $message)->withInput();
        };

        // Misma auto-reparación que en showCloseTable: sin esto, una mesa OCUPADA
        // con current_session_id nulo no se podía cobrar nunca.
        $sessionId = $this->tableService->ensureSessionForClose($table);
        $table->refresh();

        if (! $sessionId) {
            return $respond(false, $table->status === 'OCUPADA'
                ? 'La mesa no tiene pedidos abiertos para cerrar'
                : 'La mesa no está ocupada');
        }

        try {
            $validated = $request->validate([
                'payments' => 'required|array|min:1',
                'payments.*.payment_method' => 'required|in:EFECTIVO,DEBITO,CREDITO,TRANSFERENCIA,QR,MIXTO',
                'payments.*.amount' => 'required|numeric|min:0.01',
                'payments.*.operation_number' => 'nullable|string|max:255',
                'payments.*.notes' => 'nullable|string|max:500',
                'discount_type_id' => 'nullable|exists:discount_types,id',
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            if ($request->expectsJson() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Error de validación',
                    'errors' => $e->errors(),
                ], 422);
            }

            return redirect()->back()->withErrors($e->errors())->withInput();
        }

        try {
            $result = $this->tableService->processTablePayment($table, $validated, (int) auth()->id());

            if (! $result['success']) {
                return $respond(false, $result['message'] ?? 'Error al procesar el pago');
            }

            if ($request->expectsJson() || $request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => $result['message'],
                    'redirect' => $result['redirect'],
                    'session_id' => $result['session_id'] ?? null,
                    'change' => $result['change'] ?? 0,
                ]);
            }

            $flash = $result['flash'] ?? [];
            $redirect = redirect()->route('tables.consolidated-receipt', $table)
                ->with('success', $result['message']);
            foreach ($flash as $key => $value) {
                $redirect->with($key, $value);
            }

            return $redirect;
        } catch (\Exception $e) {
            Log::error('Error al procesar pago: '.$e->getMessage(), [
                'table_id' => $table->id,
                'user_id' => auth()->id(),
                'trace' => $e->getTraceAsString(),
            ]);

            if ($request->expectsJson() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Ocurrió un error al procesar el pago. '.MensajeErrorSeguro::de($e, 'Reintentá en un momento o avisá a soporte.'),
                ], 500);
            }

            return redirect()->back()
                ->with('error', 'Ocurrió un error al procesar el pago. Por favor, intenta nuevamente.')
                ->withInput();
        }
    }

    /**
     * Cerrar mesa: cierra todos los pedidos activos y genera recibo único consolidado
     *
     * @deprecated Usar showCloseTable y processPayment en su lugar
     */
    public function closeTable(Table $table)
    {
        // Redirigir al nuevo flujo de pago
        return redirect()->route('tables.show-close', $table);
    }

    /**
     * Mostrar resumen de cierre de mesa
     */
    public function closeSummary(Table $table)
    {
        Gate::authorize('view', $table);

        return view('tables.close-summary', ['table' => $table] + $this->cierre->resumenCerrados($table));
    }

    /**
     * Mostrar recibo consolidado de todos los pedidos de la mesa
     */
    public function consolidatedReceipt(Table $table)
    {
        Gate::authorize('view', $table);

        return view('tables.consolidated-receipt', ['table' => $table] + $this->cierre->datosReciboConsolidado($table));
    }

    /**
     * Imprimir recibo consolidado (formato ticket térmico 72mm, Citizen CT-E301) - PDF.
     * Altura dinámica según contenido: más ítems o líneas (ej. "c/u") = más largo en mm.
     */
    public function printConsolidatedReceipt(Table $table)
    {
        Gate::authorize('view', $table);
        $data = $this->getConsolidatedReceiptData($table);
        $consolidatedItems = $data['consolidatedItems'] ?? collect();
        $payments = $data['payments'] ?? collect();

        $widthPt = 204.09; // 72mm
        $heightPt = $this->cierre->alturaTicketPt($consolidatedItems, $payments, $widthPt);

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('tables.print-consolidated-receipt', $data)
            ->setPaper([0, 0, $widthPt, $heightPt], 'portrait')
            ->setOption('enable-local-file-access', true);

        return $pdf->stream("recibo-consolidado-mesa-{$table->number}.pdf");
    }

    /**
     * Datos para recibo consolidado (sesión o BD). Delega a TableService.
     */
    protected function getConsolidatedReceiptData(Table $table): array
    {
        return $this->tableService->getConsolidatedReceiptData($table);
    }

    /**
     * Vista HTML del recibo consolidado que abre el diálogo de impresión al cargar (solo aceptar).
     */
    public function printConsolidatedReceiptAuto(Table $table)
    {
        Gate::authorize('view', $table);
        $table->load('sector');
        $data = $this->getConsolidatedReceiptData($table);

        return view('tables.print-consolidated-receipt-auto', $data);
    }
}
