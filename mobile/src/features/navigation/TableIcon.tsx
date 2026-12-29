import { MaterialCommunityIcons } from '@expo/vector-icons';

/** Sillón del prototipo para "Mesas" (Ionicons no tiene uno). */
export function TableIcon({ size, color, active = false }: { size: number; color: string; active?: boolean }) {
  return <MaterialCommunityIcons name={active ? 'sofa-single' : 'sofa-single-outline'} size={size} color={color} />;
}
