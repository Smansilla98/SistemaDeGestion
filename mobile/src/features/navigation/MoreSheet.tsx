import { Ionicons } from '@expo/vector-icons';
import { type Href, useRouter } from 'expo-router';
import { type ComponentProps, useState } from 'react';
import { Pressable, View } from 'react-native';

import type { FeatureDefinition } from '@/core/features/capabilities';
import { BottomSheet, Button, Text, useTheme, useToast } from '@/ui';

import { useLogout } from '../auth/hooks/useAuth';
import { roleLabel } from '../auth/roles';
import { useCurrentUser } from '../auth/store/sessionStore';
import type { MoreGroup } from './navConfig';

type IconName = ComponentProps<typeof Ionicons>['name'];

function chunk<T>(list: T[], size: number): T[][] {
  const out: T[][] = [];
  for (let i = 0; i < list.length; i += size) out.push(list.slice(i, i + size));
  return out;
}

/**
 * Hoja "Más": el resto de los módulos habilitados, agrupados en grilla de 3, y la cuenta
 * (perfil, sucursal, cerrar sesión). Reemplaza al viejo inicio-menú.
 */
export function MoreSheet({ visible, onClose, groups }: { visible: boolean; onClose: () => void; groups: MoreGroup[] }) {
  const t = useTheme();
  const router = useRouter();
  const toast = useToast();
  const user = useCurrentUser();
  const logout = useLogout();
  const [confirm, setConfirm] = useState(false);

  const go = (href: Href) => {
    onClose();
    router.push(href);
  };
  const openFeature = (f: FeatureDefinition) => go(f.route ? (f.route as Href) : { pathname: '/feature/[id]', params: { id: f.id } });

  return (
    <BottomSheet
      visible={visible}
      onClose={() => {
        setConfirm(false);
        onClose();
      }}
      accessibilityLabel="Todos los módulos"
    >
      <View style={{ gap: 14 }} testID="more-sheet">
        {groups.length === 0 ? (
          <Text tone="muted">No tenés otros módulos habilitados en esta sucursal.</Text>
        ) : (
          groups.map((g) => (
            <View key={g.title} style={{ gap: 6 }}>
              <Text variant="label" tone="muted" accessibilityRole="header" style={{ fontWeight: '700', marginHorizontal: 4 }}>
                {g.title}
              </Text>
              {chunk(g.items, 3).map((row, ri) => (
                <View key={ri} style={{ flexDirection: 'row', gap: t.spacing.sm }}>
                  {row.map(({ feature, label }) => (
                    <Pressable
                      key={feature.id}
                      testID={`more-${feature.id}`}
                      accessibilityRole="button"
                      accessibilityLabel={`${feature.title}. ${feature.description}`}
                      onPress={() => openFeature(feature)}
                      style={({ pressed }) => ({
                        flex: 1,
                        minHeight: 72,
                        paddingVertical: t.spacing.sm,
                        paddingHorizontal: t.spacing.xs,
                        borderRadius: 14,
                        borderWidth: 1,
                        borderColor: t.colors.border,
                        backgroundColor: t.colors.surfaceAlt,
                        alignItems: 'center',
                        justifyContent: 'center',
                        gap: 6,
                        opacity: pressed ? 0.75 : 1,
                      })}
                    >
                      <Ionicons name={feature.icon as IconName} size={22} color={t.colors.link} />
                      <Text variant="label" align="center" numberOfLines={2}>
                        {label}
                      </Text>
                    </Pressable>
                  ))}
                  {Array.from({ length: 3 - row.length }, (_, k) => (
                    <View key={`pad-${k}`} style={{ flex: 1 }} />
                  ))}
                </View>
              ))}
            </View>
          ))
        )}

        <View style={{ borderTopWidth: 1, borderTopColor: t.colors.divider, paddingTop: 14, gap: t.spacing.md }}>
          {confirm ? (
            <View style={{ gap: t.spacing.sm }}>
              <Text style={{ fontWeight: '700' }}>¿Cerrar sesión?</Text>
              <Text variant="label" tone="muted" style={{ fontWeight: '400' }}>
                Vas a tener que volver a ingresar con tu usuario y contraseña.
              </Text>
              <View style={{ flexDirection: 'row', gap: t.spacing.sm }}>
                <Button label="Cancelar" variant="secondary" style={{ flex: 1 }} onPress={() => setConfirm(false)} disabled={logout.isPending} />
                <Button
                  label="Cerrar sesión"
                  variant="danger"
                  style={{ flex: 1 }}
                  loading={logout.isPending}
                  testID="more-logout-confirm"
                  onPress={async () => {
                    await logout.mutateAsync();
                    setConfirm(false);
                    onClose();
                    toast.show('Sesión cerrada.', 'info');
                  }}
                />
              </View>
            </View>
          ) : (
            <View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: t.spacing.md }}>
              <Pressable
                accessibilityRole="button"
                accessibilityLabel={`Mi perfil: ${user.name}, ${roleLabel(user.role)}`}
                onPress={() => go('/profile')}
                style={{ flex: 1, minHeight: 44, justifyContent: 'center' }}
                testID="more-profile"
              >
                <Text style={{ fontWeight: '700' }} numberOfLines={1}>
                  {user.name}
                </Text>
                <Text variant="label" tone="muted" style={{ fontWeight: '400' }} numberOfLines={1}>
                  {roleLabel(user.role)}
                  {user.restaurant_name ? ` · ${user.restaurant_name}` : ''}
                </Text>
              </Pressable>
              <Button label="Cerrar sesión" variant="secondary" onPress={() => setConfirm(true)} testID="more-logout" />
            </View>
          )}
          {!confirm && user.branches.length > 1 ? (
            <Button label="Cambiar de sucursal" icon="swap-horizontal-outline" variant="ghost" onPress={() => go('/switch-branch')} testID="more-switch-branch" />
          ) : null}
        </View>
      </View>
    </BottomSheet>
  );
}
