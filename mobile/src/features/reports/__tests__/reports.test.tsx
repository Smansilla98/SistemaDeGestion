import { screen } from '@testing-library/react-native';

import { dashboardSchema } from '@/features/dashboard/api';
import { fixture, renderWithTheme } from '@/test/helpers';

import { avgTicket, presetRange, productsReportSchema, salesReportSchema, staffReportSchema } from '../api';
import { BarList } from '../BarList';

const data = (name: string) => fixture<{ data: unknown }>(name).data;

describe('resumen y reportes (respuestas reales)', () => {
  it('dashboard de ADMIN con gestión e indicadores en centavos', () => {
    const d = dashboardSchema.parse(data('dashboard_admin_200'));
    expect(d.management?.ventas_hoy).toBe(356000);
    expect(d.insights?.income_by_method).toEqual([
      { payment_method: 'EFECTIVO', total: 271000 },
      { payment_method: 'MERCADOPAGO', total: 10000 },
    ]);
    expect(d.insights?.today_orders).toBe(4);
  });
  it('dashboard operativo (sin gestión) para roles de salón', () => {
    const d = dashboardSchema.parse({ role: 'MOZO', operational: { mesas_libres: 1, total_tables: 2 }, management: null, insights: null });
    expect(d.management).toBeNull();
    expect(d.operational.mesas_ocupadas).toBe(0);
  });
  it('ventas, productos y personal', () => {
    const s = salesReportSchema.parse(data('reports_sales_200'));
    expect(s).toMatchObject({ total_sales: 356000, total_orders: 3 });
    expect(avgTicket(s.total_sales, s.total_orders)).toBe(118667);
    expect(productsReportSchema.parse(data('reports_products_200')).top_products[0]).toMatchObject({ name: 'Empanadas (x6)', total_revenue: 240000 });
    expect(staffReportSchema.parse(data('reports_staff_200')).sales_by_staff[0]).toMatchObject({ total_sales: 281000 });
  });
});

describe('rangos', () => {
  const now = new Date(2026, 11, 10, 15, 0);
  it('presets en fecha local', () => {
    expect(presetRange('today', now)).toEqual({ from: '2026-12-10', to: '2026-12-10' });
    expect(presetRange('7d', now)).toEqual({ from: '2026-12-04', to: '2026-12-10' });
    expect(presetRange('month', now)).toEqual({ from: '2026-12-01', to: '2026-12-10' });
    expect(presetRange('30d', new Date(2026, 0, 5))).toEqual({ from: '2025-12-07', to: '2026-01-05' });
  });
});

describe('BarList', () => {
  it('muestra importes y etiqueta accesible', async () => {
    await renderWithTheme(<BarList rows={[{ label: 'Efectivo', value: 271000, money: true }]} />);
    expect(screen.getByLabelText(/Efectivo: .*2\.710/)).toBeTruthy();
  });
  it('vacío', async () => {
    await renderWithTheme(<BarList rows={[]} empty="Nada" />);
    expect(screen.getByText('Nada')).toBeTruthy();
  });
});
