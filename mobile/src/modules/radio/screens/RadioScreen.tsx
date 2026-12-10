import { useQuery } from '@tanstack/react-query';
import { useState } from 'react';
import { RefreshControl, ScrollView, View } from 'react-native';

import { formatDateTime } from '@/core/format/dates';
import { useApiMutation } from '@/services/query/useApiMutation';
import { Badge, Card, ChipGroup, EmptyState, ListRow, PriceDisplay, QueryView, Text, useTheme } from '@/ui';

import { radioApi } from '../api';

const KEY = ['radio'] as const;
type Tab = 'emisiones' | 'avisos' | 'banco' | 'perfil';

const fmtDay = (iso: string) => {
  const [, m, d] = iso.split('-');
  return `${d}/${m}`;
};

/** Panel del operador: próximas emisiones con compañeros, avisos, banco de horas y disponibilidad. */
export function RadioScreen() {
  const t = useTheme();
  const [tab, setTab] = useState<Tab>('emisiones');
  const agenda = useQuery({ queryKey: [...KEY, 'agenda'], queryFn: radioApi.agenda });
  const avisos = useQuery({ queryKey: [...KEY, 'avisos'], queryFn: radioApi.avisos });
  const leer = useApiMutation((id: number) => radioApi.leer(id), { invalidate: [KEY] });
  const unread = (avisos.data ?? []).filter((a) => !a.read).length;

  return (
    <ScrollView
      style={{ backgroundColor: t.colors.background }}
      contentContainerStyle={{ padding: t.spacing.lg, gap: t.spacing.md, maxWidth: 900, width: '100%', alignSelf: 'center' }}
      refreshControl={<RefreshControl refreshing={agenda.isRefetching} onRefresh={() => void Promise.all([agenda.refetch(), avisos.refetch()])} />}
    >
      <QueryView query={agenda} loadingLabel="Cargando tu agenda…">
        {(a) =>
          !a.operador ? (
            <EmptyState title="Tu cuenta todavía no está vinculada" message="Pedile a la coordinación de Conur TV que te vincule como operador." icon="radio-outline" />
          ) : (
            <>
              <Text variant="title">Hola, {a.operador.name}</Text>
              <ChipGroup
                testIDPrefix="radio-tab"
                value={tab}
                onChange={setTab}
                options={[
                  { value: 'emisiones', label: 'Emisiones', count: a.emisiones.length },
                  { value: 'avisos', label: 'Avisos', count: unread || undefined },
                  { value: 'banco', label: 'Mis horas' },
                  { value: 'perfil', label: 'Disponibilidad' },
                ]}
              />
              {tab === 'emisiones' ? (
                a.emisiones.length ? (
                  a.emisiones.map((e) => (
                    <Card key={e.id} testID={`emision-${e.id}`}>
                      <View style={{ flexDirection: 'row', justifyContent: 'space-between' }}>
                        <Text variant="subtitle">
                          {fmtDay(e.date)} · {e.start}–{e.end}
                        </Text>
                        {e.cancelled ? <Badge label="Suspendida" tone="danger" /> : <Badge label="Programada" tone="success" />}
                      </View>
                      <Text style={{ fontWeight: '600' }}>{e.program}</Text>
                      {e.host ? <Text variant="caption" tone="muted">Conduce {e.host}</Text> : null}
                      <Text variant="caption">{e.companeros.length ? `Con ${e.companeros.join(', ')}` : 'Sin compañeros asignados'}</Text>
                      {e.notes ? <Text variant="caption">{e.notes}</Text> : null}
                    </Card>
                  ))
                ) : (
                  <EmptyState title="Sin emisiones próximas" icon="calendar-outline" />
                )
              ) : null}
              {tab === 'avisos' ? (
                <Card>
                  {(avisos.data ?? []).length === 0 ? <Text tone="muted">No tenés avisos.</Text> : null}
                  {(avisos.data ?? []).map((n) => (
                    <ListRow
                      key={n.id}
                      testID={`aviso-${n.id}`}
                      title={`${n.read ? '' : '● '}${n.title}`}
                      subtitle={`${n.message ?? ''}${n.created_at ? ` · ${formatDateTime(n.created_at)}` : ''}`}
                      onPress={n.read ? undefined : () => leer.mutate(n.id)}
                      right={n.read ? <Text variant="caption" tone="muted">Leído</Text> : <Text tone="primary">Marcar leído</Text>}
                    />
                  ))}
                </Card>
              ) : null}
              {tab === 'banco' ? (
                a.banco ? (
                  <>
                    <Card>
                      <Text variant="subtitle">{a.banco.mes}</Text>
                      <View style={{ flexDirection: 'row', justifyContent: 'space-between' }}>
                        <Text>Horas</Text>
                        <Text style={{ fontWeight: '700' }}>{a.banco.horas}</Text>
                      </View>
                      <View style={{ flexDirection: 'row', justifyContent: 'space-between' }}>
                        <Text>Monto del mes</Text>
                        <PriceDisplay cents={a.banco.monto} />
                      </View>
                      <View style={{ flexDirection: 'row', justifyContent: 'space-between' }}>
                        <Text>Pendiente de cobro</Text>
                        <PriceDisplay cents={a.banco.pendiente} variant="subtitle" />
                      </View>
                    </Card>
                    <Card>
                      <Text variant="subtitle">Detalle</Text>
                      {a.banco.filas.map((f, i) => (
                        <ListRow key={i} title={`${fmtDay(f.date)} · ${f.task}`} subtitle={`${f.program ?? ''} ${f.start}–${f.end} · ${f.horas} h${f.paid ? ' · pagada' : ''}`} right={<PriceDisplay cents={f.amount} />} />
                      ))}
                      {a.banco.filas.length === 0 ? <Text tone="muted">Sin horas cargadas este mes.</Text> : null}
                    </Card>
                    {a.banco.pagos.length ? (
                      <Card>
                        <Text variant="subtitle">Últimos pagos</Text>
                        {a.banco.pagos.map((p) => (
                          <ListRow key={p.id} title={`${p.numero ?? ''} ${p.concept ?? ''}`} subtitle={p.paid_at} right={<PriceDisplay cents={p.amount} />} />
                        ))}
                      </Card>
                    ) : null}
                  </>
                ) : (
                  <EmptyState title="Sin banco de horas" icon="time-outline" />
                )
              ) : null}
              {tab === 'perfil' ? (
                <>
                  <Card>
                    <Text variant="subtitle">Mi disponibilidad</Text>
                    {a.disponibilidad.map((d, i) => (
                      <ListRow key={i} title={d.dia} subtitle={`${d.desde} a ${d.hasta}`} />
                    ))}
                    {a.disponibilidad.length === 0 ? <Text tone="muted">No cargaste disponibilidad.</Text> : null}
                  </Card>
                  <Card>
                    <Text variant="subtitle">Mis programas</Text>
                    {a.programas.map((p) => (
                      <ListRow key={p.id} title={p.name} subtitle={`${p.host ? `Conduce ${p.host} · ` : ''}${p.duration_minutes} min`} />
                    ))}
                  </Card>
                </>
              ) : null}
            </>
          )
        }
      </QueryView>
    </ScrollView>
  );
}
