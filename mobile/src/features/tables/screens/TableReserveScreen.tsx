import { useLocalSearchParams, useRouter } from 'expo-router';
import { useState } from 'react';

import { toApiDate } from '@/core/format/dates';
import { isApiError } from '@/services/api/errors';
import { qk } from '@/services/query/keys';
import { useApiMutation } from '@/services/query/useApiMutation';
import { Button, Input, Screen, Stepper, Text } from '@/ui';

import { tablesApi } from '../api';

export function TableReserveScreen() {
  const router = useRouter();
  const id = Number(useLocalSearchParams<{ id: string }>().id);
  const [name, setName] = useState('');
  const [phone, setPhone] = useState('');
  const [date, setDate] = useState(toApiDate(new Date()));
  const [time, setTime] = useState('21:00');
  const [guests, setGuests] = useState(2);
  const reserve = useApiMutation(
    () => tablesApi.reserve(id, { customer_name: name.trim(), customer_phone: phone.trim(), reservation_date: date, reservation_time: time, number_of_guests: guests }),
    { invalidate: [qk.tables], success: 'Mesa reservada', onSuccess: () => router.back(), toastErrors: true },
  );
  const fe = (f: string) => (isApiError(reserve.error) ? reserve.error.fieldError(f) : undefined);
  return (
    <Screen>
      <Text variant="title">Reservar mesa</Text>
      <Input label="Nombre" value={name} onChangeText={setName} error={fe('customer_name')} autoCapitalize="words" testID="reserve-name" />
      <Input label="Teléfono" value={phone} onChangeText={setPhone} keyboardType="phone-pad" error={fe('customer_phone')} testID="reserve-phone" />
      <Input label="Fecha (AAAA-MM-DD)" value={date} onChangeText={setDate} error={fe('reservation_date')} />
      <Input label="Hora (HH:MM)" value={time} onChangeText={setTime} error={fe('reservation_time')} />
      <Text variant="label">Personas</Text>
      <Stepper value={guests} onChange={setGuests} label="Personas" />
      {fe('number_of_guests') ? <Text tone="danger">{fe('number_of_guests')}</Text> : null}
      <Button label="Reservar" icon="bookmark" fullWidth loading={reserve.isPending} disabled={!name.trim() || !phone.trim()} onPress={() => reserve.mutate(undefined)} testID="reserve-submit" />
    </Screen>
  );
}
