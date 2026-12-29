<?php

namespace App\Services;

use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\CashRegisterSession;
use App\Models\Payment;
use App\Models\PaymentMethodConfiguration;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CashRegisterService
{
    /**
     * Abrir sesión de caja
     */
    public function openSession(array $data): CashRegisterSession
    {
        return DB::transaction(function () use ($data) {
            // Se bloquea la caja: dos aperturas a la vez no dejan dos sesiones abiertas.
            $caja = CashRegister::query()
                ->where('restaurant_id', $data['restaurant_id'])
                ->whereKey($data['cash_register_id'])
                ->lockForUpdate()
                ->first();
            if ($caja === null) {
                throw new \DomainException('La caja no pertenece a este espacio.');
            }

            if (CashRegisterSession::where('cash_register_id', $caja->id)->where('status', 'ABIERTA')->exists()) {
                throw new \DomainException('Ya existe una sesión de caja abierta');
            }

            return CashRegisterSession::create([
                'restaurant_id' => $data['restaurant_id'],
                'cash_register_id' => $caja->id,
                'user_id' => $data['user_id'],
                'initial_amount' => $data['initial_amount'],
                'status' => 'ABIERTA',
                'opened_at' => now(),
            ]);
        });
    }

    /**
     * Cerrar sesión de caja.
     *
     * Con `counts` (método => monto contado) hace el arqueo por medio de pago: si un medio
     * no cuadra con lo esperado, exige un motivo en `reasons`. Sin `counts`, se cierra solo
     * con el efectivo (`final_amount`), como antes.
     */
    public function closeSession(CashRegisterSession $session, array $data): CashRegisterSession
    {
        return DB::transaction(function () use ($session, $data) {
            $session = CashRegisterSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();
            if ($session->status === 'CERRADA') {
                throw new \Exception('La sesión ya está cerrada');
            }

            $counts = $data['counts'] ?? null;
            $finalAmount = $data['final_amount'] ?? ($counts[PaymentMethodConfiguration::TYPE_EFECTIVO] ?? null);
            if ($finalAmount === null) {
                throw ValidationException::withMessages(['final_amount' => 'Indicá cuánto efectivo hay en caja.']);
            }

            $esperados = $this->esperadosPorMedio($session);
            $expectedAmount = (float) ($esperados[PaymentMethodConfiguration::TYPE_EFECTIVO] ?? 0);

            if (is_array($counts)) {
                $this->guardarArqueo($session, $esperados, $counts, $data['reasons'] ?? []);
            }

            $session->update([
                'final_amount' => $finalAmount,
                'expected_amount' => $expectedAmount,
                'difference' => $finalAmount - $expectedAmount,
                'status' => 'CERRADA',
                'closed_at' => now(),
                'notes' => $data['notes'] ?? null,
            ]);

            return $session->fresh();
        });
    }

    /**
     * Esperado por medio de pago: lo cobrado en cada medio, más ingresos y menos egresos
     * manuales de ese medio. El efectivo suma además el fondo inicial.
     *
     * @return array<string, float>
     */
    public function esperadosPorMedio(CashRegisterSession $session): array
    {
        $cobrado = Payment::where('cash_register_session_id', $session->id)
            ->selectRaw('payment_method, SUM(amount) as total')
            ->groupBy('payment_method')
            ->pluck('total', 'payment_method');

        $movimientos = CashMovement::where('cash_register_session_id', $session->id)
            ->selectRaw('payment_method, type, SUM(amount) as total')
            ->groupBy('payment_method', 'type')
            ->get();

        $esperados = [];
        foreach ($cobrado as $medio => $total) {
            $esperados[$medio] = (float) $total;
        }
        foreach ($movimientos as $movimiento) {
            $signo = $movimiento->type === 'INGRESO' ? 1 : -1;
            $medio = $movimiento->payment_method ?: PaymentMethodConfiguration::TYPE_EFECTIVO;
            $esperados[$medio] = ($esperados[$medio] ?? 0) + $signo * (float) $movimiento->getAttribute('total');
        }

        $efectivo = PaymentMethodConfiguration::TYPE_EFECTIVO;
        $esperados[$efectivo] = (float) $session->initial_amount + ($esperados[$efectivo] ?? 0);

        return $esperados;
    }

    /**
     * Guarda el arqueo de cada medio. Un medio con diferencia necesita un motivo.
     *
     * @param  array<string, float>  $esperados
     * @param  array<string, mixed>  $counts
     * @param  array<string, mixed>  $reasons
     */
    private function guardarArqueo(CashRegisterSession $session, array $esperados, array $counts, array $reasons): void
    {
        $medios = collect(array_keys($esperados))->merge(array_keys($counts))->unique()->values();

        $errores = [];
        $filas = [];
        foreach ($medios as $medio) {
            $esperado = round((float) ($esperados[$medio] ?? 0), 2);
            $contado = round((float) ($counts[$medio] ?? 0), 2);
            $diferencia = round($contado - $esperado, 2);
            $motivo = trim((string) ($reasons[$medio] ?? '')) ?: null;

            if (abs($diferencia) > 0.009 && $motivo === null) {
                $errores["reasons.{$medio}"] = "Explicá la diferencia de {$medio} ({$diferencia}).";
            }

            $filas[] = [
                'restaurant_id' => $session->restaurant_id,
                'cash_register_session_id' => $session->id,
                'payment_method' => $medio,
                'expected_amount' => $esperado,
                'counted_amount' => $contado,
                'difference' => $diferencia,
                'reason' => abs($diferencia) > 0.009 ? $motivo : null,
            ];
        }

        if ($errores) {
            throw ValidationException::withMessages($errores);
        }

        $session->conteos()->delete();
        $session->conteos()->getRelated()->insert(array_map(
            fn (array $fila) => $fila + ['created_at' => now(), 'updated_at' => now()],
            $filas
        ));
    }

    /**
     * Desglose de ventas por método de pago (para mostrar en el cierre de
     * caja separado del efectivo — ver payments.payment_method). Solo
     * EFECTIVO entra al cálculo de `expected_amount`; el resto se muestra
     * de forma informativa, nunca se suma al efectivo físico esperado.
     *
     * @return array<string, float>
     */
    public function paymentBreakdown(CashRegisterSession $session): array
    {
        return Payment::where('cash_register_session_id', $session->id)
            ->selectRaw('payment_method, SUM(amount) as total')
            ->groupBy('payment_method')
            ->pluck('total', 'payment_method')
            ->map(fn ($v) => (float) $v)
            ->all();
    }

    /**
     * Calcular monto esperado según ventas — solo EFECTIVO (fondo inicial, pagos en efectivo
     * y movimientos manuales en efectivo). Pública para que las pantallas de resumen de caja
     * usen el mismo cálculo que el cierre real.
     */
    public function calculateExpectedAmount(CashRegisterSession $session): float
    {
        return (float) $this->esperadosPorMedio($session)[PaymentMethodConfiguration::TYPE_EFECTIVO];
    }

    /**
     * Registrar movimiento de caja
     */
    public function recordMovement(array $data): CashMovement
    {
        $session = CashRegisterSession::findOrFail($data['cash_register_session_id']);

        if ($session->status !== 'ABIERTA') {
            throw new \Exception('Solo se pueden registrar movimientos en sesiones abiertas');
        }

        return CashMovement::create([
            'restaurant_id' => $data['restaurant_id'],
            'cash_register_session_id' => $data['cash_register_session_id'],
            'user_id' => $data['user_id'],
            'type' => $data['type'],
            'amount' => $data['amount'],
            'description' => $data['description'],
            'reference' => $data['reference'] ?? null,
            'payment_method' => $data['payment_method'] ?? PaymentMethodConfiguration::TYPE_EFECTIVO,
        ]);
    }

    /**
     * Registrar pago
     */
    public function recordPayment(array $data): Payment
    {
        $session = CashRegisterSession::findOrFail($data['cash_register_session_id']);

        if ($session->status !== 'ABIERTA') {
            throw new \Exception('Solo se pueden registrar pagos en sesiones abiertas');
        }

        return Payment::create([
            'restaurant_id' => $data['restaurant_id'],
            'order_id' => $data['order_id'],
            'cash_register_session_id' => $data['cash_register_session_id'],
            'user_id' => $data['user_id'],
            'payment_method' => $data['payment_method'],
            'amount' => $data['amount'],
            'reference' => $data['reference'] ?? null,
            'notes' => $data['notes'] ?? null,
        ]);
    }
}
