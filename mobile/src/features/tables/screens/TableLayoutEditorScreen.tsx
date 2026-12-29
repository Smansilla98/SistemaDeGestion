import { useRouter } from 'expo-router';
import { useMemo, useState } from 'react';
import { Pressable, ScrollView, useWindowDimensions, View } from 'react-native';

import { qk } from '@/services/query/keys';
import { useApiMutation } from '@/services/query/useApiMutation';
import { Button, ChipGroup, EmptyState, QueryView, Text, useTheme, Surface } from '@/ui';

import { tablesApi } from '../api';
import { useTablesLayout } from '../hooks';

const BOX = 64;

/**
 * Editor del salón: elegí una mesa y tocá el lugar nuevo en el plano (sin arrastre: funciona con
 * lector de pantalla y en cualquier tamaño). "Guardar" manda todas las posiciones del sector.
 */
export function TableLayoutEditorScreen() {
  const t = useTheme();
  const router = useRouter();
  const { width } = useWindowDimensions();
  const [sectorId, setSectorId] = useState<number | null>(null);
  const layout = useTablesLayout(sectorId);
  const [positions, setPositions] = useState<Record<number, { x: number; y: number }>>({});
  const [selected, setSelected] = useState<number | null>(null);

  const effectiveSector = sectorId ?? layout.data?.sector_id ?? null;
  const changeSector = (id: number | null) => {
    setSectorId(id);
    setPositions({});
    setSelected(null);
  };

  const save = useApiMutation(
    () =>
      tablesApi.saveLayout(
        effectiveSector ?? 0,
        (layout.data?.tables ?? []).map((tb) => ({ id: tb.id, position_x: Math.round(positions[tb.id]?.x ?? tb.x), position_y: Math.round(positions[tb.id]?.y ?? tb.y) })),
      ),
    { invalidate: [qk.tables], success: 'Plano guardado', onSuccess: () => setPositions({}) },
  );

  const canvasWidth = Math.min(width - 32, 1100);
  const dirty = Object.keys(positions).length > 0;
  const sectors = useMemo(() => (layout.data?.sectors ?? []).map((s) => ({ value: s.id as number | null, label: s.name })), [layout.data]);

  return (
    <ScrollView style={{ backgroundColor: t.colors.screen }} contentContainerStyle={{ padding: t.spacing.lg, gap: t.spacing.md }}>
      <QueryView query={layout}>
        {(l) => {
          const scale = canvasWidth / Math.max(l.canvas.width, 1);
          return (
            <>
              {sectors.length > 1 ? <ChipGroup value={effectiveSector} onChange={changeSector} options={sectors} /> : null}
              <Text tone="muted">{selected ? 'Tocá el plano donde va la mesa.' : 'Tocá una mesa para moverla.'}</Text>
              <Pressable
                accessibilityLabel="Plano del sector. Tocá para ubicar la mesa elegida."
                onPress={(e) => {
                  if (selected == null) return;
                  const x = Math.max(0, Math.min(l.canvas.width - BOX, e.nativeEvent.locationX / scale - BOX / 2));
                  const y = Math.max(0, Math.min(l.canvas.height - BOX, e.nativeEvent.locationY / scale - BOX / 2));
                  setPositions((p) => ({ ...p, [selected]: { x, y } }));
                  setSelected(null);
                }}
                style={{ width: l.canvas.width * scale, height: l.canvas.height * scale, backgroundColor: t.colors.surface, borderWidth: 1, borderColor: t.colors.border, borderRadius: t.radius.md }}
              >
                {l.tables.map((tb) => {
                  const pos = positions[tb.id] ?? { x: tb.x, y: tb.y };
                  const isSel = selected === tb.id;
                  return (
                    <Pressable
                      key={tb.id}
                      testID={`editor-table-${tb.id}`}
                      accessibilityRole="button"
                      accessibilityState={{ selected: isSel }}
                      accessibilityLabel={`Mesa ${tb.number}`}
                      onPress={() => setSelected(isSel ? null : tb.id)}
                      onLongPress={() => router.push({ pathname: '/tables/[id]/edit', params: { id: String(tb.id) } })}
                      style={{
                        position: 'absolute',
                        left: pos.x * scale,
                        top: pos.y * scale,
                        width: Math.max(44, BOX * scale),
                        height: Math.max(44, BOX * scale),
                        borderRadius: t.radius.md,
                        borderWidth: isSel ? 3 : 1,
                        borderColor: isSel ? t.colors.primary : t.colors.border,
                        backgroundColor: positions[tb.id] ? t.colors.infoBg : t.colors.surfaceAlt,
                        alignItems: 'center',
                        justifyContent: 'center',
                      }}
                    >
                      <Surface>
                        <Text variant="label" numberOfLines={2} align="center">
                          {tb.number}
                        </Text>
                      </Surface>
                    </Pressable>
                  );
                })}
              </Pressable>
              {l.tables.length === 0 ? <EmptyState title="Sector sin mesas" message="Agregá la primera mesa." /> : null}
              <View style={{ flexDirection: 'row', gap: t.spacing.sm, flexWrap: 'wrap' }}>
                <Button label="Guardar plano" icon="save-outline" disabled={!dirty} loading={save.isPending} onPress={() => save.mutate(undefined)} testID="layout-save" />
                <Button
                  label="Nueva mesa"
                  icon="add"
                  variant="secondary"
                  onPress={() => router.push({ pathname: '/tables/[id]/edit', params: { id: 'new', sectorId: effectiveSector ? String(effectiveSector) : '' } })}
                />
                {dirty ? <Button label="Descartar cambios" variant="ghost" onPress={() => setPositions({})} /> : null}
              </View>
              <Text variant="caption" tone="muted">
                Mantené presionada una mesa para editar su número, capacidad o eliminarla.
              </Text>
            </>
          );
        }}
      </QueryView>
    </ScrollView>
  );
}
