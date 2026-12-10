import { useState } from 'react';

import { useIdempotencyKey } from '@/services/api/idempotency';
import { useApiMutation } from '@/services/query/useApiMutation';
import { BottomSheet, Button, Input, Select, Stepper } from '@/ui';

import { type StockRow, stockApi } from '../api';

/** Ingreso de insumos por el mozo (p. ej. hielo, servilletas). */
export function MozoInsumoSheet({ insumos, onClose }: { insumos: StockRow[]; onClose: () => void }) {
  const keys = useIdempotencyKey();
  const [productId, setProductId] = useState<number | null>(insumos.length === 1 ? insumos[0]!.id : null);
  const [qty, setQty] = useState(1);
  const [reason, setReason] = useState('');
  const save = useApiMutation(
    (v: { productId: number; qty: number; reason: string }) => stockApi.createMozoInsumo(v.productId, v.qty, v.reason, keys.keyFor(v)),
    {
      invalidate: [['stock']],
      success: (r) => r.message ?? 'Ingreso registrado',
      onSuccess: () => {
        keys.reset();
        onClose();
      },
    },
  );
  return (
    <BottomSheet visible onClose={onClose} title="Ingreso de insumo">
      <Select label="Insumo" value={productId ? String(productId) : ''} options={insumos.map((p) => ({ value: String(p.id), label: `${p.name} (${p.current_stock} ${p.unit ?? ''})` }))} onChange={(v) => setProductId(Number(v))} />
      <Stepper label="Cantidad" value={qty} onChange={setQty} min={1} max={100000} />
      <Input label="Motivo (opcional)" value={reason} onChangeText={setReason} />
      <Button label="Registrar ingreso" fullWidth disabled={!productId} loading={save.isPending} onPress={() => productId && save.mutate({ productId, qty, reason })} />
    </BottomSheet>
  );
}
