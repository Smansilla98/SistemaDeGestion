import { fireEvent, screen } from '@testing-library/react-native';

import { zList } from '@/core/schemas/common';
import { fixture, renderWithTheme } from '@/test/helpers';

import { paymentMethodSchema, paymentPlan, sessionDetailSchema, summarySchema } from '../api';
import { PaymentEditor } from '../components/PaymentEditor';

const data = (name: string) => fixture<{ data: unknown }>(name).data;

describe('caja con respuestas reales', () => {
  it('resumen abierto y cerrado', () => {
    const open = summarySchema.parse(data('cash_summary_open_200'));
    expect(open.session).toMatchObject({ register: 'Caja Principal', initialAmount: 100000 });
    expect(open.payment_breakdown).toEqual({ MERCADOPAGO: 10000, EFECTIVO: 271000 });
    expect(open.expected_amount).toBe(356000);
    const closed = summarySchema.parse(data('cash_summary_closed_200'));
    expect(closed.session).toBeNull();
  });

  it('detalle de sesión con movimientos y cobros', () => {
    const d = sessionDetailSchema.parse(data('cash_session_detail_200'));
    expect(d.egresos).toBe(15000);
    expect(d.movements[0]).toMatchObject({ type: 'EGRESO', amount: 15000, description: 'Hielo', can_delete: true });
    expect(d.payments.length).toBe(4);
  });

  it('medios de pago activos', () => {
    const m = zList(paymentMethodSchema).parse(data('payment_methods_200'));
    expect(m.map((x) => x.type)).toEqual(['EFECTIVO', 'DEBITO', 'CREDITO', 'TRANSFERENCIA']);
  });

  it('el 422 real cuando los medios no-efectivo superan el total', () => {
    expect(fixture<{ code: string }>('pay_table_nocash_excess_422').code).toBe('PAY_ERROR');
  });
});

describe('reglas de cobro (espejo de PaymentChange)', () => {
  it('vuelto sólo del efectivo', () => {
    expect(paymentPlan(186000, [{ method: 'MERCADOPAGO', amount: 10000 }, { method: 'EFECTIVO', amount: 226000 }])).toMatchObject({ change: 50000, error: null });
  });
  it('no-efectivo por encima del total → error (como el backend)', () => {
    expect(paymentPlan(186000, [{ method: 'MERCADOPAGO', amount: 196000 }]).error).toMatch(/superan el total/);
  });
  it('falta cubrir', () => {
    expect(paymentPlan(1000, [{ method: 'EFECTIVO', amount: 400 }])).toMatchObject({ missing: 600, error: 'Falta cubrir el total.' });
  });
});

describe('PaymentEditor', () => {
  it('"El resto" completa y "Dividir" agrega otro medio', async () => {
    const methods = zList(paymentMethodSchema).parse(data('payment_methods_200'));
    const onChange = jest.fn();
    await renderWithTheme(<PaymentEditor total={186000} methods={methods} payments={[{ method: 'EFECTIVO', amount: 0 }]} onChange={onChange} />);
    expect(screen.getByText('Falta')).toBeTruthy();
    await fireEvent.press(screen.getByTestId('payment-0-rest'));
    expect(onChange).toHaveBeenLastCalledWith([{ method: 'EFECTIVO', amount: 186000 }]);
    await fireEvent.press(screen.getByTestId('payment-add'));
    expect(onChange.mock.lastCall![0]).toHaveLength(2);
  });
});
