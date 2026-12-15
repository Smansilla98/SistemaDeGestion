import { useRouter } from 'expo-router';
import { useState } from 'react';
import { FlatList, RefreshControl, View } from 'react-native';

import { formatCents } from '@/core/format/money';
import { FeatureScreen } from '@/features/access/NoAccess';
import { Badge, Button, Card, ChipGroup, EmptyState, PriceDisplay, QueryView, Text, useTheme } from '@/ui';

import { type ConsignmentRow, fmtDate, fmtQty } from '../api';
import { useConsignments } from '../hooks';

/** Consignaciones abiertas o cerradas, con lo vendido y lo que se le adeuda a cada emprendedor. */
export function ConsignmentsScreen() {
  return (
    <FeatureScreen feature="market">
      <Consignments />
    </FeatureScreen>
  );
}

function Consignments() {
  const t = useTheme();
  const router = useRouter();
  const [status, setStatus] = useState<'ABIERTA' | 'CERRADA'>('ABIERTA');
  const query = useConsignments(status);
  const rows = query.data?.consignments ?? [];

  return (
    <View style={{ flex: 1, backgroundColor: t.colors.background, padding: t.spacing.md }}>
      <FlatList
        data={rows}
        keyExtractor={(c) => String(c.id)}
        contentContainerStyle={{ gap: t.spacing.sm, paddingBottom: 96, maxWidth: 900, width: '100%', alignSelf: 'center' }}
        refreshControl={<RefreshControl refreshing={query.isRefetching} onRefresh={() => void query.refetch()} />}
        ListHeaderComponent={
          <View style={{ gap: t.spacing.sm }}>
            <ChipGroup
              testIDPrefix="consignments-status"
              value={status}
              onChange={setStatus}
              options={[
                { value: 'ABIERTA', label: 'Abiertas' },
                { value: 'CERRADA', label: 'Cerradas' },
              ]}
            />
            {query.data && status === 'ABIERTA' ? (
              <Card accessibilityLabel={`Total adeudado ${formatCents(query.data.total_owed_cents)}`}>
                <Text tone="muted">Total adeudado a emprendedores</Text>
                <PriceDisplay cents={query.data.total_owed_cents} variant="title" />
              </Card>
            ) : null}
          </View>
        }
        ListEmptyComponent={
          <QueryView query={query}>
            {(d) => (
              <EmptyState
                icon="swap-horizontal-outline"
                title={status === 'ABIERTA' ? 'No hay consignaciones abiertas' : 'No hay consignaciones cerradas'}
                message={status === 'ABIERTA' && d.can.create ? 'Registrá la mercadería que deja un emprendedor con "Nueva consignación".' : undefined}
              />
            )}
          </QueryView>
        }
        renderItem={({ item }) => <ConsignmentCard c={item} onPress={() => router.push({ pathname: '/market/consignments/[id]', params: { id: String(item.id) } })} />}
      />
      {query.data?.can.create ? (
        <View style={{ position: 'absolute', right: t.spacing.lg, bottom: t.spacing.lg }}>
          <Button label="Nueva consignación" icon="add" onPress={() => router.push('/market/consignments/new')} testID="consignment-new" />
        </View>
      ) : null}
    </View>
  );
}

export function ConsignmentCard({ c, onPress }: { c: ConsignmentRow; onPress?: () => void }) {
  const t = useTheme();
  const b = c.balance;
  return (
    <Card testID={`consignment-${c.id}`} onPress={onPress} accessibilityLabel={`${c.entrepreneur?.business_name ?? 'Consignación'} del ${fmtDate(c.received_on)}`}>
      <View style={{ flexDirection: 'row', justifyContent: 'space-between', gap: t.spacing.sm }}>
        <Text variant="subtitle" style={{ flex: 1 }}>
          {c.entrepreneur?.business_name ?? `Consignación #${c.id}`}
        </Text>
        {b.owed_cents > 0 ? <Badge label={`Adeuda ${formatCents(b.owed_cents)}`} tone="warning" /> : <Badge label={c.status === 'CERRADA' ? 'Cerrada' : 'Al día'} tone="success" />}
      </View>
      <Text variant="caption" tone="muted">
        Recibida el {fmtDate(c.received_on)} · comisión {fmtQty(c.commission_percent)}%
      </Text>
      <Text variant="caption">
        Entregado {fmtQty(b.delivered)} · vendido {fmtQty(b.sold)} · devuelto {fmtQty(b.returned)} · en salón {fmtQty(b.pending_qty)}
      </Text>
      <Text variant="caption" tone="muted">
        Vendido {formatCents(b.gross_cents)} · comisión {formatCents(b.commission_cents)} · pagado {formatCents(b.paid_cents)}
      </Text>
    </Card>
  );
}
