import { View } from 'react-native';

import { useTheme } from '../theme/ThemeProvider';
import { Text } from './Text';

export type BadgeTone = 'neutral' | 'primary' | 'success' | 'warning' | 'danger' | 'info';

export function Badge({ label, tone = 'neutral' }: { label: string; tone?: BadgeTone }) {
  const t = useTheme();
  const c = {
    neutral: { bg: t.colors.surfaceAlt, fg: t.colors.text },
    primary: { bg: t.colors.primary, fg: t.colors.onPrimary },
    success: { bg: t.colors.successBg, fg: t.colors.success },
    warning: { bg: t.colors.warningBg, fg: t.colors.warning },
    danger: { bg: t.colors.dangerBg, fg: t.colors.danger },
    info: { bg: t.colors.infoBg, fg: t.colors.info },
  }[tone];
  return (
    <View
      style={{
        alignSelf: 'flex-start',
        backgroundColor: c.bg,
        borderRadius: t.radius.pill,
        paddingHorizontal: t.spacing.sm,
        paddingVertical: t.spacing.xxs,
      }}
    >
      <Text variant="caption" style={{ color: c.fg, fontWeight: '600' }}>
        {label}
      </Text>
    </View>
  );
}
