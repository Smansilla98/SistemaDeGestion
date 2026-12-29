import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, fireEvent, screen, waitFor } from '@testing-library/react-native';

import { fixture, renderWithTheme, setTestEnv } from '@/test/helpers';

import { orderSchema, ordersApi } from '../api';
import { OrderQuickActions } from '../components/OrderQuickActions';

jest.mock('expo-router', () => ({ useRouter: () => ({ push: jest.fn() }), useIsFocused: () => false }));
jest.mock('@/features/access/useCapabilities', () => ({ useFeature: () => true, usePermission: () => true }));

describe('cobrar desde el listado', () => {
  beforeEach(() => setTestEnv());
  afterEach(() => jest.restoreAllMocks());

  it('pide el pedido y ofrece sólo lo que falta: el listado no informa los pagos parciales', async () => {
    const base = orderSchema.parse(fixture<{ data: unknown }>('order_show_200').data);
    const enLista = { ...base, tableId: null, status: 'ENVIADO' as const, total: 100000, paid: 0 };
    const show = jest.spyOn(ordersApi, 'show').mockResolvedValue({ ...enLista, paid: 40000 } as Awaited<ReturnType<typeof ordersApi.show>>);
    const client = new QueryClient({ defaultOptions: { queries: { retry: false, gcTime: Infinity }, mutations: { gcTime: Infinity } } });
    await renderWithTheme(
      <QueryClientProvider client={client}>
        <OrderQuickActions order={enLista} comanda="print" />
      </QueryClientProvider>,
    );
    expect(show).not.toHaveBeenCalled();
    await fireEvent.press(screen.getByTestId(`order-${enLista.id}-pay`));
    await waitFor(() => expect(screen.getByText(/Falta cobrar \$\s?600 \(total/)).toBeTruthy());
    await act(async () => client.clear());
  });
});
