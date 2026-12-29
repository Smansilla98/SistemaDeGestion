import { fireEvent, screen } from '@testing-library/react-native';
import { z } from 'zod';

import { tableSchema } from '@/features/tables/api';
import { TableCard } from '@/features/tables/components/TableCard';
import { fixture, renderWithTheme } from '@/test/helpers';

import { orderSchema } from '../api';
import type { CartItem } from '../cart';
import { CartPanel } from '../components/CartPanel';
import { OrderCard } from '../components/OrderCard';

const data = (name: string) => fixture<{ data: unknown }>(name).data;

describe('componentes de salón y pedidos', () => {
  it('TableCard muestra número, estado con texto y mozo', async () => {
    const [table] = z.array(tableSchema).parse(data('tables_busy_200'));
    const onPress = jest.fn();
    await renderWithTheme(<TableCard table={table!} onPress={onPress} />);
    expect(screen.getByLabelText('Mesa Barra 1, Ocupada, atiende Administrador')).toBeTruthy();
    await fireEvent.press(screen.getByTestId('table-1'));
    expect(onPress).toHaveBeenCalled();
  });

  it('OrderCard con total en pesos argentinos', async () => {
    const order = orderSchema.parse(data('order_show_200'));
    await renderWithTheme(<OrderCard order={order} onPress={jest.fn()} />);
    expect(screen.getByText('Mesa Barra 1')).toBeTruthy();
    expect(screen.getByText('$ 2.700')).toBeTruthy();
    // Estado + antigüedad en el chip ámbar ("Abierto hace 3 d").
    expect(screen.getByText(/^Abierto (hace|recién)/)).toBeTruthy();
  });

  it('CartPanel: stepper cambia cantidades y muestra total', async () => {
    const items: CartItem[] = [{ key: '12#1', optionKey: '12', productId: 12, variantId: null, name: 'Agua Mineral', unitPrice: 35000, quantity: 2 }];
    const dispatch = jest.fn();
    await renderWithTheme(<CartPanel items={items} dispatch={dispatch} />);
    expect(screen.getAllByText('$ 700').length).toBeGreaterThan(0);
    await fireEvent.press(screen.getByTestId('cart-qty-12#1-plus'));
    expect(dispatch).toHaveBeenCalledWith({ type: 'qty', key: '12#1', quantity: 3 });
  });
});
