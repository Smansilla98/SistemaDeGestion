import { Ionicons } from '@expo/vector-icons';
import type { ComponentProps, ReactNode } from 'react';
import { Pressable, View, type ViewStyle } from 'react-native';

import { useTheme } from '../theme/ThemeProvider';
import { MIN_TOUCH } from '../theme/tokens';
import { Text } from './Text';

type IconName = ComponentProps<typeof Ionicons>['name'];

/** Título de pantalla (h1 28/800) con bajada y una acción opcional a la derecha ("Nuevo pedido"). */
export function PageHeader({ title, subtitle, action, testID }: { title: string; subtitle?: ReactNode; action?: ReactNode; testID?: string }) {
  const t = useTheme();
  return (
    <View testID={testID} style={{ flexDirection: 'row', alignItems: 'flex-end', justifyContent: 'space-between', gap: t.spacing.md }}>
      <View style={{ flex: 1, gap: t.spacing.xs }}>
        <Text variant="h1">{title}</Text>
        {subtitle == null ? null : typeof subtitle === 'string' ? (
          <Text tone="muted" style={{ fontSize: 15 }}>
            {subtitle}
          </Text>
        ) : (
          subtitle
        )}
      </View>
      {action}
    </View>
  );
}

/** Encabezado de sección (17/700) con enlace opcional a la derecha ("Ver todos"). */
export function SectionHeader({ title, actionLabel, onAction, testID }: { title: string; actionLabel?: string; onAction?: () => void; testID?: string }) {
  const t = useTheme();
  return (
    <View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: t.spacing.sm }}>
      <Text variant="section">{title}</Text>
      {actionLabel && onAction ? (
        <Pressable testID={testID} accessibilityRole="button" accessibilityLabel={actionLabel} onPress={onAction} hitSlop={12} style={{ minHeight: 32, justifyContent: 'center' }}>
          <Text variant="label" tone="primary">
            {actionLabel}
          </Text>
        </Pressable>
      ) : null}
    </View>
  );
}

/** Sección: encabezado + contenido con el espaciado del diseño (10). */
export function Section({ title, actionLabel, onAction, children, style }: { title: string; actionLabel?: string; onAction?: () => void; children: ReactNode; style?: ViewStyle }) {
  return (
    <View style={[{ gap: 10 }, style]}>
      <SectionHeader title={title} actionLabel={actionLabel} onAction={onAction} />
      {children}
    </View>
  );
}

/** Aviso naranja tocable (p. ej. "3 productos con poco stock"). */
export function AlertBanner({ title, message, icon = 'warning-outline', onPress, testID }: { title: string; message?: string; icon?: IconName; onPress?: () => void; testID?: string }) {
  const t = useTheme();
  const body = (
    <View
      style={{
        flexDirection: 'row',
        alignItems: 'center',
        gap: t.spacing.md,
        paddingVertical: 14,
        paddingHorizontal: t.spacing.lg,
        minHeight: MIN_TOUCH,
        borderRadius: t.radius.lg,
        borderWidth: 1,
        borderColor: t.colors.alertBorder,
        backgroundColor: t.colors.alertBg,
      }}
    >
      <Ionicons name={icon} size={22} color={t.colors.alert} />
      <View style={{ flex: 1 }}>
        <Text style={{ fontWeight: '700' }}>{title}</Text>
        {message ? (
          <Text variant="label" tone="alert" style={{ fontWeight: '400' }}>
            {message}
          </Text>
        ) : null}
      </View>
      {onPress ? <Ionicons name="chevron-forward" size={18} color={t.colors.alertText} /> : null}
    </View>
  );
  if (!onPress) return <View testID={testID}>{body}</View>;
  return (
    <Pressable testID={testID} accessibilityRole="button" accessibilityLabel={message ? `${title}. ${message}` : title} onPress={onPress}>
      {({ pressed }) => <View style={{ opacity: pressed ? 0.85 : 1 }}>{body}</View>}
    </Pressable>
  );
}

/** Lista dentro de una tarjeta sin padding (filas con `ListRow inset divider`). */
export function ListCard({ children, testID }: { children: ReactNode; testID?: string }) {
  const t = useTheme();
  return (
    <View testID={testID} style={{ backgroundColor: t.colors.surface, borderColor: t.colors.border, borderWidth: 1, borderRadius: t.radius.lg, overflow: 'hidden' }}>
      {children}
    </View>
  );
}
