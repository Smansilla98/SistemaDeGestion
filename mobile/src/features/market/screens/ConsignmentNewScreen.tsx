import { useRouter } from 'expo-router';
import { useState } from 'react';
import { View } from 'react-native';

import { centsToInput } from '@/core/format/money';
import { FeatureScreen, NoAccess } from '@/features/access/NoAccess';
import { usePermission } from '@/features/access/useCapabilities';
import { isApiError } from '@/services/api/errors';
import { useIdempotencyKey } from '@/services/api/idempotency';
import { useApiMutation } from '@/services/query/useApiMutation';
import { Button, Card, EmptyState, Input, Loader, Screen, Select, Text, useTheme } from '@/ui';

import { type ConsignmentInput, isIsoDate, marketApi, parseQty, priceForApi, todayIso } from '../api';
import { mk, useEntrepreneur, useEntrepreneurs } from '../hooks';

/** Recibir mercadería en consignación: emprendedor, fecha, comisión y cantidades por producto (como la web). */
export function ConsignmentNewScreen() {
  const canCreate = usePermission('market.create');
  return <FeatureScreen feature="market">{canCreate ? <NewConsignment /> : <NoAccess />}</FeatureScreen>;
}

type Line = { qty: string; price: string };

function NewConsignment() {
  const t = useTheme();
  const router = useRouter();
  const keys = useIdempotencyKey();
  const ents = useEntrepreneurs();
  const [entId, setEntId] = useState<number | null>(null);
  const ent = useEntrepreneur(entId ?? 0, entId !== null);
  const [receivedOn, setReceivedOn] = useState(todayIso());
  const [commission, setCommission] = useState('30');
  const [notes, setNotes] = useState('');
  const [lines, setLines] = useState<Record<number, Line>>({});

  const products = (ent.data?.products ?? []).filter((p) => p.is_active);
  const setLine = (id: number, patch: Partial<Line>) => setLines((l) => ({ ...l, [id]: { qty: '', price: '', ...l[id], ...patch } }));

  const commissionNum = parseQty(commission);
  const errors = {
    received_on: isIsoDate(receivedOn) ? undefined : 'Usá el formato AAAA-MM-DD.',
    commission: commissionNum === null || commissionNum > 100 ? 'La comisión va de 0 a 100.' : undefined,
    lines: Object.fromEntries(
      Object.entries(lines).map(([id, l]) => [
        id,
        {
          qty: l.qty && parseQty(l.qty) === null ? 'Cantidad inválida.' : undefined,
          price: l.price && priceForApi(l.price) === null ? 'Precio inválido.' : undefined,
        },
      ]),
    ) as Record<string, { qty?: string; price?: string }>,
  };
  const items = Object.entries(lines)
    .map(([id, l]) => ({ market_product_id: Number(id), quantity: parseQty(l.qty) ?? 0, price: l.price ? (priceForApi(l.price) ?? undefined) : undefined }))
    .filter((i) => i.quantity > 0);
  const lineErrors = Object.values(errors.lines).some((e) => e.qty || e.price);
  const valid = entId !== null && !errors.received_on && !errors.commission && !lineErrors && items.length > 0;

  const save = useApiMutation((input: ConsignmentInput) => marketApi.createConsignment(input, keys.keyFor(input)), {
    invalidate: [mk.all],
    success: 'Consignación registrada y stock actualizado',
    toastErrors: true,
    onSuccess: (res) => {
      keys.reset();
      router.replace({ pathname: '/market/consignments/[id]', params: { id: String(res.data.id) } });
    },
  });
  const apiError = isApiError(save.error) ? (save.error.fieldError('items') ?? save.error.fieldError('entrepreneur_id')) : undefined;

  if (!ents.data) return ents.error ? <EmptyState title="No se pudieron cargar los emprendedores" actionLabel="Reintentar" onAction={() => void ents.refetch()} /> : <Loader fullScreen />;
  if (!ents.data.entrepreneurs.length) return <EmptyState icon="storefront-outline" title="No hay emprendedores" message="Primero cargá un emprendedor y sus productos." />;

  return (
    <Screen>
      <Select
        label="Emprendedor"
        value={entId}
        options={ents.data.entrepreneurs.filter((e) => e.is_active).map((e) => ({ value: e.id, label: e.business_name }))}
        onChange={(v) => {
          setEntId(v);
          setLines({});
        }}
        placeholder="Elegí el emprendedor"
      />
      {entId !== null ? (
        <>
          <Input label="Fecha de recepción (AAAA-MM-DD)" value={receivedOn} onChangeText={setReceivedOn} error={errors.received_on} testID="cons-date" />
          <Input label="Comisión del espacio (%)" value={commission} onChangeText={setCommission} keyboardType="decimal-pad" error={errors.commission} testID="cons-commission" />
          <Input label="Notas" value={notes} onChangeText={setNotes} maxLength={2000} />
          <Text variant="subtitle">Productos</Text>
          {!ent.data ? (
            <Loader />
          ) : products.length === 0 ? (
            <EmptyState icon="cube-outline" title="Sin productos activos" message="Este emprendedor no tiene productos activos. Cargalos en «Productos y stock»." />
          ) : (
            products.map((p) => (
              <Card key={p.id}>
                <Text style={{ fontWeight: '600' }}>
                  {p.name} <Text tone="muted">({p.unit})</Text>
                </Text>
                <View style={{ flexDirection: 'row', gap: t.spacing.sm }}>
                  <View style={{ flex: 1 }}>
                    <Input
                      label="Cantidad"
                      value={lines[p.id]?.qty ?? ''}
                      onChangeText={(v) => setLine(p.id, { qty: v })}
                      keyboardType="decimal-pad"
                      placeholder="0"
                      error={errors.lines[p.id]?.qty}
                      testID={`cons-qty-${p.id}`}
                    />
                  </View>
                  <View style={{ flex: 1 }}>
                    <Input
                      label="Precio de venta"
                      value={lines[p.id]?.price ?? ''}
                      onChangeText={(v) => setLine(p.id, { price: v })}
                      keyboardType="decimal-pad"
                      placeholder={centsToInput(p.price_cents)}
                      error={errors.lines[p.id]?.price}
                    />
                  </View>
                </View>
              </Card>
            ))
          )}
          {products.length > 0 && items.length === 0 ? <Text tone="muted">Cargá al menos un producto con cantidad.</Text> : null}
          {apiError ? <Text tone="danger">{apiError}</Text> : null}
          <Button
            label="Registrar consignación"
            icon="checkmark"
            fullWidth
            disabled={!valid}
            loading={save.isPending}
            testID="cons-save"
            onPress={() => {
              if (!valid || entId === null) return;
              save.mutate({ entrepreneur_id: entId, received_on: receivedOn.trim(), commission_percent: commissionNum ?? 0, notes, items });
            }}
          />
        </>
      ) : null}
    </Screen>
  );
}
