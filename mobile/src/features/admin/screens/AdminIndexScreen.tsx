import { Ionicons } from '@expo/vector-icons';
import { type Href, useRouter } from 'expo-router';
import { ScrollView, View } from 'react-native';

import { useFeatureContext } from '@/features/access/useCapabilities';
import { Card, EmptyState, Text, useTheme } from '@/ui';

type Section = { title: string; description: string; icon: React.ComponentProps<typeof Ionicons>['name']; route: Href; any: string[] };

export const ADMIN_SECTIONS: Section[] = [
  { title: 'Usuarios', description: 'Equipo, roles y contraseñas.', icon: 'people-outline', route: '/users', any: ['users.read'] },
  { title: 'Permisos por rol', description: 'Qué puede hacer cada rol.', icon: 'key-outline', route: '/users/permissions', any: ['permissions.write'] },
  { title: 'Productos', description: 'Catálogo, variantes y precios.', icon: 'pricetags-outline', route: '/products', any: ['products.write'] },
  { title: 'Catálogo', description: 'Categorías, sectores y descuentos.', icon: 'albums-outline', route: '/catalog', any: ['catalog.write'] },
  { title: 'Cajas', description: 'Cajas registradoras.', icon: 'wallet-outline', route: '/admin/registers', any: ['cash.registers'] },
  { title: 'Medios de cobro', description: 'Activos, alias y CVU.', icon: 'card-outline', route: '/admin/payment-methods', any: ['payment-methods.write'] },
  { title: 'Clientes', description: 'Clientes frecuentes.', icon: 'person-outline', route: '/admin/clients', any: ['clients.read'] },
  { title: 'Eventos', description: 'Eventos con fecha.', icon: 'calendar-outline', route: '/admin/events', any: ['events.read'] },
  { title: 'Actividades recurrentes', description: 'Lo que se repite cada semana.', icon: 'repeat-outline', route: '/admin/recurring', any: ['events.read'] },
  { title: 'Gastos fijos', description: 'Gastos e ingresos periódicos.', icon: 'receipt-outline', route: '/admin/expenses', any: ['expenses.read'] },
  { title: 'Reportes', description: 'Ventas, productos y personal.', icon: 'bar-chart-outline', route: '/reports', any: ['reports.read'] },
];

/** Puertas de entrada a la administración, filtradas por permiso. */
export function AdminIndexScreen() {
  const t = useTheme();
  const router = useRouter();
  const ctx = useFeatureContext();
  const perms = new Set(ctx?.user.permissions ?? []);
  const superadmin = ctx?.user.role === 'SUPERADMIN';
  const visible = ADMIN_SECTIONS.filter((s) => superadmin || s.any.some((p) => perms.has(p)));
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
