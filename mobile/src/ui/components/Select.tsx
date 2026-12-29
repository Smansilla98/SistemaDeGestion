import { Ionicons } from '@expo/vector-icons';
import { useState } from 'react';
import { Pressable, View } from 'react-native';

import { useTheme } from '../theme/ThemeProvider';
import { MIN_TOUCH } from '../theme/tokens';
import { Surface } from './Backdrop';
import { BottomSheet } from './Overlays';
import { Text } from './Text';

export type SelectOption<V extends string | number> = { value: V; label: string; description?: string };

export function Select<V extends string | number>({
  label,
  value,
  options,
  onChange,
  placeholder = 'Elegí una opción',
  error,
  disabled = false,
}: {
  label: string;
  value: V | null;
  options: SelectOption<V>[];
  onChange: (value: V) => void;
  placeholder?: string;
  error?: string;
  disabled?: boolean;
}) {
  const t = useTheme();
  const [open, setOpen] = useState(false);
  const selected = options.find((o) => o.value === value);

  return (
    <View style={{ gap: t.spacing.xs }}>
      <Text variant="label">{label}</Text>
      <Pressable
        accessibilityRole="button"
        accessibilityLabel={`${label}: ${selected?.label ?? placeholder}`}
        accessibilityState={{ disabled, expanded: open }}
        disabled={disabled}
        onPress={() => setOpen(true)}
        style={{
          minHeight: MIN_TOUCH,
          borderWidth: error ? 2 : 1,
          borderColor: error ? t.colors.danger : t.colors.border,
          borderRadius: t.radius.md,
          backgroundColor: t.colors.surface,
          paddingHorizontal: t.spacing.md,
          flexDirection: 'row',
          alignItems: 'center',
          justifyContent: 'space-between',
          opacity: disabled ? 0.55 : 1,
        }}
      >
        <Surface>
          <Text tone={selected ? 'default' : 'muted'}>{selected?.label ?? placeholder}</Text>
        </Surface>
        <Ionicons name="chevron-down" size={18} color={t.colors.textMuted} />
      </Pressable>
      {error ? (
        <Text variant="caption" tone="danger">
          {error}
        </Text>
      ) : null}
      <BottomSheet visible={open} onClose={() => setOpen(false)} title={label}>
        <View>
        {options.map((o) => {
          const active = o.value === value;
          return (
            <Pressable
              key={String(o.value)}
              accessibilityRole="radio"
              accessibilityState={{ selected: active }}
              accessibilityLabel={o.label}
              onPress={() => {
                onChange(o.value);
                setOpen(false);
              }}
              style={{
                minHeight: MIN_TOUCH,
                paddingVertical: t.spacing.sm,
                flexDirection: 'row',
                alignItems: 'center',
                justifyContent: 'space-between',
                borderBottomWidth: 1,
                borderBottomColor: t.colors.border,
              }}
            >
              <View style={{ flex: 1 }}>
                <Text>{o.label}</Text>
                {o.description ? (
                  <Text variant="caption" tone="muted">
                    {o.description}
                  </Text>
                ) : null}
              </View>
              {active ? <Ionicons name="checkmark" size={20} color={t.colors.primary} /> : null}
            </Pressable>
          );
        })}
        </View>
      </BottomSheet>
    </View>
  );
}
