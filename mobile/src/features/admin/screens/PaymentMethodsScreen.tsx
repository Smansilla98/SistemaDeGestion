import { useQuery } from '@tanstack/react-query';
import { useState } from 'react';
import { Image, ScrollView, Switch, View } from 'react-native';

import { paymentLabel } from '@/features/cash/api';
import { isApiError } from '@/services/api/errors';
import { useApiMutation } from '@/services/query/useApiMutation';
import { BottomSheet, Button, Card, Input, QueryView, Text, useTheme } from '@/ui';

import { adminApi, PAYMENT_TYPES, type PaymentConfig } from '../api';

const NEEDS_ACCOUNT = new Set(['TRANSFERENCIA', 'MERCADOPAGO', 'QR']);

/** Medios de cobro: activar/desactivar, nombre visible y datos de cuenta (alias, CVU…) que ve el cliente. */
export function PaymentMethodsScreen() {
  const t = useTheme();
  const q = useQuery({ queryKey: ['admin', 'payment-methods'], queryFn: adminApi.paymentConfigs });
  const [editing, setEditing] = useState<{ type: string; config: PaymentConfig | null } | null>(null);
  const toggle = useApiMutation(
    (v: { type: string; config: PaymentConfig | null; active: boolean }) => adminApi.savePaymentConfig(v.config?.id ?? null, v.type, { is_active: v.active, label: v.config?.label ?? undefined }),
    { invalidate: [['admin', 'payment-methods'], ['cash']] },
  );

  return (
    <ScrollView style={{ backgroundColor: t.colors.background }} contentContainerStyle={{ padding: t.spacing.lg, gap: t.spacing.sm, maxWidth: 900, width: '100%', alignSelf: 'center' }}>
      <Text tone="muted">Los medios activos son los que se ofrecen al cobrar. Si nunca se configuró nada, se usan efectivo, débito, crédito y transferencia.</Text>
      <QueryView query={q}>
        {(configs) => (
          <>
            {PAYMENT_TYPES.map((type) => {
              const c = configs.find((x) => x.type === type) ?? null;
              const active = c ? c.is_active : false;
              return (
                <Card key={type}>
                  <View style={{ flexDirection: 'row', alignItems: 'center', gap: t.spacing.sm }}>
                    <View style={{ flex: 1 }}>
                      <Text variant="subtitle">{c?.label || paymentLabel(type)}</Text>
                      <Text variant="caption" tone="muted">
                        {[c?.alias && `Alias ${c.alias}`, c?.cvu && `CVU ${c.cvu}`, c?.cbu && `CBU ${c.cbu}`, c?.account_holder].filter(Boolean).join(' · ') || (c ? '' : 'Sin configurar')}
                      </Text>
                    </View>
                    <Switch value={active} onValueChange={(v) => toggle.mutate({ type, config: c, active: v })} accessibilityLabel={`${paymentLabel(type)} activo`} testID={`pm-${type}`} />
                  </View>
                  {c?.qr_image_url ? <Image source={{ uri: c.qr_image_url }} style={{ width: 96, height: 96 }} accessibilityLabel="QR de cobro" /> : null}
                  <Button label="Editar datos" variant="ghost" onPress={() => setEditing({ type, config: c })} />
                </Card>
              );
            })}
          </>
        )}
      </QueryView>
      {editing ? <ConfigSheet key={editing.type} type={editing.type} config={editing.config} onClose={() => setEditing(null)} /> : null}
    </ScrollView>
  );
}

function ConfigSheet({ type, config, onClose }: { type: string; config: PaymentConfig | null; onClose: () => void }) {
  const [f, setF] = useState({
    label: config?.label ?? paymentLabel(type),
    alias: config?.alias ?? '',
    cvu: config?.cvu ?? '',
    cbu: config?.cbu ?? '',
    account_holder: config?.account_holder ?? '',
    cuit: config?.cuit ?? '',
    instructions: config?.instructions ?? '',
  });
  const blankToNull = (o: typeof f) => Object.fromEntries(Object.entries(o).map(([k, v]) => [k, v.trim() || null]));
  const save = useApiMutation(() => adminApi.savePaymentConfig(config?.id ?? null, type, { ...blankToNull(f), is_active: config?.is_active ?? true }), {
    invalidate: [['admin', 'payment-methods'], ['cash']],
    success: (r) => r.message ?? 'Guardado',
    onSuccess: onClose,
  });
  const fe = (k: string) => (isApiError(save.error) ? save.error.fieldError(k) : undefined);
  const set = (k: keyof typeof f) => (v: string) => setF((p) => ({ ...p, [k]: v }));
  return (
    <BottomSheet visible onClose={onClose} title={paymentLabel(type)}>
      <Input label="Nombre visible" value={f.label} onChangeText={set('label')} error={fe('label')} />
      {NEEDS_ACCOUNT.has(type) ? (
        <>
          <Input label="Alias" value={f.alias} onChangeText={set('alias')} autoCapitalize="none" error={fe('alias')} />
          <Input label="CVU" value={f.cvu} onChangeText={set('cvu')} keyboardType="number-pad" error={fe('cvu')} />
          <Input label="CBU" value={f.cbu} onChangeText={set('cbu')} keyboardType="number-pad" error={fe('cbu')} />
          <Input label="Titular" value={f.account_holder} onChangeText={set('account_holder')} />
          <Input label="CUIT" value={f.cuit} onChangeText={set('cuit')} keyboardType="number-pad" error={fe('cuit')} />
        </>
      ) : null}
      <Input label="Instrucciones para el cobro" value={f.instructions} onChangeText={set('instructions')} multiline />
      {type === 'QR' || type === 'MERCADOPAGO' ? <Text tone="muted">La imagen del QR se carga desde la web (Configuración → Medios de cobro).</Text> : null}
      <Button label="Guardar" fullWidth disabled={!f.label.trim()} loading={save.isPending} onPress={() => save.mutate(undefined)} />
    </BottomSheet>
  );
}
