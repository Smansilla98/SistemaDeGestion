import { useQuery } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { useState } from 'react';
import { FlatList, View } from 'react-native';

import { type Cents, formatCents } from '@/core/format/money';
import { MoneyInput } from '@/features/cash/components/MoneyInput';
import { normalizeSearch } from '@/features/catalog/api';
import { useApiMutation } from '@/services/query/useApiMutation';
import { Button, Card, Input, QueryView, SearchBar, Text, useTheme } from '@/ui';

import { marginOf, type PricingEdit, type PricingRow, priceFromMargin, productsApi } from '../api';

/** Precios masivos: costo, precio y margen por producto. Se guardan sólo las filas cambiadas. */
export function BulkPricingScreen() {
  const q = useQuery({ queryKey: ['products', 'bulk-pricing'], queryFn: productsApi.bulkPricing });
  return <QueryView query={q}>{(d) => <PricingForm rows={d.rows} />}</QueryView>;
}

function PricingForm({ rows }: { rows: PricingRow[] }) {
  const t = useTheme();
  const router = useRouter();
  const [edits, setEdits] = useState<Record<number, PricingEdit>>({});
  const [search, setSearch] = useState('');
  const [bulkPct, setBulkPct] = useState('');
  const current = (r: PricingRow): PricingEdit => edits[r.id] ?? { id: r.id, costPrice: r.cost_price, price: r.price, margin: r.profit_margin, source: 'sale' };
  const change = (r: PricingRow, patch: Partial<PricingEdit>) => setEdits((e) => ({ ...e, [r.id]: { ...current(r), ...patch } }));
  const changed = Object.values(edits).filter((e) => {
    const r = rows.find((x) => x.id === e.id)!;
    return e.price !== r.price || e.costPrice !== r.cost_price;
  });
  const save = useApiMutation(() => productsApi.saveBulkPricing(changed), { invalidate: [['products'], ['catalog']], success: (r) => r.message ?? 'Precios actualizados', onSuccess: () => router.back() });
  const needle = normalizeSearch(search);
  const visible = rows.filter((r) => !needle || normalizeSearch(r.name).includes(needle) || normalizeSearch(r.category ?? '').includes(needle));
  const pct = Number(bulkPct.replace(',', '.'));
  const applyBulk = () => {
    if (!Number.isFinite(pct) || pct === 0) return;
    setEdits((e) => {
      const next = { ...e };
      for (const r of visible) {
        const c = next[r.id] ?? current(r);
        next[r.id] = { ...c, price: Math.round((c.price * (1 + pct / 100)) / 100) * 100, source: 'sale' };
      }
      return next;
    });
  };

  return (
    <FlatList
      style={{ backgroundColor: t.colors.background }}
      data={visible}
      keyExtractor={(r) => String(r.id)}
      keyboardShouldPersistTaps="handled"
      contentContainerStyle={{ padding: t.spacing.lg, gap: t.spacing.sm, maxWidth: 900, width: '100%', alignSelf: 'center' }}
      ListHeaderComponent={
        <View style={{ gap: t.spacing.sm }}>
          <SearchBar value={search} onChangeText={setSearch} placeholder="Buscar producto o categoría" />
          <View style={{ flexDirection: 'row', alignItems: 'flex-end', gap: t.spacing.sm }}>
            <View style={{ flex: 1 }}>
              <Input label="Ajustar los visibles (%)" value={bulkPct} onChangeText={setBulkPct} keyboardType="numbers-and-punctuation" hint="Ej.: 10 sube un 10 %, −5 baja un 5 % (redondea al peso)" />
            </View>
            <Button label="Aplicar" variant="secondary" disabled={!Number.isFinite(pct) || pct === 0} onPress={applyBulk} />
          </View>
        </View>
      }
      renderItem={({ item }) => {
        const e = current(item);
        const margin = marginOf(e.costPrice, e.price);
        const dirty = e.price !== item.price || e.costPrice !== item.cost_price;
        return (
          <Card style={dirty ? { borderColor: t.colors.primary, borderWidth: 1 } : undefined}>
            <Text variant="subtitle">{item.name}</Text>
            <Text variant="caption" tone="muted">
              {item.category ?? ''} · antes {formatCents(item.price)}
            </Text>
            <View style={{ flexDirection: 'row', gap: t.spacing.sm }}>
              <View style={{ flex: 1 }}>
                <MoneyInput label="Costo" value={e.costPrice} onChange={(v) => change(item, { costPrice: v, ...(v && e.margin != null && e.source === 'margin' ? { price: priceFromMargin(v, e.margin) } : {}) })} />
              </View>
              <View style={{ flex: 1 }}>
                <MoneyInput label="Precio" value={e.price} onChange={(v) => v != null && change(item, { price: v as Cents, source: 'sale', margin: marginOf(e.costPrice, v) })} testID={`price-${item.id}`} />
              </View>
              <View style={{ width: 90 }}>
                <Input
                  label="Margen %"
                  value={margin != null ? String(margin) : ''}
                  editable={!!e.costPrice}
                  keyboardType="decimal-pad"
                  onChangeText={(v) => {
                    const m = Number(v.replace(',', '.'));
                    if (e.costPrice && Number.isFinite(m) && v.trim() !== '') change(item, { margin: m, source: 'margin', price: priceFromMargin(e.costPrice, m) });
                  }}
                />
              </View>
            </View>
          </Card>
        );
      }}
      ListFooterComponent={
        <View style={{ marginTop: t.spacing.md, gap: t.spacing.sm }}>
          <Text tone="muted">{changed.length} cambios</Text>
          <Button label="Guardar precios" icon="save-outline" fullWidth disabled={changed.length === 0} loading={save.isPending} onPress={() => save.mutate(undefined)} testID="pricing-save" />
        </View>
      }
    />
  );
}
