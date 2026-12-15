import { useLocalSearchParams, useRouter } from 'expo-router';
import { useState } from 'react';
import { Alert, View } from 'react-native';

import { FeatureScreen, NoAccess } from '@/features/access/NoAccess';
import { usePermission } from '@/features/access/useCapabilities';
import { isApiError } from '@/services/api/errors';
import { useIdempotencyKey } from '@/services/api/idempotency';
import { useApiMutation } from '@/services/query/useApiMutation';
import { Button, Card, Chip, EmptyState, Input, QueryView, Screen, Select, Text, useTheme } from '@/ui';

import { type Channel, CHANNELS, conurtvApi, type Grid, type Slot, type SlotInput, TRIGGER_LABELS, type Triggers } from '../api';
import { slotErrors } from '../validation';
import { tv, useGrid } from '../hooks';

/** Alta (sin id) o edición de una emisión de la grilla, con operadores, notas y canales de aviso. */
export function SlotFormScreen() {
  const { id } = useLocalSearchParams<{ id?: string }>();
  const allowed = usePermission(id ? 'radio.update' : 'radio.create');
  return <FeatureScreen feature="conurtv">{allowed ? <SlotLoader /> : <NoAccess />}</FeatureScreen>;
}

function SlotLoader() {
  const { id, desde, date } = useLocalSearchParams<{ id?: string; desde?: string; date?: string }>();
  const grid = useGrid(desde ?? null, null);
  return (
    <QueryView query={grid} loadingLabel="Cargando grilla…">
      {(g) => {
        const slot = id ? (g.days.flatMap((d) => d.slots).find((s) => s.id === Number(id)) ?? null) : null;
        if (id && !slot) return <EmptyState icon="calendar-outline" title="Emisión no encontrada" message="Puede que la hayan movido a otra semana. Volvé a la grilla." />;
        return <SlotForm g={g} slot={slot} defaultDate={date ?? g.from} />;
      }}
    </QueryView>
  );
}

function SlotForm({ g, slot, defaultDate }: { g: Grid; slot: Slot | null; defaultDate: string }) {
  const t = useTheme();
  const router = useRouter();
  const keys = useIdempotencyKey();
  const [programId, setProgramId] = useState<number | null>(slot?.program?.id ?? null);
  const [date, setDate] = useState(slot?.date ?? defaultDate);
  const [time, setTime] = useState(slot?.start ?? '');
  const [ops, setOps] = useState<number[]>(slot?.operators.map((o) => o.id) ?? []);
  const [notes, setNotes] = useState(slot?.notes ?? '');
  const [triggers, setTriggers] = useState<Triggers>(() => {
    const base = Object.keys(slot?.triggers ?? {}).length ? slot!.triggers : g.triggers;
    const all: Triggers = {};
    for (const k of new Set([...Object.keys(TRIGGER_LABELS), ...Object.keys(g.triggers), ...Object.keys(base)])) all[k] = [...(base[k] ?? [])];
    return all;
  });
  const errors = slotErrors({ radio_program_id: programId, date, time, operator_ids: ops });
  const valid = Object.keys(errors).length === 0;
  const toggleOp = (id: number) => setOps((p) => (p.includes(id) ? p.filter((x) => x !== id) : [...p, id]));
  const toggleChannel = (k: string, c: Channel) =>
    setTriggers((p) => ({ ...p, [k]: (p[k] ?? []).includes(c) ? (p[k] ?? []).filter((x) => x !== c) : [...(p[k] ?? []), c] }));

  const save = useApiMutation(
    (input: SlotInput) => (slot ? conurtvApi.updateSlot(slot.id, input) : conurtvApi.createSlot(input, keys.keyFor(input))),
    {
      invalidate: [tv.all],
      success: (r) => r.message ?? (slot ? 'Emisión actualizada' : 'Emisión agendada'),
      toastErrors: true,
      onSuccess: () => {
        keys.reset();
        router.back();
      },
    },
  );
  const cancel = useApiMutation(() => conurtvApi.cancelSlot(slot!.id), {
    invalidate: [tv.all],
    success: (r) => r.message ?? 'Emisión cancelada',
    onSuccess: () => router.back(),
  });
  const conflicts = isApiError(save.error) ? (save.error.fieldErrors['conflictos'] ?? []) : [];
  const fe = (k: string) => (isApiError(save.error) ? save.error.fieldError(k) : undefined);
  const program = g.programs.find((p) => p.id === programId);

  return (
    <Screen>
      <Text variant="title">{slot ? `Editar ${slot.program?.name ?? 'emisión'}` : 'Nueva emisión'}</Text>
      <Select
        label="Programa"
        value={programId}
        options={g.programs.map((p) => ({ value: p.id, label: p.name, description: `${p.duration_minutes} min${p.requires_studio ? ' · usa estudio' : ''}` }))}
        onChange={setProgramId}
        error={fe('radio_program_id')}
        placeholder={g.programs.length ? 'Elegí el programa' : 'No hay programas activos'}
      />
      {program ? (
        <Text variant="caption" tone="muted">
          Dura {program.duration_minutes} min{program.requires_studio ? ' y ocupa el estudio' : ''}.
        </Text>
      ) : null}
      <View style={{ flexDirection: 'row', gap: t.spacing.sm }}>
        <View style={{ flex: 1 }}>
          <Input label="Fecha (AAAA-MM-DD)" value={date} onChangeText={setDate} error={date ? (errors.date ?? fe('date')) : fe('date')} testID="slot-date" />
        </View>
        <View style={{ flex: 1 }}>
          <Input label="Hora (HH:MM)" value={time} onChangeText={setTime} keyboardType="numbers-and-punctuation" error={time ? (errors.time ?? fe('time')) : fe('time')} testID="slot-time" />
        </View>
      </View>
      <View style={{ gap: t.spacing.xs }}>
        <Text variant="label">Operadores</Text>
        <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: t.spacing.sm }}>
          {g.operators.map((o) => (
            <Chip key={o.id} label={o.name} selected={ops.includes(o.id)} onPress={() => toggleOp(o.id)} testID={`slot-op-${o.id}`} />
          ))}
        </View>
        {fe('operator_ids') ? <Text tone="danger">{fe('operator_ids')}</Text> : null}
        {!g.operators.length ? <Text tone="muted">No hay operadores activos.</Text> : null}
      </View>
      <Input label="Notas" value={notes} onChangeText={setNotes} multiline maxLength={500} />
      <Card>
        <Text variant="label">Avisos a los operadores</Text>
        {Object.keys(triggers).map((k) => (
          <View key={k} style={{ gap: t.spacing.xs }}>
            <Text variant="caption">{TRIGGER_LABELS[k] ?? k}</Text>
            <View style={{ flexDirection: 'row', gap: t.spacing.sm }}>
              {(Object.keys(CHANNELS) as Channel[]).map((c) => (
                <Chip key={c} label={CHANNELS[c]} selected={(triggers[k] ?? []).includes(c)} onPress={() => toggleChannel(k, c)} testID={`slot-trigger-${k}-${c}`} />
              ))}
            </View>
          </View>
        ))}
      </Card>
      {conflicts.length ? (
        <Card style={{ borderColor: t.colors.danger }}>
          <Text tone="danger" variant="label">
            Hay cruces de horario
          </Text>
          {conflicts.map((c, i) => (
            <Text key={i} variant="caption">
              • {c}
            </Text>
          ))}
        </Card>
      ) : null}
      <Button
        label={slot ? 'Guardar cambios' : 'Agendar emisión'}
        icon="save-outline"
        fullWidth
        disabled={!valid}
        loading={save.isPending}
        testID="slot-save"
        onPress={() => save.mutate({ radio_program_id: programId!, date: date.trim(), time: time.trim(), operator_ids: ops, notes, triggers })}
      />
      {slot && !slot.cancelled ? (
        <Button
          label="Cancelar emisión"
          variant="danger"
          icon="close-circle-outline"
          loading={cancel.isPending}
          testID="slot-cancel"
          onPress={() =>
            Alert.alert('Cancelar emisión', 'El horario queda libre y se avisa a los operadores.', [
              { text: 'Volver', style: 'cancel' },
              { text: 'Cancelar emisión', style: 'destructive', onPress: () => cancel.mutate(undefined) },
            ])
          }
        />
      ) : null}
    </Screen>
  );
}
