import type { Ionicons } from '@expo/vector-icons';
import { useQuery } from '@tanstack/react-query';
import { type Href, useRouter } from 'expo-router';
import type { ComponentProps } from 'react';
import { Pressable, RefreshControl, ScrollView, View } from 'react-native';

import { formatLongDate, formatTime } from '@/core/format/dates';
import { formatCents } from '@/core/format/money';
import { useEnabledFeatures, useFeature } from '@/features/access/useCapabilities';
import { useCashSummary } from '@/features/cash/hooks';
import { type Dashboard, dashboardApi } from '@/features/dashboard/api';
import type { Order } from '@/features/orders/api';
import { orderAgeLabel, orderPlace } from '@/features/orders/components/OrderCard';
import { OrderQuickActions } from '@/features/orders/components/OrderQuickActions';
import { useOpenOrders } from '@/features/orders/hooks';
import { openOrders } from '@/features/orders/selectors';
import { usePollInterval } from '@/services/query/polling';
import { AlertBanner, Button, Card, EmptyState, ListCard, ListRow, PageHeader, PriceDisplay, Section, Text, useIsTablet, useTheme } from '@/ui';

import { useCurrentUser } from '../../auth/store/sessionStore';
import { greetingFor, orderFeaturesForRole } from '../homeConfig';

const ATTEND_LIMIT = 3;

/**
 * Inicio como tablero (diseño dic/2026): qué hay que atender ahora, cómo va el día y lo más vendido.
 * Cada bloque aparece solo si el usuario tiene la feature (pedidos, resumen); los datos salen de
 * `GET /dashboard`, `GET /orders` y `GET /cash/summary`. Si el rol no tiene ninguno (cocina, radio,
 * talleres), el inicio muestra sus módulos como accesos.
 */
export function HomeScreen() {
  const t = useTheme();
  const router = useRouter();
  const isTablet = useIsTablet();
  const user = useCurrentUser();
  const features = useEnabledFeatures();
  const hasDashboard = useFeature('dashboard');
  const hasOrders = useFeature('orders');
  const hasCash = useFeature('cash');
  const hasStock = useFeature('stock');
  const hasKitchen = useFeature('kitchen');
  const hasTables = useFeature('tables');
  const interval = usePollInterval(30_000);

  const dashboard = useQuery({ queryKey: ['dashboard'], queryFn: dashboardApi.show, refetchInterval: interval, enabled: hasDashboard });
  const orders = useOpenOrders(hasOrders);
  // El estado de caja lo trae el resumen; sin resumen se consulta la caja directamente.
  const cash = useCashSummary(null, hasCash && !hasDashboard);

  const d = dashboard.data;
  const cashOpen = d ? d.operational.tiene_sesion_abierta : cash.data ? !!cash.data.session : null;
  const subtitle = [formatLongDate(new Date()), cashOpen == null ? null : cashOpen ? 'caja abierta' : 'caja cerrada'].filter(Boolean).join(' · ');
  const refreshing = dashboard.isRefetching || orders.isRefetching;
  const refresh = () => {
    if (hasDashboard) void dashboard.refetch();
    if (hasOrders) void orders.refetch();
    if (hasCash && !hasDashboard) void cash.refetch();
  };
  const shortcuts = !hasDashboard && !hasOrders ? orderFeaturesForRole(user.role, features) : [];
  // Quien trabaja en cocina no atiende mesas: su pantalla de todos los días va primero, no dentro de "Más".
  const kitchenFirst = hasKitchen && !hasTables;

  return (
    <ScrollView
      style={{ backgroundColor: t.colors.background }}
      contentContainerStyle={{ padding: isTablet ? t.spacing.xl : t.spacing.lg, paddingTop: 20, gap: 20, maxWidth: 900, width: '100%', alignSelf: 'center' }}
      refreshControl={<RefreshControl refreshing={refreshing} onRefresh={refresh} />}
      testID="home"
    >
      <PageHeader title={`${greetingFor(new Date())}, ${user.name.split(' ')[0]}`} subtitle={subtitle} />

      {kitchenFirst && !shortcuts.length ? (
        <Button testID="home-kitchen" label="Ir a Cocina" icon="flame-outline" fullWidth onPress={() => router.push('/kitchen')} />
      ) : null}

      {hasOrders || hasDashboard ? (
        <AttendNow
          orders={hasOrders ? (orders.data ? openOrders(orders.data.data) : undefined) : []}
          loading={hasOrders && orders.isPending}
          lowStock={lowStockCount(d)}
          onOpenOrders={() => router.push('/orders')}
          onOpenStock={hasStock ? () => router.push('/stock') : undefined}
        />
      ) : null}

      {d ? <DaySummary dashboard={d} updatedAt={dashboard.dataUpdatedAt} onPress={() => router.push('/dashboard')} /> : null}

      {d?.insights?.top_products.length ? (
        <Section title="Lo más vendido hoy">
          <ListCard testID="home-top-products">
            {d.insights.top_products.map((p, i, arr) => (
              <ListRow key={`${p.name}-${i}`} inset divider={i < arr.length - 1} title={p.name} right={`${p.total_quantity} ${p.total_quantity === 1 ? 'unidad' : 'unidades'}`} />
            ))}
          </ListCard>
        </Section>
      ) : null}

      {shortcuts.length ? (
        <Section title="Tus módulos">
          <ListCard testID="home-features">
            {shortcuts.map((f, i) => (
              <ListRow
                key={f.id}
                testID={`feature-${f.id}`}
                inset
                divider={i < shortcuts.length - 1}
                icon={f.icon as ComponentProps<typeof Ionicons>['name']}
                title={f.title}
                subtitle={f.description}
                onPress={() => router.push(f.route ? (f.route as Href) : { pathname: '/feature/[id]', params: { id: f.id } })}
              />
            ))}
          </ListCard>
        </Section>
      ) : null}

      {!hasOrders && !hasDashboard && shortcuts.length === 0 ? (
        <EmptyState
          icon="lock-closed-outline"
          title="No hay módulos para tu usuario"
          message="Tu rol no tiene módulos habilitados en esta sucursal. Si te falta algo, pedíselo a la administración."
        />
      ) : null}
    </ScrollView>
  );
}

/** Productos bajo mínimo o sin stock según el resumen (null si no hay dato). */
function lowStockCount(d: Dashboard | undefined): number {
  if (!d) return 0;
  const low = d.management?.low_stock_products ?? d.operational.low_stock_products;
  const out = d.insights?.out_of_stock_list.length ?? 0;
  return low + out;
}

function AttendNow({
  orders,
  loading,
  lowStock,
  onOpenOrders,
  onOpenStock,
}: {
  orders: Order[] | undefined;
  loading: boolean;
  lowStock: number;
  onOpenOrders: () => void;
  onOpenStock?: () => void;
}) {
  const t = useTheme();
  const router = useRouter();
  const list = orders ?? [];
  const shown = list.slice(0, ATTEND_LIMIT);
  return (
    <Section title="Para atender ahora" actionLabel={list.length > ATTEND_LIMIT ? `Ver los ${list.length}` : undefined} onAction={onOpenOrders}>
      {shown.map((o) => (
        <Card key={o.id} testID={`attend-order-${o.id}`} style={{ gap: t.spacing.md }}>
          <Pressable
            accessibilityRole="button"
            accessibilityLabel={`${orderPlace(o)}, ${orderAgeLabel(o)}, ${formatCents(o.total)}. Ver pedido`}
            onPress={() => router.push({ pathname: '/orders/[id]', params: { id: String(o.id) } })}
            style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'flex-start', gap: t.spacing.sm }}
          >
            <View style={{ flex: 1, gap: 2 }}>
              <Text style={{ fontSize: 17, fontWeight: '700' }} numberOfLines={1}>
                {orderPlace(o)}
              </Text>
              <Text variant="label" tone="muted" style={{ fontWeight: '400' }} numberOfLines={2}>
                {[o.waiter, orderAgeLabel(o).toLowerCase()].filter(Boolean).join(' · ')}
              </Text>
            </View>
            <PriceDisplay cents={o.total} variant="title" />
          </Pressable>
          <OrderQuickActions order={o} comanda="view" />
        </Card>
      ))}
      {lowStock > 0 ? (
        <AlertBanner
          testID="home-low-stock"
          title={`${lowStock} producto${lowStock === 1 ? '' : 's'} con poco stock`}
          message={onOpenStock ? 'Tocá para ver cuáles' : undefined}
          onPress={onOpenStock}
        />
      ) : null}
      {loading ? (
        <Text tone="muted">Buscando pedidos abiertos…</Text>
      ) : shown.length === 0 && lowStock === 0 ? (
        <EmptyState compact title="Nada pendiente por ahora" message="Los pedidos abiertos y los avisos aparecen acá." testID="home-nothing-pending" />
      ) : null}
    </Section>
  );
}

/** Tarjeta teal profunda con lo vendido. Gestión (ADMIN/GERENTE) ve el día; el resto, la caja abierta. */
function DaySummary({ dashboard: d, updatedAt, onPress }: { dashboard: Dashboard; updatedAt: number; onPress: () => void }) {
  const t = useTheme();
  const management = d.management;
  const label = management
    ? `Vendido hasta las ${formatTime(new Date(updatedAt))}`
    : d.operational.tiene_sesion_abierta
      ? 'Vendido en la caja abierta'
      : 'Caja cerrada';
  const amount = management ? management.ventas_hoy : d.operational.ventas_sesion;
  const stats: { label: string; value: string }[] = management
    ? [
        { label: 'Pedidos cobrados', value: String(management.pedidos_cobrados_hoy) },
        { label: 'Ticket promedio', value: formatCents(management.ticket_promedio_hoy) },
      ]
    : [
        { label: 'Mesas ocupadas', value: `${d.operational.mesas_ocupadas} de ${d.operational.total_tables}` },
        { label: 'Pedidos abiertos', value: String(d.operational.pedidos_pendientes) },
      ];
  const muted = { color: t.colors.onPrimaryStrongMuted };
  const strong = { color: t.colors.onPrimaryStrong };
  return (
    <Section title="Cómo va el día">
      <Card
        variant="hero"
        onPress={onPress}
        accessibilityLabel={`${label}: ${formatCents(amount)}. ${stats.map((s) => `${s.label}: ${s.value}`).join('. ')}. Ver resumen`}
        testID="home-day-summary"
        style={{ gap: 0 }}
      >
        <Text variant="label" style={[muted, { fontWeight: '400' }]}>
          {label}
        </Text>
        <Text variant="display" style={[strong, { fontVariant: ['tabular-nums'], marginTop: 2, marginBottom: 16 }]}>
          {formatCents(amount)}
        </Text>
        <View style={{ flexDirection: 'row', gap: t.spacing.md, borderTopWidth: 1, borderTopColor: 'rgba(255,255,255,0.18)', paddingTop: 14 }}>
          {stats.map((s) => (
            <View key={s.label} style={{ flex: 1 }}>
              <Text style={[muted, { fontSize: 13 }]}>{s.label}</Text>
              <Text style={[strong, { fontSize: 22, fontWeight: '700', fontVariant: ['tabular-nums'], marginTop: 2 }]}>{s.value}</Text>
            </View>
          ))}
        </View>
      </Card>
    </Section>
  );
}
