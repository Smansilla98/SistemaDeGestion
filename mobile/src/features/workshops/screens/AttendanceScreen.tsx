import { useQuery } from '@tanstack/react-query';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useState } from 'react';
import { ScrollView, View } from 'react-native';

import { useApiMutation } from '@/services/query/useApiMutation';
import { Button, Card, ChipGroup, QueryView, Text, useTheme } from '@/ui';

import { type Attendance, dayLabel, workshopsApi } from '../api';

export function AttendanceScreen() {
  const p = useLocalSearchParams<{ id: string; session: string }>();
  const id = Number(p.id);
  const sessionId = Number(p.session);
  const q = useQuery({ queryKey: ['workshops', 'attendance', id, sessionId], queryFn: () => workshopsApi.attendance(id, sessionId) });
  return <QueryView query={q}>{(data) => <AttendanceForm key={data.session.id} workshopId={id} data={data} />}</QueryView>;
}

function AttendanceForm({ workshopId, data }: { workshopId: number; data: Attendance }) {
  const t = useTheme();
  const router = useRouter();
  const [marks, setMarks] = useState<Record<number, string | null>>(() => Object.fromEntries(data.students.map((s) => [s.contact_id, s.status])));
  const statuses = Object.entries(data.statuses);
  const save = useApiMutation(
    () => {
      const filled = Object.fromEntries(Object.entries(marks).filter(([, v]) => v)) as Record<number, string>;
      return workshopsApi.saveAttendance(workshopId, data.session.id, filled);
    },
    {
      invalidate: [['workshops']],
      success: (r) => (r.data.alerts ? `Asistencia guardada. ${r.data.alerts} alerta(s) por inasistencias.` : 'Asistencia guardada.'),
      onSuccess: () => router.back(),
    },
  );
  const missing = data.students.filter((s) => !marks[s.contact_id]).length;
  const markAll = (status: string) => setMarks(Object.fromEntries(data.students.map((s) => [s.contact_id, status])));

  return (
    <ScrollView style={{ backgroundColor: t.colors.background }} contentContainerStyle={{ padding: t.spacing.lg, gap: t.spacing.md, maxWidth: 900, width: '100%', alignSelf: 'center' }}>
      <Text variant="title">
        Clase del {dayLabel(data.session.date)} · {data.session.start}
      </Text>
      {data.students.length === 0 ? (
        <Text tone="muted">No hay personas inscriptas activas.</Text>
      ) : (
        <>
          <Button label="Todos presentes" icon="checkmark-done-outline" variant="secondary" onPress={() => markAll('PRESENTE')} testID="att-all" />
          {data.students.map((s) => (
            <Card key={s.contact_id}>
              <Text variant="subtitle">{s.name}</Text>
              <ChipGroup
                value={marks[s.contact_id] ?? null}
                onChange={(v) => setMarks((m) => ({ ...m, [s.contact_id]: v }))}
                options={statuses.map(([value, label]) => ({ value: value as string | null, label }))}
                testIDPrefix={`att-${s.contact_id}`}
              />
            </Card>
          ))}
          <View style={{ gap: t.spacing.xs }}>
            {missing ? <Text tone="muted">{missing} sin marcar (no se guardan).</Text> : null}
            <Button label="Guardar asistencia" icon="save-outline" fullWidth loading={save.isPending} disabled={missing === data.students.length} onPress={() => save.mutate(undefined)} testID="att-save" />
          </View>
        </>
      )}
    </ScrollView>
  );
}
