import { Ionicons } from '@expo/vector-icons';
import type { ComponentProps, ReactNode } from 'react';
import { Pressable, View, type ViewStyle } from 'react-native';

import { useTheme } from '../theme/ThemeProvider';
import { CARD_SHADOW, MIN_TOUCH } from '../theme/tokens';
import { Surface, useOnBackdrop } from './Backdrop';
import { Text } from './Text';

type IconName = ComponentProps<typeof Ionicons>['name'];

/** Título de pantalla sobre el degradé, con ícono opcional, bajada y una acción a la derecha ("Nuevo"). */
export function PageHeader({ title, subtitle, icon, action, testID }: { title: string; subtitle?: ReactNode; icon?: IconName; action?: ReactNode; testID?: string }) {
  const t = useTheme();
  const onBackdrop = useOnBackdrop();
  return (
    <View testID={testID} style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: t.spacing.md }}>
      {icon ? (
        <View
          style={{
            width: 44,
            height: 44,
            borderRadius: t.radius.lg,
            borderWidth: 1,
            alignItems: 'center',
            justifyContent: 'center',
            borderColor: onBackdrop ? 'rgba(255,255,255,0.2)' : t.colors.border,
            backgroundColor: onBackdrop ? 'rgba(255,255,255,0.15)' : t.colors.surface,
          }}
        >
          <Ionicons name={icon} size={22} color={onBackdrop ? '#ffffff' : t.colors.link} />
        </View>
      ) : null}
      <View style={{ flex: 1, gap: 2 }}>
        <Text variant="h1">{title}</Text>
        {subtitle == null ? null : typeof subtitle === 'string' ? (
          <Text variant="label" tone="muted" style={{ fontWeight: '400' }}>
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

/** Encabezado de sección sobre el fondo: rótulo en mayúsculas con enlace opcional. */
export function SectionHeader({ title, actionLabel, onAction, testID }: { title: string; actionLabel?: string; onAction?: () => void; testID?: string }) {
  const t = useTheme();
  return (
    <View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: t.spacing.sm, paddingHorizontal: 2 }}>
      <Text variant="overline" tone="muted" accessibilityRole="header" style={{ fontSize: 12 }}>
        {title}
      </Text>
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

export function Section({ title, actionLabel, onAction, children, style }: { title: string; actionLabel?: string; onAction?: () => void; children: ReactNode; style?: ViewStyle }) {
  return (
    <View style={[{ gap: 10 }, style]}>
      <SectionHeader title={title} actionLabel={actionLabel} onAction={onAction} />
      {children}
    </View>
  );
}

export type IconTone = 'teal' | 'sky' | 'emerald' | 'rose' | 'amber' | 'slate';

/** Cuadradito de color con ícono que encabeza indicadores y tarjetas. */
export function IconTile({ icon, tone = 'teal', size = 34, children }: { icon?: IconName; tone?: IconTone; size?: number; children?: (color: string) => ReactNode }) {
  const t = useTheme();
  const c = {
    teal: { bg: t.colors.selectedBg, fg: t.colors.link },
    sky: { bg: t.colors.infoBg, fg: t.colors.info },
    emerald: { bg: t.colors.successBg, fg: t.colors.success },
    rose: { bg: t.colors.dangerBg, fg: t.colors.danger },
    amber: { bg: t.colors.attentionBg, fg: t.colors.attentionText },
    slate: { bg: t.colors.background, fg: t.colors.textMuted },
  }[tone];
  return (
    <View style={{ width: size, height: size, borderRadius: t.radius.md, alignItems: 'center', justifyContent: 'center', backgroundColor: c.bg }}>
      {children ? children(c.fg) : icon ? <Ionicons name={icon} size={Math.round(size * 0.55)} color={c.fg} /> : null}
    </View>
  );
}

/** Encabezado dentro de una tarjeta: ícono, título y acción en pastilla ("Ver todos"). */
export function CardHeader({ title, icon, tone = 'slate', actionLabel, onAction, right }: { title: string; icon: IconName; tone?: IconTone; actionLabel?: string; onAction?: () => void; right?: ReactNode }) {
  const t = useTheme();
  return (
    <View style={{ flexDirection: 'row', alignItems: 'center', gap: t.spacing.sm }}>
      <IconTile icon={icon} tone={tone} size={30} />
      <Text variant="section" style={{ flex: 1 }}>
        {title}
      </Text>
      {right}
      {actionLabel && onAction ? (
        <Pressable
          accessibilityRole="button"
          accessibilityLabel={`${actionLabel}: ${title}`}
          onPress={onAction}
          hitSlop={8}
          style={({ pressed }) => ({ minHeight: 32, justifyContent: 'center', paddingHorizontal: t.spacing.md, borderRadius: t.radius.pill, borderWidth: 1, borderColor: t.colors.border, opacity: pressed ? 0.7 : 1 })}
        >
          <Text variant="caption" tone="primary" style={{ fontWeight: '600' }}>
            {actionLabel}
          </Text>
        </Pressable>
      ) : null}
    </View>
  );
}

/** Aviso naranja tocable. */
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
      <Surface>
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
      </Surface>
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
    <View testID={testID} style={{ backgroundColor: t.colors.surface, borderRadius: t.radius.xl, boxShadow: CARD_SHADOW, overflow: 'hidden' }}>
      <Surface>{children}</Surface>
    </View>
  );
}
