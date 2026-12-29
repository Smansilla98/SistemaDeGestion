import { Ionicons } from '@expo/vector-icons';
import type { BottomTabBarProps } from 'expo-router/js-tabs';
import type { ComponentProps } from 'react';
import { Pressable, View } from 'react-native';

import { Text, useTheme } from '@/ui';

import type { TabDefinition } from './navConfig';
import { TableIcon } from './TableIcon';

type IconName = ComponentProps<typeof Ionicons>['name'];
export type TabBadge = { count: number; tone: 'teal' | 'amber'; label: string };

/** Barra inferior: las pestañas que el rol puede ver + "Más" (abre el menú lateral). */
export function TabBar({
  state,
  navigation,
  insets,
  tabs,
  badges,
  onMore,
}: BottomTabBarProps & { tabs: TabDefinition[]; badges: Partial<Record<string, TabBadge>>; onMore: () => void }) {
  const t = useTheme();
  const current = state.routes[state.index]?.name;

  const item = (key: string, label: string, icon: IconName, active: boolean, onPress: () => void, badge?: TabBadge) => {
    const color = active ? t.colors.link : t.colors.textMuted;
    return (
      <Pressable
        key={key}
        testID={`tab-${key}`}
        accessibilityRole="tab"
        accessibilityState={{ selected: active }}
        accessibilityLabel={badge?.count ? `${label}, ${badge.count} ${badge.label}` : label}
        onPress={onPress}
        style={{ flex: 1, alignItems: 'center', justifyContent: 'center', gap: 3, minHeight: 52 }}
      >
        <View>
          {key === 'tables' ? <TableIcon size={25} color={color} active={active} /> : <Ionicons name={icon} size={24} color={color} />}
          {badge?.count ? (
            <View
              style={{
                position: 'absolute',
                top: -5,
                left: 14,
                minWidth: 18,
                paddingHorizontal: 5,
                paddingVertical: 1,
                borderRadius: t.radius.pill,
                backgroundColor: badge.tone === 'teal' ? t.colors.link : t.colors.attention,
                alignItems: 'center',
              }}
            >
              <Text style={{ color: badge.tone === 'teal' ? '#ffffff' : t.colors.onAttention, fontSize: 10, fontWeight: '800', fontVariant: ['tabular-nums'] }}>{badge.count > 99 ? '99+' : badge.count}</Text>
            </View>
          ) : null}
        </View>
        <Text style={{ fontSize: 11, fontWeight: active ? '700' : '600', color }} numberOfLines={1}>
          {label}
        </Text>
      </Pressable>
    );
  };

  return (
    <View
      accessibilityRole="tablist"
      style={{
        flexDirection: 'row',
        backgroundColor: t.colors.surface,
        borderTopWidth: 1,
        borderTopColor: t.colors.border,
        boxShadow: '0px -4px 20px rgba(0,0,0,0.06)',
        paddingTop: 8,
        paddingHorizontal: 6,
        paddingBottom: Math.max(insets.bottom, 8),
      }}
    >
      {tabs.map((tab) => {
        const route = state.routes.find((r) => r.name === tab.name);
        const active = current === tab.name;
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
      {item('more', 'Más', 'menu', false, onMore)}
    </View>
  );
}
