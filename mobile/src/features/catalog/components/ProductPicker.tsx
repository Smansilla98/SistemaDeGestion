import { Ionicons } from '@expo/vector-icons';
import { useMemo, useState } from 'react';
import { FlatList, Pressable, View } from 'react-native';

import { Badge, ChipGroup, EmptyState, PriceDisplay, QueryView, SearchBar, Text, useTheme, Surface } from '@/ui';

import { normalizeSearch, type SellableOption } from '../api';
import { useSellable } from '../hooks';

/**
 * Buscador de productos para cargar pedidos: búsqueda sin acentos, filtro por categoría,
 * variantes como filas propias ("Pizza · Napolitana") y productos sin stock deshabilitados.
 */
export function ProductPicker({
  onPick,
  quantities,
  header,
}: {
  onPick: (option: SellableOption) => void;
  /** Cantidad ya cargada por opción (para mostrar "× 2"). */
  quantities?: Record<string, number>;
  header?: React.ReactNode;
}) {
  const t = useTheme();
  const { options, categories, query } = useSellable();
  const [search, setSearch] = useState('');
  const [category, setCategory] = useState<number | null>(null);

  const filtered = useMemo(() => {
    const q = normalizeSearch(search);
    return (options ?? []).filter((o) => (category == null || o.product.categoryId === category) && (!q || normalizeSearch(o.name).includes(q)));
  }, [options, search, category]);

  return (
    <QueryView query={query} loadingLabel="Cargando productos…">
      {() => (
        <FlatList
          data={filtered}
          keyExtractor={(o) => o.key}
          keyboardShouldPersistTaps="handled"
          contentContainerStyle={{ gap: t.spacing.xs, paddingBottom: 120 }}
          ListHeaderComponent={
            <View style={{ gap: t.spacing.sm, paddingBottom: t.spacing.sm }}>
              {header}
              <SearchBar value={search} onChangeText={setSearch} placeholder="Buscar producto o sabor" accessibilityLabel="Buscar producto" />
              {categories.length > 1 ? (
                <ChipGroup testIDPrefix="category" value={category} onChange={setCategory} options={[{ value: null, label: 'Todo' }, ...categories.map((c) => ({ value: c.id as number | null, label: c.name }))]} />
              ) : null}
            </View>
          }
          ListEmptyComponent={<EmptyState title="Sin resultados" message="Probá con otra búsqueda o categoría." icon="search-outline" />}
          renderItem={({ item }) => {
            const qty = quantities?.[item.key] ?? 0;
            return (
              <Pressable
                testID={`pick-${item.key}`}
                accessibilityRole="button"
                accessibilityLabel={`${item.name}${item.outOfStock ? ', sin stock' : ''}${qty ? `, ${qty} en el pedido` : ''}`}
                accessibilityHint={item.outOfStock ? undefined : 'Suma uno al pedido'}
                disabled={item.outOfStock}
                onPress={() => onPick(item)}
                style={({ pressed }) => ({
                  flexDirection: 'row',
                  alignItems: 'center',
                  gap: t.spacing.md,
                  minHeight: 56,
                  paddingHorizontal: t.spacing.md,
                  borderRadius: t.radius.md,
                  backgroundColor: qty ? t.colors.infoBg : t.colors.surface,
                  borderWidth: 1,
                  borderColor: t.colors.border,
                  opacity: item.outOfStock ? 0.5 : pressed ? 0.8 : 1,
                })}
              >
                <Surface>
                <View style={{ flex: 1 }}>
                  <Text style={{ fontWeight: '600' }}>{item.name}</Text>
                  {item.outOfStock ? <Badge label="Sin stock" tone="danger" /> : null}
                </View>
                {qty ? <Text variant="label" tone="primary">× {qty}</Text> : null}
                <PriceDisplay cents={item.price} />
                <Ionicons name="add-circle" size={28} color={item.outOfStock ? t.colors.textMuted : t.colors.primary} />
                </Surface>
              </Pressable>
            );
          }}
        />
      )}
    </QueryView>
  );
}
