import { useRouter } from 'expo-router';
import { useState } from 'react';
import { View } from 'react-native';

import { getEnv } from '@/core/config/env';
import { useFeature, usePermission } from '@/features/access/useCapabilities';
import { OrderPaySheet } from '@/features/cash/components/OrderPaySheet';
import { BottomSheet, Button, QueryView, Text, useTheme } from '@/ui';

import { type Order, orderIsClosed } from '../api';
import { useOrder, useOrderActions } from '../hooks';

/**
 * Acciones rápidas de un pedido abierto (Inicio y Pedidos): comanda + cobrar.
 * Mismas reglas que el detalle del pedido: con mesa se cobra la mesa (`tables.pay`), sin mesa se
 * registra el pago del pedido (`cash.write`); en ambos casos el módulo de caja tiene que estar habilitado.
 */
export function OrderQuickActions({ order, comanda = 'view' }: { order: Order; comanda?: 'view' | 'print' }) {
  const t = useTheme();
  const router = useRouter();
  const cashEnabled = useFeature('cash');
  const canPayTables = usePermission('tables.pay');
  const canCash = usePermission('cash.write');
  const canWrite = usePermission('orders.write');
  const [payOpen, setPayOpen] = useState(false);
  const { printKitchen, sendToKitchen } = useOrderActions(order.id);
  if (orderIsClosed(order.status)) return null;

  const canPrint = comanda === 'print' && !!order.sentAt && getEnv().brand.backendFeatures.includes('print');
  // Una comanda que todavía no salió no se imprime: primero se envía a cocina.
  const canSend = comanda === 'print' && canWrite && order.status === 'ABIERTO';
  const payable = cashEnabled && (order.tableId ? canPayTables : canCash);
  const view = () => router.push({ pathname: '/orders/[id]', params: { id: String(order.id) } });
  const pay = () => {
    if (order.tableId) router.push({ pathname: '/cash/pay/[tableId]', params: { tableId: String(order.tableId) } });
    else setPayOpen(true);
  };

  return (
    <View style={{ flexDirection: 'row', gap: t.spacing.sm }}>
      {canSend ? (
        <Button
          label="Enviar a cocina"
          variant="secondary"
          style={{ flex: 1 }}
          loading={sendToKitchen.isPending}
          onPress={() => sendToKitchen.mutate(undefined)}
          testID={`order-${order.id}-send`}
        />
      ) : canPrint ? (
        <Button
          label="Imprimir comanda"
          variant="secondary"
          style={{ flex: 1 }}
          loading={printKitchen.isPending}
          onPress={() => printKitchen.mutate(undefined)}
          testID={`order-${order.id}-print`}
        />
      ) : (
        <Button label="Ver comanda" variant="secondary" style={{ flex: 1 }} onPress={view} testID={`order-${order.id}-view`} />
      )}
      {payable ? <Button label="Cobrar" style={{ flex: 1 }} onPress={pay} testID={`order-${order.id}-pay`} /> : null}
      {payable && !order.tableId && payOpen ? <PayWithBalance orderId={order.id} onClose={() => setPayOpen(false)} /> : null}
    </View>
  );
}

/** El listado no trae lo ya pagado: se pide el pedido al abrir, para no volver a cobrar un pago parcial. */
function PayWithBalance({ orderId, onClose }: { orderId: number; onClose: () => void }) {
  const query = useOrder(orderId);
  // Sólo con el dato recién pedido: el guardado puede ser anterior a un pago hecho en otra caja.
  if (query.data && query.isFetchedAfterMount) {
    return <OrderPaySheet orderId={orderId} total={query.data.total} paid={query.data.paid} visible onClose={onClose} />;
  }
  return (
    <BottomSheet visible onClose={onClose} title="Cobrar pedido">
      <QueryView query={query} loadingLabel="Buscando el saldo…">
        {() => <Text tone="muted">Buscando el saldo…</Text>}
      </QueryView>
    </BottomSheet>
  );
}
