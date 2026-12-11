import { Ionicons } from '@expo/vector-icons';
import type { ComponentProps } from 'react';
import { View } from 'react-native';

import type { FeatureDefinition } from '@/core/features/capabilities';
import { Badge, Card, Text, useTheme } from '@/ui';

export function FeatureTile({ feature, onPress }: { feature: FeatureDefinition; onPress: () => void }) {
  const t = useTheme();
  return (
    <Card
      testID={`feature-${feature.id}`}
      onPress={onPress}
      accessibilityLabel={feature.route ? `${feature.title}. ${feature.description}` : `${feature.title}. ${feature.description}. Disponible en la ${feature.stage}.`}
      style={{ flex: 1, minHeight: 132 }}
    >
      <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'flex-start' }}>
        <Ionicons name={feature.icon as ComponentProps<typeof Ionicons>['name']} size={28} color={t.colors.primary} />
        {feature.route ? null : <Badge label="Próximamente" tone="neutral" />}
      </View>
      <Text variant="subtitle">{feature.title}</Text>
      <Text variant="caption" tone="muted" numberOfLines={2}>
        {feature.description}
      </Text>
    </Card>
  );
}
