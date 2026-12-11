import { View } from 'react-native';

import { Button, PriceDisplay, QueryView, Text, useTheme } from '@/ui';

import { useCuenta } from '../hooks';

/** Cuenta consolidada de la mesa (`GET tables/{id}/cuenta`) con impresión. */
export function CuentaView({ tableId, onPrint, printing }: { tableId: number; onPrint?: () => void; printing?: boolean }) {
  const t = useTheme();
  const cuenta = useCuenta(tableId);
  return (
    <QueryView query={cuenta}>
      {(c) => (
        <View style={{ gap: t.spacing.sm }}>
          {c.items.length === 0 ? <Text tone="muted">Sin consumos.</Text> : null}
          {c.items.map((i, idx) => (
            <View key={`${i.product_id ?? i.product_name}-${idx}`} style={{ flexDirection: 'row', justifyContent: 'space-between', gap: t.spacing.sm }}>
              <Text style={{ flex: 1 }}>
                {i.quantity} × {i.product_name}
              </Text>
              <PriceDisplay cents={i.subtotal} />
            </View>
          ))}
          <View style={{ height: 1, backgroundColor: t.colors.border }} />
          <Row label="Subtotal" cents={c.subtotal} />
          {c.discount ? <Row label="Descuento" cents={-c.discount} /> : null}
          {c.payments.map((p, idx) => (
            <Row key={idx} label={`Pagado (${p.payment_method})`} cents={-p.amount} />
          ))}
          <View style={{ flexDirection: 'row', justifyContent: 'space-between' }}>
            <Text variant="subtitle">Total</Text>
            <PriceDisplay cents={c.total} variant="title" />
          </View>
          {onPrint ? <Button label="Imprimir cuenta" icon="print-outline" variant="secondary" loading={printing} onPress={onPrint} testID="print-cuenta" /> : null}
        </View>
      )}
    </QueryView>
  );
}

function Row({ label, cents }: { label: string; cents: number }) {
  return (
    <View style={{ flexDirection: 'row', justifyContent: 'space-between' }}>
      <Text tone="muted">{label}</Text>
      <PriceDisplay cents={cents} />
    </View>
  );
}
