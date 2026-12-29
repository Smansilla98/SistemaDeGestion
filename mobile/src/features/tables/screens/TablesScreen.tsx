import { useRouter } from 'expo-router';
import { useMemo, useState } from 'react';
import { FlatList, RefreshControl, ScrollView, useWindowDimensions, View } from 'react-native';

import { usePermission } from '@/features/access/useCapabilities';
import { canManageFloor } from '@/features/auth/roles';
import { useSessionStore } from '@/features/auth/store/sessionStore';
import { Button, ChipGroup, EmptyState, QueryView, Select, useIsTablet, useTheme } from '@/ui';

import { TABLE_SORTS, type TableSort, type TableStatus } from '../api';
import { TableCard } from '../components/TableCard';
import { TablePlan } from '../components/TablePlan';
import { useTables, useTablesLayout } from '../hooks';

type View_ = 'grid' | 'plan';

export function TablesScreen() {
  const t = useTheme();
  const router = useRouter();
  const isTablet = useIsTablet();
  const { width } = useWindowDimensions();
  const role = useSessionStore((s) => s.user?.role);
  const canEdit = usePermission('tables.write') && canManageFloor(role);
  const [sectorId, setSectorId] = useState<number | null>(null);
  const [status, setStatus] = useState<TableStatus | null>(null);
  const [sort, setSort] = useState<TableSort>('number');
  const [mode, setMode] = useState<View_>('grid');

  const all = useTables(null, sort);
  const layout = useTablesLayout(mode === 'plan' ? sectorId : null);

  const sectors = useMemo(() => {
    const map = new Map<number, string>();
    for (const tb of all.data ?? []) if (tb.sectorId != null) map.set(tb.sectorId, tb.sector ?? `Sector ${tb.sectorId}`);
    return [...map.entries()].map(([value, label]) => ({ value, label }));
  }, [all.data]);

  const inSector = (all.data ?? []).filter((tb) => sectorId == null || tb.sectorId === sectorId);
  const visible = inSector.filter((tb) => status == null || tb.status === status);
  const count = (s: TableStatus) => inSector.filter((tb) => tb.status === s).length;
  const columns = width >= 1100 ? 5 : isTablet ? 4 : 2;
  const open = (id: number) => router.push({ pathname: '/tables/[id]', params: { id: String(id) } });

  const header = (
    <View style={{ gap: t.spacing.sm, paddingBottom: t.spacing.sm }}>
      {sectors.length > 1 ? (
        <ChipGroup
          testIDPrefix="sector"
          value={sectorId}
          onChange={setSectorId}
          options={[{ value: null, label: 'Todos los sectores' }, ...sectors]}
        />
      ) : null}
      <ChipGroup
        testIDPrefix="status"
        value={status}
        onChange={setStatus}
        options={[
          { value: null, label: 'Todas', count: inSector.length },
          { value: 'LIBRE', label: 'Libres', count: count('LIBRE') },
          { value: 'OCUPADA', label: 'Ocupadas', count: count('OCUPADA') },
          { value: 'RESERVADA', label: 'Reservadas', count: count('RESERVADA') },
        ]}
      />
      <View style={{ flexDirection: 'row', gap: t.spacing.sm, alignItems: 'flex-end', flexWrap: 'wrap' }}>
        <View style={{ flexGrow: 1, minWidth: 160 }}>
          <Select label="Ordenar por" value={sort} options={TABLE_SORTS.map((s) => ({ value: s.value, label: s.label }))} onChange={setSort} />
        </View>
        <Button
          label={mode === 'grid' ? 'Ver plano' : 'Ver grilla'}
          icon={mode === 'grid' ? 'map-outline' : 'grid-outline'}
          variant="secondary"
          onPress={() => setMode(mode === 'grid' ? 'plan' : 'grid')}
          testID="tables-toggle-view"
        />
        {canEdit ? (
          <Button label="Editar salón" icon="construct-outline" variant="secondary" onPress={() => router.push('/tables/editor')} testID="tables-editor" />
        ) : null}
      </View>
    </View>
  );

  return (
    <View style={{ flex: 1, backgroundColor: t.colors.background, padding: isTablet ? t.spacing.xl : t.spacing.md }}>
      <QueryView query={all} loadingLabel="Cargando mesas…">
        {() =>
          mode === 'plan' ? (
            <ScrollView refreshControl={<RefreshControl refreshing={layout.isRefetching} onRefresh={() => void layout.refetch()} />}>
              {header}
              <QueryView query={layout}>
                {(l) => {
                  const ids = new Set(visible.map((v) => v.id));
                  const tables = l.tables.map((lt) => inSector.find((x) => x.id === lt.id) ?? lt).filter((x) => ids.has(x.id));
                  return tables.length ? (
                    <TablePlan tables={tables} canvas={l.canvas} width={width - (isTablet ? 48 : 24)} onPressTable={(tb) => open(tb.id)} />
                  ) : (
                    <EmptyState title="Sin mesas en el plano" message="Elegí un sector o cambiá el filtro." />
                  );
                }}
              </QueryView>
            </ScrollView>
          ) : (
            <FlatList
              key={columns}
              data={visible}
              numColumns={columns}
              keyExtractor={(tb) => String(tb.id)}
              ListHeaderComponent={header}
              columnWrapperStyle={{ gap: t.spacing.sm }}
              contentContainerStyle={{ gap: t.spacing.sm, paddingBottom: t.spacing.xl }}
              refreshControl={<RefreshControl refreshing={all.isRefetching} onRefresh={() => void all.refetch()} />}
              renderItem={({ item, index }) => (
                <>
                  <TableCard table={item} onPress={() => open(item.id)} />
                  {index === visible.length - 1 && visible.length % columns
                    ? Array.from({ length: columns - (visible.length % columns) }, (_, i) => <View key={i} style={{ flex: 1 }} />)
                    : null}
                </>
              )}
              ListEmptyComponent={<EmptyState title="No hay mesas" message={status ? 'Ninguna mesa en este estado.' : 'Este local todavía no tiene mesas cargadas.'} icon="grid-outline" />}
            />
          )
        }
      </QueryView>
    </View>
  );
}
