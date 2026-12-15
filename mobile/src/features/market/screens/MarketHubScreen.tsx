import { Ionicons } from '@expo/vector-icons';
import { type Href, useRouter } from 'expo-router';
import type { ComponentProps } from 'react';
import { View } from 'react-native';

import { formatCents } from '@/core/format/money';
import { FeatureScreen } from '@/features/access/NoAccess';
import { Card, Screen, Text, useTheme } from '@/ui';

import { useConsignments } from '../hooks';

type Entry = { title: string; detail: string; icon: ComponentProps<typeof Ionicons>['name']; href: Href; testID: string };

/** Entrada al mercado: consignaciones (con lo adeudado), productos y stock, ciclos de pedido y emprendedores. */
export function MarketHubScreen() {
  return (
    <FeatureScreen feature="market">
      <Hub />
    </FeatureScreen>
  );
}

function Hub() {
  const t = useTheme();
  const router = useRouter();
  const open = useConsignments('ABIERTA');
  const owed = open.data?.total_owed_cents ?? null;
  const entries: Entry[] = [
    {
      title: 'Consignaciones',
      detail: owed === null ? 'Mercadería en consignación y liquidaciones.' : `${open.data?.consignments.length ?? 0} abiertas · se adeuda ${formatCents(owed)}`,
      icon: 'swap-horizontal-outline',
      href: '/market/consignments',
      testID: 'market-consignments',
    },
    { title: 'Productos y stock', detail: 'Precios, existencias y movimientos.', icon: 'cube-outline', href: '/market/products', testID: 'market-products' },
    { title: 'Ciclos de pedido', detail: 'Pedidos por ciclo, consolidado y entregas.', icon: 'repeat-outline', href: '/market/cycles', testID: 'market-cycles' },
    { title: 'Emprendedores', detail: 'Fichas, marca y grupos.', icon: 'storefront-outline', href: '/market/entrepreneurs', testID: 'market-entrepreneurs' },
  ];
  return (
    <Screen>
      {entries.map((e) => (
        <Card key={e.testID} testID={e.testID} onPress={() => router.push(e.href)} accessibilityLabel={`${e.title}. ${e.detail}`}>
          <View style={{ flexDirection: 'row', alignItems: 'center', gap: t.spacing.md }}>
            <Ionicons name={e.icon} size={28} color={t.colors.primary} />
            <View style={{ flex: 1 }}>
              <Text variant="subtitle">{e.title}</Text>
              <Text tone="muted">{e.detail}</Text>
            </View>
            <Ionicons name="chevron-forward" size={20} color={t.colors.textMuted} />
          </View>
        </Card>
      ))}
    </Screen>
  );
}
