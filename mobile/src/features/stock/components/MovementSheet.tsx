import { useQuery } from '@tanstack/react-query';
import { useState } from 'react';
import { View } from 'react-native';

import { toApiDate } from '@/core/format/dates';
import type { Cents } from '@/core/format/money';
import { MoneyInput } from '@/features/cash/components/MoneyInput';
import { isApiError } from '@/services/api/errors';
import { useIdempotencyKey } from '@/services/api/idempotency';
import { useApiMutation } from '@/services/query/useApiMutation';
import { BottomSheet, Button, ChipGroup, Input, Select, Stepper, Text, useTheme } from '@/ui';

import { MOVEMENT_TYPES, type MovementInput, type StockRow, stockApi } from '../api';

export function MovementSheet({ products, initial, onClose }: { products: StockRow[]; initial: StockRow | null; onClose: () => void }) {
  const t = useTheme();
  const keys = useIdempotencyKey();
  const [productId, setProductId] = useState<number | null>(initial?.id ?? null);
  const [type, setType] = useState('ENTRADA');
  const [qty, setQty] = useState(1);
  const [reason, setReason] = useState('');
  const [supplier, setSupplier] = useState<string>('');
  const [newSupplier, setNewSupplier] = useState('');
  const [unitCost, setUnitCost] = useState<Cents | null>(null);
  const [invoice, setInvoice] = useState('');
  const [purchaseDate, setPurchaseDate] = useState(() => toApiDate(new Date()));
  const product = products.find((p) => p.id === productId) ?? null;
  const isPurchase = type === 'ENTRADA' && product?.type === 'INSUMO';
  const suppliers = useQuery({ queryKey: ['stock', 'suppliers'], queryFn: stockApi.suppliers, enabled: isPurchase });

  const input: MovementInput | null = productId
    ? {
        productId,
        type,
        quantity: qty,
        reason,
        ...(isPurchase ? { supplierId: supplier && supplier !== 'new' ? Number(supplier) : null, newSupplierName: supplier === 'new' ? newSupplier : undefined, unitCost, invoiceNumber: invoice, purchaseDate } : {}),
      }
    : null;
  const save = useApiMutation((m: MovementInput) => stockApi.createMovement(m, keys.keyFor(m)), {
    invalidate: [['stock']],
    success: (r) => r.message ?? 'Movimiento registrado',
    onSuccess: () => {
      keys.reset();
      onClose();
    },
  });
  const fe = (k: string) => (isApiError(save.error) ? save.error.fieldError(k) : undefined);
  const after = product ? (type === 'ENTRADA' ? product.current_stock + qty : type === 'SALIDA' ? product.current_stock - qty : qty) : null;

  return (
    <BottomSheet visible onClose={onClose} title="Movimiento de stock">
      <Select
        label="Producto"
        value={productId ? String(productId) : ''}
        options={products.map((p) => ({ value: String(p.id), label: `${p.name} (${p.current_stock})` }))}
        onChange={(v) => setProductId(Number(v))}
      />
      {fe('product_id') ? <Text tone="danger">{fe('product_id')}</Text> : null}
      <ChipGroup value={type} onChange={setType} options={Object.entries(MOVEMENT_TYPES).map(([value, label]) => ({ value, label: label.split(' ')[0]! }))} testIDPrefix="move-type" />
      {fe('type') ? <Text tone="danger">{fe('type')}</Text> : null}
      <Stepper label={type === 'AJUSTE' ? 'Cantidad real' : 'Cantidad'} value={qty} onChange={setQty} min={1} max={100000} />
      {product ? (
        <Text tone={after !== null && after < 0 ? 'danger' : 'muted'}>
          Stock: {product.current_stock} → {after}
        </Text>
      ) : null}
      <Input label="Motivo (opcional)" value={reason} onChangeText={setReason} />
      {isPurchase ? (
        <View style={{ gap: t.spacing.sm }}>
          <Select label="Proveedor" value={supplier} options={[{ value: '', label: 'Sin proveedor' }, ...(suppliers.data ?? []).map((s) => ({ value: String(s.id), label: s.name })), { value: 'new', label: '+ Nuevo proveedor' }]} onChange={setSupplier} />
          {supplier === 'new' ? <Input label="Nombre del proveedor" value={newSupplier} onChangeText={setNewSupplier} /> : null}
          <MoneyInput label="Costo unitario" value={unitCost} onChange={setUnitCost} />
          <Input label="N.º de factura" value={invoice} onChangeText={setInvoice} />
          <Input label="Fecha de compra (AAAA-MM-DD)" value={purchaseDate} onChangeText={setPurchaseDate} error={fe('purchase_date')} hint="La compra queda registrada con proveedor, costo y fecha." />
        </View>
      ) : null}
      <Button label="Registrar" fullWidth disabled={!input || (after !== null && after < 0)} loading={save.isPending} onPress={() => input && save.mutate(input)} testID="move-save" />
    </BottomSheet>
  );
}
