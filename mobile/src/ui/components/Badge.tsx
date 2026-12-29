import { View } from 'react-native';

import { useTheme } from '../theme/ThemeProvider';
import { Text } from './Text';

export type BadgeTone = 'neutral' | 'primary' | 'success' | 'warning' | 'danger' | 'info' | 'attention' | 'alert';

export function Badge({ label, tone = 'neutral' }: { label: string; tone?: BadgeTone }) {
  const t = useTheme();
  const c = {
    neutral: { bg: t.colors.surfaceAlt, fg: t.colors.text },
    primary: { bg: t.colors.primary, fg: t.colors.onPrimary },
    success: { bg: t.colors.successBg, fg: t.colors.success },
    warning: { bg: t.colors.warningBg, fg: t.colors.warning },
    danger: { bg: t.colors.dangerBg, fg: t.colors.danger },
    info: { bg: t.colors.infoBg, fg: t.colors.info },
    attention: { bg: t.colors.attentionBg, fg: t.colors.attentionText },
    alert: { bg: t.colors.alertBg, fg: t.colors.alertText },
  }[tone];
  return (
    <View
      style={{
        alignSelf: 'flex-start',
        backgroundColor: c.bg,
        borderRadius: t.radius.pill,
        paddingHorizontal: 10,
        paddingVertical: t.spacing.xs,
      }}
    >
      <Text variant="caption" style={{ color: c.fg, fontWeight: '700', fontVariant: ['tabular-nums'] }}>
        {label}
      </Text>
    </View>
  );
}
