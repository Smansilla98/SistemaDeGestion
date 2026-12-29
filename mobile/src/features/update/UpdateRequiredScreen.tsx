import { Ionicons } from '@expo/vector-icons';
import { Linking, Platform, View } from 'react-native';

import { getEnv } from '@/core/config/env';
import { Button, Text, useTheme } from '@/ui';

/** Bloqueo amable cuando la API exige una versión más nueva de la app. */
export function UpdateRequiredScreen({ min }: { min: string | null }) {
  const t = useTheme();
  const { brand, appVersion } = getEnv();
  const storeUrl = Platform.OS === 'android' ? `https://play.google.com/store/apps/details?id=${brand.bundleId}` : null;
  return (
    <View style={{ flex: 1, alignItems: 'center', justifyContent: 'center', padding: t.spacing.xl, gap: t.spacing.md, backgroundColor: t.colors.screen }} accessibilityViewIsModal>
      <Ionicons name="cloud-download-outline" size={56} color={t.backdrop ? '#ffffff' : t.colors.primary} />
      <Text variant="title" style={{ textAlign: 'center' }}>
        Hay que actualizar la app
      </Text>
      <Text tone="muted" style={{ textAlign: 'center' }}>
        Esta versión ({appVersion}) ya no es compatible con el sistema{min ? `; se necesita la ${min} o posterior` : ''}.
      </Text>
      {storeUrl ? <Button label="Actualizar" icon="open-outline" onPress={() => void Linking.openURL(storeUrl)} /> : <Text>Actualizala desde la tienda de aplicaciones.</Text>}
    </View>
  );
}
