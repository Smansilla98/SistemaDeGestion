import { Ionicons } from '@expo/vector-icons';
import type { BottomTabBarProps } from 'expo-router/js-tabs';
import type { ComponentProps } from 'react';
import { Pressable, View } from 'react-native';

import { Text, useTheme } from '@/ui';

import type { TabDefinition } from './navConfig';

type IconName = ComponentProps<typeof Ionicons>['name'];

/**
 * Barra inferior de 5 lugares: las pestañas que el rol puede ver + "Más".
 * Activa: ícono dentro de una pastilla y etiqueta en 800. Badge naranja con conteos reales.
 */
export function TabBar({
  state,
  navigation,
  insets,
  tabs,
  badges,
  moreOpen,
  onMore,
}: BottomTabBarProps & { tabs: TabDefinition[]; badges: Partial<Record<string, number>>; moreOpen: boolean; onMore: () => void }) {
  const t = useTheme();
  const current = state.routes[state.index]?.name;

  const item = (key: string, label: string, icon: IconName, active: boolean, onPress: () => void, badge?: number) => (
    <Pressable
      key={key}
      testID={`tab-${key}`}
      accessibilityRole="tab"
      accessibilityState={{ selected: active }}
      accessibilityLabel={badge ? `${label}, ${badge} pendiente${badge === 1 ? '' : 's'}` : label}
      onPress={onPress}
      style={{ flex: 1, alignItems: 'center', justifyContent: 'center', gap: 3, minHeight: 54 }}
    >
      <View style={{ width: 56, height: 30, borderRadius: t.radius.pill, alignItems: 'center', justifyContent: 'center', backgroundColor: active ? t.colors.selectedBg : 'transparent' }}>
        <Ionicons name={icon} size={22} color={active ? t.colors.selectedFg : t.colors.textMuted} />
      </View>
      <Text style={{ fontSize: 12, fontWeight: active ? '800' : '600', color: active ? t.colors.selectedFg : t.colors.textMuted }} numberOfLines={1}>
        {label}
      </Text>
      {badge ? (
        <View
          style={{
            position: 'absolute',
            top: 2,
            left: '50%',
            marginLeft: 8,
            minWidth: 18,
            height: 18,
            paddingHorizontal: 5,
            borderRadius: t.radius.pill,
            backgroundColor: t.colors.alert,
            alignItems: 'center',
            justifyContent: 'center',
          }}
        >
          <Text style={{ color: t.colors.onAlert, fontSize: 11, fontWeight: '800', fontVariant: ['tabular-nums'] }}>{badge > 99 ? '99+' : badge}</Text>
        </View>
      ) : null}
    </Pressable>
  );

  return (
    <View
      accessibilityRole="tablist"
      style={{
        flexDirection: 'row',
        backgroundColor: t.colors.surface,
        borderTopWidth: 1,
        borderTopColor: t.colors.border,
        paddingTop: 6,
        paddingHorizontal: 6,
        paddingBottom: Math.max(insets.bottom, 8),
      }}
    >
      {tabs.map((tab) => {
        const route = state.routes.find((r) => r.name === tab.name);
        const active = !moreOpen && current === tab.name;
        return item(
          tab.name,
          tab.label,
          (active ? tab.iconActive : tab.icon) as IconName,
          active,
          () => {
            if (!route) return;
            const event = navigation.emit({ type: 'tabPress', target: route.key, canPreventDefault: true });
            if (!active && !event.defaultPrevented) navigation.navigate(route.name, route.params);
          },
          badges[tab.name],
        );
      })}
      {item('more', 'Más', moreOpen ? 'ellipsis-horizontal-circle' : 'ellipsis-horizontal', moreOpen, onMore)}
    </View>
  );
}
