import { useQuery } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { useState } from 'react';
import { RefreshControl, ScrollView, View } from 'react-native';

import { paymentLabel } from '@/features/cash/api';
import { usePermission } from '@/features/access/useCapabilities';
import { Button, Card, ChipGroup, Input, PriceDisplay, QueryView, Text, useIsTablet, useTheme } from '@/ui';

import { BarList } from './BarList';
import { avgTicket, type DateRange, presetRange, RANGE_LABEL, type RangePreset, reportsApi } from './api';

type Tab = 'sales' | 'products' | 'staff';
const isIso = (s: string) => /^\d{4}-\d{2}-\d{2}$/.test(s);

export function ReportsScreen() {
  const t = useTheme();
  const router = useRouter();
  const tablet = useIsTablet();
  const canCash = usePermission('cash.read');
  const [tab, setTab] = useState<Tab>('sales');
  const [preset, setPreset] = useState<RangePreset | 'custom'>('7d');
  const [custom, setCustom] = useState<DateRange>(() => presetRange('30d'));
  const range = preset === 'custom' ? custom : presetRange(preset);
  const valid = isIso(range.from) && isIso(range.to) && range.from <= range.to;
  const sales = useQuery({ queryKey: ['reports', 'sales', range], queryFn: () => reportsApi.sales(range), enabled: valid && tab === 'sales' });
  const products = useQuery({ queryKey: ['reports', 'products', range], queryFn: () => reportsApi.products(range), enabled: valid && tab === 'products' });
  const staff = useQuery({ queryKey: ['reports', 'staff', range], queryFn: () => reportsApi.staff(range), enabled: valid && tab === 'staff' });
  const active = tab === 'sales' ? sales : tab === 'products' ? products : staff;

  return (
    <ScrollView
      style={{ backgroundColor: t.colors.screen }}
      contentContainerStyle={{ padding: t.spacing.lg, gap: t.spacing.md, maxWidth: 1100, width: '100%', alignSelf: 'center' }}
      refreshControl={<RefreshControl refreshing={active.isRefetching} onRefresh={() => void active.refetch()} />}
    >
      <ChipGroup value={tab} onChange={setTab} options={[{ value: 'sales', label: 'Ventas' }, { value: 'products', label: 'Productos' }, { value: 'staff', label: 'Personal' }]} />
      <ChipGroup value={preset} onChange={setPreset} options={[...(Object.keys(RANGE_LABEL) as RangePreset[]).map((k) => ({ value: k as RangePreset | 'custom', label: RANGE_LABEL[k] })), { value: 'custom', label: 'Elegir fechas' }]} />
      {preset === 'custom' ? (
        <View style={{ flexDirection: 'row', gap: t.spacing.sm }}>
          <View style={{ flex: 1 }}>
            <Input label="Desde (AAAA-MM-DD)" value={custom.from} onChangeText={(v) => setCustom((c) => ({ ...c, from: v }))} />
          </View>
          <View style={{ flex: 1 }}>
            <Input label="Hasta (AAAA-MM-DD)" value={custom.to} onChangeText={(v) => setCustom((c) => ({ ...c, to: v }))} error={!valid ? 'Rango inválido' : undefined} />
          </View>
        </View>
      ) : null}
      {canCash ? <Button label="Historial de cajas" icon="time-outline" variant="ghost" onPress={() => router.push('/cash/sessions')} /> : null}
      {tab === 'sales' ? (
        <QueryView query={sales}>
          {(s) => (
            <>
              <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: t.spacing.sm }}>
                <Card style={{ flex: 1, minWidth: 150 }}>
                  <Text variant="caption" tone="muted">
                    Ventas
                  </Text>
                  <PriceDisplay cents={s.total_sales} variant="title" />
                </Card>
                <Card style={{ flex: 1, minWidth: 150 }}>
                  <Text variant="caption" tone="muted">
                    Pedidos
                  </Text>
                  <Text variant="title">{s.total_orders}</Text>
                </Card>
                <Card style={{ flex: 1, minWidth: 150 }}>
                  <Text variant="caption" tone="muted">
                    Ticket promedio
                  </Text>
                  <PriceDisplay cents={avgTicket(s.total_sales, s.total_orders)} variant="title" />
                </Card>
              </View>
              <View style={{ flexDirection: tablet ? 'row' : 'column', gap: t.spacing.md }}>
                <Card style={tablet ? { flex: 1 } : undefined}>
                  <Text variant="subtitle">Por día</Text>
                  <BarList rows={s.sales_by_day.map((d) => ({ label: `${d.day.slice(8, 10)}/${d.day.slice(5, 7)} · ${d.count} pedidos`, value: d.total, money: true }))} empty="Sin ventas en el rango." />
                </Card>
                <Card style={tablet ? { flex: 1 } : undefined}>
                  <Text variant="subtitle">Por medio de pago</Text>
                  <BarList rows={s.sales_by_method.map((m) => ({ label: paymentLabel(m.payment_method), value: m.total, money: true }))} empty="Sin cobros." />
                </Card>
              </View>
            </>
          )}
        </QueryView>
      ) : tab === 'products' ? (
        <QueryView query={products}>
          {(p) => (
            <Card>
              <Text variant="subtitle">Más vendidos</Text>
              <BarList rows={p.top_products.map((x) => ({ label: `${x.name} · ${x.total_quantity} u.`, value: x.total_revenue, money: true }))} empty="Sin ventas en el rango." />
            </Card>
          )}
        </QueryView>
      ) : (
        <QueryView query={staff}>
          {(s) => (
            <Card>
              <Text variant="subtitle">Ventas por persona</Text>
              <BarList rows={s.sales_by_staff.map((x) => ({ label: `${x.name} · ${x.total_orders} pedidos`, value: x.total_sales, money: true }))} empty="Sin ventas en el rango." />
            </Card>
          )}
        </QueryView>
      )}
    </ScrollView>
  );
}
