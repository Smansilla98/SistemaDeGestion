import { useState } from 'react';

import { type Cents, formatCents } from '@/core/format/money';
import { ordersApi } from '@/features/orders/api';
import { useIdempotencyKey } from '@/services/api/idempotency';
import { qk } from '@/services/query/keys';
import { useApiMutation } from '@/services/query/useApiMutation';
import { BottomSheet, Button, ChipGroup, Input, Text } from '@/ui';

import { usePaymentMethods } from '../hooks';
import { MoneyInput } from './MoneyInput';

/** Pago (total o parcial) de un pedido sin mesa (`POST orders/{id}/payments`). */
export function OrderPaySheet({ orderId, total, paid, visible, onClose }: { orderId: number; total: Cents; paid: Cents; visible: boolean; onClose: () => void }) {
  const methods = usePaymentMethods();
  const [method, setMethod] = useState('EFECTIVO');
  const balance = Math.max(0, total - paid);
  const [amount, setAmount] = useState<Cents | null>(balance);
  const [reference, setReference] = useState('');
  const key = useIdempotencyKey();
  const pay = useApiMutation(
    () => {
      const body = { payment_method: method, amount: (amount ?? 0) / 100, ...(reference.trim() ? { reference: reference.trim() } : {}) };
      return ordersApi.pay(orderId, body, key.keyFor(body));
    },
    {
      invalidate: [qk.orders, qk.cash],
      success: (r) => (r.data.status === 'CERRADO' ? 'Pedido cobrado y cerrado' : `Pago registrado (${formatCents(r.data.paid)} de ${formatCents(r.data.total)})`),
      onSuccess: () => {
        key.reset();
        onClose();
      },
    },
  );
  return (
    <BottomSheet visible={visible} onClose={onClose} title="Cobrar pedido">
      <Text tone="muted">
        {paid > 0 ? `Falta cobrar ${formatCents(balance)} (total ${formatCents(total)}, ya pagado ${formatCents(paid)}).` : `Total del pedido ${formatCents(total)}.`} Podés registrar un pago parcial.
      </Text>
      <ChipGroup value={method} onChange={setMethod} options={(methods.data ?? [{ type: 'EFECTIVO', label: 'Efectivo' }]).map((m) => ({ value: m.type, label: m.label }))} />
      <MoneyInput label="Importe" value={amount} onChange={setAmount} testID="order-pay-amount" />
      {method !== 'EFECTIVO' ? <Input label="Referencia (opcional)" value={reference} onChangeText={setReference} maxLength={255} /> : null}
      <Button label="Registrar pago" icon="cash-outline" fullWidth disabled={!amount} loading={pay.isPending} onPress={() => pay.mutate(undefined)} testID="order-pay-confirm" />
    </BottomSheet>
  );
}
