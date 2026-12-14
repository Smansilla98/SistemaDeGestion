import { Image, Pressable, View } from 'react-native';

import type { Cents } from '@/core/format/money';
import { Button, ChipGroup, Input, PriceDisplay, Text, useTheme } from '@/ui';

import { type PaymentInput, type PaymentMethod, paymentLabel, paymentPlan } from '../api';
import { MoneyInput } from './MoneyInput';

/**
 * Pagos divididos entre medios. Muestra lo que falta, el vuelto (sólo del efectivo) y el QR de
 * Mercado Pago / QR configurado en el local.
 */
export function PaymentEditor({
  total,
  methods,
  payments,
  onChange,
}: {
  total: Cents;
  methods: PaymentMethod[];
  payments: PaymentInput[];
  onChange: (p: PaymentInput[]) => void;
}) {
  const t = useTheme();
  const plan = paymentPlan(total, payments);
  const options = (methods.length ? methods : [{ type: 'EFECTIVO', label: 'Efectivo', qrImageUrl: null, sortOrder: 0 }]).map((m) => ({ value: m.type, label: m.label }));
  const set = (i: number, patch: Partial<PaymentInput>) => onChange(payments.map((p, idx) => (idx === i ? { ...p, ...patch } : p)));
  const rest = (i: number) => Math.max(0, total - payments.reduce((s, p, idx) => (idx === i ? s : s + p.amount), 0));

  return (
    <View style={{ gap: t.spacing.md }}>
      {payments.map((p, i) => {
        const qr = methods.find((m) => m.type === p.method)?.qrImageUrl;
        return (
          <View key={i} testID={`payment-${i}`} style={{ gap: t.spacing.sm, padding: t.spacing.md, borderRadius: t.radius.md, borderWidth: 1, borderColor: t.colors.border, backgroundColor: t.colors.surface }}>
            <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' }}>
              <Text variant="label">Pago {i + 1}</Text>
              {payments.length > 1 ? (
                <Pressable accessibilityRole="button" accessibilityLabel={`Quitar pago ${i + 1}`} onPress={() => onChange(payments.filter((_, idx) => idx !== i))} hitSlop={12} style={{ minHeight: 44, minWidth: 44, justifyContent: 'center', alignItems: 'flex-end' }}>
                  <Text tone="danger">Quitar</Text>
                </Pressable>
              ) : null}
            </View>
            <ChipGroup testIDPrefix={`payment-${i}-method`} value={p.method} onChange={(method) => set(i, { method })} options={options} />
            <View style={{ flexDirection: 'row', gap: t.spacing.sm, alignItems: 'flex-end' }}>
              <View style={{ flex: 1 }}>
                <MoneyInput label={p.method === 'EFECTIVO' ? 'Entrega' : 'Importe'} value={p.amount || null} onChange={(c) => set(i, { amount: c ?? 0 })} testID={`payment-${i}-amount`} />
              </View>
              <Button label="El resto" variant="secondary" onPress={() => set(i, { amount: rest(i) })} testID={`payment-${i}-rest`} />
            </View>
            {p.method !== 'EFECTIVO' ? (
              <Input label="N° de operación (opcional)" value={p.operationNumber ?? ''} onChangeText={(v) => set(i, { operationNumber: v })} maxLength={100} />
            ) : null}
            {qr && (p.method === 'MERCADOPAGO' || p.method === 'QR') ? (
              <Image source={{ uri: qr }} accessibilityLabel={`QR de ${paymentLabel(p.method)}`} style={{ width: 220, height: 220, alignSelf: 'center', borderRadius: t.radius.md }} resizeMode="contain" />
            ) : null}
          </View>
        );
      })}
      <Button
        label="Dividir con otro medio"
        icon="add"
        variant="ghost"
        onPress={() => onChange([...payments, { method: payments.some((p) => p.method === 'EFECTIVO') ? (options.find((o) => o.value !== 'EFECTIVO')?.value ?? 'EFECTIVO') : 'EFECTIVO', amount: plan.missing }])}
        testID="payment-add"
      />
      <Row label="Total" cents={total} strong />
      <Row label="Pagado" cents={plan.paid} />
      {plan.missing ? <Row label="Falta" cents={plan.missing} tone="danger" /> : null}
      {plan.change ? <Row label="Vuelto" cents={plan.change} tone="success" strong /> : null}
      {plan.error && payments.some((p) => p.amount > 0) ? (
        <Text tone="danger" accessibilityLiveRegion="polite">
          {plan.error}
        </Text>
      ) : null}
    </View>
  );
}

function Row({ label, cents, strong, tone }: { label: string; cents: Cents; strong?: boolean; tone?: 'danger' | 'success' }) {
  return (
    <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' }}>
      <Text variant={strong ? 'subtitle' : 'body'} tone={tone ?? 'default'}>
        {label}
      </Text>
      <PriceDisplay cents={cents} variant={strong ? 'title' : 'body'} />
    </View>
  );
}
