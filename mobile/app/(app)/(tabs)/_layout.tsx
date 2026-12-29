import { Tabs } from 'expo-router/js-tabs';
import { useMemo, useState } from 'react';

import { useEnabledFeatures, useFeature } from '@/features/access/useCapabilities';
import { AppHeader } from '@/features/navigation/AppHeader';
import { MoreSheet } from '@/features/navigation/MoreSheet';
import { moreGroups, visibleTabs } from '@/features/navigation/navConfig';
import { TabBar } from '@/features/navigation/TabBar';
import { useOrders } from '@/features/orders/hooks';
import { openOrders } from '@/features/orders/selectors';
import { useTheme } from '@/ui';

/**
 * Pestañas principales (Inicio, Mesas, Pedidos, Caja) + hoja "Más".
 * Las pestañas sin permiso/licencia no se muestran; el resto de los módulos va en "Más".
 */
export default function TabsLayout() {
  const t = useTheme();
  const features = useEnabledFeatures();
  const tabs = useMemo(() => visibleTabs(features), [features]);
  const groups = useMemo(() => moreGroups(features), [features]);
  const [moreOpen, setMoreOpen] = useState(false);

  // Badge de Pedidos: mismos datos (y caché) que la pestaña Pedidos.
  const hasOrders = useFeature('orders');
  const orders = useOrders(null, hasOrders);
  const openCount = orders.data ? openOrders(orders.data.data).length : 0;

  return (
    <>
      <Tabs
        tabBar={(props) => <TabBar {...props} tabs={tabs} badges={{ orders: openCount }} moreOpen={moreOpen} onMore={() => setMoreOpen(true)} />}
        screenOptions={{ header: () => <AppHeader />, sceneStyle: { backgroundColor: t.colors.background } }}
      >
        <Tabs.Screen name="index" options={{ title: 'Inicio' }} />
        <Tabs.Screen name="tables" options={{ title: 'Mesas' }} />
        <Tabs.Screen name="orders" options={{ title: 'Pedidos' }} />
        <Tabs.Screen name="cash" options={{ title: 'Caja' }} />
      </Tabs>
      <MoreSheet visible={moreOpen} onClose={() => setMoreOpen(false)} groups={groups} />
    </>
  );
}
