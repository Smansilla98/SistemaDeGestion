import { useLocalSearchParams, useRouter } from 'expo-router';
import { useState } from 'react';
import { Alert, RefreshControl, ScrollView, View } from 'react-native';

import { FeatureScreen, NoAccess } from '@/features/access/NoAccess';
import { usePermission } from '@/features/access/useCapabilities';
import { isApiError } from '@/services/api/errors';
import { useIdempotencyKey } from '@/services/api/idempotency';
import { useApiMutation } from '@/services/query/useApiMutation';
import { Badge, BottomSheet, Button, Card, ChipGroup, EmptyState, Input, ListRow, QueryView, Select, Text, useTheme } from '@/ui';

import { conurtvApi, dayLabel, formatPesos, monthLabel, type Payment, type PaymentInput, type PaymentsPayload, parsePesos } from '../api';
import { paymentErrors } from '../validation';
import { tv, useHours, usePayment, usePayments } from '../hooks';
import { MonthNav } from './HoursScreen';

/** Pagos de Conur TV del mes: egresos (liquidaciones y otros) e ingresos, con totales y alta de "otro pago". */
export function PaymentsScreen() {
  const allowed = usePermission('radio.pagos');
  return <FeatureScreen feature="conurtv">{allowed ? <Payments /> : <NoAccess />}</FeatureScreen>;
}

function Payments() {
  const t = useTheme();
  const router = useRouter();
  const [mes, setMes] = useState<string | null>(null);
  const [operador, setOperador] = useState<number | null>(null);
  const query = usePayments(mes, operador, null);
  const [creating, setCreating] = useState(false);

  return (
    <ScrollView
      style={{ backgroundColor: t.colors.background }}
      contentContainerStyle={{ padding: t.spacing.md, gap: t.spacing.md, paddingBottom: 96, maxWidth: 900, width: '100%', alignSelf: 'center' }}
      refreshControl={<RefreshControl refreshing={query.isRefetching} onRefresh={() => void query.refetch()} />}
    >
      <QueryView query={query} loadingLabel="Cargando pagos…">
        {(p) => (
          <>
            <MonthNav label={monthLabel(p.month)} onPrev={() => setMes(p.previous)} onNext={() => setMes(p.next)} />
            <View style={{ flexDirection: 'row', gap: t.spacing.sm }}>
              <Card style={{ flex: 1 }}>
                <Text tone="muted">Egresos</Text>
                <Text variant="subtitle" tone="danger">
                  {formatPesos(p.expenses)}
                </Text>
              </Card>
              <Card style={{ flex: 1 }}>
                <Text tone="muted">Ingresos</Text>
                <Text variant="subtitle" tone="success">
                  {formatPesos(p.income)}
                </Text>
              </Card>
            </View>
            <Button label="Registrar otro pago" icon="add" onPress={() => setCreating(true)} testID="payment-new" />
            {p.by_operator.length ? (
              <ChipGroup
                value={operador}
                onChange={setOperador}
                options={[{ value: null as number | null, label: 'Todos' }, ...p.by_operator.map((o) => ({ value: o.operator_id as number | null, label: `${o.name} · ${formatPesos(o.amount)}` }))]}
              />
            ) : null}
            {p.payments.length ? (
              p.payments.map((x) => <PaymentCard key={x.id} p={x} onPress={() => router.push({ pathname: '/conurtv/payments/[id]', params: { id: String(x.id) } })} />)
            ) : (
              <EmptyState icon="cash-outline" title="Sin pagos este mes" message="Las liquidaciones se hacen desde el banco de horas." />
            )}
            {creating ? <NewPaymentSheet data={p} onClose={() => setCreating(false)} /> : null}
          </>
        )}
      </QueryView>
    </ScrollView>
  );
}

function PaymentCard({ p, onPress }: { p: Payment; onPress: () => void }) {
  const t = useTheme();
  const income = p.direction === 'INGRESO';
  return (
    <Card testID={`payment-${p.id}`} onPress={onPress} accessibilityLabel={`Pago ${p.number}, ${formatPesos(p.amount)}`}>
      <View style={{ flexDirection: 'row', justifyContent: 'space-between', gap: t.spacing.sm }}>
        <Text variant="body" style={{ fontWeight: '600', flex: 1 }}>
          N.º {p.number} · {p.concept ?? (p.kind === 'LIQUIDACION' ? 'Liquidación' : 'Pago')}
        </Text>
        <Text variant="subtitle" tone={income ? 'success' : 'default'}>
          {income ? '+' : '−'}
          {formatPesos(p.amount)}
        </Text>
      </View>
      <Text variant="caption" tone="muted">
        {[p.paid_at ? dayLabel(p.paid_at) : null, p.operator?.name, p.program?.name, p.method].filter(Boolean).join(' · ')}
      </Text>
      <View style={{ flexDirection: 'row', gap: t.spacing.sm }}>
        {p.kind === 'LIQUIDACION' ? <Badge label="Liquidación de horas" tone="info" /> : null}
        {p.has_receipt ? <Badge label="Con comprobante" tone="success" /> : null}
      </View>
    </Card>
  );
}

function NewPaymentSheet({ data, onClose }: { data: PaymentsPayload; onClose: () => void }) {
  const t = useTheme();
  const keys = useIdempotencyKey();
  // Operadores y programas salen del banco de horas del mismo mes (la lista de pagos no los trae).
  const lists = useHours(data.month, null).data;
  const [direction, setDirection] = useState<'EGRESO' | 'INGRESO'>('EGRESO');
  const [concept, setConcept] = useState('');
  const [amount, setAmount] = useState('');
  const [paidAt, setPaidAt] = useState(() => {
    const d = new Date();
    const p = (n: number) => String(n).padStart(2, '0');
    return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}`;
  });
  const [opId, setOpId] = useState<number | null>(null);
  const [progId, setProgId] = useState<number | null>(null);
  const [method, setMethod] = useState(data.methods[0] ?? 'Efectivo');
  const [reference, setReference] = useState('');
  const [notes, setNotes] = useState('');
  const errors = paymentErrors({ concept, amount, paid_at: paidAt });
  const save = useApiMutation((v: PaymentInput) => conurtvApi.createPayment(v, keys.keyFor(v)), {
    invalidate: [tv.all],
    success: (r) => r.message ?? 'Pago registrado',
    toastErrors: true,
    onSuccess: () => {
      keys.reset();
      onClose();
    },
  });
  const fe = (k: string) => (isApiError(save.error) ? save.error.fieldError(k) : undefined);
  const input = (): PaymentInput => ({
    direction,
    concept,
    amount: parsePesos(amount) ?? 0,
    paid_at: paidAt,
    radio_operator_id: opId,
    radio_program_id: progId,
    method,
    reference,
    notes,
  });
  return (
    <BottomSheet visible onClose={onClose} title="Otro pago">
      <View style={{ gap: 12 }}>
        <ChipGroup
          testIDPrefix="payment-direction"
          value={direction}
          onChange={setDirection}
          options={[
            { value: 'EGRESO', label: 'Egreso (pago)' },
            { value: 'INGRESO', label: 'Ingreso (cobro)' },
          ]}
        />
        <Input label="Concepto" value={concept} onChangeText={setConcept} maxLength={200} error={concept ? (errors.concept ?? fe('concept')) : fe('concept')} testID="payment-concept" />
        <View style={{ flexDirection: 'row', gap: t.spacing.sm }}>
          <View style={{ flex: 1 }}>
            <Input label="Importe ($)" value={amount} onChangeText={setAmount} keyboardType="decimal-pad" error={amount ? (errors.amount ?? fe('amount')) : fe('amount')} testID="payment-amount" />
          </View>
          <View style={{ flex: 1 }}>
            <Input label="Fecha (AAAA-MM-DD)" value={paidAt} onChangeText={setPaidAt} error={errors.paid_at ?? fe('paid_at')} />
          </View>
        </View>
        <Select
          label="Operador (opcional)"
          value={opId ?? 0}
          options={[{ value: 0, label: 'Ninguno' }, ...(lists?.operators ?? []).map((o) => ({ value: o.id, label: o.name }))]}
          onChange={(v) => setOpId(v === 0 ? null : v)}
        />
        <Select
          label="Programa (opcional)"
          value={progId ?? 0}
          options={[{ value: 0, label: 'Ninguno' }, ...(lists?.programs ?? []).map((p) => ({ value: p.id, label: p.name }))]}
          onChange={(v) => setProgId(v === 0 ? null : v)}
        />
        <Select label="Medio" value={method} options={data.methods.map((m) => ({ value: m, label: m }))} onChange={setMethod} />
        <Input label="Referencia (opcional)" value={reference} onChangeText={setReference} maxLength={120} />
        <Input label="Notas (opcional)" value={notes} onChangeText={setNotes} maxLength={1000} multiline />
        <Text variant="caption" tone="muted">
          El comprobante se adjunta desde la web por ahora.
        </Text>
        <Button
          label="Registrar pago"
          fullWidth
          disabled={Object.keys(errors).length > 0}
          loading={save.isPending}
          testID="payment-save"
          onPress={() => {
            const v = input();
            Alert.alert('Confirmar pago', `${direction === 'INGRESO' ? 'Ingreso' : 'Egreso'} de ${formatPesos(v.amount)}: ${v.concept.trim()}.`, [
              { text: 'Cancelar', style: 'cancel' },
              { text: 'Registrar', onPress: () => save.mutate(v) },
            ]);
          }}
        />
      </View>
    </BottomSheet>
  );
}

/** Detalle de un pago: horas que liquida, comprobante y anulación. */
export function PaymentScreen() {
  const allowed = usePermission(['radio.pagos', 'radio.panel']);
  return <FeatureScreen feature="conurtv">{allowed ? <PaymentDetailView /> : <NoAccess />}</FeatureScreen>;
}

function PaymentDetailView() {
  const t = useTheme();
  const router = useRouter();
  const id = Number(useLocalSearchParams<{ id: string }>().id);
  const query = usePayment(id);
  const remove = useApiMutation(() => conurtvApi.deletePayment(id), { invalidate: [tv.all], success: (r) => r.message ?? 'Pago anulado', onSuccess: () => router.back() });
  return (
    <ScrollView
      style={{ backgroundColor: t.colors.background }}
      contentContainerStyle={{ padding: t.spacing.lg, gap: t.spacing.md, maxWidth: 900, width: '100%', alignSelf: 'center' }}
      refreshControl={<RefreshControl refreshing={query.isRefetching} onRefresh={() => void query.refetch()} />}
    >
      <QueryView query={query} loadingLabel="Cargando pago…">
        {(p) => (
          <>
            <Text variant="title">Pago N.º {p.number}</Text>
            <Text variant="title" tone={p.direction === 'INGRESO' ? 'success' : 'default'}>
              {p.direction === 'INGRESO' ? '+' : '−'}
              {formatPesos(p.amount)}
            </Text>
            <Card>
              <Info label="Concepto" value={p.concept} />
              <Info label="Tipo" value={p.kind === 'LIQUIDACION' ? 'Liquidación de horas' : p.direction === 'INGRESO' ? 'Ingreso' : 'Egreso'} />
              <Info label="Fecha" value={p.paid_at ? dayLabel(p.paid_at) : null} />
              <Info label="Período" value={p.period} />
              <Info label="Operador" value={p.operator?.name} />
              <Info label="Programa" value={p.program?.name} />
              <Info label="Medio" value={p.method} />
              <Info label="Referencia" value={p.reference} />
              <Info label="Notas" value={p.notes} />
              <Info label="Comprobante" value={p.has_receipt ? (p.receipt_name ?? 'Adjunto') : 'Sin comprobante'} />
            </Card>
            {p.has_receipt ? (
              <Text variant="caption" tone="muted">
                La descarga del comprobante todavía no está en la app: abrilo desde la web.
              </Text>
            ) : null}
            {p.hours.length ? (
              <>
                <Text variant="subtitle">Horas liquidadas</Text>
                <Card>
                  {p.hours.map((h) => (
                    <ListRow
                      key={h.id}
                      title={`${dayLabel(h.date)} ${h.starts_at}–${h.ends_at} · ${h.hours} h`}
                      subtitle={[h.task_label ?? h.task, h.program?.name, formatPesos(h.amount)].filter(Boolean).join(' · ')}
                    />
                  ))}
                </Card>
              </>
            ) : null}
            {p.can.manage ? (
              <Button
                label="Anular pago"
                variant="danger"
                icon="trash-outline"
                loading={remove.isPending}
                testID="payment-delete"
                onPress={() =>
                  Alert.alert('Anular pago', `Se anula el pago N.º ${p.number}${p.hours.length ? ' y sus horas vuelven a quedar pendientes' : ''}. Se borra el comprobante.`, [
                    { text: 'Cancelar', style: 'cancel' },
                    { text: 'Anular', style: 'destructive', onPress: () => remove.mutate(undefined) },
                  ])
                }
              />
            ) : null}
          </>
        )}
      </QueryView>
    </ScrollView>
  );
}

function Info({ label, value }: { label: string; value: string | null | undefined }) {
  if (!value) return null;
  return (
    <View style={{ flexDirection: 'row', justifyContent: 'space-between', gap: 12 }}>
      <Text tone="muted">{label}</Text>
      <Text style={{ flex: 1, textAlign: 'right' }}>{value}</Text>
    </View>
  );
}
