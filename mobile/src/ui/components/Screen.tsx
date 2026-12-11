import type { ReactNode } from 'react';
import { KeyboardAvoidingView, Platform, ScrollView, useWindowDimensions, View, type ViewStyle } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { useTheme } from '../theme/ThemeProvider';
import { TABLET_BREAKPOINT } from '../theme/tokens';

/**
 * Contenedor de pantalla: safe area, scroll opcional, teclado, y ancho máximo en tablet.
 */
export function Screen({
  children,
  scroll = true,
  maxWidth = 720,
  edges = ['bottom'],
  contentStyle,
}: {
  children: ReactNode;
  scroll?: boolean;
  maxWidth?: number;
  edges?: ('top' | 'bottom' | 'left' | 'right')[];
  contentStyle?: ViewStyle;
}) {
  const t = useTheme();
  const { width } = useWindowDimensions();
  const isTablet = width >= TABLET_BREAKPOINT;
  const inner: ViewStyle = {
    padding: isTablet ? t.spacing.xl : t.spacing.lg,
    gap: t.spacing.lg,
    width: '100%',
    maxWidth,
    alignSelf: 'center',
    ...contentStyle,
  };

  return (
    <SafeAreaView edges={edges} style={{ flex: 1, backgroundColor: t.colors.background }}>
      <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={{ flex: 1 }}>
        {scroll ? (
          <ScrollView contentContainerStyle={{ flexGrow: 1 }} keyboardShouldPersistTaps="handled">
            <View style={inner}>{children}</View>
          </ScrollView>
        ) : (
          <View style={[{ flex: 1 }, inner]}>{children}</View>
        )}
      </KeyboardAvoidingView>
    </SafeAreaView>
  );
}

export function useIsTablet(): boolean {
  return useWindowDimensions().width >= TABLET_BREAKPOINT;
}
