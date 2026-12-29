import type { ReactNode } from 'react';
import { KeyboardAvoidingView, Modal as RNModal, Platform, Pressable, ScrollView, StyleSheet, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { useTheme } from '../theme/ThemeProvider';
import { Surface } from './Backdrop';
import { Button } from './Button';
import { Text } from './Text';

type OverlayProps = {
  visible: boolean;
  onClose: () => void;
  title: string;
  children?: ReactNode;
};

/** Diálogo centrado. `actions` para confirmar/cancelar. */
export function Modal({
  visible,
  onClose,
  title,
  children,
  actions,
}: OverlayProps & { actions?: ReactNode }) {
  const t = useTheme();
  return (
    <RNModal visible={visible} transparent animationType="fade" onRequestClose={onClose} statusBarTranslucent>
      <Surface>
      <View style={{ flex: 1, justifyContent: 'center', padding: t.spacing.xl }}>
        {/* Fondo aparte del diálogo: si lo envuelve, el lector de pantalla lee todo como un solo botón. */}
        <Pressable accessibilityRole="button" accessibilityLabel="Cerrar" onPress={onClose} style={[StyleSheet.absoluteFill, { backgroundColor: t.colors.overlay }]} />
        <View
          accessibilityViewIsModal
          style={{
            backgroundColor: t.colors.surface,
            borderRadius: t.radius.lg,
            padding: t.spacing.xl,
            gap: t.spacing.md,
            maxWidth: 520,
            width: '100%',
            alignSelf: 'center',
          }}
        >
          <Text variant="subtitle" accessibilityRole="header">
            {title}
          </Text>
          {children}
          {actions ? <View style={{ flexDirection: 'row', justifyContent: 'flex-end', gap: t.spacing.sm }}>{actions}</View> : null}
        </View>
      </View>
      </Surface>
    </RNModal>
  );
}

export function ConfirmDialog({
  visible,
  title,
  message,
  confirmLabel = 'Confirmar',
  cancelLabel = 'Cancelar',
  destructive = false,
  loading = false,
  onConfirm,
  onCancel,
}: {
  visible: boolean;
  title: string;
  message: string;
  confirmLabel?: string;
  cancelLabel?: string;
  destructive?: boolean;
  loading?: boolean;
  onConfirm: () => void;
  onCancel: () => void;
}) {
  return (
    <Modal
      visible={visible}
      onClose={onCancel}
      title={title}
      actions={
        <>
          <Button label={cancelLabel} variant="ghost" onPress={onCancel} disabled={loading} />
          <Button label={confirmLabel} variant={destructive ? 'danger' : 'primary'} onPress={onConfirm} loading={loading} />
        </>
      }
    >
      <Text tone="muted">{message}</Text>
    </Modal>
  );
}

/** Hoja inferior (selectores, acciones). Se cierra tocando afuera o con "atrás" en Android. */
/** Sin `title` (p. ej. la hoja "Más"), conviene pasar `accessibilityLabel`. */
export function BottomSheet({ visible, onClose, title, children, accessibilityLabel }: Omit<OverlayProps, 'title'> & { title?: string; accessibilityLabel?: string }) {
  const t = useTheme();
  const insets = useSafeAreaInsets();
  return (
    <RNModal visible={visible} transparent animationType="slide" onRequestClose={onClose} statusBarTranslucent>
      <Surface>
      <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={{ flex: 1 }}>
        <Pressable accessibilityRole="button" accessibilityLabel="Cerrar" onPress={onClose} style={{ flex: 1, backgroundColor: t.colors.overlay }} />
        <View
          accessibilityViewIsModal
          accessibilityLabel={accessibilityLabel ?? title}
          style={{
            backgroundColor: t.colors.surface,
            borderTopLeftRadius: t.radius.sheet,
            borderTopRightRadius: t.radius.sheet,
            paddingTop: t.spacing.md,
            paddingHorizontal: t.spacing.lg,
            paddingBottom: Math.max(insets.bottom, t.spacing.lg),
            maxHeight: '80%',
            gap: t.spacing.md,
          }}
        >
          <View style={{ alignSelf: 'center', width: 40, height: 4, borderRadius: 2, backgroundColor: t.colors.borderStrong }} />
          {title ? (
            <Text variant="section" accessibilityRole="header">
              {title}
            </Text>
          ) : null}
          <ScrollView keyboardShouldPersistTaps="handled" contentContainerStyle={{ gap: t.spacing.md }}>
            {children}
          </ScrollView>
        </View>
      </KeyboardAvoidingView>
      </Surface>
    </RNModal>
  );
}
