import { Ionicons } from '@expo/vector-icons';
import { View } from 'react-native';

import { Badge, Card, Text, useTheme } from '@/ui';

import type { Branch } from '../schemas/auth';

/** Lista de sucursales del usuario (`auth/me.branches`). */
export function BranchList({
  branches,
  currentId,
  pendingId,
  disabled,
  onSelect,
}: {
  branches: Branch[];
  currentId: number | null;
  pendingId: number | null;
  disabled: boolean;
  onSelect: (branch: Branch) => void;
}) {
  const t = useTheme();
  return (
    <View style={{ gap: t.spacing.md }} accessibilityRole="radiogroup">
      {branches.map((b) => {
        const current = b.id === currentId;
        const pending = b.id === pendingId;
        return (
          <Card
            key={b.id}
            testID={`branch-${b.id}`}
            onPress={disabled ? undefined : () => onSelect(b)}
            accessibilityLabel={`${b.name}${current ? ', sucursal actual' : ''}`}
            accessibilityHint="Operar en esta sucursal"
            style={current ? { borderColor: t.colors.primary, borderWidth: 2 } : undefined}
          >
            <View style={{ flexDirection: 'row', alignItems: 'center', gap: t.spacing.md }}>
              <Ionicons name={b.is_main ? 'business' : 'storefront-outline'} size={26} color={t.colors.primary} />
              <View style={{ flex: 1, gap: t.spacing.xxs }}>
                <Text variant="subtitle">{b.name}</Text>
                {b.address ? (
                  <Text variant="caption" tone="muted">
                    {b.address}
                  </Text>
                ) : null}
                <View style={{ flexDirection: 'row', gap: t.spacing.xs, marginTop: t.spacing.xxs }}>
                  {b.is_main ? <Badge label="Principal" tone="info" /> : null}
                  {current ? <Badge label="Actual" tone="primary" /> : null}
                  {pending ? <Badge label="Cambiando…" tone="warning" /> : null}
                </View>
              </View>
              <Ionicons name="chevron-forward" size={20} color={t.colors.textMuted} />
            </View>
          </Card>
        );
      })}
    </View>
  );
}
