import { useLocalSearchParams, useRouter } from 'expo-router';
import { useState } from 'react';
import { Switch, View } from 'react-native';

import { FeatureScreen, NoAccess } from '@/features/access/NoAccess';
import { usePermission } from '@/features/access/useCapabilities';
import { isApiError } from '@/services/api/errors';
import { useIdempotencyKey } from '@/services/api/idempotency';
import { useApiMutation } from '@/services/query/useApiMutation';
import { Button, Chip, ErrorState, Input, Loader, Screen, Text, useTheme } from '@/ui';

import { type EntrepreneurDetail, type EntrepreneurInput, marketApi } from '../api';
import { mk, useEntrepreneur, useEntrepreneurs } from '../hooks';
import { invalidColors } from '../validation';

/** Alta (id = "new") o edición de la ficha del emprendedor, con grupos y manual de marca. */
export function EntrepreneurFormScreen() {
  const id = useLocalSearchParams<{ id: string }>().id;
  const isNew = id === 'new';
  const allowed = usePermission(isNew ? 'market.create' : 'market.update');
  return <FeatureScreen feature="market">{allowed ? <Loaded id={isNew ? null : Number(id)} /> : <NoAccess />}</FeatureScreen>;
}

function Loaded({ id }: { id: number | null }) {
  const ent = useEntrepreneur(id ?? 0, id !== null);
  if (id !== null && !ent.data) return ent.error ? <ErrorState message={ent.error.message} onRetry={() => void ent.refetch()} /> : <Loader fullScreen />;
  return <Form ent={ent.data ?? null} />;
}

function Form({ ent }: { ent: EntrepreneurDetail | null }) {
  const t = useTheme();
  const router = useRouter();
  const keys = useIdempotencyKey();
  const groups = useEntrepreneurs().data?.groups ?? [];
  const [f, setF] = useState<EntrepreneurInput>({
    business_name: ent?.business_name ?? '',
    description: ent?.description ?? '',
    payment_alias: ent?.payment_alias ?? '',
    is_active: ent?.is_active ?? true,
    group_ids: ent?.groups.map((g) => g.id) ?? [],
    brand_tagline: ent?.brand.tagline ?? '',
    brand_colors: ent?.brand.colors.join(', ') ?? '',
    brand_font_primary: ent?.brand.font_primary ?? '',
    brand_font_secondary: ent?.brand.font_secondary ?? '',
    brand_values: ent?.brand.values ?? '',
    brand_usage: ent?.brand.usage ?? '',
  });
  const set = <K extends keyof EntrepreneurInput>(k: K, v: EntrepreneurInput[K]) => setF((p) => ({ ...p, [k]: v }));
  const toggleGroup = (gid: number) => set('group_ids', f.group_ids.includes(gid) ? f.group_ids.filter((x) => x !== gid) : [...f.group_ids, gid]);
  const save = useApiMutation((input: EntrepreneurInput) => marketApi.saveEntrepreneur(ent?.id ?? null, input, keys.keyFor(input)), {
    invalidate: [mk.all],
    success: (r) => r.message ?? 'Emprendedor guardado',
    toastErrors: true,
    onSuccess: (r) => {
      keys.reset();
      if (ent) router.back();
      else router.replace({ pathname: '/market/entrepreneurs/[id]', params: { id: String(r.data.id) } });
    },
  });
  const fe = (k: string) => (isApiError(save.error) ? save.error.fieldError(k) : undefined);
  const badColors = invalidColors(f.brand_colors);
  const valid = f.business_name.trim().length > 0 && badColors.length === 0;

  return (
    <Screen>
      <Text variant="title">{ent ? `Editar ${ent.business_name}` : 'Nuevo emprendedor'}</Text>
      <Input label="Nombre del emprendimiento" value={f.business_name} onChangeText={(v) => set('business_name', v)} maxLength={255} error={fe('business_name')} testID="ent-name" />
      <Input label="Descripción" value={f.description} onChangeText={(v) => set('description', v)} multiline maxLength={5000} />
      <Input label="Alias de pago" value={f.payment_alias} onChangeText={(v) => set('payment_alias', v)} maxLength={60} autoCapitalize="none" error={fe('payment_alias')} />
      <View style={{ flexDirection: 'row', alignItems: 'center', gap: t.spacing.sm }}>
        <Switch value={f.is_active} onValueChange={(v) => set('is_active', v)} accessibilityLabel="Emprendedor activo" />
        <Text>Activo</Text>
      </View>
      {groups.length ? (
        <View style={{ gap: t.spacing.xs }}>
          <Text variant="label">Grupos</Text>
          <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: t.spacing.sm }}>
            {groups.map((g) => (
              <Chip key={g.id} label={g.name} selected={f.group_ids.includes(g.id)} onPress={() => toggleGroup(g.id)} />
            ))}
          </View>
        </View>
      ) : null}
      <Text variant="subtitle">Manual de marca</Text>
      <Input label="Frase / tagline" value={f.brand_tagline} onChangeText={(v) => set('brand_tagline', v)} maxLength={255} />
      <Input
        label="Colores (hex, separados por coma)"
        value={f.brand_colors}
        onChangeText={(v) => set('brand_colors', v)}
        autoCapitalize="none"
        placeholder="#1e8081, #c94a2d"
        error={badColors.length ? `Color inválido: ${badColors.join(', ')}` : fe('brand_colors')}
        maxLength={255}
      />
      <Input label="Tipografía principal" value={f.brand_font_primary} onChangeText={(v) => set('brand_font_primary', v)} maxLength={80} />
      <Input label="Tipografía secundaria" value={f.brand_font_secondary} onChangeText={(v) => set('brand_font_secondary', v)} maxLength={80} />
      <Input label="Valores" value={f.brand_values} onChangeText={(v) => set('brand_values', v)} multiline maxLength={2000} />
      <Input label="Uso de la marca" value={f.brand_usage} onChangeText={(v) => set('brand_usage', v)} multiline maxLength={3000} />
      <Button label="Guardar" icon="save-outline" fullWidth disabled={!valid} loading={save.isPending} onPress={() => save.mutate(f)} testID="ent-save" />
    </Screen>
  );
}
