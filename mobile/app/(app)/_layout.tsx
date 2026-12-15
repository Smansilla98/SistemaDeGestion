import { Ionicons } from '@expo/vector-icons';
import { Stack, useRouter } from 'expo-router';
import { useEffect } from 'react';
import { Pressable, View } from 'react-native';

import { getEnv } from '@/core/config/env';
import { NotificationsBell } from '@/features/notifications/NotificationsBell';
import { OfflineBanner } from '@/features/offline/OfflineBanner';
import { registerPushDevice } from '@/features/notifications/push';
import { usePushNavigation } from '@/features/notifications/usePushNavigation';
import { useSessionStore } from '@/features/auth/store/sessionStore';
import { useTheme } from '@/ui';

/** Grupo protegido: solo con sesión iniciada y sucursal elegida (guard en app/_layout.tsx). */
export default function AppLayout() {
  const t = useTheme();
  const router = useRouter();
  const userId = useSessionStore((s) => s.user?.id);
  const branchId = useSessionStore((s) => s.user?.restaurant_id);

  // Push: una vez por usuario y sucursal (el dispositivo queda asociado a la sucursal actual).
  useEffect(() => {
    if (userId) void registerPushDevice();
  }, [userId, branchId]);
  usePushNavigation(!!userId);

  return (
    <View style={{ flex: 1 }}>
    <Stack
      screenOptions={{
        headerStyle: { backgroundColor: t.colors.surface },
        headerTintColor: t.colors.text,
        contentStyle: { backgroundColor: t.colors.background },
        headerBackButtonDisplayMode: 'minimal',
      }}
    >
      <Stack.Screen
        name="index"
        options={{
          title: getEnv().brand.name,
          headerRight: () => (
            <View style={{ flexDirection: 'row', alignItems: 'center', gap: t.spacing.sm }}>
            <NotificationsBell />
            <Pressable
              testID="open-profile"
              accessibilityRole="button"
              accessibilityLabel="Mi perfil"
              hitSlop={12}
              onPress={() => router.push('/profile')}
              style={{ padding: t.spacing.xs }}
            >
              <Ionicons name="person-circle-outline" size={30} color={t.colors.primary} />
            </Pressable>
            </View>
          ),
        }}
      />
      <Stack.Screen name="profile" options={{ title: 'Mi perfil' }} />
      <Stack.Screen name="switch-branch" options={{ title: 'Sucursal', presentation: 'modal' }} />
      <Stack.Screen name="feature/[id]" options={{ title: '' }} />
      <Stack.Screen name="tables/index" options={{ title: 'Mesas' }} />
      <Stack.Screen name="tables/[id]/index" options={{ title: 'Mesa' }} />
      <Stack.Screen name="tables/[id]/edit" options={{ title: 'Mesa', presentation: 'modal' }} />
      <Stack.Screen name="tables/[id]/reserve" options={{ title: 'Reserva', presentation: 'modal' }} />
      <Stack.Screen name="tables/editor" options={{ title: 'Editar salón' }} />
      <Stack.Screen name="orders/index" options={{ title: 'Pedidos' }} />
      <Stack.Screen name="orders/new" options={{ title: 'Nuevo pedido' }} />
      <Stack.Screen name="orders/[id]" options={{ title: 'Pedido' }} />
      <Stack.Screen name="kitchen/index" options={{ title: 'Cocina' }} />
      <Stack.Screen name="cash/index" options={{ title: 'Caja' }} />
      <Stack.Screen name="cash/pay/[tableId]" options={{ title: 'Cobrar mesa' }} />
      <Stack.Screen name="cash/close" options={{ title: 'Cierre de caja', presentation: 'modal' }} />
      <Stack.Screen name="cash/sessions/index" options={{ title: 'Historial de cajas' }} />
      <Stack.Screen name="cash/sessions/[id]" options={{ title: 'Caja' }} />
      <Stack.Screen name="quick-sale" options={{ title: 'Venta rápida' }} />
      <Stack.Screen name="radio" options={{ title: 'Conur TV' }} />
      <Stack.Screen name="workshops/index" options={{ title: 'Talleres' }} />
      <Stack.Screen name="workshops/[id]/index" options={{ title: 'Taller' }} />
      <Stack.Screen name="workshops/[id]/enrollments" options={{ title: 'Inscripciones' }} />
      <Stack.Screen name="workshops/[id]/evaluations" options={{ title: 'Evaluaciones' }} />
      <Stack.Screen name="workshops/[id]/attendance/[session]" options={{ title: 'Asistencia' }} />
      <Stack.Screen name="agenda" options={{ title: 'Agenda' }} />
      <Stack.Screen name="stock/index" options={{ title: 'Stock' }} />
      <Stack.Screen name="stock/conteo" options={{ title: 'Conteo de inventario' }} />
      <Stack.Screen name="stock/reset" options={{ title: 'Puesta a punto' }} />
      <Stack.Screen name="products/index" options={{ title: 'Productos' }} />
      <Stack.Screen name="products/[id]" options={{ title: 'Producto' }} />
      <Stack.Screen name="products/pricing" options={{ title: 'Precios masivos' }} />
      <Stack.Screen name="catalog" options={{ title: 'Catálogo' }} />
      <Stack.Screen name="dashboard" options={{ title: 'Resumen' }} />
      <Stack.Screen name="reports" options={{ title: 'Reportes' }} />
      <Stack.Screen name="notifications" options={{ title: 'Notificaciones' }} />
      <Stack.Screen name="admin/index" options={{ title: 'Administración' }} />
      <Stack.Screen name="admin/clients" options={{ title: 'Clientes' }} />
      <Stack.Screen name="admin/events" options={{ title: 'Eventos' }} />
      <Stack.Screen name="admin/recurring" options={{ title: 'Actividades recurrentes' }} />
      <Stack.Screen name="admin/expenses" options={{ title: 'Gastos fijos' }} />
      <Stack.Screen name="admin/registers" options={{ title: 'Cajas' }} />
      <Stack.Screen name="admin/payment-methods" options={{ title: 'Medios de cobro' }} />
      <Stack.Screen name="users/index" options={{ title: 'Usuarios' }} />
      <Stack.Screen name="users/[id]" options={{ title: 'Usuario' }} />
      <Stack.Screen name="users/permissions" options={{ title: 'Permisos' }} />
      <Stack.Screen name="offline" options={{ title: 'Envíos pendientes' }} />
      <Stack.Screen name="contacts/index" options={{ title: 'Contactos' }} />
      <Stack.Screen name="contacts/[id]" options={{ title: 'Contacto' }} />
      <Stack.Screen name="forms/index" options={{ title: 'Formularios' }} />
      <Stack.Screen name="forms/new" options={{ title: 'Vincular formulario', presentation: 'modal' }} />
      <Stack.Screen name="forms/[id]" options={{ title: 'Formulario' }} />
      <Stack.Screen name="market/index" options={{ title: 'Mercado' }} />
      <Stack.Screen name="market/consignments/index" options={{ title: 'Consignaciones' }} />
      <Stack.Screen name="market/consignments/new" options={{ title: 'Recibir consignación', presentation: 'modal' }} />
      <Stack.Screen name="market/consignments/[id]" options={{ title: 'Consignación' }} />
      <Stack.Screen name="market/products/index" options={{ title: 'Productos del mercado' }} />
      <Stack.Screen name="market/products/[id]" options={{ title: 'Producto' }} />
      <Stack.Screen name="market/cycles/index" options={{ title: 'Ciclos de pedido' }} />
      <Stack.Screen name="market/cycles/[id]" options={{ title: 'Ciclo' }} />
      <Stack.Screen name="market/entrepreneurs/index" options={{ title: 'Emprendedores' }} />
      <Stack.Screen name="market/entrepreneurs/[id]/index" options={{ title: 'Emprendedor' }} />
      <Stack.Screen name="market/entrepreneurs/[id]/edit" options={{ title: 'Ficha del emprendedor' }} />
      <Stack.Screen name="conurtv/index" options={{ title: 'Conur TV' }} />
      <Stack.Screen name="conurtv/slot" options={{ title: 'Emisión', presentation: 'modal' }} />
      <Stack.Screen name="conurtv/programs/index" options={{ title: 'Programas' }} />
      <Stack.Screen name="conurtv/programs/[id]" options={{ title: 'Programa' }} />
      <Stack.Screen name="conurtv/operators/index" options={{ title: 'Operadores' }} />
      <Stack.Screen name="conurtv/operators/[id]" options={{ title: 'Operador' }} />
      <Stack.Screen name="conurtv/hours" options={{ title: 'Banco de horas' }} />
      <Stack.Screen name="conurtv/payments/index" options={{ title: 'Pagos de Conur TV' }} />
      <Stack.Screen name="conurtv/payments/[id]" options={{ title: 'Pago' }} />
    </Stack>
    <OfflineBanner />
    </View>
  );
}
