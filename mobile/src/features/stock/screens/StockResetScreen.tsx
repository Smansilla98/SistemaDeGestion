import { useQuery } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { useState } from 'react';
import { ScrollView, View } from 'react-native';

import { formatDateTime } from '@/core/format/dates';
import { useApiMutation } from '@/services/query/useApiMutation';
import { Card, ConfirmDialog, Input, ListRow, PriceDisplay, QueryView, Text, useTheme, Button } from '@/ui';

import { parseCounts, type ResetPreview, stockApi } from '../api';

/** Puesta a punto: cancela pedidos activos, cierra cajas, libera mesas y fija el stock real. */
export function StockResetScreen() {
  const q = useQuery({ queryKey: ['stock', 'reset'], queryFn: stockApi.resetPreview });
  return <QueryView query={q}>{(p) => <ResetForm preview={p} />}</QueryView>;
}

function ResetForm({ preview }: { preview: ResetPreview }) {
  const t = useTheme();
  const router = useRouter();
  const [values, setValues] = useState<Record<number, string>>({});
  const [notes, setNotes] = useState('');
  const [confirmText, setConfirmText] = useState('');
  const [ask, setAsk] = useState(false);
  const { counts, invalid } = parseCounts(values);
  const run = useApiMutation(() => stockApi.reset(counts, confirmText, notes), {
    invalidate: [['stock'], ['tables'], ['orders'], ['cash'], ['kitchen']],
    success: (r) => r.message ?? 'Puesta a punto realizada',
    onSuccess: () => router.back(),
  });
  const ready = confirmText.trim().toUpperCase() === preview.confirmation && invalid.length === 0;

  return (
    <ScrollView style={{ backgroundColor: t.colors.background }} contentContainerStyle={{ padding: t.spacing.lg, gap: t.spacing.md, maxWidth: 900, width: '100%', alignSelf: 'center' }} keyboardShouldPersistTaps="handled">
      <Card>
        <Text variant="subtitle">Qué va a pasar</Text>
        <ListRow title="Pedidos activos que se cancelan" right={<Text variant="subtitle">{preview.active_orders}</Text>} />
        {preview.active_orders_total_cents ? <ListRow title="Total de esos pedidos" right={<PriceDisplay cents={preview.active_orders_total_cents} />} /> : null}
        <ListRow title="Cajas abiertas que se cierran" right={<Text variant="subtitle">{preview.open_sessions}</Text>} />
        <ListRow title="Mesas ocupadas que se liberan" right={<Text variant="subtitle">{preview.busy_tables}</Text>} />
      </Card>
      <Text variant="subtitle">Stock real (vacío = queda como está)</Text>
      {preview.products.map((p) => (
        <View key={p.id} style={{ flexDirection: 'row', alignItems: 'center', gap: t.spacing.sm }}>
          <View style={{ flex: 1 }}>
            <Text>{p.name}</Text>
            <Text variant="caption" tone="muted">
              actual {p.current_stock} {p.unit ?? ''}
            </Text>
          </View>
          <View style={{ width: 110 }}>
            <Input label="Real" value={values[p.id] ?? ''} keyboardType="number-pad" onChangeText={(v) => setValues((s) => ({ ...s, [p.id]: v }))} error={invalid.includes(p.id) ? 'Inválido' : undefined} />
          </View>
        </View>
      ))}
      <Input label="Notas" value={notes} onChangeText={setNotes} multiline />
      <Input label={`Escribí ${preview.confirmation} para confirmar`} value={confirmText} onChangeText={setConfirmText} autoCapitalize="characters" testID="reset-confirm" />
      <Button label="Hacer puesta a punto" variant="danger" fullWidth disabled={!ready} onPress={() => setAsk(true)} />
      {preview.history.length ? (
        <Card>
          <Text variant="subtitle">Últimas puestas a punto</Text>
          {preview.history.map((h) => (
            <ListRow key={h.id} title={`${formatDateTime(h.created_at)} · ${h.user ?? ''}`} subtitle={`${h.orders_cancelled} pedidos · ${h.sessions_closed} cajas · ${h.tables_freed} mesas · ${h.products_adjusted} productos${h.notes ? ` · ${h.notes}` : ''}`} />
          ))}
        </Card>
      ) : null}
      <ConfirmDialog
        visible={ask}
        title="¿Hacer la puesta a punto?"
        message="No se puede deshacer."
        confirmLabel="Confirmar"
        destructive
        loading={run.isPending}
        onCancel={() => setAsk(false)}
        onConfirm={() => run.mutate(undefined, { onSettled: () => setAsk(false) })}
      />
    </ScrollView>
  );
}
