import { useLocalSearchParams, useRouter } from 'expo-router';
import { useState } from 'react';
import { Alert, FlatList, RefreshControl, Switch, View } from 'react-native';

import { FeatureScreen, NoAccess } from '@/features/access/NoAccess';
import { usePermission } from '@/features/access/useCapabilities';
import { isApiError } from '@/services/api/errors';
import { useApiMutation } from '@/services/query/useApiMutation';
import { Badge, Button, Card, Chip, EmptyState, ErrorState, Input, Loader, QueryView, Screen, Select, Text, useTheme } from '@/ui';

import { conurtvApi, type Program, type ProgramInput, WEEKDAYS } from '../api';
import { programErrors } from '../validation';
import { tv, useOperators, usePrograms, useProgram } from '../hooks';

/** Planilla de programas de Conur TV. */
export function ProgramsScreen() {
  const allowed = usePermission('radio.view');
  return <FeatureScreen feature="conurtv">{allowed ? <Programs /> : <NoAccess />}</FeatureScreen>;
}

function Programs() {
  const t = useTheme();
  const router = useRouter();
  const query = usePrograms();
  return (
    <View style={{ flex: 1, backgroundColor: t.colors.background, padding: t.spacing.md }}>
      <FlatList
        data={query.data?.programs ?? []}
        keyExtractor={(p) => String(p.id)}
        contentContainerStyle={{ gap: t.spacing.sm, paddingBottom: 96, maxWidth: 900, width: '100%', alignSelf: 'center' }}
        refreshControl={<RefreshControl refreshing={query.isRefetching} onRefresh={() => void query.refetch()} />}
        ListEmptyComponent={
          <QueryView query={query}>
            {(d) => <EmptyState icon="albums-outline" title="Sin programas" message={d.can.create ? 'Cargá el primero con "Nuevo programa".' : undefined} />}
          </QueryView>
        }
        renderItem={({ item }) => (
          <Card
            testID={`program-${item.id}`}
            onPress={() => router.push({ pathname: '/conurtv/programs/[id]', params: { id: String(item.id) } })}
            accessibilityLabel={item.name}
            style={{ borderLeftWidth: 6, borderLeftColor: item.color ?? t.colors.border }}
          >
            <View style={{ flexDirection: 'row', justifyContent: 'space-between', gap: t.spacing.sm }}>
              <Text variant="subtitle" style={{ flex: 1 }}>
                {item.name}
              </Text>
              {!item.is_active ? <Badge label="Inactivo" /> : item.requires_studio ? <Badge label="Estudio" tone="info" /> : null}
            </View>
            <Text variant="caption" tone="muted">
              {[item.host ? `Conduce ${item.host}` : null, `${item.duration_minutes} min`, `${item.operators_needed} operador${item.operators_needed === 1 ? '' : 'es'}`,
                item.weekday_label ? `${item.weekday_label}${item.preferred_start ? ` ${item.preferred_start}` : ''}` : null]
                .filter(Boolean)
                .join(' · ')}
            </Text>
            {item.operators.length ? <Text variant="caption">Operadores habituales: {item.operators.map((o) => o.name).join(', ')}</Text> : null}
          </Card>
        )}
      />
      {query.data?.can.create ? (
        <View style={{ position: 'absolute', right: t.spacing.lg, bottom: t.spacing.lg }}>
          <Button label="Nuevo programa" icon="add" onPress={() => router.push({ pathname: '/conurtv/programs/[id]', params: { id: 'new' } })} testID="program-new" />
        </View>
      ) : null}
    </View>
  );
}

/** Alta (id = "new"), edición o baja de un programa. Sin permiso de edición se ve en sólo lectura. */
export function ProgramFormScreen() {
  const id = useLocalSearchParams<{ id: string }>().id;
  const isNew = id === 'new';
  const canCreate = usePermission('radio.create');
  const canView = usePermission('radio.view');
  if (isNew && !canCreate) return <NoAccess />;
  return <FeatureScreen feature="conurtv">{canView ? <ProgramLoader id={isNew ? null : Number(id)} /> : <NoAccess />}</FeatureScreen>;
}

function ProgramLoader({ id }: { id: number | null }) {
  const q = useProgram(id ?? 0, id !== null);
  if (id !== null && !q.data) return q.error ? <ErrorState message={q.error.message} onRetry={() => void q.refetch()} /> : <Loader fullScreen />;
  return <ProgramForm program={q.data ?? null} />;
}

function ProgramForm({ program }: { program: Program | null }) {
  const t = useTheme();
  const router = useRouter();
  const canEdit = usePermission(program ? 'radio.update' : 'radio.create');
  const canDelete = usePermission('radio.delete');
  const operators = useOperators().data?.operators ?? [];
  const [f, setF] = useState<ProgramInput>({
    name: program?.name ?? '',
    host: program?.host ?? '',
    description: program?.description ?? '',
    duration_minutes: program?.duration_minutes ?? 60,
    operators_needed: program?.operators_needed ?? 1,
    weekday: program?.weekday ?? null,
    preferred_start: program?.preferred_start ?? '',
    requires_studio: program?.requires_studio ?? true,
    is_active: program?.is_active ?? true,
    color: program?.color ?? '',
    operator_ids: program?.operators.map((o) => o.id) ?? [],
  });
  const [duration, setDuration] = useState(String(f.duration_minutes));
  const [needed, setNeeded] = useState(String(f.operators_needed));
  const set = <K extends keyof ProgramInput>(k: K, v: ProgramInput[K]) => setF((p) => ({ ...p, [k]: v }));
  const input: ProgramInput = { ...f, duration_minutes: Number(duration), operators_needed: Number(needed) };
  const errors = programErrors(input);
  const save = useApiMutation((v: ProgramInput) => conurtvApi.saveProgram(program?.id ?? null, v), {
    invalidate: [tv.all],
    success: (r) => r.message ?? 'Programa guardado',
    toastErrors: true,
    onSuccess: () => router.back(),
  });
  const remove = useApiMutation(() => conurtvApi.deleteProgram(program!.id), { invalidate: [tv.all], success: 'Programa eliminado', onSuccess: () => router.back() });
  const fe = (k: string) => errors[k] ?? (isApiError(save.error) ? save.error.fieldError(k) : undefined);

  return (
    <Screen>
      <Text variant="title">{program ? program.name : 'Nuevo programa'}</Text>
      <Input label="Nombre" value={f.name} onChangeText={(v) => set('name', v)} maxLength={150} editable={canEdit} error={f.name ? fe('name') : undefined} testID="program-name" />
      <Input label="Conducción" value={f.host} onChangeText={(v) => set('host', v)} maxLength={150} editable={canEdit} />
      <Input label="Descripción" value={f.description} onChangeText={(v) => set('description', v)} multiline maxLength={2000} editable={canEdit} />
      <View style={{ flexDirection: 'row', gap: t.spacing.sm }}>
        <View style={{ flex: 1 }}>
          <Input label="Duración (min)" value={duration} onChangeText={setDuration} keyboardType="number-pad" editable={canEdit} error={fe('duration_minutes')} testID="program-duration" />
        </View>
        <View style={{ flex: 1 }}>
          <Input label="Operadores necesarios" value={needed} onChangeText={setNeeded} keyboardType="number-pad" editable={canEdit} error={fe('operators_needed')} />
        </View>
      </View>
      <Select
        label="Día preferido"
        value={f.weekday ?? 0}
        options={[{ value: 0, label: 'Sin día fijo' }, ...Object.entries(WEEKDAYS).map(([k, v]) => ({ value: Number(k), label: v }))]}
        onChange={(v) => set('weekday', v === 0 ? null : v)}
        disabled={!canEdit}
      />
      <Input label="Hora preferida (HH:MM)" value={f.preferred_start} onChangeText={(v) => set('preferred_start', v)} editable={canEdit} error={fe('preferred_start')} keyboardType="numbers-and-punctuation" />
      <Input label="Color (#hex)" value={f.color} onChangeText={(v) => set('color', v)} autoCapitalize="none" editable={canEdit} error={fe('color')} placeholder="#1e8081" />
      <View style={{ flexDirection: 'row', alignItems: 'center', gap: t.spacing.sm }}>
        <Switch value={f.requires_studio} onValueChange={(v) => set('requires_studio', v)} disabled={!canEdit} accessibilityLabel="Usa el estudio" />
        <Text>Usa el estudio (no se cruza con otras emisiones ni eventos)</Text>
      </View>
      <View style={{ flexDirection: 'row', alignItems: 'center', gap: t.spacing.sm }}>
        <Switch value={f.is_active} onValueChange={(v) => set('is_active', v)} disabled={!canEdit} accessibilityLabel="Programa activo" />
        <Text>Activo (aparece en la grilla)</Text>
      </View>
      {operators.length ? (
        <View style={{ gap: t.spacing.xs }}>
          <Text variant="label">Operadores habituales</Text>
          <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: t.spacing.sm }}>
            {operators.map((o) => (
              <Chip
                key={o.id}
                label={o.name}
                selected={f.operator_ids.includes(o.id)}
                onPress={() => canEdit && set('operator_ids', f.operator_ids.includes(o.id) ? f.operator_ids.filter((x) => x !== o.id) : [...f.operator_ids, o.id])}
              />
            ))}
          </View>
        </View>
      ) : null}
      {canEdit ? (
        <Button label="Guardar" icon="save-outline" fullWidth disabled={Object.keys(errors).length > 0} loading={save.isPending} onPress={() => save.mutate(input)} testID="program-save" />
      ) : null}
      {program && canDelete ? (
        <Button
          label="Eliminar programa"
          variant="danger"
          icon="trash-outline"
          loading={remove.isPending}
          onPress={() =>
            Alert.alert('Eliminar programa', `¿Eliminar «${program.name}» de la planilla?`, [
              { text: 'Cancelar', style: 'cancel' },
              { text: 'Eliminar', style: 'destructive', onPress: () => remove.mutate(undefined) },
            ])
          }
        />
      ) : null}
    </Screen>
  );
}
