import { fireEvent, screen } from '@testing-library/react-native';

import { fixture, renderWithTheme } from '@/test/helpers';

import { applyItemStatus, kitchenBoardSchema, newOrderIds } from '../api';
import { KitchenTicket } from '../components/KitchenTicket';

const board = kitchenBoardSchema.parse(fixture<{ data: unknown }>('kitchen_board_200').data);

describe('cocina con tablero real', () => {
  it('parsea comandas', () => {
    expect(board.orders[0]).toMatchObject({ number: 'ORD-2026-0001', status: 'ENVIADO', place: 'Barra 1', sector: 'Barra' });
    expect(board.orders[0]!.items[0]).toMatchObject({ name: 'Ensalada César', quantity: 2, observations: 'sin sal' });
  });

  it('optimista: tomar un ítem pasa el pedido a preparación; todos listos → LISTO', () => {
    const o = board.orders[0]!;
    const taken = applyItemStatus(board, o.items[0]!.id, 'EN_PREPARACION');
    expect(taken.orders[0]!.status).toBe('EN_PREPARACION');
    const ready = o.items.reduce((b, i) => applyItemStatus(b, i.id, 'LISTO'), taken);
    expect(ready.orders[0]!.status).toBe('LISTO');
    expect(board.orders[0]!.status).toBe('ENVIADO'); // inmutable
  });

  it('detecta comandas nuevas entre dos tableros', () => {
    expect(newOrderIds(undefined, board)).toEqual([]);
    expect(newOrderIds({ ...board, orders: [] }, board)).toEqual([board.orders[0]!.id]);
    expect(newOrderIds(board, board)).toEqual([]);
  });

  it('ticket: tocar un ítem lo marca listo y "Tomar comanda" dispara la acción', async () => {
    const onItem = jest.fn();
    const onTake = jest.fn();
    const o = board.orders[0]!;
    await renderWithTheme(<KitchenTicket order={o} minutes={18} canDeliver={false} busy={false} onItem={onItem} onTake={onTake} onAllReady={jest.fn()} onDeliver={jest.fn()} />);
    expect(screen.getByText('18 min')).toBeTruthy();
    await fireEvent.press(screen.getByTestId(`ticket-item-${o.items[0]!.id}`));
    expect(onItem).toHaveBeenCalledWith(expect.objectContaining({ id: o.items[0]!.id }), 'LISTO');
    await fireEvent.press(screen.getByTestId(`ticket-take-${o.id}`));
    expect(onTake).toHaveBeenCalled();
  });
});
