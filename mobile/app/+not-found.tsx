import { useRouter } from 'expo-router';

import { EmptyState, Screen } from '@/ui';

export default function NotFound() {
  const router = useRouter();
  return (
    <Screen>
      <EmptyState
        icon="help-circle-outline"
        title="Pantalla no encontrada"
        message="El enlace no corresponde a ninguna pantalla de la app."
        actionLabel="Ir al inicio"
        onAction={() => router.replace('/')}
      />
    </Screen>
  );
}
