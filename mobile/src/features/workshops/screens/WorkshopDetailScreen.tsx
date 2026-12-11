import { useQuery } from '@tanstack/react-query';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useState } from 'react';
import { RefreshControl, ScrollView, View } from 'react-native';

import { toApiDate } from '@/core/format/dates';
import { usePermission } from '@/features/access/useCapabilities';
import { useApiMutation } from '@/services/query/useApiMutation';
import { Badge, BottomSheet, Button, Card, Input, QueryView, Text, useTheme } from '@/ui';

import { addDays, dayLabel, isHhMm, isIsoDate, SESSION_STATUS, WORKSHOP_STATUS, type WorkshopSession, workshopsApi } from '../api';

type SessionAction = { session: WorkshopSession; mode: 'reschedule' | 'cancel' } | null;

export function WorkshopDetailScreen() {
  const t = useTheme();
  const router = useRouter();
  const id = Number(useLocalSearchParams<{ id: string }>().id);
  const canWrite = usePermission('workshops.write');
  const canAttend = usePermission('workshops.attendance');
  const detail = useQuery({ queryKey: ['workshops', 'detail', id], queryFn: () => workshopsApi.show(id) });
  const [genOpen, setGenOpen] = useState(false);
  const [action, setAction] = useState<SessionAction>(null);
  const [showPast, setShowPast] = useState(false);
  const today = toApiDate(new Date());

  return (
    <ScrollView
      style={{ backgroundColor: t.colors.background }}
      contentContainerStyle={{ padding: t.spacing.lg, gap: t.spacing.md, maxWidth: 900, width: '100%', alignSelf: 'center' }}
      refreshControl={<RefreshControl refreshing={detail.isRefetching} onRefresh={() => void detail.refetch()} />}
    >
      <QueryView query={detail}>
        {(w) => {
          const sessions = showPast ? w.sessions : w.sessions.filter((s) => s.date >= today);
          return (
            <>
              <Card>
                <View style={{ flexDirection: 'row', justifyContent: 'space-between', gap: t.spacing.sm }}>
                  <Text variant="title" style={{ flex: 1 }}>
                    {w.name}
                  </Text>
                  <Badge label={WORKSHOP_STATUS[w.status] ?? w.status} tone="info" />
                </View>
                <Text tone="muted">{[w.teacher, w.room].filter(Boolean).join(' · ')}</Text>
                {w.schedules.length ? <Text>{w.schedules.join(' · ')}</Text> : null}
                {w.description ? <Text variant="caption">{w.description}</Text> : null}
                <Text variant="caption" tone="muted">
                  {w.active_count} inscriptos{w.capacity ? ` de ${w.capacity}` : ''}
                </Text>
                <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: t.spacing.sm }}>
                  <Button label="Inscripciones" icon="people-outline" variant="secondary" onPress={() => router.push({ pathname: '/workshops/[id]/enrollments', params: { id: String(id) } })} testID="ws-enrollments" />
                  <Button label="Evaluaciones" icon="ribbon-outline" variant="secondary" onPress={() => router.push({ pathname: '/workshops/[id]/evaluations', params: { id: String(id) } })} />
                  {canWrite ? <Button label="Generar clases" icon="calendar-outline" variant="ghost" onPress={() => setGenOpen(true)} testID="ws-generate" /> : null}
                </View>
              </Card>
              <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' }}>
                <Text variant="subtitle">Clases</Text>
                <Button label={showPast ? 'Ocultar pasadas' : 'Ver pasadas'} variant="ghost" onPress={() => setShowPast((v) => !v)} />
              </View>
              {sessions.length === 0 ? <Text tone="muted">No hay clases {showPast ? '' : 'próximas '}cargadas.</Text> : null}
              {sessions.map((s) => {
                const cancelled = s.status === 'CANCELADA';
                return (
                  <Card key={s.id} testID={`ws-session-${s.id}`}>
                    <View style={{ flexDirection: 'row', justifyContent: 'space-between', gap: t.spacing.sm }}>
                      <Text variant="subtitle" style={{ textDecorationLine: cancelled ? 'line-through' : 'none' }}>
                        {dayLabel(s.date)} · {s.start}–{s.end}
                      </Text>
                      <Badge label={SESSION_STATUS[s.status] ?? s.status} tone={cancelled ? 'danger' : s.status === 'REPROGRAMADA' ? 'warning' : 'neutral'} />
                    </View>
                    {s.note ? <Text variant="caption">{s.note}</Text> : null}
                    {s.attendance_taken ? <Text variant="caption" tone="success">Asistencia tomada</Text> : null}
                    {!cancelled ? (
                      <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: t.spacing.sm }}>
                        {canAttend ? (
                          <Button
                            label={s.attendance_taken ? 'Ver asistencia' : 'Tomar asistencia'}
                            icon="checkbox-outline"
                           
                            onPress={() => router.push({ pathname: '/workshops/[id]/attendance/[session]', params: { id: String(id), session: String(s.id) } })}
                            testID={`ws-attendance-${s.id}`}
                          />
                        ) : null}
                        {canWrite ? <Button label="Reprogramar" variant="secondary" onPress={() => setAction({ session: s, mode: 'reschedule' })} /> : null}
                        {canWrite ? <Button label="Suspender" variant="ghost" onPress={() => setAction({ session: s, mode: 'cancel' })} /> : null}
                      </View>
                    ) : null}
                  </Card>
                );
              })}
            </>
          );
        }}
      </QueryView>
      <GenerateSheet key={genOpen ? 'open' : 'closed'} visible={genOpen} workshopId={id} today={today} onClose={() => setGenOpen(false)} />
      <SessionSheet key={action ? `${action.mode}-${action.session.id}` : 'none'} workshopId={id} action={action} onClose={() => setAction(null)} />
    </ScrollView>
  );
}

function GenerateSheet({ visible, workshopId, today, onClose }: { visible: boolean; workshopId: number; today: string; onClose: () => void }) {
  const [from, setFrom] = useState(today);
  const [to, setTo] = useState(addDays(today, 30));
  const gen = useApiMutation(() => workshopsApi.generateSessions(workshopId, from, to), {
    invalidate: [['workshops'], ['agenda']],
    success: (r) => `Se crearon ${r.data.created} clases.`,
    onSuccess: onClose,
  });
  const valid = isIsoDate(from) && isIsoDate(to) && to >= from;
  return (
    <BottomSheet visible={visible} onClose={onClose} title="Generar clases">
      <Text tone="muted">Crea las clases según los horarios del taller. No duplica las que ya existen.</Text>
      <Input label="Desde (AAAA-MM-DD)" value={from} onChangeText={setFrom} />
      <Input label="Hasta (AAAA-MM-DD)" value={to} onChangeText={setTo} error={isIsoDate(to) && isIsoDate(from) && to < from ? 'Tiene que ser posterior al inicio.' : undefined} />
      <Button label="Generar" fullWidth disabled={!valid} loading={gen.isPending} onPress={() => gen.mutate(undefined)} />
    </BottomSheet>
  );
}

function SessionSheet({ workshopId, action, onClose }: { workshopId: number; action: SessionAction; onClose: () => void }) {
  const [date, setDate] = useState(action?.session.date ?? '');
  const [start, setStart] = useState(action?.session.start ?? '');
  const [end, setEnd] = useState(action?.session.end ?? '');
  const [note, setNote] = useState('');
  const run = useApiMutation(
    () =>
      action!.mode === 'cancel'
        ? workshopsApi.cancelSession(workshopId, action!.session.id, note)
        : workshopsApi.rescheduleSession(workshopId, action!.session.id, { date, start, end, note }),
    { invalidate: [['workshops'], ['agenda']], success: (r) => r.message ?? 'Listo', onSuccess: onClose },
  );
  if (!action) return null;
  const valid = action.mode === 'cancel' || (isIsoDate(date) && isHhMm(start) && isHhMm(end) && end > start);
  return (
    <BottomSheet visible onClose={onClose} title={action.mode === 'cancel' ? 'Suspender clase' : 'Reprogramar clase'}>
      <Text tone="muted">
        {dayLabel(action.session.date)} · {action.session.start}. Se avisa a las personas inscriptas.
      </Text>
      {action.mode === 'reschedule' ? (
        <>
          <Input label="Nueva fecha (AAAA-MM-DD)" value={date} onChangeText={setDate} />
          <View style={{ flexDirection: 'row', gap: 8 }}>
            <View style={{ flex: 1 }}>
              <Input label="Desde (HH:MM)" value={start} onChangeText={setStart} />
            </View>
            <View style={{ flex: 1 }}>
              <Input label="Hasta (HH:MM)" value={end} onChangeText={setEnd} />
            </View>
          </View>
        </>
      ) : null}
      <Input label="Nota (opcional)" value={note} onChangeText={setNote} />
      <Button
        label={action.mode === 'cancel' ? 'Suspender' : 'Reprogramar'}
        variant={action.mode === 'cancel' ? 'danger' : 'primary'}
        fullWidth
        disabled={!valid}
        loading={run.isPending}
        onPress={() => run.mutate(undefined)}
      />
    </BottomSheet>
  );
}
