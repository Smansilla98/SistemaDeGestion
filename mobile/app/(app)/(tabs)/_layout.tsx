import { useQuery } from '@tanstack/react-query';
import { usePathname } from 'expo-router';
import { Tabs } from 'expo-router/js-tabs';
import { useMemo, useState } from 'react';

import { useEnabledFeatures, useFeature } from '@/features/access/useCapabilities';
import { dashboardApi, lowStockCount } from '@/features/dashboard/api';
import { AppHeader } from '@/features/navigation/AppHeader';
import { ModuleSearch } from '@/features/navigation/ModuleSearch';
import { drawerGroups, visibleTabs } from '@/features/navigation/navConfig';
import { SideDrawer } from '@/features/navigation/SideDrawer';
import { TabBar } from '@/features/navigation/TabBar';
import { useOpenOrders } from '@/features/orders/hooks';
import { openOrders } from '@/features/orders/selectors';
import { useTables } from '@/features/tables/hooks';
import { Backdrop, Surface } from '@/ui';

/** Pestañas principales, menú lateral y buscador. Solo se muestra lo que el rol y la licencia permiten. */
export default function TabsLayout() {
  const pathname = usePathname();
  const features = useEnabledFeatures();
  const tabs = useMemo(() => visibleTabs(features), [features]);
  const groups = useMemo(() => drawerGroups(features), [features]);
  const [menuOpen, setMenuOpen] = useState(false);
  const [searchOpen, setSearchOpen] = useState(false);

  // Conteos: mismos datos (y caché) que las pantallas de Mesas, Pedidos e Inicio.
  const orders = useOpenOrders(useFeature('orders'));
  const tables = useTables(null, 'number', useFeature('tables'));
  const dashboard = useQuery({ queryKey: ['dashboard'], queryFn: dashboardApi.show, enabled: useFeature('dashboard') });
  const openCount = orders.data ? openOrders(orders.data.data).length : 0;
  const freeTables = (tables.data ?? []).filter((x) => x.status === 'LIBRE').length;

  return (
    // Encabezado, barra y menú son superficies propias; el degradé va solo detrás de cada pantalla.
    <Surface>
      <Tabs
        tabBar={(props) => (
          <TabBar
            {...props}
            tabs={tabs}
            badges={{ tables: { count: freeTables, tone: 'teal', label: 'libres' }, orders: { count: openCount, tone: 'amber', label: 'en curso' } }}
            onMore={() => setMenuOpen(true)}
          />
        )}
        screenLayout={({ children }) => <Backdrop>{children}</Backdrop>}
        screenOptions={{ header: ({ options }) => <AppHeader title={options.title ?? ''} onMenu={() => setMenuOpen(true)} onSearch={() => setSearchOpen(true)} /> }}
      >
        <Tabs.Screen name="index" options={{ title: 'Página Principal' }} />
        <Tabs.Screen name="tables" options={{ title: 'Mesas' }} />
        <Tabs.Screen name="orders" options={{ title: 'Pedidos' }} />
        <Tabs.Screen name="cash" options={{ title: 'Caja' }} />
      </Tabs>
      <SideDrawer visible={menuOpen} onClose={() => setMenuOpen(false)} groups={groups} badges={{ tables: freeTables, orders: openCount, stock: lowStockCount(dashboard.data) }} current={pathname} />
      <ModuleSearch visible={searchOpen} onClose={() => setSearchOpen(false)} groups={groups} />
    </Surface>
  );
}
