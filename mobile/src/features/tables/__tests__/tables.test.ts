import { z } from 'zod';

import { orderSchema } from '@/features/orders/api';
import { fixture } from '@/test/helpers';

import { cuentaSchema, layoutSchema, tableSchema } from '../api';

const data = (name: string) => fixture<{ data: unknown }>(name).data;

describe('mesas con respuestas reales', () => {
  it('GET /tables', () => {
    const list = z.array(tableSchema).parse(data('tables_busy_200'));
    expect(list[0]).toMatchObject({ number: 'Barra 1', status: 'OCUPADA', sector: 'Barra', waiter: 'Administrador', currentOrderId: 1 });
  });

  it('GET /tables/layout', () => {
    const l = layoutSchema.parse(data('tables_layout_200'));
    expect(l.sectors.length).toBeGreaterThan(0);
    expect(l.canvas.width).toBe(720);
    expect(l.tables[0]!.x).toBe(150);
  });

  it('GET /tables/{id} trae pedidos de la sesión', () => {
    const d = z.looseObject({ table: tableSchema, orders: z.array(orderSchema) }).parse(data('table_show_busy_200'));
    expect(d.table.status).toBe('OCUPADA');
    expect(d.orders[0]!.total).toBe(186000);
  });

  it('GET /tables/{id}/cuenta en pesos → centavos', () => {
    const c = cuentaSchema.parse(data('table_cuenta_200'));
    expect(c).toMatchObject({ subtotal: 275000, discount: 89000, total: 186000 });
    expect(c.items[0]).toMatchObject({ product_name: 'Agua Mineral', unit_price: 35000 });
  });

  it('transferir a mesa ocupada: 422 INVALID_TARGET', () => {
    expect(fixture<{ code: string }>('table_transfer_busy_422').code).toBe('INVALID_TARGET');
  });
});
