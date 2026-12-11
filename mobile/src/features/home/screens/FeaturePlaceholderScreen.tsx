import { Ionicons } from '@expo/vector-icons';
import { Stack, useLocalSearchParams, useRouter } from 'expo-router';
import type { ComponentProps } from 'react';
import { Linking, View } from 'react-native';

import { getEnv } from '@/core/config/env';
import { FEATURES, type FeatureId } from '@/core/features/capabilities';
import { Button, Card, EmptyState, Screen, Text, useTheme } from '@/ui';

import { useFeature } from '../../access/useCapabilities';

function isFeatureId(value: unknown): value is FeatureId {
  return typeof value === 'string' && value in FEATURES;
}

/** URL de la web del mismo backend (la API vive en <web>/api). */
export function webUrlFromApi(apiUrl: string): string {
  return apiUrl.replace(/\/api\/?$/, '');
}

/**
 * Placeholder navegable de los módulos que llegan en etapas siguientes. No muestra datos:
 * explica cuándo llega y ofrece abrir la web, que ya tiene esa funcionalidad.
 */
export function FeaturePlaceholderScreen() {
  const t = useTheme();
  const router = useRouter();
  const { id } = useLocalSearchParams<{ id: string }>();
  const valid = isFeatureId(id);
  const enabled = useFeature(valid ? id : 'tables');

  if (!valid || !enabled) {
    return (
      <Screen>
        <Stack.Screen options={{ title: 'No disponible' }} />
        <EmptyState
          icon="lock-closed-outline"
          title="Este módulo no está disponible"
          message="No existe o tu usuario no tiene acceso en esta sucursal."
          actionLabel="Volver al inicio"
          onAction={() => router.replace('/')}
        />
      </Screen>
    );
  }

  const feature = FEATURES[id];
  const webUrl = webUrlFromApi(getEnv().apiUrl);

  return (
    <Screen>
      <Stack.Screen options={{ title: feature.title }} />
      <Card>
        <View style={{ alignItems: 'center', gap: t.spacing.md, paddingVertical: t.spacing.lg }}>
          <Ionicons name={feature.icon as ComponentProps<typeof Ionicons>['name']} size={48} color={t.colors.primary} />
          <Text variant="title" align="center">
            {feature.title}
          </Text>
          <Text tone="muted" align="center">
            {feature.description}
          </Text>
          <Text align="center">
            Este módulo se está reconstruyendo en la app nueva y llega en la {feature.stage}. Mientras tanto podés usarlo
            desde la web.
          </Text>
        </View>
        <Button label="Abrir la web" icon="open-outline" variant="secondary" onPress={() => Linking.openURL(webUrl)} fullWidth />
      </Card>
    </Screen>
  );
}
