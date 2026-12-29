import { useRouter } from 'expo-router';
import { useState } from 'react';
import { FlatList, RefreshControl, View } from 'react-native';

import { usePermission } from '@/features/access/useCapabilities';
import { canTakeOrders } from '@/features/auth/roles';
import { useSessionStore } from '@/features/auth/store/sessionStore';
import { Button, ChipGroup, EmptyState, QueryView, useIsTablet, useTheme } from '@/ui';

import type { OrderStatus } from '../api';
import { OrderCard } from '../components/OrderCard';
import { useOrderActions, useOrders } from '../hooks';

const FILTERS: { value: OrderStatus | null; label: string }[] = [
  { value: null, label: 'Todos' },
  { value: 'ABIERTO', label: 'Abiertos' },
  { value: 'ENVIADO', label: 'Enviados' },
  { value: 'EN_PREPARACION', label: 'En preparación' },
  { value: 'LISTO', label: 'Listos' },
  { value: 'ENTREGADO', label: 'Entregados' },
  { value: 'CERRADO', label: 'Cerrados' },
  { value: 'CANCELADO', label: 'Anulados' },
];

export function OrdersScreen() {
  const t = useTheme();
  const router = useRouter();
  const isTablet = useIsTablet();
  const canWrite = usePermission('orders.write');
  const canTake = canTakeOrders(useSessionStore((s) => s.user?.role));
  const [status, setStatus] = useState<OrderStatus | null>(null);
  const orders = useOrders(status);
  const columns = isTablet ? 2 : 1;

  return (
    <View style={{ flex: 1, backgroundColor: t.colors.background, padding: isTablet ? t.spacing.xl : t.spacing.md }}>
      <QueryView query={orders} loadingLabel="Cargando pedidos…">
        {({ data }) => (
          <FlatList
            key={columns}
            data={data}
            numColumns={columns}
            keyExtractor={(o) => String(o.id)}
            columnWrapperStyle={columns > 1 ? { gap: t.spacing.sm } : undefined}
            contentContainerStyle={{ gap: t.spacing.sm, paddingBottom: 96 }}
            refreshControl={<RefreshControl refreshing={orders.isRefetching} onRefresh={() => void orders.refetch()} />}
            ListHeaderComponent={<ChipGroup testIDPrefix="orders-filter" value={status} onChange={setStatus} options={FILTERS} />}
            ListEmptyComponent={<EmptyState title="No hay pedidos" message={status ? 'Ninguno en este estado.' : 'Todavía no se cargaron pedidos.'} icon="receipt-outline" />}
            renderItem={({ item }) => (
              <View style={{ flex: 1 }}>
                <OrderCard
                  order={item}
                  onPress={() => router.push({ pathname: '/orders/[id]', params: { id: String(item.id) } })}
                  footer={canWrite && item.status === 'ABIERTO' ? <SendButton orderId={item.id} /> : null}
                />
              </View>
            )}
          />
        )}
      </QueryView>
      {canWrite && canTake ? (
        <View style={{ position: 'absolute', right: t.spacing.lg, bottom: t.spacing.lg }}>
          <Button testID="orders-new" label="Nuevo pedido" icon="add" onPress={() => router.push('/orders/new')} />
        </View>
      ) : null}
    </View>
  );
}

function SendButton({ orderId }: { orderId: number }) {
  const { sendToKitchen } = useOrderActions(orderId);
  return <Button label="Enviar a cocina" icon="flame-outline" variant="secondary" loading={sendToKitchen.isPending} onPress={() => sendToKitchen.mutate(undefined)} />;
}
