import { Ionicons } from '@expo/vector-icons';
import type { ComponentProps } from 'react';
import { ActivityIndicator, View } from 'react-native';

import { useTheme } from '../theme/ThemeProvider';
import { Button } from './Button';
import { Text } from './Text';

type IconName = ComponentProps<typeof Ionicons>['name'];

export function Loader({ label = 'Cargando…', fullScreen = false }: { label?: string; fullScreen?: boolean }) {
  const t = useTheme();
  return (
    <View
      accessibilityRole="progressbar"
      accessibilityLabel={label}
      style={{
        flex: fullScreen ? 1 : undefined,
        alignItems: 'center',
        justifyContent: 'center',
        gap: t.spacing.sm,
        padding: t.spacing.xl,
        backgroundColor: fullScreen ? t.colors.background : undefined,
      }}
    >
      <ActivityIndicator size="large" color={t.colors.primary} />
      <Text tone="muted">{label}</Text>
    </View>
  );
}

function StateBox({
  icon,
  title,
  message,
  actionLabel,
  onAction,
  tone,
}: {
  icon: IconName;
  title: string;
  message?: string;
  actionLabel?: string;
  onAction?: () => void;
  tone: 'muted' | 'danger';
}) {
  const t = useTheme();
  return (
    <View style={{ alignItems: 'center', justifyContent: 'center', gap: t.spacing.md, padding: t.spacing.xl }}>
      <Ionicons name={icon} size={40} color={tone === 'danger' ? t.colors.danger : t.colors.textMuted} />
      <Text variant="section" align="center">
        {title}
      </Text>
      {message ? (
        <Text tone="muted" align="center">
          {message}
        </Text>
      ) : null}
      {actionLabel && onAction ? <Button label={actionLabel} onPress={onAction} variant="secondary" /> : null}
    </View>
  );
}

/**
 * Estado vacío. `compact`: versión para dentro de una sección (tarjeta punteada, sin ícono grande),
 * como "Sin movimientos en esta sesión".
 */
export function EmptyState(props: {
  title: string;
  message?: string;
  icon?: IconName;
  actionLabel?: string;
  onAction?: () => void;
  compact?: boolean;
  testID?: string;
}) {
  const t = useTheme();
  if (props.compact) {
    return (
      <View
        testID={props.testID}
        style={{
          backgroundColor: t.colors.surface,
          borderColor: t.colors.borderStrong,
          borderStyle: 'dashed',
          borderWidth: 1,
          borderRadius: t.radius.lg,
          padding: 20,
          alignItems: 'center',
          gap: t.spacing.xs,
        }}
      >
        <Text style={{ fontWeight: '600', fontSize: 15 }} align="center">
          {props.title}
        </Text>
        {props.message ? (
          <Text variant="label" tone="muted" style={{ fontWeight: '400' }} align="center">
            {props.message}
          </Text>
        ) : null}
        {props.actionLabel && props.onAction ? <Button label={props.actionLabel} onPress={props.onAction} variant="secondary" style={{ marginTop: t.spacing.sm }} /> : null}
      </View>
    );
  }
  return <StateBox icon={props.icon ?? 'file-tray-outline'} tone="muted" {...props} />;
}

export function ErrorState({
  title = 'Algo salió mal',
  message,
  onRetry,
}: {
  title?: string;
  message?: string;
  onRetry?: () => void;
}) {
  return (
    <StateBox
      icon="cloud-offline-outline"
      tone="danger"
      title={title}
      message={message}
      actionLabel={onRetry ? 'Reintentar' : undefined}
      onAction={onRetry}
    />
  );
}
