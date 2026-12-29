import { Ionicons } from '@expo/vector-icons';
import { type Href, useRouter } from 'expo-router';
import { type ComponentProps, useEffect, useState } from 'react';
import { Animated, Modal, Pressable, ScrollView, StyleSheet, useWindowDimensions, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { getEnv } from '@/core/config/env';
import { Button, Text, useTheme, useToast } from '@/ui';

import { useLogout } from '../auth/hooks/useAuth';
import { roleLabel } from '../auth/roles';
import { useCurrentUser } from '../auth/store/sessionStore';
import type { DrawerGroup, DrawerItem } from './navConfig';
import { TableIcon } from './TableIcon';

const WHITE = '#ffffff';
const SOFT = '#d3ece8';

export type NavBadges = Partial<Record<NonNullable<DrawerItem['badgeKey']>, number>>;

/** Menú lateral con todos los módulos habilitados y la cuenta. Se abre desde el encabezado o "Más". */
export function SideDrawer({ visible, onClose, groups, badges, current }: { visible: boolean; onClose: () => void; groups: DrawerGroup[]; badges: NavBadges; current: string }) {
  const t = useTheme();
  const router = useRouter();
  const toast = useToast();
  const insets = useSafeAreaInsets();
  const { width } = useWindowDimensions();
  const user = useCurrentUser();
  const logout = useLogout();
  const [confirm, setConfirm] = useState(false);
  const panel = Math.min(300, width * 0.82);
  const [slide] = useState(() => new Animated.Value(0));

  useEffect(() => {
    if (!visible) return;
    slide.setValue(0);
    const anim = Animated.timing(slide, { toValue: 1, duration: 220, useNativeDriver: true });
    anim.start();
    return () => anim.stop();
  }, [visible, slide]);

  const close = () => {
    setConfirm(false);
    onClose();
  };
  const go = (href: Href) => {
    close();
    router.push(href);
  };

  return (
    <Modal visible={visible} transparent animationType="fade" onRequestClose={close} statusBarTranslucent navigationBarTranslucent>
      <Pressable accessibilityRole="button" accessibilityLabel="Cerrar menú" onPress={close} style={[StyleSheet.absoluteFill, { backgroundColor: t.colors.overlay }]} />
      <Animated.View
        testID="side-drawer"
        accessibilityViewIsModal
        style={{
          position: 'absolute',
          top: 0,
          bottom: 0,
          left: 0,
          width: panel,
          backgroundColor: t.chrome.drawer,
          transform: [{ translateX: slide.interpolate({ inputRange: [0, 1], outputRange: [-panel, 0] }) }],
        }}
      >
        <View style={{ paddingTop: insets.top + 14, paddingBottom: 14, paddingLeft: 20, paddingRight: 14, flexDirection: 'row', alignItems: 'center', borderBottomWidth: 1, borderBottomColor: 'rgba(255,255,255,0.1)' }}>
          <Text variant="logo" numberOfLines={1} style={{ flex: 1, color: WHITE, fontSize: 30, lineHeight: 38 }}>
            {getEnv().brand.name}
          </Text>
          <Pressable accessibilityRole="button" accessibilityLabel="Cerrar" onPress={close} hitSlop={8} style={{ width: 36, height: 36, borderRadius: t.radius.md, alignItems: 'center', justifyContent: 'center', backgroundColor: 'rgba(255,255,255,0.12)' }}>
            <Ionicons name="close" size={20} color={WHITE} />
          </Pressable>
        </View>

        <ScrollView contentContainerStyle={{ paddingHorizontal: 12, paddingVertical: 16, gap: 18 }}>
          {groups.map((g) => (
            <View key={g.title} style={{ gap: 2 }}>
              <Text variant="overline" accessibilityRole="header" style={{ color: '#9fc9c3', letterSpacing: 1.2, marginLeft: 12, marginBottom: 6 }}>
                {g.title}
              </Text>
              {g.items.map((item) => (
                <DrawerRow key={item.key} item={item} active={item.route === current && !item.params} badge={item.badgeKey ? badges[item.badgeKey] : undefined} onPress={() => go({ pathname: item.route, params: item.params } as Href)} />
              ))}
            </View>
          ))}
        </ScrollView>

        <View style={{ padding: 14, paddingBottom: Math.max(insets.bottom, 14), gap: 10, borderTopWidth: 1, borderTopColor: 'rgba(255,255,255,0.1)', backgroundColor: 'rgba(0,0,0,0.15)' }}>
          {confirm ? (
            <>
              <Text style={{ color: WHITE, fontWeight: '700' }}>¿Cerrar sesión?</Text>
              <Text variant="label" style={{ color: SOFT, fontWeight: '400' }}>
                Vas a tener que volver a ingresar con tu usuario y contraseña.
              </Text>
              <View style={{ flexDirection: 'row', gap: 8 }}>
                <Button label="Cancelar" variant="secondary" style={{ flex: 1 }} onPress={() => setConfirm(false)} disabled={logout.isPending} />
                <Button
                  label="Salir"
                  variant="danger"
                  style={{ flex: 1 }}
                  loading={logout.isPending}
                  testID="drawer-logout-confirm"
                  onPress={async () => {
                    await logout.mutateAsync();
                    close();
                    toast.show('Sesión cerrada.', 'info');
                  }}
                />
              </View>
            </>
          ) : (
            <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
              <Pressable testID="drawer-profile" accessibilityRole="button" accessibilityLabel={`Mi perfil: ${user.name}, ${roleLabel(user.role)}`} onPress={() => go('/profile')} style={{ flex: 1, minHeight: 44, flexDirection: 'row', alignItems: 'center', gap: 12 }}>
                <View style={{ width: 40, height: 40, borderRadius: 20, backgroundColor: '#10b981', alignItems: 'center', justifyContent: 'center' }}>
                  <Text style={{ color: '#06281f', fontWeight: '800' }}>{user.name.trim().charAt(0).toUpperCase() || '?'}</Text>
                </View>
                <View style={{ flex: 1 }}>
                  <Text numberOfLines={1} style={{ color: WHITE, fontWeight: '700' }}>
                    {user.name}
                  </Text>
                  <Text variant="caption" numberOfLines={1} style={{ color: SOFT }}>
                    {roleLabel(user.role)}
                    {user.restaurant_name ? ` · ${user.restaurant_name}` : ''}
                  </Text>
                </View>
              </Pressable>
              {user.branches.length > 1 ? <FooterButton icon="swap-horizontal" label="Cambiar de sucursal" onPress={() => go('/switch-branch')} testID="drawer-switch-branch" /> : null}
              <FooterButton icon="log-out-outline" label="Cerrar sesión" onPress={() => setConfirm(true)} testID="drawer-logout" />
            </View>
          )}
        </View>
      </Animated.View>
    </Modal>
  );
}

function FooterButton({ icon, label, onPress, testID }: { icon: ComponentProps<typeof Ionicons>['name']; label: string; onPress: () => void; testID: string }) {
  return (
    <Pressable testID={testID} accessibilityRole="button" accessibilityLabel={label} onPress={onPress} style={({ pressed }) => ({ width: 44, height: 44, borderRadius: 12, alignItems: 'center', justifyContent: 'center', backgroundColor: pressed ? 'rgba(255,255,255,0.12)' : 'transparent' })}>
      <Ionicons name={icon} size={21} color={SOFT} />
    </Pressable>
  );
}

function DrawerRow({ item, active, badge, onPress }: { item: DrawerItem; active: boolean; badge?: number; onPress: () => void }) {
  const color = active ? WHITE : '#e6f4f1';
  const look = item.badgeKey === 'orders' ? { bg: '#fbbf24', fg: '#0f172a' } : item.badgeKey === 'stock' ? { bg: '#be123c', fg: WHITE } : { bg: 'rgba(20,184,166,0.4)', fg: WHITE };
  return (
    <Pressable
      testID={`drawer-${item.key}`}
      accessibilityRole="button"
      accessibilityState={{ selected: active }}
      accessibilityLabel={badge ? `${item.label}, ${badge}` : item.label}
      accessibilityHint={item.description}
      onPress={onPress}
      style={({ pressed }) => ({ minHeight: 46, flexDirection: 'row', alignItems: 'center', gap: 12, paddingHorizontal: 12, borderRadius: 12, backgroundColor: active ? 'rgba(255,255,255,0.15)' : pressed ? 'rgba(255,255,255,0.1)' : 'transparent' })}
    >
      {item.key === 'tables' ? <TableIcon size={20} color={color} /> : <Ionicons name={item.icon as ComponentProps<typeof Ionicons>['name']} size={19} color={color} />}
      <Text numberOfLines={1} style={{ flex: 1, color, fontSize: 14, fontWeight: active ? '700' : '500' }}>
        {item.label}
      </Text>
      {badge ? (
        <View style={{ minWidth: 24, paddingHorizontal: 8, paddingVertical: 2, borderRadius: 999, alignItems: 'center', backgroundColor: look.bg }}>
          <Text style={{ color: look.fg, fontSize: 11, fontWeight: '800', fontVariant: ['tabular-nums'] }}>{badge}</Text>
        </View>
      ) : null}
    </Pressable>
  );
}
