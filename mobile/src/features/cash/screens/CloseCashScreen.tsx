import { useLocalSearchParams, useRouter } from 'expo-router';
import { useState } from 'react';
import { View } from 'react-native';

import { type Cents, formatCents } from '@/core/format/money';
import { isApiError } from '@/services/api/errors';
import { useIdempotencyKey } from '@/services/api/idempotency';
import { qk } from '@/services/query/keys';
import { useApiMutation } from '@/services/query/useApiMutation';
import { Button, Card, Input, PriceDisplay, QueryView, Screen, Text, useTheme } from '@/ui';

import { cashApi, paymentLabel } from '../api';
import { MoneyInput } from '../components/MoneyInput';
import { useCashSummary } from '../hooks';

/** Cierre con arqueo por medio: esperado vs contado y motivo obligatorio si no coincide. */
export function CloseCashScreen() {
  const t = useTheme();
  const router = useRouter();
  const sessionId = Number(useLocalSearchParams<{ sessionId: string }>().sessionId) || null;
  const summary = useCashSummary(sessionId);
  const [counts, setCounts] = useState<Record<string, Cents | null>>({});
  const [reasons, setReasons] = useState<Record<string, string>>({});
  const [notes, setNotes] = useState('');
  const key = useIdempotencyKey();

  const expected = summary.data?.expected_by_method ?? (summary.data ? { EFECTIVO: summary.data.expected_amount } : {});
  const methods = Object.keys(expected).sort((a, b) => (a === 'EFECTIVO' ? -1 : b === 'EFECTIVO' ? 1 : a.localeCompare(b)));
  const filled = Object.fromEntries(methods.map((m) => [m, counts[m] ?? null]));
  const diff = (m: string) => (filled[m] == null ? 0 : (filled[m] ?? 0) - (expected[m] ?? 0));
  const missingReason = methods.some((m) => diff(m) !== 0 && !reasons[m]?.trim());
  const incomplete = methods.some((m) => filled[m] == null);

  const close = useApiMutation(
    () => {
      const body = { sessionId, counts: Object.fromEntries(methods.map((m) => [m, filled[m] ?? 0])), reasons, notes };
      return cashApi.close(body, key.keyFor(body));
    },
    {
      invalidate: [qk.cash],
      success: (res) => {
        const d = res.data.difference ?? 0;
        return d === 0 ? 'Caja cerrada sin diferencias' : `Caja cerrada. Diferencia en efectivo: ${formatCents(d)}`;
      },
      onSuccess: () => router.back(),
    },
  );
  const fe = (f: string) => (isApiError(close.error) ? close.error.fieldError(f) : undefined);

  return (
    <Screen>
      <Text variant="title">Cerrar caja</Text>
      <Text tone="muted">Contá lo que hay en cada medio. Si no coincide con lo esperado, explicá por qué.</Text>
      <QueryView query={summary}>
        {() => (
          <View style={{ gap: t.spacing.md }}>
            {methods.map((m) => (
              <Card key={m}>
                <View style={{ flexDirection: 'row', justifyContent: 'space-between' }}>
                  <Text variant="subtitle">{paymentLabel(m)}</Text>
                  <View style={{ alignItems: 'flex-end' }}>
                    <Text variant="caption" tone="muted">Esperado</Text>
                    <PriceDisplay cents={expected[m] ?? 0} />
                  </View>
                </View>
                <MoneyInput label="Contado" value={filled[m] ?? null} onChange={(c) => setCounts((p) => ({ ...p, [m]: c }))} testID={`count-${m}`} />
                {diff(m) !== 0 ? (
                  <>
                    <Text tone={diff(m) < 0 ? 'danger' : 'success'}>
                      {diff(m) < 0 ? 'Faltan' : 'Sobran'} {formatCents(Math.abs(diff(m)))}
                    </Text>
                    <Input label="Motivo de la diferencia" value={reasons[m] ?? ''} onChangeText={(v) => setReasons((p) => ({ ...p, [m]: v }))} maxLength={255} error={fe(`reasons.${m}`)} testID={`reason-${m}`} />
                  </>
                ) : null}
              </Card>
            ))}
            <Input label="Notas (opcional)" value={notes} onChangeText={setNotes} multiline maxLength={500} />
            <Button label="Cerrar caja" icon="lock-closed" fullWidth disabled={incomplete || missingReason} loading={close.isPending} onPress={() => close.mutate(undefined)} testID="close-confirm" />
          </View>
        )}
      </QueryView>
    </Screen>
  );
}
