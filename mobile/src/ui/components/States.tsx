import { Ionicons } from '@expo/vector-icons';
import type { ComponentProps } from 'react';
import { ActivityIndicator, View } from 'react-native';

import { useTheme } from '../theme/ThemeProvider';
import { CARD_SHADOW } from '../theme/tokens';
import { Surface, useOnBackdrop } from './Backdrop';
import { Button } from './Button';
import { Text } from './Text';

type IconName = ComponentProps<typeof Ionicons>['name'];

export function Loader({ label = 'Cargando…', fullScreen = false }: { label?: string; fullScreen?: boolean }) {
  const t = useTheme();
  const onBackdrop = useOnBackdrop();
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
        backgroundColor: fullScreen ? t.colors.screen : undefined,
      }}
    >
      <ActivityIndicator size="large" color={onBackdrop ? '#ffffff' : t.colors.primary} />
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
  const onBackdrop = useOnBackdrop();
  const color = tone === 'danger' ? t.colors.danger : t.colors.primary;
  return (
    <View
      style={[
        { alignItems: 'center', justifyContent: 'center', gap: t.spacing.md, padding: t.spacing.xl },
        // Sobre el degradé va dentro de una tarjeta, como el resto del contenido.
        onBackdrop ? { backgroundColor: t.colors.surface, borderRadius: t.radius.xl, boxShadow: CARD_SHADOW, width: '100%', maxWidth: 520, alignSelf: 'center' } : null,
      ]}
    >
      <Surface>
        <View style={{ width: 56, height: 56, borderRadius: t.radius.lg, alignItems: 'center', justifyContent: 'center', backgroundColor: tone === 'danger' ? t.colors.dangerBg : t.colors.selectedBg }}>
          <Ionicons name={icon} size={28} color={color} />
        </View>
        <Text variant="subtitle" align="center">
          {title}
        </Text>
        {message ? (
          <Text tone="muted" align="center">
            {message}
          </Text>
        ) : null}
        {actionLabel && onAction ? <Button label={actionLabel} onPress={onAction} variant="secondary" /> : null}
      </Surface>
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
          backgroundColor: t.colors.surfaceAlt,
          borderColor: t.colors.borderStrong,
          borderStyle: 'dashed',
          borderWidth: 1,
          borderRadius: t.radius.lg,
          padding: 20,
          alignItems: 'center',
          gap: t.spacing.xs,
        }}
      >
        <Surface>
        <Text style={{ fontWeight: '600', fontSize: 15 }} align="center">
          {props.title}
        </Text>
        {props.message ? (
          <Text variant="label" tone="muted" style={{ fontWeight: '400' }} align="center">
            {props.message}
          </Text>
        ) : null}
        {props.actionLabel && props.onAction ? <Button label={props.actionLabel} onPress={props.onAction} variant="secondary" style={{ marginTop: t.spacing.sm }} /> : null}
        </Surface>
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
