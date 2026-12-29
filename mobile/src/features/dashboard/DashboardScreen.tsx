import { useQuery } from '@tanstack/react-query';
import { type Href, useRouter } from 'expo-router';
import { RefreshControl, ScrollView, View } from 'react-native';

import { formatDateTime } from '@/core/format/dates';
import { usePermission } from '@/features/access/useCapabilities';
import { paymentLabel } from '@/features/cash/api';
import { usePollInterval } from '@/services/query/polling';
import { Card, ListRow, PriceDisplay, QueryView, Text, useIsTablet, useTheme } from '@/ui';

import { BarList } from '../reports/BarList';
import { dashboardApi } from './api';

function Kpi({ label, value, onPress, tone }: { label: string; value: React.ReactNode; onPress?: () => void; tone?: 'danger' }) {
  const t = useTheme();
  return (
    <Card onPress={onPress} accessibilityLabel={label} style={{ flex: 1, minWidth: 150 }}>
      <Text variant="caption" tone="muted">
        {label}
      </Text>
      {typeof value === 'string' || typeof value === 'number' ? (
        <Text variant="title" tone={tone} style={{ fontSize: t.fontSize.xl }}>
          {value}
        </Text>
      ) : (
        value
      )}
    </Card>
  );
}

export function DashboardScreen() {
  const t = useTheme();
  const router = useRouter();
  const tablet = useIsTablet();
  const canReports = usePermission('reports.read');
  const interval = usePollInterval(30_000);
  const q = useQuery({ queryKey: ['dashboard'], queryFn: dashboardApi.show, refetchInterval: interval });
  const go = (href: Href) => () => router.push(href);

  return (
    <ScrollView
      style={{ backgroundColor: t.colors.screen }}
      contentContainerStyle={{ padding: t.spacing.lg, gap: t.spacing.md, maxWidth: 1100, width: '100%', alignSelf: 'center' }}
      refreshControl={<RefreshControl refreshing={q.isRefetching} onRefresh={() => void q.refetch()} />}
    >
      <QueryView query={q}>
        {(d) => (
          <>
            <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: t.spacing.sm }}>
              <Kpi label="Mesas ocupadas" value={`${d.operational.mesas_ocupadas}/${d.operational.total_tables}`} onPress={go('/tables')} />
              <Kpi label="Pedidos pendientes" value={d.operational.pedidos_pendientes} onPress={go('/orders')} />
              {d.management ? <Kpi label="Ventas de hoy" value={<PriceDisplay cents={d.management.ventas_hoy} variant="title" />} onPress={canReports ? go('/reports') : undefined} /> : null}
              <Kpi
                label={d.operational.tiene_sesion_abierta ? 'Caja abierta' : 'Caja cerrada'}
                value={d.operational.tiene_sesion_abierta ? <PriceDisplay cents={d.operational.ventas_sesion} variant="title" /> : '—'}
                onPress={go('/cash')}
              />
              <Kpi label="Bajo stock" value={d.operational.low_stock_products} tone={d.operational.low_stock_products ? 'danger' : undefined} onPress={go('/stock')} />
              {d.insights ? <Kpi label="Pedidos de hoy" value={d.insights.today_orders} /> : null}
            </View>
            {d.insights ? (
              <View style={{ flexDirection: tablet ? 'row' : 'column', gap: t.spacing.md }}>
                <Card style={tablet ? { flex: 1 } : undefined}>
                  <Text variant="subtitle">Más vendidos hoy</Text>
                  <BarList rows={d.insights.top_products.map((p) => ({ label: p.name, value: p.total_quantity, display: `${p.total_quantity} u.` }))} empty="Todavía no hay ventas." />
                </Card>
                <Card style={tablet ? { flex: 1 } : undefined}>
                  <Text variant="subtitle">Cobros por medio</Text>
                  <BarList rows={d.insights.income_by_method.map((m) => ({ label: paymentLabel(m.payment_method), value: m.total, money: true }))} empty="Sin cobros." />
                </Card>
              </View>
            ) : null}
            {d.insights?.sales_by_waiter.length ? (
              <Card>
                <Text variant="subtitle">Ventas por persona</Text>
                <BarList rows={d.insights.sales_by_waiter.map((w) => ({ label: `${w.name} (${w.payment_count})`, value: w.total_sales, money: true }))} />
              </Card>
            ) : null}
            {d.insights && (d.insights.out_of_stock_list.length || d.insights.low_stock_list.length) ? (
              <Card onPress={go('/stock')} accessibilityLabel="Stock para reponer. Abrir stock">
                <Text variant="subtitle">Stock para reponer</Text>
                {d.insights.out_of_stock_list.map((p, i) => (
                  <ListRow key={`o${i}`} title={p.name ?? ''} subtitle="Sin stock" />
                ))}
                {d.insights.low_stock_list.map((p, i) => (
                  <ListRow key={`l${i}`} title={p.name ?? ''} subtitle={p.current_stock != null ? `Quedan ${p.current_stock}` : 'Bajo mínimo'} />
                ))}
              </Card>
            ) : null}
            {d.management?.recent_stock_movements.length ? (
              <Card>
                <Text variant="subtitle">Últimos movimientos de stock</Text>
                {d.management.recent_stock_movements.map((m) => (
                  <ListRow key={m.id} title={`${m.product ?? ''} · ${m.type === 'SALIDA' ? '−' : '+'}${m.quantity}`} subtitle={`${m.user ?? ''} · ${formatDateTime(m.created_at)}`} />
                ))}
              </Card>
            ) : null}
            {d.management?.open_cash_session_labels.length ? <Text tone="muted">Cajas abiertas: {d.management.open_cash_session_labels.join(', ')}</Text> : null}
          </>
        )}
      </QueryView>
    </ScrollView>
  );
}
