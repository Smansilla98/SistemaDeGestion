import { Ionicons } from '@expo/vector-icons';
import { type Href, useRouter } from 'expo-router';
import { useState } from 'react';
import { Linking, Pressable, RefreshControl, ScrollView, View } from 'react-native';

import { FeatureScreen } from '@/features/access/NoAccess';
import { usePermission } from '@/features/access/useCapabilities';
import { useApiMutation } from '@/services/query/useApiMutation';
import { Badge, Button, Card, QueryView, Select, Text, useTheme, useToast } from '@/ui';
import { MIN_TOUCH } from '@/ui/theme/tokens';

import { conurtvApi, dayLabel, type Grid, type PendingWhatsapp, type Slot } from '../api';
import { tv, useGrid } from '../hooks';

/** Conur TV: grilla semanal (lunes a domingo), avisos de WhatsApp pendientes y accesos a la gestión. */
export function GridScreen() {
  return (
    <FeatureScreen feature="conurtv">
      <GridHome />
    </FeatureScreen>
  );
}

function GridHome() {
  const t = useTheme();
  const router = useRouter();
  const canView = usePermission('radio.view');
  const canHours = usePermission('radio.horas');
  const canPay = usePermission('radio.pagos');
  const links: { label: string; icon: React.ComponentProps<typeof Ionicons>['name']; href: Href; show: boolean }[] = [
    { label: 'Programas', icon: 'albums-outline', href: '/conurtv/programs', show: canView },
    { label: 'Operadores', icon: 'people-outline', href: '/conurtv/operators', show: canView },
    { label: 'Banco de horas', icon: 'time-outline', href: '/conurtv/hours', show: canHours },
    { label: 'Pagos', icon: 'cash-outline', href: '/conurtv/payments', show: canPay },
  ];
  return (
    <View style={{ flex: 1, backgroundColor: t.colors.screen }}>
      <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={{ gap: t.spacing.sm, padding: t.spacing.md }} style={{ flexGrow: 0 }}>
        {links
          .filter((l) => l.show)
          .map((l) => (
            <Button key={l.label} label={l.label} icon={l.icon} variant="secondary" onPress={() => router.push(l.href)} testID={`conurtv-link-${l.label}`} />
          ))}
      </ScrollView>
      {canView ? <Week /> : <Text tone="muted" style={{ padding: t.spacing.lg }}>Tu usuario gestiona horas o pagos; la grilla no está habilitada para tu rol.</Text>}
    </View>
  );
}

function Week() {
  const t = useTheme();
  const router = useRouter();
  const [desde, setDesde] = useState<string | null>(null);
  const [operador, setOperador] = useState<number | null>(null);
  const query = useGrid(desde, operador);

  return (
    <ScrollView
      contentContainerStyle={{ padding: t.spacing.md, paddingTop: 0, gap: t.spacing.md, paddingBottom: 96, maxWidth: 900, width: '100%', alignSelf: 'center' }}
      refreshControl={<RefreshControl refreshing={query.isRefetching} onRefresh={() => void query.refetch()} />}
    >
      <QueryView query={query} loadingLabel="Cargando grilla…">
        {(g) => (
          <>
            {g.pending_whatsapp.length && g.can.update ? <PendingCard items={g.pending_whatsapp} /> : null}
            <View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: t.spacing.sm }}>
              <NavButton icon="chevron-back" label="Semana anterior" onPress={() => setDesde(g.previous)} />
              <Pressable accessibilityRole="button" accessibilityLabel="Ir a esta semana" onPress={() => setDesde(null)} style={{ minHeight: MIN_TOUCH, justifyContent: 'center' }}>
                <Text variant="subtitle" align="center">
                  {dayLabel(g.from)} – {dayLabel(g.to)}
                </Text>
                <Text variant="caption" tone="muted" align="center">
                  Tocá para volver a esta semana
                </Text>
              </Pressable>
              <NavButton icon="chevron-forward" label="Semana siguiente" onPress={() => setDesde(g.next)} />
            </View>
            <Select
              label="Operador"
              value={operador ?? 0}
              options={[{ value: 0, label: 'Todos (con ocupación del espacio)' }, ...g.operators.map((o) => ({ value: o.id, label: o.name }))]}
              onChange={(v) => setOperador(v === 0 ? null : v)}
            />
            {g.days.map((d) => (
              <View key={d.date} style={{ gap: t.spacing.xs }}>
                <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' }}>
                  <Text variant="label">{dayLabel(d.date)}</Text>
                  {g.can.create ? (
                    <Button
                      label="Agregar"
                      icon="add"
                      variant="ghost"
                      onPress={() => router.push({ pathname: '/conurtv/slot', params: { date: d.date, desde: g.from } })}
                      testID={`grid-add-${d.date}`}
                    />
                  ) : null}
                </View>
                {d.slots.length === 0 && d.space.length === 0 ? (
                  <Text variant="caption" tone="muted">
                    Sin emisiones.
                  </Text>
                ) : null}
                {d.slots.map((s) => (
                  <SlotCard key={s.id} s={s} onPress={g.can.update && !s.cancelled ? () => router.push({ pathname: '/conurtv/slot', params: { id: String(s.id), desde: g.from } }) : undefined} />
                ))}
                {d.space.map((b, i) => (
                  <Text key={`${d.date}-sp-${i}`} variant="caption" tone="muted">
                    Espacio ocupado {b.start}–{b.end}
                    {b.label ? ` · ${b.label}` : ''}
                  </Text>
                ))}
              </View>
            ))}
            <Legend g={g} />
          </>
        )}
      </QueryView>
      {query.data?.can.create ? (
        <Button label="Nueva emisión" icon="add" fullWidth onPress={() => router.push({ pathname: '/conurtv/slot', params: { desde: query.data!.from } })} testID="grid-new-slot" />
      ) : null}
    </ScrollView>
  );
}

function NavButton({ icon, label, onPress }: { icon: 'chevron-back' | 'chevron-forward'; label: string; onPress: () => void }) {
  const t = useTheme();
  return (
    <Pressable
      accessibilityRole="button"
      accessibilityLabel={label}
      onPress={onPress}
      style={{ width: MIN_TOUCH, height: MIN_TOUCH, alignItems: 'center', justifyContent: 'center', borderRadius: t.radius.md, borderWidth: 1, borderColor: t.colors.border, backgroundColor: t.colors.surface }}
    >
      <Ionicons name={icon} size={22} color={t.colors.text} />
    </Pressable>
  );
}

export function SlotCard({ s, onPress }: { s: Slot; onPress?: () => void }) {
  const t = useTheme();
  return (
    <Card testID={`slot-${s.id}`} onPress={onPress} accessibilityLabel={`${s.program?.name ?? 'Emisión'} de ${s.start} a ${s.end}`} style={{ borderLeftWidth: 6, borderLeftColor: s.program?.color ?? t.colors.primary }}>
      <View style={{ flexDirection: 'row', justifyContent: 'space-between', gap: t.spacing.sm }}>
        <Text variant="body" style={{ fontWeight: '600', flex: 1, textDecorationLine: s.cancelled ? 'line-through' : 'none' }}>
          {s.start}–{s.end} · {s.program?.name ?? 'Emisión'}
        </Text>
        {s.cancelled ? <Badge label="Cancelada" tone="danger" /> : s.requires_studio ? <Badge label="Estudio" tone="info" /> : null}
      </View>
      <Text variant="caption" tone="muted">
        {s.operators.length ? s.operators.map((o) => o.name).join(', ') : 'Sin operadores'}
        {s.program?.host ? ` · conduce ${s.program.host}` : ''}
      </Text>
      {s.notes ? <Text variant="caption">{s.notes}</Text> : null}
    </Card>
  );
}

function PendingCard({ items }: { items: PendingWhatsapp[] }) {
  const t = useTheme();
  const toast = useToast();
  const sent = useApiMutation((id: number) => conurtvApi.markSent(id), { invalidate: [tv.all], success: 'Aviso marcado como enviado' });
  const open = async (a: PendingWhatsapp) => {
    if (!a.whatsapp_url) return;
    try {
      await Linking.openURL(a.whatsapp_url);
    } catch {
      toast.show('No se pudo abrir WhatsApp en este teléfono.', 'danger');
    }
  };
  return (
    <Card testID="pending-whatsapp">
      <Text variant="subtitle">Avisos por WhatsApp pendientes ({items.length})</Text>
      <Text variant="caption" tone="muted">
        Abrí el mensaje, envialo y marcalo como enviado.
      </Text>
      {items.map((a) => (
        <View key={a.id} style={{ gap: t.spacing.xs, paddingVertical: t.spacing.sm, borderTopWidth: 1, borderTopColor: t.colors.border }}>
          <Text style={{ fontWeight: '600' }}>
            {a.operator ?? 'Operador'} · {a.title}
          </Text>
          {a.message ? (
            <Text variant="caption" numberOfLines={3}>
              {a.message}
            </Text>
          ) : null}
          <View style={{ flexDirection: 'row', gap: t.spacing.sm, flexWrap: 'wrap' }}>
            {a.whatsapp_url ? <Button label="Abrir WhatsApp" icon="logo-whatsapp" onPress={() => void open(a)} testID={`aviso-open-${a.id}`} /> : <Badge label="Sin teléfono" tone="warning" />}
            <Button label="Marcar enviado" variant="secondary" icon="checkmark" loading={sent.isPending && sent.variables === a.id} onPress={() => sent.mutate(a.id)} testID={`aviso-sent-${a.id}`} />
          </View>
        </View>
      ))}
    </Card>
  );
}

function Legend({ g }: { g: Grid }) {
  const t = useTheme();
  const colored = g.programs.filter((p) => p.color);
  if (!colored.length) return null;
  return (
    <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: t.spacing.sm }}>
      {colored.map((p) => (
        <View key={p.id} style={{ flexDirection: 'row', alignItems: 'center', gap: 4 }}>
          <View style={{ width: 12, height: 12, borderRadius: 6, backgroundColor: p.color ?? t.colors.primary }} />
          <Text variant="caption">{p.name}</Text>
        </View>
      ))}
    </View>
  );
}
