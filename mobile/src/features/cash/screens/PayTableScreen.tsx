import { useQueryClient } from '@tanstack/react-query';
import { Stack, useLocalSearchParams, useRouter } from 'expo-router';
import { useState } from 'react';
import { ScrollView, View } from 'react-native';

import { formatCents } from '@/core/format/money';
import { useBackendFeature, usePermission } from '@/features/access/useCapabilities';
import { useDiscountTypes } from '@/features/catalog/hooks';
import { CuentaView } from '@/features/tables/components/CuentaView';
import { useCuenta, useTableActions } from '@/features/tables/hooks';
import { useIdempotencyKey } from '@/services/api/idempotency';
import { qk } from '@/services/query/keys';
import { errorMessage } from '@/services/query/useApiMutation';
import { Button, Card, ConfirmDialog, EmptyState, Select, Text, useIsTablet, useTheme, useToast } from '@/ui';

import { cashApi, type PaymentInput, paymentPlan } from '../api';
import { PaymentEditor } from '../components/PaymentEditor';
import { useCashSummary, usePaymentMethods } from '../hooks';

/** Cobro de mesa: cuenta consolidada, descuento opcional, pagos divididos y vuelto (`POST tables/{id}/pay`). */
export function PayTableScreen() {
  const t = useTheme();
  const router = useRouter();
  const toast = useToast();
  const isTablet = useIsTablet();
  const queryClient = useQueryClient();
  const tableId = Number(useLocalSearchParams<{ tableId: string }>().tableId);
  const cuenta = useCuenta(tableId);
  const methods = usePaymentMethods();
  const summary = useCashSummary(null);
  const canDiscount = usePermission(['catalog.read', 'tables.pay']);
  const canPrint = useBackendFeature('print');
  const discounts = useDiscountTypes(canDiscount);
  const { printCuenta } = useTableActions();
  const [discountId, setDiscountId] = useState<number>(0);
  const [payments, setPayments] = useState<PaymentInput[] | null>(null);
  const [confirm, setConfirm] = useState(false);
  const [busy, setBusy] = useState(false);
  const key = useIdempotencyKey();

  const c = cuenta.data;
  const pct = discountId ? (discounts.data?.find((d) => d.id === discountId)?.percentage ?? 0) : 0;
  // Con descuento elegido, el total es estimado (el backend lo aplica sobre el subtotal).
  const total = c ? (discountId ? Math.max(0, Math.round(c.subtotal * (1 - pct / 100))) : c.total) : 0;
  const list = payments ?? [{ method: 'EFECTIVO', amount: total }];
  const plan = paymentPlan(total, list);
  const noCash = summary.data && !summary.data.session && summary.data.open_sessions.length === 0;

  async function pay() {
    setBusy(true);
    try {
      const payload = { tableId, list, discountId };
      const res = await cashApi.payTable(tableId, list, discountId || null, key.keyFor(payload));
      key.reset();
      await Promise.all([qk.tables, qk.orders, qk.cash, qk.kitchen].map((queryKey) => queryClient.invalidateQueries({ queryKey })));
      const change = res.data.change ?? 0;
      toast.show(change ? `Mesa cobrada. Vuelto: ${formatCents(change)}` : 'Mesa cobrada', 'success');
      router.dismissTo('/tables');
    } catch (e) {
      // "No hay pedidos activos" tras un reintento = ya se había cobrado.
      await queryClient.invalidateQueries({ queryKey: qk.tables });
      toast.show(errorMessage(e), 'danger');
    } finally {
      setBusy(false);
      setConfirm(false);
    }
  }

  return (
    <>
      <Stack.Screen options={{ title: 'Cobrar mesa' }} />
      <ScrollView style={{ backgroundColor: t.colors.background }} contentContainerStyle={{ padding: isTablet ? t.spacing.xl : t.spacing.lg, gap: t.spacing.lg, maxWidth: 1000, width: '100%', alignSelf: 'center' }}>
        {noCash ? (
          <EmptyState title="No hay caja abierta" message="Abrí la caja para poder cobrar." icon="wallet-outline" actionLabel="Ir a caja" onAction={() => router.push('/cash')} />
        ) : (
          <View style={{ flexDirection: isTablet ? 'row' : 'column', gap: t.spacing.lg }}>
            <Card style={{ flex: 1 }}>
              <Text variant="subtitle">Cuenta{c ? ` · Mesa ${c.table.number}` : ''}</Text>
              <CuentaView tableId={tableId} onPrint={canPrint ? () => printCuenta.mutate(tableId) : undefined} printing={printCuenta.isPending} />
            </Card>
            <View style={{ flex: 1, gap: t.spacing.md }}>
              {canDiscount && discounts.data?.length ? (
                <Select
                  label="Descuento al cobrar"
                  value={discountId}
                  options={[{ value: 0, label: 'Sin descuento' }, ...discounts.data.filter((d) => d.isActive).map((d) => ({ value: d.id, label: `${d.name} (${d.percentage}%)` }))]}
                  onChange={(v) => {
                    setDiscountId(v);
                    setPayments(null);
                  }}
                />
              ) : null}
              {c && c.total === 0 && !c.items.length ? <Text tone="muted">La mesa no tiene consumos para cobrar.</Text> : null}
              <PaymentEditor total={total} methods={methods.data ?? []} payments={list} onChange={setPayments} />
              {discountId ? <Text variant="caption" tone="muted">El total con descuento lo confirma el sistema al cobrar.</Text> : null}
              <Button testID="pay-confirm" label="Cobrar" icon="cash-outline" fullWidth disabled={!!plan.error || !c || busy || total === 0} loading={busy} onPress={() => setConfirm(true)} />
            </View>
          </View>
        )}
        <ConfirmDialog
          visible={confirm}
          title="Confirmar cobro"
          message={`Total ${formatCents(total)}${plan.change ? ` · Vuelto ${formatCents(plan.change)}` : ''}. La mesa se cierra y queda libre.`}
          confirmLabel="Cobrar"
          loading={busy}
          onCancel={() => setConfirm(false)}
          onConfirm={() => void pay()}
        />
      </ScrollView>
    </>
  );
}
