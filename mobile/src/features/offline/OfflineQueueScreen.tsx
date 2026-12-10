import { ScrollView, View } from 'react-native';

import { formatDateTime } from '@/core/format/dates';
import { useIsOnline } from '@/services/offline/network';
import type { QueueItem } from '@/services/offline/queue';
import { Badge, Button, Card, EmptyState, Text, useTheme } from '@/ui';

import { offlineQueue, useOfflineQueueState } from './offlineQueue';

function Row({ item, failed }: { item: QueueItem; failed: boolean }) {
  const t = useTheme();
  return (
    <Card>
      <View style={{ flexDirection: 'row', justifyContent: 'space-between', gap: t.spacing.sm }}>
        <Text variant="subtitle" style={{ flex: 1 }}>
          {item.label}
        </Text>
        <Badge label={failed ? 'Con error' : item.attempts ? `${item.attempts} intento(s)` : 'En cola'} tone={failed ? 'danger' : 'info'} />
      </View>
      <Text variant="caption" tone="muted">
        Desde {formatDateTime(new Date(item.createdAt).toISOString())}
      </Text>
      {item.lastError ? <Text variant="caption" tone={failed ? 'danger' : 'muted'}>{item.lastError}</Text> : null}
      <View style={{ flexDirection: 'row', gap: t.spacing.sm }}>
        {failed ? <Button label="Reintentar" icon="refresh-outline" variant="secondary" onPress={() => void offlineQueue.retryFailed(item.id).then(() => offlineQueue.flush(true))} /> : null}
        <Button label="Descartar" icon="trash-outline" variant="ghost" onPress={() => void offlineQueue.discard(item.id)} />
      </View>
    </Card>
  );
}

/** Envíos pendientes (se mandan solos al volver la red) y fallidos (revisar, reintentar o descartar). */
export function OfflineQueueScreen() {
  const t = useTheme();
  const online = useIsOnline();
  const { pending, failed } = useOfflineQueueState();
  return (
    <ScrollView style={{ backgroundColor: t.colors.background }} contentContainerStyle={{ padding: t.spacing.lg, gap: t.spacing.md, maxWidth: 900, width: '100%', alignSelf: 'center' }}>
      <Text tone="muted">
        {online ? 'Hay conexión.' : 'Sin conexión.'} Los pedidos y cambios de cocina hechos sin red se envían solos al volver, una sola vez (cada uno lleva su clave).
        Cobros y caja nunca se encolan.
      </Text>
      {pending.length === 0 && failed.length === 0 ? <EmptyState title="Nada pendiente" icon="checkmark-done-outline" /> : null}
      {pending.length ? (
        <>
          <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' }}>
            <Text variant="subtitle">Por enviar ({pending.length})</Text>
            <Button label="Enviar ahora" icon="cloud-upload-outline" disabled={!online} onPress={() => void offlineQueue.flush(true)} />
          </View>
          {pending.map((i) => (
            <Row key={i.id} item={i} failed={false} />
          ))}
        </>
      ) : null}
      {failed.length ? (
        <>
          <Text variant="subtitle">Con error ({failed.length})</Text>
          {failed.map((i) => (
            <Row key={i.id} item={i} failed />
          ))}
        </>
      ) : null}
    </ScrollView>
  );
}
