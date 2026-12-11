import { type Href, useRouter } from 'expo-router';
import { useMemo } from 'react';
import { useWindowDimensions, View } from 'react-native';

import { EmptyState, Screen, Text, useTheme } from '@/ui';

import { useEnabledFeatures } from '../../access/useCapabilities';
import { roleLabel } from '../../auth/roles';
import { useCurrentUser } from '../../auth/store/sessionStore';
import { FeatureTile } from '../components/FeatureTile';
import { greetingFor, orderFeaturesForRole } from '../homeConfig';

/**
 * Inicio por rol: muestra solo los módulos que el usuario puede usar en esta sucursal
 * (licencia ∧ permiso ∧ backend ∧ módulo de cliente). En la Etapa 2 cada uno abre un placeholder.
 */
export function HomeScreen() {
  const t = useTheme();
  const router = useRouter();
  const user = useCurrentUser();
  const features = useEnabledFeatures();
  const { width } = useWindowDimensions();
  const columns = width >= 1024 ? 4 : width >= 600 ? 3 : 2;

  const ordered = useMemo(() => orderFeaturesForRole(user.role, features), [user.role, features]);
  const rows = useMemo(() => {
    const out: (typeof ordered)[] = [];
    for (let i = 0; i < ordered.length; i += columns) out.push(ordered.slice(i, i + columns));
    return out;
  }, [ordered, columns]);

  return (
    <Screen maxWidth={1100}>
      <View style={{ gap: t.spacing.xs }}>
        <Text variant="title">
          {greetingFor(new Date())}, {user.name.split(' ')[0]}
        </Text>
        <Text tone="muted">
          {roleLabel(user.role)}
          {user.restaurant_name ? ` · ${user.restaurant_name}` : ''}
        </Text>
      </View>

      {ordered.length === 0 ? (
        <EmptyState
          icon="lock-closed-outline"
          title="No hay módulos para tu usuario"
          message="Tu rol no tiene módulos habilitados en esta sucursal. Si te falta algo, pedíselo a la administración."
        />
      ) : (
        <View style={{ gap: t.spacing.md }} testID="home-features">
          {rows.map((row, i) => (
            <View key={i} style={{ flexDirection: 'row', gap: t.spacing.md }}>
              {row.map((f) => (
                <FeatureTile
                  key={f.id}
                  feature={f}
                  onPress={() => router.push(f.route ? (f.route as Href) : { pathname: '/feature/[id]', params: { id: f.id } })}
                />
              ))}
              {Array.from({ length: columns - row.length }).map((_, k) => (
                <View key={`pad-${k}`} style={{ flex: 1 }} />
              ))}
            </View>
          ))}
        </View>
      )}
    </Screen>
  );
}
