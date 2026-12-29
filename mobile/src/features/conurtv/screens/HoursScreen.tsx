import { Ionicons } from '@expo/vector-icons';
import { useRouter } from 'expo-router';
import { useState } from 'react';
import { Alert, Pressable, RefreshControl, ScrollView, View } from 'react-native';

import { FeatureScreen, NoAccess } from '@/features/access/NoAccess';
import { usePermission } from '@/features/access/useCapabilities';
import { isApiError } from '@/services/api/errors';
import { useIdempotencyKey } from '@/services/api/idempotency';
import { useApiMutation } from '@/services/query/useApiMutation';
import { Badge, BottomSheet, Button, Card, ChipGroup, EmptyState, Input, ListRow, QueryView, Select, Text, useTheme } from '@/ui';
import { MIN_TOUCH } from '@/ui/theme/tokens';

import { conurtvApi, dayLabel, formatPesos, type Hour, type HourInput, type HoursPayload, isDate, monthLabel, parsePesos, type SettleInput } from '../api';
import { hourErrors } from '../validation';
import { tv, useHours } from '../hooks';

/** Banco de horas del mes: resumen por operador, detalle, carga manual, traer de la grilla, tarifa y liquidación. */
export function HoursScreen() {
  const allowed = usePermission('radio.horas');
  return <FeatureScreen feature="conurtv">{allowed ? <Hours /> : <NoAccess />}</FeatureScreen>;
}

function todayIso(): string {
  const d = new Date();
  const p = (n: number) => String(n).padStart(2, '0');
  return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}`;
}

function Hours() {
  const t = useTheme();
  const router = useRouter();
  const [mes, setMes] = useState<string | null>(null);
  const [opId, setOpId] = useState<number | null>(null);
  const query = useHours(mes, opId);
  const [adding, setAdding] = useState<Hour | 'new' | null>(null);
  const [settling, setSettling] = useState<{ id: number; name: string; pending: number } | null>(null);
  const [rating, setRating] = useState(false);
  const importer = useApiMutation((m: string) => conurtvApi.importHours(m), {
    invalidate: [tv.all],
    success: (r) => `Grilla sincronizada: ${r.data.created} nuevas, ${r.data.updated} actualizadas, ${r.data.removed} quitadas.`,
  });
  const remove = useApiMutation((id: number) => conurtvApi.deleteHours(id), { invalidate: [tv.all], success: 'Horas quitadas del banco' });

  return (
    <ScrollView
      style={{ backgroundColor: t.colors.screen }}
      contentContainerStyle={{ padding: t.spacing.md, gap: t.spacing.md, paddingBottom: 96, maxWidth: 900, width: '100%', alignSelf: 'center' }}
      refreshControl={<RefreshControl refreshing={query.isRefetching} onRefresh={() => void query.refetch()} />}
    >
      <QueryView query={query} loadingLabel="Cargando banco de horas…">
        {(h) => (
          <>
            <MonthNav label={h.month_label ?? monthLabel(h.month)} onPrev={() => setMes(h.previous)} onNext={() => setMes(h.next)} />
            <Text tone="muted">Tarifa del local: {formatPesos(h.local_hourly_rate)} por hora.</Text>
            <View style={{ flexDirection: 'row', gap: t.spacing.sm, flexWrap: 'wrap' }}>
              {h.can.edit ? <Button label="Cargar horas" icon="add" onPress={() => setAdding('new')} testID="hours-add" /> : null}
              {h.can.edit ? (
                <Button
                  label="Traer de la grilla"
                  icon="download-outline"
                  variant="secondary"
                  loading={importer.isPending}
                  testID="hours-import"
                  onPress={() =>
                    Alert.alert('Traer de la grilla', `Se cargan las emisiones hechas de ${monthLabel(h.month)} y se resincroniza lo no pagado.`, [
                      { text: 'Cancelar', style: 'cancel' },
                      { text: 'Traer', onPress: () => importer.mutate(h.month) },
                    ])
                  }
                />
              ) : null}
              {h.can.payments ? <Button label="Tarifa" icon="pricetag-outline" variant="secondary" onPress={() => setRating(true)} /> : null}
              {h.can.payments ? <Button label="Pagos" icon="cash-outline" variant="ghost" onPress={() => router.push('/conurtv/payments')} /> : null}
            </View>

            <ChipGroup
              value={opId}
              onChange={setOpId}
              options={[{ value: null as number | null, label: 'Resumen' }, ...h.summary.map((r) => ({ value: r.operator.id as number | null, label: r.operator.name }))]}
            />

            {opId === null ? (
              h.summary.length ? (
                h.summary.map((r) => (
                  <Card key={r.operator.id} testID={`hours-op-${r.operator.id}`} onPress={() => setOpId(r.operator.id)} accessibilityLabel={`${r.operator.name}, ${r.hours} horas`}>
                    <View style={{ flexDirection: 'row', justifyContent: 'space-between', gap: t.spacing.sm }}>
                      <Text variant="subtitle" style={{ flex: 1 }}>
                        {r.operator.name}
                      </Text>
                      {r.pending > 0 ? <Badge label={`Debe ${formatPesos(r.pending)}`} tone="warning" /> : r.rows ? <Badge label="Al día" tone="success" /> : null}
                    </View>
                    <Text variant="caption" tone="muted">
                      {r.hours} h · {r.rows} filas · total {formatPesos(r.amount)} · pagado {formatPesos(r.paid)}
                    </Text>
                    {h.can.payments && r.pending > 0 ? (
                      <Button
                        label={`Liquidar ${formatPesos(r.pending)}`}
                        icon="cash-outline"
                        onPress={() => setSettling({ id: r.operator.id, name: r.operator.name, pending: r.pending })}
                        testID={`hours-settle-${r.operator.id}`}
                      />
                    ) : null}
                  </Card>
                ))
              ) : (
                <EmptyState icon="time-outline" title="Sin horas este mes" message={h.can.edit ? 'Cargalas a mano o traelas de la grilla.' : undefined} />
              )
            ) : (
              <Detail
                h={h}
                onEdit={(row) => setAdding(row)}
                onDelete={(row) =>
                  Alert.alert('Quitar horas', `¿Quitar ${row.hours} h del ${dayLabel(row.date)}?`, [
                    { text: 'Cancelar', style: 'cancel' },
                    { text: 'Quitar', style: 'destructive', onPress: () => remove.mutate(row.id) },
                  ])
                }
                onSettle={(pending) => h.operator && setSettling({ id: h.operator.id, name: h.operator.name, pending })}
              />
            )}

            {adding ? <HourSheet h={h} row={adding === 'new' ? null : adding} defaultOperator={opId} onClose={() => setAdding(null)} /> : null}
            {settling ? <SettleSheet mes={h.month} op={settling} methods={h.methods} onClose={() => setSettling(null)} /> : null}
            {rating ? <RateSheet current={h.local_hourly_rate} onClose={() => setRating(false)} /> : null}
          </>
        )}
      </QueryView>
    </ScrollView>
  );
}

export function MonthNav({ label, onPrev, onNext }: { label: string; onPrev: () => void; onNext: () => void }) {
  const t = useTheme();
  const btn = (icon: 'chevron-back' | 'chevron-forward', a11y: string, onPress: () => void) => (
    <Pressable
      accessibilityRole="button"
      accessibilityLabel={a11y}
      onPress={onPress}
      style={{ width: MIN_TOUCH, height: MIN_TOUCH, alignItems: 'center', justifyContent: 'center', borderRadius: t.radius.md, borderWidth: 1, borderColor: t.colors.border, backgroundColor: t.colors.surface }}
    >
      <Ionicons name={icon} size={22} color={t.colors.text} />
    </Pressable>
  );
  return (
    <View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' }}>
      {btn('chevron-back', 'Mes anterior', onPrev)}
      <Text variant="subtitle" style={{ textTransform: 'capitalize' }}>
        {label}
      </Text>
      {btn('chevron-forward', 'Mes siguiente', onNext)}
    </View>
  );
}

function Detail({ h, onEdit, onDelete, onSettle }: { h: HoursPayload; onEdit: (r: Hour) => void; onDelete: (r: Hour) => void; onSettle: (pending: number) => void }) {
  const pending = h.detail.filter((r) => !r.paid).reduce((s, r) => s + r.amount, 0);
  return (
    <>
      {h.operator ? (
        <Text tone="muted">
          {h.operator.name} · tarifa {formatPesos(h.operator.hourly_rate)} por hora
        </Text>
      ) : null}
      {h.can.payments && pending > 0 ? <Button label={`Liquidar ${formatPesos(pending)}`} icon="cash-outline" fullWidth onPress={() => onSettle(pending)} testID="hours-detail-settle" /> : null}
      {h.detail.length ? (
        <Card>
          {h.detail.map((r) => (
            <ListRow
              key={r.id}
              testID={`hour-${r.id}`}
              title={`${dayLabel(r.date)} ${r.starts_at}–${r.ends_at} · ${r.hours} h · ${formatPesos(r.amount)}`}
              subtitle={[r.task_label ?? r.task, r.program?.name, r.from_grid ? 'de la grilla' : null, r.notes].filter(Boolean).join(' · ')}
              onPress={h.can.edit && !r.paid ? () => onEdit(r) : undefined}
              right={
                r.paid ? (
                  <Badge label="Pagada" tone="success" />
                ) : h.can.edit ? (
                  <Button label="Quitar" variant="ghost" onPress={() => onDelete(r)} />
                ) : (
                  <Badge label="Pendiente" tone="warning" />
                )
              }
            />
          ))}
        </Card>
      ) : (
        <EmptyState icon="time-outline" title="Sin horas este mes" />
      )}
    </>
  );
}

function HourSheet({ h, row, defaultOperator, onClose }: { h: HoursPayload; row: Hour | null; defaultOperator: number | null; onClose: () => void }) {
  const t = useTheme();
  const keys = useIdempotencyKey();
  const [f, setF] = useState<HourInput>({
    radio_operator_id: row?.radio_operator_id ?? defaultOperator ?? 0,
    radio_program_id: row?.program?.id ?? null,
    date: row?.date ?? todayIso(),
    starts_at: row?.starts_at ?? '',
    ends_at: row?.ends_at ?? '',
    task: row?.task ?? 'VIDEO',
    rate: row ? String(row.rate) : '',
    notes: row?.notes ?? '',
  });
  const set = <K extends keyof HourInput>(k: K, v: HourInput[K]) => setF((p) => ({ ...p, [k]: v }));
  const errors = hourErrors(f);
  const save = useApiMutation(
    (v: HourInput) => (row ? conurtvApi.updateHours(row.id, v, h.can.payments) : conurtvApi.addHours(v, h.can.payments, keys.keyFor(v))),
    {
      invalidate: [tv.all],
      success: (r) => r.message ?? 'Horas guardadas',
      toastErrors: true,
      onSuccess: () => {
        keys.reset();
        onClose();
      },
    },
  );
  const fe = (k: string) => (isApiError(save.error) ? save.error.fieldError(k) : undefined);
  return (
    <BottomSheet visible onClose={onClose} title={row ? 'Corregir horas' : 'Cargar horas'}>
      <View style={{ gap: 12 }}>
        <Select label="Operador" value={f.radio_operator_id || null} options={h.operators.map((o) => ({ value: o.id, label: o.name }))} onChange={(v) => set('radio_operator_id', v)} disabled={!!row} error={fe('radio_operator_id')} />
        <Select label="Tarea" value={f.task} options={Object.entries(h.tasks).map(([value, label]) => ({ value, label }))} onChange={(v) => set('task', v)} />
        <Select
          label="Programa (opcional)"
          value={f.radio_program_id ?? 0}
          options={[{ value: 0, label: 'Sin programa' }, ...h.programs.map((p) => ({ value: p.id, label: p.name }))]}
          onChange={(v) => set('radio_program_id', v === 0 ? null : v)}
        />
        <Input label="Fecha (AAAA-MM-DD)" value={f.date} onChangeText={(v) => set('date', v)} error={f.date ? (errors.date ?? fe('date')) : fe('date')} testID="hour-date" />
        <View style={{ flexDirection: 'row', gap: t.spacing.sm }}>
          <View style={{ flex: 1 }}>
            <Input label="Desde (HH:MM)" value={f.starts_at} onChangeText={(v) => set('starts_at', v)} keyboardType="numbers-and-punctuation" error={f.starts_at ? errors.starts_at : undefined} testID="hour-from" />
          </View>
          <View style={{ flex: 1 }}>
            <Input label="Hasta (HH:MM)" value={f.ends_at} onChangeText={(v) => set('ends_at', v)} keyboardType="numbers-and-punctuation" error={f.ends_at ? (errors.ends_at ?? fe('ends_at')) : fe('ends_at')} testID="hour-to" />
          </View>
        </View>
        {h.can.payments ? (
          <Input label="Tarifa por hora ($, opcional)" value={f.rate} onChangeText={(v) => set('rate', v)} keyboardType="decimal-pad" error={errors.rate ?? fe('rate')} hint="Vacío = la tarifa del operador o del local." />
        ) : null}
        <Input label="Notas" value={f.notes} onChangeText={(v) => set('notes', v)} maxLength={500} />
        <Button label="Guardar" fullWidth disabled={Object.keys(errors).length > 0} loading={save.isPending} onPress={() => save.mutate(f)} testID="hour-save" />
      </View>
    </BottomSheet>
  );
}

function SettleSheet({ mes, op, methods, onClose }: { mes: string; op: { id: number; name: string; pending: number }; methods: string[]; onClose: () => void }) {
  const router = useRouter();
  const keys = useIdempotencyKey();
  const [f, setF] = useState<SettleInput>({ mes, paid_at: todayIso(), method: methods[0] ?? 'Efectivo', reference: '', notes: '' });
  const dateError = isDate(f.paid_at) ? undefined : 'Usá AAAA-MM-DD.';
  const save = useApiMutation((v: SettleInput) => conurtvApi.settle(op.id, v, keys.keyFor({ op: op.id, ...v })), {
    invalidate: [tv.all],
    success: (r) => r.message ?? 'Liquidación registrada',
    toastErrors: true,
    onSuccess: (r) => {
      keys.reset();
      onClose();
      router.push({ pathname: '/conurtv/payments/[id]', params: { id: String(r.data.id) } });
    },
  });
  return (
    <BottomSheet visible onClose={onClose} title={`Liquidar a ${op.name}`}>
      <View style={{ gap: 12 }}>
        <Text>Se paga todo lo pendiente de {monthLabel(mes)} en un pago numerado:</Text>
        <Text variant="title">{formatPesos(op.pending)}</Text>
        <Input label="Fecha de pago (AAAA-MM-DD)" value={f.paid_at} onChangeText={(v) => setF({ ...f, paid_at: v })} error={dateError} testID="settle-paid-at" />
        <Select label="Medio de pago" value={f.method} options={methods.map((m) => ({ value: m, label: m }))} onChange={(v) => setF({ ...f, method: v })} />
        <Input label="Referencia (opcional)" value={f.reference} onChangeText={(v) => setF({ ...f, reference: v })} maxLength={120} />
        <Input label="Notas (opcional)" value={f.notes} onChangeText={(v) => setF({ ...f, notes: v })} maxLength={1000} multiline />
        <Text variant="caption" tone="muted">
          El comprobante se adjunta desde la web por ahora.
        </Text>
        <Button
          label="Liquidar"
          icon="cash-outline"
          fullWidth
          disabled={!!dateError}
          loading={save.isPending}
          testID="settle-save"
          onPress={() =>
            Alert.alert('Confirmar liquidación', `Se registra el pago de ${formatPesos(op.pending)} a ${op.name} y sus horas quedan pagadas.`, [
              { text: 'Cancelar', style: 'cancel' },
              { text: 'Liquidar', onPress: () => save.mutate(f) },
            ])
          }
        />
      </View>
    </BottomSheet>
  );
}

function RateSheet({ current, onClose }: { current: number; onClose: () => void }) {
  const [rate, setRate] = useState(String(current).replace('.', ','));
  const value = parsePesos(rate);
  const save = useApiMutation((v: number) => conurtvApi.setRate(v), {
    invalidate: [tv.all],
    success: (r) => r.message ?? 'Tarifa guardada',
    onSuccess: onClose,
  });
  return (
    <BottomSheet visible onClose={onClose} title="Tarifa por hora del local">
      <View style={{ gap: 12 }}>
        <Input label="Tarifa ($ por hora)" value={rate} onChangeText={setRate} keyboardType="decimal-pad" error={rate && value === null ? 'Importe inválido.' : undefined} testID="rate-input" />
        <Text variant="caption" tone="muted">
          Se aplica a las horas que se carguen desde ahora; lo ya cargado no cambia.
        </Text>
        <Button label="Guardar tarifa" fullWidth disabled={value === null} loading={save.isPending} onPress={() => value !== null && save.mutate(value)} testID="rate-save" />
      </View>
    </BottomSheet>
  );
}
