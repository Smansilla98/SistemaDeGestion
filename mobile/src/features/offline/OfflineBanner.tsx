import { Ionicons } from '@expo/vector-icons';
import { useRouter } from 'expo-router';
import { Pressable } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { useIsOnline } from '@/services/offline/network';
import { Text, useTheme } from '@/ui';

import { useOfflineQueueState } from './offlineQueue';

/** Aviso fijo: sin conexión y/o envíos pendientes o fallidos de la cola offline. */
export function OfflineBanner() {
  const t = useTheme();
  const router = useRouter();
  const insets = useSafeAreaInsets();
  const online = useIsOnline();
  const { pending, failed } = useOfflineQueueState();
  if (online && pending.length === 0 && failed.length === 0) return null;
  const parts = [
    !online ? 'Sin conexión: se muestran los últimos datos guardados' : null,
    pending.length ? `${pending.length} por enviar` : null,
    failed.length ? `${failed.length} con error` : null,
  ].filter(Boolean);
  const tone = failed.length ? t.colors.danger : online ? t.colors.primary : t.colors.warning;
  return (
    <Pressable
      accessibilityRole="button"
      accessibilityLiveRegion="polite"
      accessibilityLabel={`${parts.join('. ')}. Ver envíos pendientes`}
      onPress={() => router.push('/offline')}
      style={{ backgroundColor: tone, paddingHorizontal: t.spacing.md, paddingTop: t.spacing.xs, paddingBottom: t.spacing.xs + insets.bottom, flexDirection: 'row', alignItems: 'center', gap: t.spacing.sm }}
      testID="offline-banner"
    >
      <Ionicons name={online ? 'cloud-upload-outline' : 'cloud-offline-outline'} size={18} color="#fff" />
      <Text variant="caption" style={{ color: '#fff', flex: 1 }}>
        {parts.join(' · ')}
      </Text>
    </Pressable>
  );
}
