import { Ionicons } from '@expo/vector-icons';
import type { ComponentProps } from 'react';
import { Pressable, ScrollView, View } from 'react-native';

import { MIN_TOUCH } from '../theme/tokens';
import { useTheme } from '../theme/ThemeProvider';
import { Text } from './Text';

type IconName = ComponentProps<typeof Ionicons>['name'];

/** Filtro seleccionable (estado, sector, categoría). */
export function Chip({
  label,
  selected = false,
  onPress,
  icon,
  count,
  testID,
}: {
  label: string;
  selected?: boolean;
  onPress: () => void;
  icon?: IconName;
  count?: number;
  testID?: string;
}) {
  const t = useTheme();
  const fg = selected ? t.colors.onPrimary : t.colors.text;
  return (
    <Pressable
      testID={testID}
      accessibilityRole="button"
      accessibilityState={{ selected }}
      accessibilityLabel={count != null ? `${label}, ${count}` : label}
      onPress={onPress}
      hitSlop={4}
      style={({ pressed }) => ({
        minHeight: MIN_TOUCH - 8,
        paddingHorizontal: t.spacing.md,
        borderRadius: t.radius.pill,
        borderWidth: 1,
        borderColor: selected ? t.colors.primary : t.colors.border,
        backgroundColor: selected ? t.colors.primary : t.colors.surface,
        flexDirection: 'row',
        alignItems: 'center',
        gap: 6,
        opacity: pressed ? 0.85 : 1,
      })}
    >
      {icon ? <Ionicons name={icon} size={16} color={fg} /> : null}
      <Text variant="label" style={{ color: fg }}>
        {label}
        {count != null ? ` · ${count}` : ''}
      </Text>
    </Pressable>
  );
}

/** Fila horizontal desplazable de chips de una sola selección. */
export function ChipGroup<V extends string | number | null>({
  options,
  value,
  onChange,
  testIDPrefix,
}: {
  options: { value: V; label: string; count?: number }[];
  value: V;
  onChange: (value: V) => void;
  testIDPrefix?: string;
}) {
  const t = useTheme();
  return (
    <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={{ gap: t.spacing.sm, paddingVertical: t.spacing.xs }}>
      {options.map((o) => (
        <Chip
          key={String(o.value)}
          label={o.label}
          count={o.count}
          selected={o.value === value}
          onPress={() => onChange(o.value)}
          testID={testIDPrefix ? `${testIDPrefix}-${String(o.value)}` : undefined}
        />
      ))}
    </ScrollView>
  );
}

/** Selector de cantidad con botones grandes. */
export function Stepper({
  value,
  onChange,
  min = 1,
  max = 999,
  label = 'Cantidad',
  testID,
}: {
  value: number;
  onChange: (value: number) => void;
  min?: number;
  max?: number;
  label?: string;
  testID?: string;
}) {
  const t = useTheme();
  const btn = (icon: IconName, next: number, disabled: boolean, a11y: string, id: string) => (
    <Pressable
      testID={testID ? `${testID}-${id}` : undefined}
      accessibilityRole="button"
      accessibilityLabel={a11y}
      disabled={disabled}
      onPress={() => onChange(next)}
      style={{
        width: MIN_TOUCH,
        height: MIN_TOUCH,
        borderRadius: t.radius.md,
        borderWidth: 1,
        borderColor: t.colors.border,
        alignItems: 'center',
        justifyContent: 'center',
        opacity: disabled ? 0.4 : 1,
        backgroundColor: t.colors.surface,
      }}
    >
      <Ionicons name={icon} size={22} color={t.colors.text} />
    </Pressable>
  );
  return (
    <View style={{ flexDirection: 'row', alignItems: 'center', gap: t.spacing.sm }} accessibilityLabel={`${label}: ${value}`}>
      {btn('remove', Math.max(min, value - 1), value <= min, `Restar uno a ${label.toLowerCase()}`, 'minus')}
      <Text variant="subtitle" style={{ minWidth: 32, textAlign: 'center' }} testID={testID ? `${testID}-value` : undefined}>
        {value}
      </Text>
      {btn('add', Math.min(max, value + 1), value >= max, `Sumar uno a ${label.toLowerCase()}`, 'plus')}
    </View>
  );
}

/** Fila de lista con título, detalle y acción a la derecha. */
export function ListRow({
  title,
  subtitle,
  right,
  onPress,
  testID,
}: {
  title: string;
  subtitle?: string | null;
  right?: React.ReactNode;
  onPress?: () => void;
  testID?: string;
}) {
  const t = useTheme();
  const content = (
    <View style={{ flexDirection: 'row', alignItems: 'center', gap: t.spacing.md, paddingVertical: t.spacing.sm, minHeight: MIN_TOUCH }}>
      <View style={{ flex: 1 }}>
        <Text variant="body" style={{ fontWeight: '600' }}>
          {title}
        </Text>
        {subtitle ? (
          <Text variant="caption" tone="muted">
            {subtitle}
          </Text>
        ) : null}
      </View>
      {right}
    </View>
  );
  if (!onPress) return <View testID={testID}>{content}</View>;
  return (
    <Pressable testID={testID} accessibilityRole="button" accessibilityLabel={subtitle ? `${title}. ${subtitle}` : title} onPress={onPress}>
      {({ pressed }) => <View style={{ opacity: pressed ? 0.7 : 1 }}>{content}</View>}
    </Pressable>
  );
}
