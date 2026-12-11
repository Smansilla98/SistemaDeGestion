import { useQuery } from '@tanstack/react-query';
import { useState } from 'react';
import { RefreshControl, ScrollView, View } from 'react-native';

import { toApiDate } from '@/core/format/dates';
import { Button, Card, QueryView, Text, useTheme } from '@/ui';

import { addDays, dayLabel, workshopsApi } from '../api';

const SPAN = 14;

/** Agenda unificada (clases, eventos, emisiones y actividades) de a dos semanas. */
export function AgendaScreen() {
  const t = useTheme();
  const today = toApiDate(new Date());
  const [from, setFrom] = useState(today);
  const agenda = useQuery({ queryKey: ['agenda', from], queryFn: () => workshopsApi.agenda(from, SPAN), placeholderData: (prev) => prev });

  return (
    <ScrollView
      style={{ backgroundColor: t.colors.background }}
      contentContainerStyle={{ padding: t.spacing.lg, gap: t.spacing.md, maxWidth: 900, width: '100%', alignSelf: 'center' }}
      refreshControl={<RefreshControl refreshing={agenda.isRefetching} onRefresh={() => void agenda.refetch()} />}
    >
      <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: t.spacing.sm }}>
        <Button label="Anterior" icon="chevron-back" variant="ghost" onPress={() => setFrom((f) => addDays(f, -SPAN))} accessibilityHint="Dos semanas antes" />
        {from !== today ? <Button label="Hoy" variant="secondary" onPress={() => setFrom(today)} /> : null}
        <Button label="Siguiente" icon="chevron-forward" variant="ghost" onPress={() => setFrom((f) => addDays(f, SPAN))} accessibilityHint="Dos semanas después" />
      </View>
      <QueryView query={agenda}>
        {(a) => (
          <>
            <Text tone="muted">
              Del {dayLabel(a.from)} al {dayLabel(a.to)}
            </Text>
            {a.days.length === 0 ? <Text tone="muted">No hay nada agendado en estas dos semanas.</Text> : null}
            {a.days.map((d) => (
              <Card key={d.date}>
                <Text variant="subtitle" style={{ textTransform: 'capitalize', color: d.date === today ? t.colors.primary : undefined }}>
                  {d.date === today ? 'Hoy · ' : ''}
                  {dayLabel(d.date)}
                </Text>
                {d.items.map((it, i) => (
                  <View key={i} style={{ flexDirection: 'row', gap: t.spacing.sm, paddingVertical: t.spacing.xs, opacity: it.cancelled ? 0.6 : 1 }} accessibilityLabel={`${it.time ?? ''} ${it.kind ?? ''} ${it.title}${it.cancelled ? ', suspendida' : ''}`}>
                    <View style={{ width: 4, borderRadius: 2, backgroundColor: it.color || t.colors.primary }} />
                    <Text variant="label" style={{ width: 48 }}>
                      {it.time ?? ''}
                    </Text>
                    <View style={{ flex: 1 }}>
                      <Text style={{ textDecorationLine: it.cancelled ? 'line-through' : 'none' }}>{it.title}</Text>
                      <Text variant="caption" tone="muted">
                        {[it.kind, it.category, it.detail].filter(Boolean).join(' · ')}
                      </Text>
                    </View>
                  </View>
                ))}
              </Card>
            ))}
          </>
        )}
      </QueryView>
    </ScrollView>
  );
}
