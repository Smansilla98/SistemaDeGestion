import { type QueryKey, useQuery } from '@tanstack/react-query';
import { type ReactNode, useState } from 'react';
import { FlatList, RefreshControl, Switch, View } from 'react-native';

import { type Cents } from '@/core/format/money';
import { MoneyInput } from '@/features/cash/components/MoneyInput';
import { isApiError } from '@/services/api/errors';
import { useApiMutation } from '@/services/query/useApiMutation';
import { Badge, BottomSheet, Button, Card, ConfirmDialog, EmptyState, Input, QueryView, Select, Text, useTheme } from '@/ui';

/** Definición declarativa de un campo de formulario para ABM simples. */
export type CrudField =
  | { key: string; label: string; type: 'text' | 'multiline' | 'email' | 'phone' | 'date' | 'time'; required?: boolean; hint?: string }
  | { key: string; label: string; type: 'number'; required?: boolean; hint?: string }
  | { key: string; label: string; type: 'money'; required?: boolean; hint?: string }
  | { key: string; label: string; type: 'select'; options: { value: string; label: string }[]; required?: boolean; hint?: string }
  | { key: string; label: string; type: 'switch'; hint?: string };

export type CrudValues = Record<string, string | boolean | number | null>;

const DATE_RE = /^\d{4}-\d{2}-\d{2}$/;
const TIME_RE = /^([01]\d|2[0-3]):[0-5]\d$/;

/** Validación local mínima (el backend valida igual y sus errores se muestran por campo). */
export function validateCrud(fields: CrudField[], v: CrudValues): Record<string, string> {
  const errors: Record<string, string> = {};
  for (const f of fields) {
    const value = v[f.key];
    const empty = value === null || value === undefined || (typeof value === 'string' && value.trim() === '');
    if ('required' in f && f.required && empty) errors[f.key] = 'Requerido';
    else if (!empty && f.type === 'date' && !DATE_RE.test(String(value))) errors[f.key] = 'Usá AAAA-MM-DD';
    else if (!empty && f.type === 'time' && !TIME_RE.test(String(value))) errors[f.key] = 'Usá HH:MM';
    else if (!empty && f.type === 'number' && !/^\d+$/.test(String(value))) errors[f.key] = 'Número entero';
  }
  return errors;
}

export function CrudScreen<T extends { id: number }>({
  queryKey,
  load,
  title,
  subtitle,
  badges,
  fields,
  toForm,
  save,
  remove,
  canWrite,
  newLabel,
  emptyTitle,
  header,
}: {
  queryKey: QueryKey;
  load: () => Promise<T[]>;
  title: (row: T) => string;
  subtitle?: (row: T) => string | null;
  badges?: (row: T) => { label: string; tone?: 'success' | 'warning' | 'danger' | 'info' | 'neutral' }[];
  fields: CrudField[];
  toForm: (row: T | null) => CrudValues;
  save: (id: number | null, values: CrudValues) => Promise<{ message?: string }>;
  remove?: (row: T) => Promise<{ message?: string }>;
  canWrite: boolean;
  newLabel: string;
  emptyTitle: string;
  header?: ReactNode;
}) {
  const t = useTheme();
  const q = useQuery({ queryKey, queryFn: load });
  const [editing, setEditing] = useState<T | 'new' | null>(null);
  const [removing, setRemoving] = useState<T | null>(null);
  const del = useApiMutation((row: T) => remove!(row), { invalidate: [queryKey], success: (r) => r.message ?? 'Eliminado' });

  return (
    <View style={{ flex: 1, backgroundColor: t.colors.background }}>
      <QueryView query={q}>
        {(rows) => (
          <FlatList
            data={rows}
            keyExtractor={(r) => String(r.id)}
            contentContainerStyle={{ padding: t.spacing.lg, gap: t.spacing.sm, paddingBottom: 96, maxWidth: 900, width: '100%', alignSelf: 'center' }}
            refreshControl={<RefreshControl refreshing={q.isRefetching} onRefresh={() => void q.refetch()} />}
            ListHeaderComponent={header ? <View style={{ gap: t.spacing.sm }}>{header}</View> : null}
            ListEmptyComponent={<EmptyState title={emptyTitle} />}
            renderItem={({ item }) => (
              <Card>
                <View style={{ flexDirection: 'row', alignItems: 'center', gap: t.spacing.sm }}>
                  <Text variant="subtitle" style={{ flex: 1 }}>
                    {title(item)}
                  </Text>
                  {badges?.(item).map((b) => <Badge key={b.label} label={b.label} tone={b.tone} />)}
                </View>
                {subtitle?.(item) ? (
                  <Text variant="caption" tone="muted">
                    {subtitle(item)}
                  </Text>
                ) : null}
                {canWrite ? (
                  <View style={{ flexDirection: 'row', justifyContent: 'flex-end', gap: t.spacing.sm }}>
                    <Button label="Editar" variant="secondary" icon="create-outline" onPress={() => setEditing(item)} accessibilityHint={title(item)} />
                    {remove ? <Button label="Eliminar" variant="ghost" icon="trash-outline" onPress={() => setRemoving(item)} accessibilityHint={title(item)} /> : null}
                  </View>
                ) : null}
              </Card>
            )}
          />
        )}
      </QueryView>
      {canWrite ? (
        <View style={{ position: 'absolute', right: t.spacing.lg, bottom: t.spacing.lg }}>
          <Button label={newLabel} icon="add" onPress={() => setEditing('new')} testID="crud-new" />
        </View>
      ) : null}
      {editing ? (
        <CrudSheet
          key={editing === 'new' ? 'new' : editing.id}
          title={editing === 'new' ? newLabel : title(editing)}
          fields={fields}
          initial={toForm(editing === 'new' ? null : editing)}
          onSave={(v) => save(editing === 'new' ? null : editing.id, v)}
          invalidate={queryKey}
          onClose={() => setEditing(null)}
        />
      ) : null}
      <ConfirmDialog
        visible={!!removing}
        title="Eliminar"
        message={removing ? title(removing) : ''}
        confirmLabel="Eliminar"
        destructive
        loading={del.isPending}
        onCancel={() => setRemoving(null)}
        onConfirm={() => del.mutate(removing!, { onSettled: () => setRemoving(null) })}
      />
    </View>
  );
}

function CrudSheet({
  title,
  fields,
  initial,
  onSave,
  invalidate,
  onClose,
}: {
  title: string;
  fields: CrudField[];
  initial: CrudValues;
  onSave: (v: CrudValues) => Promise<{ message?: string }>;
  invalidate: QueryKey;
  onClose: () => void;
}) {
  const t = useTheme();
  const [v, setV] = useState<CrudValues>(initial);
  const [touched, setTouched] = useState(false);
  const save = useApiMutation(() => onSave(v), { invalidate: [invalidate], success: (r) => r.message ?? 'Guardado', onSuccess: onClose });
  const local = validateCrud(fields, v);
  const err = (k: string) => (touched ? local[k] : undefined) ?? (isApiError(save.error) ? save.error.fieldError(k) : undefined);
  const set = (k: string, value: CrudValues[string]) => setV((p) => ({ ...p, [k]: value }));

  return (
    <BottomSheet visible onClose={onClose} title={title}>
      {fields.map((f) => {
        if (f.type === 'switch')
          return (
            <View key={f.key} style={{ flexDirection: 'row', alignItems: 'center', gap: t.spacing.sm }}>
              <Switch value={!!v[f.key]} onValueChange={(x) => set(f.key, x)} accessibilityLabel={f.label} />
              <Text>{f.label}</Text>
            </View>
          );
        if (f.type === 'select')
          return <Select key={f.key} label={f.label} value={(v[f.key] as string) ?? null} options={f.options} onChange={(x) => set(f.key, x)} error={err(f.key)} />;
        if (f.type === 'money')
          return <MoneyInput key={f.key} label={f.label} value={(v[f.key] as Cents | null) ?? null} onChange={(x) => set(f.key, x)} error={err(f.key)} hint={f.hint} />;
        return (
          <Input
            key={f.key}
            label={f.label}
            value={v[f.key] == null ? '' : String(v[f.key])}
            onChangeText={(x) => set(f.key, x)}
            multiline={f.type === 'multiline'}
            keyboardType={f.type === 'email' ? 'email-address' : f.type === 'phone' ? 'phone-pad' : f.type === 'number' ? 'number-pad' : 'default'}
            autoCapitalize={f.type === 'email' ? 'none' : undefined}
            placeholder={f.type === 'date' ? 'AAAA-MM-DD' : f.type === 'time' ? 'HH:MM' : undefined}
            hint={f.hint}
            error={err(f.key)}
          />
        );
      })}
      <Button
        label="Guardar"
        fullWidth
        loading={save.isPending}
        onPress={() => {
          setTouched(true);
          if (Object.keys(local).length === 0) save.mutate(undefined);
        }}
        testID="crud-save"
      />
    </BottomSheet>
  );
}
