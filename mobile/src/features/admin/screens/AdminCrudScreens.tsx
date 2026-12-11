import { formatCents } from '@/core/format/money';
import { usePermission } from '@/features/access/useCapabilities';

import { adminApi, categoryLabel, EVENT_STATUS, EXPENSE_CATEGORIES, FREQUENCIES, formValues, WEEKDAYS } from '../api';
import { CrudScreen } from '../components/CrudScreen';

const opts = (r: Record<string, string>) => Object.entries(r).map(([value, label]) => ({ value, label }));

export function ClientsScreen() {
  const canWrite = usePermission('clients.write');
  return (
    <CrudScreen
      queryKey={['admin', 'clients']}
      load={adminApi.clients}
      title={(c) => c.name}
      subtitle={(c) => [c.phone, c.email].filter(Boolean).join(' · ') || null}
      fields={[
        { key: 'name', label: 'Nombre', type: 'text', required: true },
        { key: 'phone', label: 'Teléfono', type: 'phone' },
        { key: 'email', label: 'Email', type: 'email' },
        { key: 'notes', label: 'Notas', type: 'multiline' },
      ]}
      toForm={formValues.client}
      save={adminApi.saveClient}
      remove={(c) => adminApi.deleteClient(c.id)}
      canWrite={canWrite}
      newLabel="Nuevo cliente"
      emptyTitle="Sin clientes"
    />
  );
}

export function EventsScreen() {
  const canWrite = usePermission('events.write');
  return (
    <CrudScreen
      queryKey={['admin', 'events']}
      load={adminApi.events}
      title={(e) => e.name}
      subtitle={(e) => [e.date?.slice(0, 10), e.time?.slice(0, 5), e.expected_attendance ? `${e.expected_attendance} personas` : null].filter(Boolean).join(' · ')}
      badges={(e) => [{ label: EVENT_STATUS[e.status] ?? e.status, tone: e.status === 'CANCELADO' ? 'danger' : e.status === 'EN_CURSO' ? 'success' : 'neutral' }]}
      fields={[
        { key: 'name', label: 'Nombre', type: 'text', required: true },
        { key: 'date', label: 'Fecha', type: 'date', required: true },
        { key: 'time', label: 'Hora', type: 'time' },
        { key: 'expected_attendance', label: 'Asistencia esperada', type: 'number' },
        { key: 'status', label: 'Estado', type: 'select', options: opts(EVENT_STATUS) },
        { key: 'description', label: 'Descripción', type: 'multiline' },
      ]}
      toForm={formValues.event}
      save={adminApi.saveEvent}
      remove={(e) => adminApi.deleteEvent(e.id)}
      canWrite={canWrite}
      newLabel="Nuevo evento"
      emptyTitle="Sin eventos"
    />
  );
}

export function RecurringScreen() {
  const canWrite = usePermission('events.write');
  return (
    <CrudScreen
      queryKey={['admin', 'recurring']}
      load={adminApi.recurring}
      title={(r) => r.name}
      subtitle={(r) => `${WEEKDAYS[r.day_of_week] ?? r.day_of_week} ${r.start_time?.slice(0, 5) ?? ''}${r.end_time ? `–${r.end_time.slice(0, 5)}` : ''}`}
      badges={(r) => (r.is_active ? [] : [{ label: 'Inactiva', tone: 'warning' }])}
      fields={[
        { key: 'name', label: 'Nombre', type: 'text', required: true },
        { key: 'day_of_week', label: 'Día', type: 'select', options: opts(WEEKDAYS), required: true },
        { key: 'start_time', label: 'Desde', type: 'time', required: true },
        { key: 'end_time', label: 'Hasta', type: 'time' },
        { key: 'expected_attendance', label: 'Asistencia esperada', type: 'number' },
        { key: 'start_date', label: 'Vigente desde', type: 'date' },
        { key: 'end_date', label: 'Vigente hasta', type: 'date' },
        { key: 'description', label: 'Descripción', type: 'multiline' },
        { key: 'is_active', label: 'Activa', type: 'switch' },
      ]}
      toForm={formValues.recurring}
      save={adminApi.saveRecurring}
      remove={(r) => adminApi.deleteRecurring(r.id)}
      canWrite={canWrite}
      newLabel="Nueva actividad"
      emptyTitle="Sin actividades recurrentes"
    />
  );
}

export function FixedExpensesScreen() {
  const canWrite = usePermission('expenses.write');
  return (
    <CrudScreen
      queryKey={['admin', 'fixed-expenses']}
      load={adminApi.fixedExpenses}
      title={(f) => f.name}
      subtitle={(f) => `${f.type === 'INGRESO' ? '+' : '−'}${formatCents(f.amount)} · ${FREQUENCIES[f.frequency] ?? f.frequency}${f.due_day ? ` · vence el ${f.due_day}` : ''} · ${categoryLabel(f.type, f.category)}`}
      badges={(f) => [{ label: f.type === 'INGRESO' ? 'Ingreso' : 'Gasto', tone: f.type === 'INGRESO' ? 'success' : 'warning' }, ...(f.is_active ? [] : [{ label: 'Inactivo', tone: 'neutral' as const }])]}
      fields={[
        { key: 'name', label: 'Nombre', type: 'text', required: true },
        { key: 'type', label: 'Tipo', type: 'select', options: [{ value: 'GASTO', label: 'Gasto' }, { value: 'INGRESO', label: 'Ingreso' }], required: true },
        {
          key: 'category',
          label: 'Categoría',
          type: 'select',
          options: Object.entries({ ...EXPENSE_CATEGORIES.GASTO, ...EXPENSE_CATEGORIES.INGRESO }).map(([value]) => ({
            value,
            label: [EXPENSE_CATEGORIES.GASTO[value] && `${EXPENSE_CATEGORIES.GASTO[value]}`, EXPENSE_CATEGORIES.INGRESO[value] && `${EXPENSE_CATEGORIES.INGRESO[value]}`].filter(Boolean).join(' / '),
          })),
          required: true,
          hint: 'Gastos: alquiler, servicios, personal, operativos. Ingresos: canon, taller, contrato, subsidio.',
        },
        { key: 'amount', label: 'Monto', type: 'money', required: true },
        { key: 'frequency', label: 'Frecuencia', type: 'select', options: opts(FREQUENCIES), required: true },
        { key: 'due_day', label: 'Día de vencimiento (1–31)', type: 'number' },
        { key: 'start_date', label: 'Desde', type: 'date', required: true },
        { key: 'end_date', label: 'Hasta', type: 'date' },
        { key: 'description', label: 'Descripción', type: 'multiline' },
        { key: 'is_active', label: 'Activo', type: 'switch' },
      ]}
      toForm={formValues.fixedExpense}
      save={adminApi.saveFixedExpense}
      remove={(f) => adminApi.deleteFixedExpense(f.id)}
      canWrite={canWrite}
      newLabel="Nuevo gasto fijo"
      emptyTitle="Sin gastos fijos"
    />
  );
}

export function CashRegistersScreen() {
  const canWrite = usePermission('cash.write');
  return (
    <CrudScreen
      queryKey={['cash', 'registers', 'all']}
      load={adminApi.registers}
      title={(r) => r.name}
      badges={(r) => (r.is_active ? [{ label: 'Activa', tone: 'success' }] : [{ label: 'Inactiva', tone: 'warning' }])}
      fields={[
        { key: 'name', label: 'Nombre', type: 'text', required: true },
        { key: 'is_active', label: 'Activa', type: 'switch' },
      ]}
      toForm={formValues.register}
      save={adminApi.saveRegister}
      remove={(r) => adminApi.deleteRegister(r.id)}
      canWrite={canWrite}
      newLabel="Nueva caja"
      emptyTitle="Sin cajas"
    />
  );
}
