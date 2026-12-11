<?php

namespace App\Services\Cash;

use App\Models\PaymentMethodConfiguration;
use DomainException;

/**
 * Vuelto de un cobro. El vuelto sólo sale del efectivo: cada pago se guarda por lo aplicado
 * (lo que realmente queda en caja) y, si hubo vuelto, `tendered_amount` conserva lo entregado.
 * Así el esperado de efectivo no se infla y el comprobante sigue mostrando "entregó / vuelto".
 */
final class PaymentChange
{
    /**
     * @param  list<array<string, mixed>>  $payments  cada uno con payment_method y amount (lo entregado)
     * @return array{payments: list<array<string, mixed>>, change: float}
     *
     * @throws DomainException si el excedente no se puede devolver en efectivo
     */
    public static function aplicar(array $payments, float $total): array
    {
        $efectivo = PaymentMethodConfiguration::TYPE_EFECTIVO;
        $cobrado = round(array_sum(array_map(fn (array $p) => (float) $p['amount'], $payments)), 2);
        $vuelto = round($cobrado - round($total, 2), 2);

        if ($vuelto <= 0.009) {
            return ['payments' => array_values($payments), 'change' => 0.0];
        }

        $efectivoEntregado = round(array_sum(array_map(
            fn (array $p) => strtoupper((string) $p['payment_method']) === $efectivo ? (float) $p['amount'] : 0.0,
            $payments
        )), 2);

        if ($vuelto > $efectivoEntregado + 0.009) {
            throw new DomainException(sprintf(
                'Los pagos con tarjeta, transferencia, QR o Mercado Pago superan el total en $%s. El vuelto sólo se da en efectivo: ajustá esos montos.',
                number_format($vuelto - $efectivoEntregado, 2, ',', '.')
            ));
        }

        // Se descuenta del último pago en efectivo hacia atrás.
        $restante = $vuelto;
        for ($i = count($payments) - 1; $i >= 0 && $restante > 0.009; $i--) {
            if (strtoupper((string) $payments[$i]['payment_method']) !== $efectivo) {
                continue;
            }
            $entregado = (float) $payments[$i]['amount'];
            $descuento = min($entregado, $restante);
            $payments[$i]['tendered_amount'] = $entregado;
            $payments[$i]['amount'] = round($entregado - $descuento, 2);
            $restante = round($restante - $descuento, 2);
        }

        // Un pago en efectivo devuelto completo no deja nada en caja: no se registra.
        $payments = array_values(array_filter($payments, fn (array $p) => (float) $p['amount'] > 0.009));

        return ['payments' => $payments, 'change' => $vuelto];
    }
}
