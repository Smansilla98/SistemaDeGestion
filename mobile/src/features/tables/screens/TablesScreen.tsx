import { useRouter } from 'expo-router';
import { useMemo, useState } from 'react';
import { Pressable, RefreshControl, ScrollView, useWindowDimensions, View } from 'react-native';

import { usePermission } from '@/features/access/useCapabilities';
import { canManageFloor } from '@/features/auth/roles';
import { useSessionStore } from '@/features/auth/store/sessionStore';
import { Button, Card, ChipGroup, EmptyState, PageHeader, QueryView, Select, Text, useIsTablet, useTheme } from '@/ui';

import { TABLE_SORTS, TABLE_STATUS_LABEL, type TableSort, type TableStatus } from '../api';
import { billLook, TableCard, tableLook } from '../components/TableCard';
import { TablePlan } from '../components/TablePlan';
import { useTables, useTablesLayout } from '../hooks';
import { pideCuenta, tablesSummary } from '../status';

type View_ = 'grid' | 'plan';

/** 'CUENTA' = ocupada que pidió la cuenta (no es un estado de la mesa, sale de la sesión). */
type Filtro = TableStatus | 'CUENTA';
const LEGEND: Filtro[] = ['LIBRE', 'OCUPADA', 'CUENTA', 'RESERVADA'];
const LEGEND_LABEL = (f: Filtro) => (f === 'CUENTA' ? 'Pide la cuenta' : TABLE_STATUS_LABEL[f]);

export function TablesScreen() {
  const t = useTheme();
  const router = useRouter();
  const isTablet = useIsTablet();
  const { width } = useWindowDimensions();
  const role = useSessionStore((s) => s.user?.role);
  const canEdit = usePermission('tables.write') && canManageFloor(role);
  const [sectorId, setSectorId] = useState<number | null>(null);
  const [status, setStatus] = useState<Filtro | null>(null);
  const [sort, setSort] = useState<TableSort>('number');
  const [mode, setMode] = useState<View_>('grid');

  const all = useTables(null, sort);
  const layout = useTablesLayout(mode === 'plan' ? sectorId : null);

  const sectors = useMemo(() => {
    const map = new Map<number, { label: string; count: number }>();
    for (const tb of all.data ?? []) {
      if (tb.sectorId == null) continue;
      const prev = map.get(tb.sectorId);
      map.set(tb.sectorId, { label: tb.sector ?? `Sector ${tb.sectorId}`, count: (prev?.count ?? 0) + 1 });
    }
    return [...map.entries()].map(([value, s]) => ({ value: value as number | null, label: s.label, count: s.count }));
  }, [all.data]);

  const inSector = (all.data ?? []).filter((tb) => sectorId == null || tb.sectorId === sectorId);
  const visible = inSector.filter((tb) => status == null || (status === 'CUENTA' ? pideCuenta(tb) : tb.status === status));
  const columns = width >= 1100 ? 8 : isTablet ? 6 : 4;
  const pad = isTablet ? t.spacing.xl : t.spacing.lg;
  const open = (id: number) => router.push({ pathname: '/tables/[id]', params: { id: String(id) } });
  const sectorName = sectors.find((s) => s.value === sectorId)?.label;

  const toggle = (
    <Button
      label={mode === 'grid' ? 'Plano' : 'Grilla'}
      icon={mode === 'grid' ? 'map-outline' : 'grid-outline'}
      variant="secondary"
      onPress={() => setMode(mode === 'grid' ? 'plan' : 'grid')}
      accessibilityHint={mode === 'grid' ? 'Muestra el plano del salón' : 'Muestra la grilla de mesas'}
      testID="tables-toggle-view"
    />
  );

  const header = (
    <View style={{ gap: t.spacing.md }}>
      <PageHeader title={sectorName ?? 'Mesas'} subtitle={tablesSummary(inSector)} action={toggle} />
      {sectors.length > 1 ? (
        <ChipGroup testIDPrefix="sector" value={sectorId} onChange={setSectorId} options={[{ value: null, label: 'Todas', count: all.data?.length ?? 0 }, ...sectors]} />
      ) : null}
    </View>
  );

  // Cada estado se puede tocar para filtrar (el estado también va como texto en la celda).
  const legend = (
      <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: t.spacing.xs }} accessibilityLabel="Filtrar por estado">
        {LEGEND.map((s) => {
          const look = s === 'CUENTA' ? billLook(t) : tableLook(t, s);
          const selected = status === s;
          return (
            <Pressable
              key={s}
              testID={`status-${s}`}
              accessibilityRole="button"
              accessibilityState={{ selected }}
              accessibilityLabel={`${LEGEND_LABEL(s)}${selected ? ', filtrando' : ''}`}
              onPress={() => setStatus(selected ? null : s)}
              hitSlop={6}
              style={{
                flexDirection: 'row',
                alignItems: 'center',
                gap: 6,
                minHeight: 36,
                paddingHorizontal: t.spacing.sm,
                borderRadius: t.radius.pill,
                backgroundColor: selected ? t.colors.selectedBg : 'transparent',
              }}
            >
              <View style={{ width: 12, height: 12, borderRadius: 4, backgroundColor: look.bg, borderWidth: 1.5, borderColor: look.border }} />
              <Text variant="caption" style={{ color: selected ? t.colors.selectedFg : t.colors.textMuted, fontWeight: selected ? '700' : '400' }}>
                {LEGEND_LABEL(s)}
              </Text>
            </Pressable>
          );
        })}
      </View>
  );

  const controls = (
      <View style={{ flexDirection: 'row', gap: t.spacing.sm, alignItems: 'flex-end', flexWrap: 'wrap' }}>
        <View style={{ flexGrow: 1, minWidth: 150 }}>
          <Select label="Ordenar por" value={sort} options={TABLE_SORTS.map((s) => ({ value: s.value, label: s.label }))} onChange={setSort} />
        </View>
        {canEdit ? <Button label="Editar" icon="construct-outline" variant="secondary" accessibilityHint="Editar el salón" onPress={() => router.push('/tables/editor')} testID="tables-editor" /> : null}
      </View>
  );

  const refreshing = mode === 'plan' ? layout.isRefetching : all.isRefetching;
  const rows: (typeof visible)[] = [];
  for (let i = 0; i < visible.length; i += columns) rows.push(visible.slice(i, i + columns));

  return (
    <View style={{ flex: 1, backgroundColor: t.colors.screen }}>
      <QueryView query={all} loadingLabel="Cargando mesas…">
        {() => (
          <ScrollView
            contentContainerStyle={{ padding: pad, gap: t.spacing.md, paddingBottom: t.spacing.xl }}
            refreshControl={<RefreshControl refreshing={refreshing} onRefresh={() => void (mode === 'plan' ? layout.refetch() : all.refetch())} />}
          >
            {header}
            <Card style={{ gap: t.spacing.md }}>
              <Text variant="label" tone="muted">
                Tocá una mesa para ver su cuenta o abrir un pedido
              </Text>
              {legend}
              {mode === 'plan' ? (
                <QueryView query={layout}>
                  {(l) => {
                    const ids = new Set(visible.map((v) => v.id));
                    const tables = l.tables.map((lt) => inSector.find((x) => x.id === lt.id) ?? lt).filter((x) => ids.has(x.id));
                    return tables.length ? (
                      <TablePlan tables={tables} canvas={l.canvas} width={width - pad * 2 - t.spacing.lg * 2 - 2} onPressTable={(tb) => open(tb.id)} />
                    ) : (
                      <EmptyState compact title="Sin mesas en el plano" message="Elegí un sector o cambiá el filtro." />
                    );
                  }}
                </QueryView>
              ) : rows.length ? (
                <View style={{ gap: 10 }}>
                  {rows.map((row) => (
                    <View key={row[0]!.id} style={{ flexDirection: 'row', gap: 10 }}>
                      {row.map((tb) => (
                        <TableCard key={tb.id} table={tb} onPress={() => open(tb.id)} />
                      ))}
                      {Array.from({ length: columns - row.length }, (_, i) => (
                        <View key={`pad-${i}`} style={{ flex: 1 }} />
                      ))}
                    </View>
                  ))}
                </View>
              ) : (
                <EmptyState compact title="No hay mesas" message={status ? 'Ninguna mesa en este estado.' : 'Este local todavía no tiene mesas cargadas.'} />
              )}
              {controls}
            </Card>
          </ScrollView>
        )}
      </QueryView>
    </View>
  );
}
