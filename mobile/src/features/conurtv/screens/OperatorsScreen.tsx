import { useLocalSearchParams, useRouter } from 'expo-router';
import { useState } from 'react';
import { Alert, FlatList, Linking, RefreshControl, Switch, View } from 'react-native';

import { roleLabel } from '@/features/auth/roles';
import { FeatureScreen, NoAccess } from '@/features/access/NoAccess';
import { usePermission } from '@/features/access/useCapabilities';
import { isApiError } from '@/services/api/errors';
import { useApiMutation } from '@/services/query/useApiMutation';
import { Badge, Button, Card, EmptyState, ErrorState, Input, ListRow, Loader, QueryView, Screen, Select, Text, useTheme } from '@/ui';

import { conurtvApi, formatPesos, type OperatorDetail, type OperatorInput, WEEKDAYS } from '../api';
import { windowErrors } from '../validation';
import { tv, useOperator, useOperators } from '../hooks';

/** Operadores de Conur TV con su disponibilidad y cuenta de la app. */
export function OperatorsScreen() {
  const allowed = usePermission('radio.view');
  return <FeatureScreen feature="conurtv">{allowed ? <Operators /> : <NoAccess />}</FeatureScreen>;
}

function Operators() {
  const t = useTheme();
  const router = useRouter();
  const query = useOperators();
  return (
    <View style={{ flex: 1, backgroundColor: t.colors.background, padding: t.spacing.md }}>
      <FlatList
        data={query.data?.operators ?? []}
        keyExtractor={(o) => String(o.id)}
        contentContainerStyle={{ gap: t.spacing.sm, paddingBottom: 96, maxWidth: 900, width: '100%', alignSelf: 'center' }}
        refreshControl={<RefreshControl refreshing={query.isRefetching} onRefresh={() => void query.refetch()} />}
        ListEmptyComponent={
          <QueryView query={query}>
            {(d) => <EmptyState icon="people-outline" title="Sin operadores" message={d.can.create ? 'Sumá el primero con "Nuevo operador".' : undefined} />}
          </QueryView>
        }
        renderItem={({ item }) => (
          <Card testID={`operator-${item.id}`} onPress={() => router.push({ pathname: '/conurtv/operators/[id]', params: { id: String(item.id) } })} accessibilityLabel={item.name}>
            <View style={{ flexDirection: 'row', justifyContent: 'space-between', gap: t.spacing.sm }}>
              <Text variant="subtitle" style={{ flex: 1 }}>
                {item.name}
              </Text>
              {!item.is_active ? <Badge label="Inactivo" /> : item.user ? <Badge label={`@${item.user.username ?? item.user.name}`} tone="info" /> : <Badge label="Sin cuenta" tone="warning" />}
            </View>
            {item.phone ? (
              <Text variant="caption" tone="muted">
                {item.phone}
              </Text>
            ) : null}
            <Text variant="caption">
              {item.availability.length ? item.availability.map((a) => `${a.weekday_label ?? WEEKDAYS[a.weekday]} ${a.starts_at}–${a.ends_at}`).join(' · ') : 'Sin disponibilidad cargada'}
            </Text>
          </Card>
        )}
      />
      {query.data?.can.create ? (
        <View style={{ position: 'absolute', right: t.spacing.lg, bottom: t.spacing.lg }}>
          <Button label="Nuevo operador" icon="person-add-outline" onPress={() => router.push({ pathname: '/conurtv/operators/[id]', params: { id: 'new' } })} testID="operator-new" />
        </View>
      ) : null}
    </View>
  );
}

/** Ficha del operador (id = "new" para el alta): datos, tarifa propia, disponibilidad y cuenta. */
export function OperatorScreen() {
  const id = useLocalSearchParams<{ id: string }>().id;
  const isNew = id === 'new';
  const canCreate = usePermission('radio.create');
  const canView = usePermission('radio.view');
  return (
    <FeatureScreen feature="conurtv">
      {isNew ? canCreate ? <NewOperator /> : <NoAccess /> : canView ? <OperatorLoader id={Number(id)} /> : <NoAccess />}
    </FeatureScreen>
  );
}

function NewOperator() {
  const router = useRouter();
  const [f, setF] = useState<OperatorInput>({ name: '', phone: '', notes: '', is_active: true, user_id: null });
  const save = useApiMutation((v: OperatorInput) => conurtvApi.saveOperator(null, v, false), {
    invalidate: [tv.all],
    success: (r) => r.message ?? 'Operador agregado',
    toastErrors: true,
    onSuccess: (r) => router.replace({ pathname: '/conurtv/operators/[id]', params: { id: String(r.data.id) } }),
  });
  const fe = (k: string) => (isApiError(save.error) ? save.error.fieldError(k) : undefined);
  return (
    <Screen>
      <Text variant="title">Nuevo operador</Text>
      <Input label="Nombre" value={f.name} onChangeText={(v) => setF({ ...f, name: v })} maxLength={150} error={fe('name')} testID="operator-name" />
      <Input label="Teléfono / WhatsApp" value={f.phone} onChangeText={(v) => setF({ ...f, phone: v })} keyboardType="phone-pad" maxLength={40} hint="Se usa para los avisos por WhatsApp." />
      <Input label="Notas" value={f.notes} onChangeText={(v) => setF({ ...f, notes: v })} multiline maxLength={1000} />
      <Text tone="muted">Después de crearlo podés cargar su disponibilidad y su cuenta de la app.</Text>
      <Button label="Agregar operador" icon="save-outline" fullWidth disabled={!f.name.trim()} loading={save.isPending} onPress={() => save.mutate(f)} testID="operator-save" />
    </Screen>
  );
}

function OperatorLoader({ id }: { id: number }) {
  const q = useOperator(id);
  if (!q.data) return q.error ? <ErrorState message={q.error.message} onRetry={() => void q.refetch()} /> : <Loader fullScreen />;
  return <OperatorDetailView key={q.data.id} op={q.data} />;
}

function OperatorDetailView({ op }: { op: OperatorDetail }) {
  const t = useTheme();
  const router = useRouter();
  const canDelete = usePermission('radio.delete');
  const canEdit = op.can.update;
  const [f, setF] = useState<OperatorInput>({
    name: op.name,
    phone: op.phone ?? '',
    notes: op.notes ?? '',
    is_active: op.is_active,
    user_id: op.user?.id ?? null,
    hourly_rate: op.hourly_rate != null ? String(op.hourly_rate) : '',
  });
  const rateError = f.hourly_rate && f.hourly_rate.trim() && !/^\d+([.,]\d{1,2})?$/.test(f.hourly_rate.trim()) ? 'Importe inválido.' : undefined;
  const save = useApiMutation((v: OperatorInput) => conurtvApi.saveOperator(op.id, v, op.can.payments), {
    invalidate: [tv.all],
    success: (r) => r.message ?? 'Operador actualizado',
    toastErrors: true,
  });
  const remove = useApiMutation(() => conurtvApi.deleteOperator(op.id), { invalidate: [tv.all], success: 'Operador eliminado', onSuccess: () => router.back() });
  const fe = (k: string) => (isApiError(save.error) ? save.error.fieldError(k) : undefined);

  return (
    <Screen>
      <Text variant="title">{op.name}</Text>
      {op.phone ? <Button label="Escribir por WhatsApp" icon="logo-whatsapp" variant="secondary" onPress={() => void Linking.openURL(`https://wa.me/${op.phone!.replace(/\D/g, '')}`)} /> : null}
      <Input label="Nombre" value={f.name} onChangeText={(v) => setF({ ...f, name: v })} maxLength={150} editable={canEdit} error={fe('name')} />
      <Input label="Teléfono / WhatsApp" value={f.phone} onChangeText={(v) => setF({ ...f, phone: v })} keyboardType="phone-pad" maxLength={40} editable={canEdit} />
      <Input label="Notas" value={f.notes} onChangeText={(v) => setF({ ...f, notes: v })} multiline maxLength={1000} editable={canEdit} />
      <Select
        label="Cuenta de la app vinculada"
        value={f.user_id ?? 0}
        options={[{ value: 0, label: 'Sin cuenta' }, ...op.linkable_users.map((u) => ({ value: u.id, label: `${u.name}${u.username ? ` (@${u.username})` : ''}`, description: u.role ? roleLabel(u.role) : undefined }))]}
        onChange={(v) => setF({ ...f, user_id: v === 0 ? null : v })}
        error={fe('user_id')}
        disabled={!canEdit}
      />
      {op.can.payments ? (
        <Input
          label="Tarifa propia por hora ($)"
          value={f.hourly_rate ?? ''}
          onChangeText={(v) => setF({ ...f, hourly_rate: v })}
          keyboardType="decimal-pad"
          editable={canEdit}
          error={rateError ?? fe('hourly_rate')}
          hint={`Vacío = tarifa del local (${formatPesos(op.local_hourly_rate ?? 0)}).`}
        />
      ) : null}
      <View style={{ flexDirection: 'row', alignItems: 'center', gap: t.spacing.sm }}>
        <Switch value={f.is_active} onValueChange={(v) => setF({ ...f, is_active: v })} disabled={!canEdit} accessibilityLabel="Operador activo" />
        <Text>Activo</Text>
      </View>
      {canEdit ? (
        <Button label="Guardar" icon="save-outline" fullWidth disabled={!f.name.trim() || !!rateError} loading={save.isPending} onPress={() => save.mutate(f)} testID="operator-save" />
      ) : null}

      <Availability op={op} />
      {op.can.accounts ? <Account op={op} /> : null}

      {canDelete ? (
        <Button
          label="Eliminar operador"
          variant="danger"
          icon="trash-outline"
          loading={remove.isPending}
          onPress={() =>
            Alert.alert('Eliminar operador', `¿Eliminar a ${op.name}? Deja de figurar en la grilla.`, [
              { text: 'Cancelar', style: 'cancel' },
              { text: 'Eliminar', style: 'destructive', onPress: () => remove.mutate(undefined) },
            ])
          }
        />
      ) : null}
    </Screen>
  );
}

function Availability({ op }: { op: OperatorDetail }) {
  const t = useTheme();
  const [weekday, setWeekday] = useState(1);
  const [from, setFrom] = useState('');
  const [to, setTo] = useState('');
  const add = useApiMutation((v: { weekday: number; starts_at: string; ends_at: string }) => conurtvApi.addAvailability(op.id, v), {
    invalidate: [tv.all],
    success: 'Ventana agregada',
    onSuccess: () => {
      setFrom('');
      setTo('');
    },
  });
  const remove = useApiMutation((windowId: number) => conurtvApi.removeAvailability(op.id, windowId), { invalidate: [tv.all], success: 'Ventana eliminada' });
  const err = from || to ? windowErrors({ starts_at: from, ends_at: to }) : undefined;
  return (
    <Card>
      <Text variant="subtitle">Disponibilidad semanal</Text>
      {op.availability.length ? (
        op.availability.map((a) => (
          <ListRow
            key={a.id}
            title={`${a.weekday_label ?? WEEKDAYS[a.weekday]} ${a.starts_at}–${a.ends_at}`}
            right={
              op.can.update ? (
                <Button
                  label="Quitar"
                  variant="ghost"
                  onPress={() =>
                    Alert.alert('Quitar ventana', '¿Quitar esta franja de disponibilidad?', [
                      { text: 'Cancelar', style: 'cancel' },
                      { text: 'Quitar', style: 'destructive', onPress: () => remove.mutate(a.id) },
                    ])
                  }
                />
              ) : null
            }
          />
        ))
      ) : (
        <Text tone="muted">Sin franjas cargadas.</Text>
      )}
      {op.can.update ? (
        <View style={{ gap: t.spacing.sm }}>
          <Select label="Día" value={weekday} options={Object.entries(WEEKDAYS).map(([k, v]) => ({ value: Number(k), label: v }))} onChange={setWeekday} />
          <View style={{ flexDirection: 'row', gap: t.spacing.sm }}>
            <View style={{ flex: 1 }}>
              <Input label="Desde (HH:MM)" value={from} onChangeText={setFrom} keyboardType="numbers-and-punctuation" testID="avail-from" />
            </View>
            <View style={{ flex: 1 }}>
              <Input label="Hasta (HH:MM)" value={to} onChangeText={setTo} keyboardType="numbers-and-punctuation" testID="avail-to" />
            </View>
          </View>
          {err ? <Text tone="danger">{err}</Text> : null}
          <Button
            label="Agregar franja"
            icon="add"
            variant="secondary"
            disabled={!from || !to || !!err}
            loading={add.isPending}
            onPress={() => add.mutate({ weekday, starts_at: from.trim(), ends_at: to.trim() })}
            testID="avail-add"
          />
        </View>
      ) : null}
    </Card>
  );
}

function Account({ op }: { op: OperatorDetail }) {
  const t = useTheme();
  const [username, setUsername] = useState('');
  const [password, setPassword] = useState('');
  const [confirm, setConfirm] = useState('');
  const [role, setRole] = useState<string>(op.account_roles[0] ?? 'OPERADOR_RADIO');
  const create = useApiMutation(() => conurtvApi.createAccount(op.id, { username: username.trim(), password, password_confirmation: confirm, role }), {
    invalidate: [tv.all],
    success: (r) => r.message ?? 'Cuenta creada',
    toastErrors: true,
    onSuccess: () => {
      setPassword('');
      setConfirm('');
    },
  });
  const change = useApiMutation(() => conurtvApi.changePassword(op.id, { password, password_confirmation: confirm }), {
    success: (r) => r.message ?? 'Contraseña actualizada',
    toastErrors: true,
    onSuccess: () => {
      setPassword('');
      setConfirm('');
    },
  });
  const err = isApiError(create.error) ? create.error : isApiError(change.error) ? change.error : null;
  const pwError = password && password.length < 8 ? 'Mínimo 8 caracteres.' : confirm && confirm !== password ? 'Las contraseñas no coinciden.' : undefined;
  const userError = username && !/^[A-Za-z0-9_-]+$/.test(username.trim()) ? 'Sólo letras, números, guiones y guión bajo.' : undefined;

  return (
    <Card>
      <Text variant="subtitle">Cuenta de la app</Text>
      {op.user ? (
        <>
          <Text>
            {op.user.name} {op.user.username ? `(@${op.user.username})` : ''} · {op.user.role ? roleLabel(op.user.role) : ''}
          </Text>
          <Text variant="label">Cambiar contraseña</Text>
          <Input label="Nueva contraseña" value={password} onChangeText={setPassword} secureTextEntry autoCapitalize="none" error={err?.fieldError('password')} />
          <Input label="Repetir contraseña" value={confirm} onChangeText={setConfirm} secureTextEntry autoCapitalize="none" error={pwError} />
          <Button label="Cambiar contraseña" icon="key-outline" variant="secondary" disabled={!password || password !== confirm || !!pwError} loading={change.isPending} onPress={() => change.mutate(undefined)} />
        </>
      ) : (
        <View style={{ gap: t.spacing.sm }}>
          <Text tone="muted">Creá un usuario para que {op.name} vea su agenda y avisos en la app.</Text>
          <Input label="Usuario" value={username} onChangeText={setUsername} autoCapitalize="none" error={userError ?? err?.fieldError('username')} testID="account-username" />
          <Input label="Contraseña" value={password} onChangeText={setPassword} secureTextEntry autoCapitalize="none" error={err?.fieldError('password')} />
          <Input label="Repetir contraseña" value={confirm} onChangeText={setConfirm} secureTextEntry autoCapitalize="none" error={pwError} />
          {op.account_roles.length > 1 ? <Select label="Rol" value={role} options={op.account_roles.map((r) => ({ value: r, label: roleLabel(r) }))} onChange={setRole} /> : null}
          <Button
            label="Crear cuenta"
            icon="person-add-outline"
            disabled={!username.trim() || !password || password !== confirm || !!pwError || !!userError}
            loading={create.isPending}
            onPress={() => create.mutate(undefined)}
            testID="account-create"
          />
        </View>
      )}
    </Card>
  );
}
