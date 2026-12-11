import { useQuery } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { useState } from 'react';
import { FlatList, View } from 'react-native';

import { normalizeSearch } from '@/features/catalog/api';
import { useApiMutation } from '@/services/query/useApiMutation';
import { Button, Card, Input, QueryView, SearchBar, Text, useTheme } from '@/ui';

import { type ConteoRow, parseCounts, stockApi } from '../api';

/** Conteo de inventario: cargás lo contado; vacío = no contado. Sólo se ajusta lo que difiere. */
export function StockConteoScreen() {
  const q = useQuery({ queryKey: ['stock', 'conteo'], queryFn: stockApi.conteo });
  return <QueryView query={q}>{(d) => <ConteoForm rows={d.rows} />}</QueryView>;
}

function ConteoForm({ rows }: { rows: ConteoRow[] }) {
  const t = useTheme();
  const router = useRouter();
  const [values, setValues] = useState<Record<number, string>>({});
  const [nota, setNota] = useState('');
  const [search, setSearch] = useState('');
  const { counts, invalid } = parseCounts(values);
  const diffs = rows.filter((r) => counts[r.id] !== undefined && counts[r.id] !== r.actual).length;
  const save = useApiMutation(() => stockApi.saveConteo(counts, nota), { invalidate: [['stock']], success: (r) => r.message ?? 'Conteo guardado', onSuccess: () => router.back() });
  const needle = normalizeSearch(search);
  const visible = rows.filter((r) => !needle || normalizeSearch(r.name).includes(needle) || normalizeSearch(r.category ?? '').includes(needle));

  return (
    <FlatList
      style={{ backgroundColor: t.colors.background }}
      data={visible}
      keyExtractor={(r) => String(r.id)}
      keyboardShouldPersistTaps="handled"
      contentContainerStyle={{ padding: t.spacing.lg, gap: t.spacing.sm, maxWidth: 900, width: '100%', alignSelf: 'center' }}
      ListHeaderComponent={
        <View style={{ gap: t.spacing.sm }}>
          <Text tone="muted">Cargá la cantidad contada. Lo que dejes vacío no se toca.</Text>
          <SearchBar value={search} onChangeText={setSearch} placeholder="Buscar producto o categoría" />
        </View>
      }
      renderItem={({ item }) => {
        const counted = counts[item.id];
        const diff = counted === undefined ? null : counted - item.actual;
        return (
          <Card>
            <View style={{ flexDirection: 'row', alignItems: 'center', gap: t.spacing.sm }}>
              <View style={{ flex: 1 }}>
                <Text variant="subtitle">{item.name}</Text>
                <Text variant="caption" tone="muted">
                  {item.category ?? ''} · sistema: {item.actual}
                  {diff ? ` · diferencia ${diff > 0 ? '+' : ''}${diff}` : ''}
                </Text>
              </View>
              <View style={{ width: 110 }}>
                <Input
                  label="Contado"
                  value={values[item.id] ?? ''}
                  onChangeText={(v) => setValues((s) => ({ ...s, [item.id]: v }))}
                  keyboardType="number-pad"
                  error={invalid.includes(item.id) ? 'Inválido' : undefined}
                  testID={`conteo-${item.id}`}
                />
              </View>
            </View>
          </Card>
        );
      }}
      ListFooterComponent={
        <View style={{ gap: t.spacing.sm, marginTop: t.spacing.md }}>
          <Input label="Nota (opcional)" value={nota} onChangeText={setNota} />
          <Text tone="muted">
            {Object.keys(counts).length} contados · {diffs} con diferencia
          </Text>
          <Button label="Guardar conteo" icon="save-outline" fullWidth disabled={invalid.length > 0 || Object.keys(counts).length === 0} loading={save.isPending} onPress={() => save.mutate(undefined)} testID="conteo-save" />
        </View>
      }
    />
  );
}
