import { useLocalSearchParams } from 'expo-router';

import { CATALOG_KINDS, type CatalogKind } from '@/features/catalog/admin';
import { CatalogAdminScreen } from '@/features/catalog/screens/CatalogAdminScreen';

export default function CatalogRoute() {
  const { kind } = useLocalSearchParams<{ kind?: string }>();
  const initial = kind && kind in CATALOG_KINDS ? (kind as CatalogKind) : undefined;
  return <CatalogAdminScreen key={initial} initial={initial} />;
}
