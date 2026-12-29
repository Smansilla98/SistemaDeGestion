import { Ionicons } from '@expo/vector-icons';
import { useQuery } from '@tanstack/react-query';
import { type Href, useRouter } from 'expo-router';
import { type ComponentProps, type ReactNode, useState } from 'react';
import { Pressable, RefreshControl, ScrollView, View } from 'react-native';

import { formatLongDate, formatTime } from '@/core/format/dates';
import { formatCents } from '@/core/format/money';
import { useEnabledFeatures, useFeature } from '@/features/access/useCapabilities';
import { type Dashboard, dashboardApi, lowStockCount } from '@/features/dashboard/api';
import { TableIcon } from '@/features/navigation/TableIcon';
import type { Order } from '@/features/orders/api';
import { OrderCard } from '@/features/orders/components/OrderCard';
import { useOpenOrders } from '@/features/orders/hooks';
import { openOrders } from '@/features/orders/selectors';
import { useTables } from '@/features/tables/hooks';
import { usePollInterval } from '@/services/query/polling';
import { Button, Card, CardHeader, EmptyState, IconTile, type IconTone, ListCard, ListRow, PageHeader, Section, Text, useIsTablet, useTheme } from '@/ui';

import { useCurrentUser } from '../../auth/store/sessionStore';
import { orderFeaturesForRole } from '../homeConfig';

type IconName = ComponentProps<typeof Ionicons>['name'];
const RECENT_LIMIT = 3;

/**
 * Página Principal (prototipo dic/2026): indicadores 2x2, resumen financiero deslizable, pedidos
 * recientes y top de productos. Cada bloque aparece solo si el usuario tiene ese módulo; si el rol no
 * tiene ninguno (cocina, radio, talleres), se muestran sus módulos como accesos.
 */
export function HomeScreen() {
  const t = useTheme();
  const router = useRouter();
  const isTablet = useIsTablet();
  const user = useCurrentUser();
  const features = useEnabledFeatures();
  const hasDashboard = useFeature('dashboard');
  const hasOrders = useFeature('orders');
  const hasTables = useFeature('tables');
  const hasCash = useFeature('cash');
  const hasStock = useFeature('stock');
  const hasKitchen = useFeature('kitchen');
  const interval = usePollInterval(30_000);

  const dashboard = useQuery({ queryKey: ['dashboard'], queryFn: dashboardApi.show, refetchInterval: interval, enabled: hasDashboard });
  const orders = useOpenOrders(hasOrders);
  const tables = useTables(null, 'number', hasTables);

  const d = dashboard.data;
  const pad = isTablet ? t.spacing.xl : t.spacing.lg;
  const refresh = () => {
    if (hasDashboard) void dashboard.refetch();
    if (hasOrders) void orders.refetch();
    if (hasTables) void tables.refetch();
  };
  const shortcuts = !hasDashboard && !hasOrders ? orderFeaturesForRole(user.role, features) : [];
  // Quien trabaja en cocina no atiende mesas: su pantalla de todos los días va primero.
  const kitchenFirst = hasKitchen && !hasTables && !shortcuts.length;
  const open = orders.data ? openOrders(orders.data.data) : undefined;
  const top = d?.insights?.top_products ?? [];

  return (
    <ScrollView
      style={{ backgroundColor: t.colors.screen }}
      contentContainerStyle={{ padding: pad, gap: 16, paddingBottom: t.spacing.xl, maxWidth: 900, width: '100%', alignSelf: 'center' }}
      refreshControl={<RefreshControl refreshing={dashboard.isRefetching || orders.isRefetching} onRefresh={refresh} />}
      testID="home"
    >
      <PageHeader icon="grid-outline" title="Página Principal" subtitle={`Resumen del día — ${formatLongDate(new Date()).toLowerCase()}`} />

      {kitchenFirst ? <Button testID="home-kitchen" label="Ir a Cocina" icon="flame-outline" size="lg" fullWidth onPress={() => router.push('/kitchen')} /> : null}

      <Kpis
        tables={hasTables ? tables.data?.map((x) => x.status) : null}
        openCount={hasOrders ? open?.length : null}
        dashboard={d}
        onTables={() => router.push('/tables')}
        onOrders={() => router.push('/orders')}
        onCash={hasCash ? () => router.push('/cash') : undefined}
        onStock={hasStock ? () => router.push('/stock') : undefined}
      />

      {d?.management ? <Finance management={d.management} updatedAt={dashboard.dataUpdatedAt} bleed={pad} onPress={() => router.push('/dashboard')} /> : null}

      {hasOrders ? (
        <RecentOrders orders={open} failed={orders.isError} onAll={() => router.push('/orders')} onOpen={(id) => router.push({ pathname: '/orders/[id]', params: { id: String(id) } })} />
      ) : null}

      {top.length ? (
        <Card testID="home-top-products" style={{ gap: t.spacing.md }}>
          <CardHeader icon="star-outline" tone="amber" title="Top productos hoy" />
          <View style={{ gap: 10 }}>
            {top.map((p, i) => (
              <View key={`${p.name}-${i}`} style={{ flexDirection: 'row', alignItems: 'center', gap: t.spacing.md, padding: 10, paddingRight: 12, borderRadius: t.radius.lg, borderWidth: 1, borderColor: t.colors.divider, backgroundColor: t.colors.surfaceAlt }}>
                <View style={{ width: 28, height: 28, borderRadius: 14, alignItems: 'center', justifyContent: 'center', backgroundColor: i === 0 ? t.colors.primary : '#475569' }}>
                  <Text style={{ color: '#ffffff', fontSize: 12, fontWeight: '800' }}>{i + 1}</Text>
                </View>
                <Text style={{ flex: 1, fontSize: 14, fontWeight: '600' }} numberOfLines={2}>
                  {p.name}
                </Text>
                <View>
                  <Pill bg={t.colors.surface} fg={t.colors.text} border={t.colors.border} label={`×${p.total_quantity}`} />
                </View>
              </View>
            ))}
          </View>
        </Card>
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
                icon={f.icon as IconName}
                title={f.title}
                subtitle={f.description}
                onPress={() => router.push(f.route ? (f.route as Href) : { pathname: '/feature/[id]', params: { id: f.id } })}
              />
            ))}
          </ListCard>
        </Section>
      ) : null}

      {features.length === 0 ? (
        <EmptyState
          icon="lock-closed-outline"
          title="No hay módulos para tu usuario"
          message="Tu rol no tiene módulos habilitados en esta sucursal. Si te falta algo, pedíselo a la administración."
        />
      ) : null}
    </ScrollView>
  );
}

function Pill({ label, bg, fg, border }: { label: string; bg: string; fg: string; border?: string }) {
  return (
    <View style={{ backgroundColor: bg, borderRadius: 999, borderWidth: 1, borderColor: border ?? bg, paddingHorizontal: 9, paddingVertical: 2, alignSelf: 'flex-start', flexShrink: 1 }}>
      <Text numberOfLines={1} style={{ color: fg, fontSize: 11, fontWeight: '700', fontVariant: ['tabular-nums'] }}>
        {label}
      </Text>
    </View>
  );
}

type KpiProps = {
  testID: string;
  tone: IconTone;
  icon: IconName | 'table';
  label: string;
  value: string;
  suffix?: string;
  corner?: ReactNode;
  footer?: ReactNode;
  onPress?: () => void;
  a11y: string;
};

/** Tarjeta de indicador: ícono y etiqueta arriba, rótulo y cifra abajo. */
function Kpi({ testID, tone, icon, label, value, suffix, corner, footer, onPress, a11y }: KpiProps) {
  const t = useTheme();
  return (
    <View style={{ flexGrow: 1, flexBasis: '46%' }}>
      <Card testID={testID} onPress={onPress} accessibilityLabel={a11y} style={{ flex: 1, minHeight: 132, padding: 14, gap: t.spacing.sm, justifyContent: 'space-between' }}>
        <View style={{ minHeight: 34, paddingRight: corner ? 40 : 0 }}>
          <IconTile icon={icon === 'table' ? undefined : icon} tone={tone}>
            {icon === 'table' ? (color) => <TableIcon size={20} color={color} /> : undefined}
          </IconTile>
        </View>
        <View style={{ gap: 2 }}>
          <Text variant="overline" tone="muted" numberOfLines={2}>
            {label}
          </Text>
          <View style={{ flexDirection: 'row', alignItems: 'baseline', gap: 5 }}>
            <Text numberOfLines={1} adjustsFontSizeToFit minimumFontScale={0.6} style={{ flexShrink: 1, fontSize: 26, fontWeight: '800', letterSpacing: -0.5, fontVariant: ['tabular-nums'] }}>
              {value}
            </Text>
            {suffix ? (
              <Text variant="caption" tone="muted" style={{ fontWeight: '500' }}>
                {suffix}
              </Text>
            ) : null}
          </View>
          {footer}
        </View>
      </Card>
      {/* Fuera de la tarjeta tocable: el ojo es un botón aparte. */}
      {corner ? <View pointerEvents="box-none" style={{ position: 'absolute', top: 14, right: 12, maxWidth: '65%' }}>{corner}</View> : null}
    </View>
  );
}

function Kpis({
  tables,
  openCount,
  dashboard: d,
  onTables,
  onOrders,
  onCash,
  onStock,
}: {
  /** null: el usuario no tiene el módulo; undefined: todavía cargando. */
  tables: string[] | null | undefined;
  openCount: number | null | undefined;
  dashboard: Dashboard | undefined;
  onTables: () => void;
  onOrders: () => void;
  onCash?: () => void;
  onStock?: () => void;
}) {
  const t = useTheme();
  const [hidden, setHidden] = useState(false);
  const free = tables?.filter((s) => s === 'LIBRE').length;
  const busy = tables?.filter((s) => s === 'OCUPADA').length ?? 0;
  const op = d?.operational;
  const low = lowStockCount(d);
  const sales = op ? formatCents(op.ventas_sesion) : '';
  const green = { bg: t.colors.success, fg: '#ffffff' };
  if (tables === null && openCount === null && !op) return null;
  return (
    <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 12 }}>
      {tables !== null ? (
        <Kpi
          testID="kpi-tables"
          tone="teal"
          icon="table"
          label="Mesas disponibles"
          value={free == null ? '…' : String(free)}
          suffix={tables ? `de ${tables.length}` : undefined}
          corner={tables ? <Pill {...green} label={`${busy} ocupada${busy === 1 ? '' : 's'}`} /> : undefined}
          onPress={onTables}
          a11y={`Mesas disponibles: ${free ?? 'cargando'} de ${tables?.length ?? ''}. ${busy} ocupadas`}
        />
      ) : null}
      {openCount !== null ? (
        <Kpi
          testID="kpi-orders"
          tone="sky"
          icon="receipt-outline"
          label="Pedidos pendientes"
          value={openCount == null ? '…' : String(openCount)}
          corner={<Pill bg={t.colors.infoBg} fg={t.colors.info} label="En curso" />}
          onPress={onOrders}
          a11y={`Pedidos pendientes: ${openCount ?? 'cargando'}`}
        />
      ) : null}
      {op ? (
        <Kpi
          testID="kpi-sales"
          tone="emerald"
          icon="cash-outline"
          label="Ventas de sesión"
          value={hidden ? '•••••' : sales}
          corner={
            <Pressable
              testID="kpi-sales-toggle"
              accessibilityRole="button"
              accessibilityLabel={hidden ? 'Mostrar monto' : 'Ocultar monto'}
              onPress={() => setHidden((v) => !v)}
              hitSlop={10}
              style={{ width: 32, height: 32, borderRadius: 16, alignItems: 'center', justifyContent: 'center', backgroundColor: t.colors.background }}
            >
              <Ionicons name={hidden ? 'eye-off-outline' : 'eye-outline'} size={17} color={t.colors.textMuted} />
            </Pressable>
          }
          footer={op.tiene_sesion_abierta ? <Pill {...green} label="Caja abierta" /> : <Pill bg={t.colors.background} fg={t.colors.textMuted} label="Caja cerrada" />}
          onPress={onCash}
          a11y={`Ventas de sesión: ${hidden ? 'monto oculto' : sales}. Caja ${op.tiene_sesion_abierta ? 'abierta' : 'cerrada'}`}
        />
      ) : null}
      {op ? (
        <Kpi
          testID="kpi-stock"
          tone={low ? 'rose' : 'emerald'}
          icon={low ? 'warning-outline' : 'checkmark-circle-outline'}
          label="Bajo stock"
          value={String(low)}
          suffix={low === 1 ? 'ítem' : 'ítems'}
          corner={low ? <Pill bg={t.colors.dangerBg} fg={t.colors.danger} label="Atención" /> : undefined}
          onPress={onStock}
          a11y={`Productos con bajo stock: ${low}`}
        />
      ) : null}
    </View>
  );
}

/** Carrusel con lo vendido en el día (solo ADMIN/GERENTE, como en la web). */
function Finance({ management: m, updatedAt, bleed, onPress }: { management: NonNullable<Dashboard['management']>; updatedAt: number; bleed: number; onPress: () => void }) {
  const t = useTheme();
  const until = `Hasta las ${formatTime(new Date(updatedAt))}`;
  const cards: { label: string; value: string; icon: IconName; tone: IconTone }[] = [
    { label: 'Vendido hoy', value: formatCents(m.ventas_hoy), icon: 'cash-outline', tone: 'teal' },
    { label: 'Ticket promedio', value: formatCents(m.ticket_promedio_hoy), icon: 'document-text-outline', tone: 'sky' },
    { label: 'Pedidos cobrados', value: String(m.pedidos_cobrados_hoy), icon: 'checkmark-circle-outline', tone: 'emerald' },
  ];
  return (
    <View style={{ gap: 10 }} testID="home-day-summary">
      <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', paddingHorizontal: 2 }}>
        <Text variant="overline" tone="muted" accessibilityRole="header" style={{ fontSize: 12 }}>
          Resumen financiero
        </Text>
        <Text variant="caption" tone="muted" accessible={false}>
          Deslizá →
        </Text>
      </View>
      <ScrollView horizontal showsHorizontalScrollIndicator={false} snapToInterval={232} decelerationRate="fast" style={{ marginHorizontal: -bleed }} contentContainerStyle={{ gap: 12, paddingHorizontal: bleed, paddingBottom: 16 }}>
        {cards.map((c) => (
          <Card key={c.label} onPress={onPress} accessibilityLabel={`${c.label}: ${c.value}. ${until}. Ver resumen`} style={{ width: 220, gap: 6 }}>
            <IconTile icon={c.icon} tone={c.tone} />
            <Text variant="overline" tone="muted" style={{ marginTop: 4 }}>
              {c.label}
            </Text>
            <Text numberOfLines={1} adjustsFontSizeToFit minimumFontScale={0.6} style={{ fontSize: 28, fontWeight: '800', letterSpacing: -0.6, fontVariant: ['tabular-nums'] }}>
              {c.value}
            </Text>
            <Pill bg={t.colors.background} fg={t.colors.textMuted} label={until} />
          </Card>
        ))}
      </ScrollView>
    </View>
  );
}

function RecentOrders({ orders, failed, onAll, onOpen }: { orders: Order[] | undefined; failed: boolean; onAll: () => void; onOpen: (id: number) => void }) {
  const t = useTheme();
  // Los más nuevos primero.
  const shown = [...(orders ?? [])].reverse().slice(0, RECENT_LIMIT);
  return (
    <Card style={{ gap: t.spacing.md }}>
      <CardHeader icon="clipboard-outline" title="Pedidos recientes" actionLabel="Ver todos" onAction={onAll} />
      {shown.map((o) => (
        <OrderCard key={o.id} order={o} variant="inner" onPress={() => onOpen(o.id)} />
      ))}
      {orders && shown.length === 0 ? <EmptyState compact title="No hay pedidos en curso" message="Los que se carguen aparecen acá." testID="home-nothing-pending" /> : null}
      {!orders ? <Text tone="muted">{failed ? 'No se pudieron cargar los pedidos. Deslizá hacia abajo para reintentar.' : 'Buscando pedidos…'}</Text> : null}
    </Card>
  );
}
