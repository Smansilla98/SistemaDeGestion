import { Ionicons } from '@expo/vector-icons';
import { useRouter } from 'expo-router';
import { ScrollView, View } from 'react-native';

import { useFeatureContext } from '@/features/access/useCapabilities';
import { Card, EmptyState, Text, useTheme } from '@/ui';

import { visibleAdminSections } from '../sections';

/** Puertas de entrada a la administración, filtradas por permiso y licencia. */
export function AdminIndexScreen() {
  const t = useTheme();
  const router = useRouter();
  const ctx = useFeatureContext();
  const visible = visibleAdminSections(ctx?.user);
  return (
    <ScrollView style={{ backgroundColor: t.colors.background }} contentContainerStyle={{ padding: t.spacing.lg, gap: t.spacing.sm, maxWidth: 900, width: '100%', alignSelf: 'center' }}>
      {visible.length === 0 ? <EmptyState title="Sin secciones de administración" icon="lock-closed-outline" /> : null}
      {visible.map((s) => (
        <Card key={s.title} onPress={() => router.push(s.route)} accessibilityLabel={`${s.title}. ${s.description}`}>
          <View style={{ flexDirection: 'row', alignItems: 'center', gap: t.spacing.md }}>
            <Ionicons name={s.icon} size={26} color={t.colors.primary} />
            <View style={{ flex: 1 }}>
              <Text variant="subtitle">{s.title}</Text>
              <Text variant="caption" tone="muted">
                {s.description}
              </Text>
            </View>
            <Ionicons name="chevron-forward" size={20} color={t.colors.textMuted} />
          </View>
        </Card>
      ))}
    </ScrollView>
  );
}
