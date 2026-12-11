import { onlineManager } from '@tanstack/react-query';
import { act, screen } from '@testing-library/react-native';

import { OfflineBanner } from '@/features/offline/OfflineBanner';
import { offlineQueue } from '@/features/offline/offlineQueue';
import { shouldPersistQuery } from '@/services/query/persist';
import { renderWithTheme } from '@/test/helpers';

jest.mock('expo-router', () => ({ useRouter: () => ({ push: jest.fn() }) }));

const q = (key: string, status: 'success' | 'error' = 'success') => ({ queryKey: [key, 'x'], state: { status } }) as never;

describe('cache persistida', () => {
  it('sólo lecturas operativas exitosas; nunca usuarios ni permisos', () => {
    expect(shouldPersistQuery(q('tables'))).toBe(true);
    expect(shouldPersistQuery(q('kitchen'))).toBe(true);
    expect(shouldPersistQuery(q('tables', 'error'))).toBe(false);
    expect(shouldPersistQuery(q('users'))).toBe(false);
    expect(shouldPersistQuery(q('admin'))).toBe(false);
  });
});

describe('OfflineBanner', () => {
  afterEach(() => act(() => onlineManager.setOnline(true)));

  it('oculto con red y sin pendientes', async () => {
    await renderWithTheme(<OfflineBanner />);
    expect(screen.queryByTestId('offline-banner')).toBeNull();
  });

  it('sin red avisa y cuenta lo pendiente', async () => {
    await act(async () => {
      onlineManager.setOnline(false);
      await offlineQueue.enqueue('orders.create', 'Pedido · Mesa 2', { tableId: 2 }, 'K-banner');
    });
    await renderWithTheme(<OfflineBanner />);
    expect(screen.getByText(/Sin conexión/)).toBeTruthy();
    expect(screen.getByText(/1 por enviar/)).toBeTruthy();
    await act(() => offlineQueue.discard(offlineQueue.getState().pending[0]!.id));
  });
});
