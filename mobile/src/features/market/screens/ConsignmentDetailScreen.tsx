import { useLocalSearchParams } from 'expo-router';
import { useState } from 'react';
import { Alert, RefreshControl, ScrollView, View } from 'react-native';

import { formatCents } from '@/core/format/money';
import { FeatureScreen } from '@/features/access/NoAccess';
import { isApiError } from '@/services/api/errors';
import { useIdempotencyKey } from '@/services/api/idempotency';
import { useApiMutation } from '@/services/query/useApiMutation';
import { Badge, BottomSheet, Button, Card, Input, ListRow, PriceDisplay, QueryView, Select, Text, useTheme } from '@/ui';

import { type ConsignmentDetail, fmtDate, fmtQty, isIsoDate, marketApi, parseQty, todayIso } from '../api';
import { mk, useConsignment } from '../hooks';

export const SETTLE_METHODS = ['Efectivo', 'Transferencia', 'Mercado Pago', 'Otro'];

/** Detalle de una consignación: ítems (con devolución), liquidaciones y liquidar lo adeudado. */
export function ConsignmentDetailScreen() {
  return (
    <FeatureScreen feature="market">
      <Detail />
    </FeatureScreen>
  );
}

type ReturnTarget = ConsignmentDetail['items'][number];

function Detail() {
  const t = useTheme();
  const id = Number(useLocalSearchParams<{ id: string }>().id);
  const query = useConsignment(id);
  const [returning, setReturning] = useState<ReturnTarget | null>(null);
  const [settling, setSettling] = useState(false);

  return (
    <ScrollView
      style={{ backgroundColor: t.colors.background }}
      contentContainerStyle={{ padding: t.spacing.lg, gap: t.spacing.md, maxWidth: 900, width: '100%', alignSelf: 'center' }}
      refreshControl={<RefreshControl refreshing={query.isRefetching} onRefresh={() => void query.refetch()} />}
    >
      <QueryView query={query} loadingLabel="Cargando consignación…">
        {(c) => (
          <>
            <View style={{ gap: t.spacing.xs }}>
              <Text variant="title">{c.entrepreneur?.business_name ?? `Consignación #${c.id}`}</Text>
              <Text tone="muted">
                Recibida el {fmtDate(c.received_on)} · comisión {fmtQty(c.commission_percent)}%
              </Text>
              <Badge label={c.status === 'CERRADA' ? 'Cerrada' : 'Abierta'} tone={c.status === 'CERRADA' ? 'neutral' : 'info'} />
              {c.notes ? <Text>{c.notes}</Text> : null}
            </View>

            <Card>
              <Text variant="label">Saldo</Text>
              <Row label="Vendido" cents={c.balance.gross_cents} />
              <Row label={`Comisión (${fmtQty(c.commission_percent)}%)`} cents={-c.balance.commission_cents} />
              <Row label="Neto para el emprendedor" cents={c.balance.net_cents} />
              <Row label="Ya pagado" cents={c.balance.paid_cents} />
              <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' }}>
                <Text variant="subtitle">Adeudado</Text>
                <PriceDisplay cents={c.balance.owed_cents} variant="subtitle" />
              </View>
              {c.can.settle && c.balance.owed_cents > 0 ? (
                <Button label={`Liquidar ${formatCents(c.balance.owed_cents)}`} icon="cash-outline" fullWidth onPress={() => setSettling(true)} testID="consignment-settle" />
              ) : null}
            </Card>

            <Text variant="subtitle">Productos</Text>
            {c.items.map((i) => (
              <Card key={i.id} testID={`consignment-item-${i.id}`}>
                <View style={{ flexDirection: 'row', justifyContent: 'space-between', gap: t.spacing.sm }}>
                  <Text variant="body" style={{ fontWeight: '600', flex: 1 }}>
                    {i.product?.name ?? `Producto #${i.id}`}
                  </Text>
                  <PriceDisplay cents={i.unit_price_cents} />
                </View>
                <Text variant="caption" tone="muted">
                  Entregado {fmtQty(i.qty_delivered)} · vendido {fmtQty(i.qty_sold)} · devuelto {fmtQty(i.qty_returned)} · en salón {fmtQty(i.pending)}
                  {i.product?.unit ? ` ${i.product.unit}` : ''}
                </Text>
                <Text variant="caption">Vendido: {formatCents(i.sold_cents)}</Text>
                {c.can.update && c.status !== 'CERRADA' && i.pending > 0 ? (
                  <Button label="Registrar devolución" icon="return-down-back-outline" variant="secondary" onPress={() => setReturning(i)} testID={`consignment-return-${i.id}`} />
                ) : null}
              </Card>
            ))}

            <Text variant="subtitle">Liquidaciones</Text>
            {c.settlements.length ? (
              <Card>
                {c.settlements.map((s) => (
                  <ListRow
                    key={s.id}
                    title={`${fmtDate(s.paid_on)} · ${formatCents(s.paid_cents)}`}
                    subtitle={[`Vendido ${formatCents(s.gross_cents)}`, `comisión ${formatCents(s.commission_cents)}`, s.method, s.note].filter(Boolean).join(' · ')}
                  />
                ))}
              </Card>
            ) : (
              <Text tone="muted">Todavía no hay liquidaciones.</Text>
            )}

            {returning ? <ReturnSheet consignmentId={c.id} item={returning} onClose={() => setReturning(null)} /> : null}
            {settling ? <SettleSheet c={c} onClose={() => setSettling(false)} /> : null}
          </>
        )}
      </QueryView>
    </ScrollView>
  );
}

function Row({ label, cents }: { label: string; cents: number }) {
  return (
    <View style={{ flexDirection: 'row', justifyContent: 'space-between' }}>
      <Text tone="muted">{label}</Text>
      <PriceDisplay cents={cents} />
    </View>
  );
}

function ReturnSheet({ consignmentId, item, onClose }: { consignmentId: number; item: ReturnTarget; onClose: () => void }) {
  const keys = useIdempotencyKey();
  const [qty, setQty] = useState('');
  const [note, setNote] = useState('');
  const quantity = parseQty(qty);
  const invalid = quantity === null || quantity <= 0 ? 'Indicá una cantidad mayor a cero.' : quantity > item.pending ? `Como máximo ${fmtQty(item.pending)}.` : undefined;
  const save = useApiMutation(
    (v: { quantity: number; note: string }) => marketApi.returnItem(consignmentId, item.id, v, keys.keyFor({ c: consignmentId, i: item.id, ...v })),
    {
      invalidate: [mk.all],
      success: 'Devolución registrada',
      onSuccess: () => {
        keys.reset();
        onClose();
      },
    },
  );
  return (
    <BottomSheet visible onClose={onClose} title={`Devolver ${item.product?.name ?? ''}`}>
      <View style={{ gap: 12 }}>
        <Text tone="muted">En salón: {fmtQty(item.pending)}</Text>
        <Input label="Cantidad a devolver" value={qty} onChangeText={setQty} keyboardType="decimal-pad" error={qty ? invalid : undefined} testID="return-qty" />
        <Input label="Nota (opcional)" value={note} onChangeText={setNote} maxLength={255} />
        <Button label="Registrar devolución" fullWidth disabled={!!invalid} loading={save.isPending} onPress={() => save.mutate({ quantity: quantity ?? 0, note })} testID="return-save" />
      </View>
    </BottomSheet>
  );
}

function SettleSheet({ c, onClose }: { c: ConsignmentDetail; onClose: () => void }) {
  const keys = useIdempotencyKey();
  const [paidOn, setPaidOn] = useState(todayIso());
  const [method, setMethod] = useState<string>('Efectivo');
  const [note, setNote] = useState('');
  const save = useApiMutation(
    (v: { paid_on: string; method: string; note: string }) => marketApi.settle(c.id, v, keys.keyFor({ c: c.id, ...v })),
    {
      invalidate: [mk.all],
      success: 'Liquidación registrada',
      toastErrors: true,
      onSuccess: () => {
        keys.reset();
        onClose();
      },
    },
  );
  const dateError = isIsoDate(paidOn) ? undefined : 'Usá el formato AAAA-MM-DD.';
  const fieldError = isApiError(save.error) ? (save.error.fieldError('settlement') ?? save.error.fieldError('paid_on')) : undefined;
  return (
    <BottomSheet visible onClose={onClose} title="Liquidar consignación">
      <View style={{ gap: 12 }}>
        <Text>
          Se paga a {c.entrepreneur?.business_name ?? 'el emprendedor'} lo vendido menos la comisión:
        </Text>
        <PriceDisplay cents={c.balance.owed_cents} variant="title" />
        <Input label="Fecha de pago (AAAA-MM-DD)" value={paidOn} onChangeText={setPaidOn} error={dateError ?? fieldError} testID="settle-date" />
        <Select label="Medio de pago" value={method} options={SETTLE_METHODS.map((m) => ({ value: m, label: m }))} onChange={setMethod} />
        <Input label="Nota (opcional)" value={note} onChangeText={setNote} maxLength={255} />
        <Button
          label="Liquidar"
          icon="cash-outline"
          fullWidth
          disabled={!!dateError}
          loading={save.isPending}
          testID="settle-confirm"
          onPress={() =>
            Alert.alert(
              'Confirmar liquidación',
              `Se registra el pago de ${formatCents(c.balance.owed_cents)} a ${c.entrepreneur?.business_name ?? 'el emprendedor'}. No se puede deshacer desde la app.`,
              [
                { text: 'Cancelar', style: 'cancel' },
                { text: 'Liquidar', onPress: () => save.mutate({ paid_on: paidOn.trim(), method, note }) },
              ],
            )
          }
        />
      </View>
    </BottomSheet>
  );
}
