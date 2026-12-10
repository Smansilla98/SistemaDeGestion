import { fireEvent, screen } from '@testing-library/react-native';

import { fixture, renderWithTheme } from '@/test/helpers';

import { BranchList } from '../components/BranchList';
import { authPayloadSchema } from '../schemas/auth';

const { user } = authPayloadSchema.parse(fixture<{ data: unknown }>('login_admin_200').data);

describe('BranchList (sucursales reales del login de ADMIN)', () => {
  it('lista las sucursales con dirección y marca la principal', async () => {
    await renderWithTheme(<BranchList branches={user.branches} currentId={null} pendingId={null} disabled={false} onSelect={jest.fn()} />);
    expect(screen.getByText('Restaurante Ejemplo')).toBeTruthy();
    expect(screen.getByText('Sucursal Centro')).toBeTruthy();
    expect(screen.getByText('Av. Siempreviva 742')).toBeTruthy();
    expect(screen.getByText('Principal')).toBeTruthy();
  });

  it('al tocar una sucursal la devuelve', async () => {
    const onSelect = jest.fn();
    await renderWithTheme(<BranchList branches={user.branches} currentId={null} pendingId={null} disabled={false} onSelect={onSelect} />);
    await fireEvent.press(screen.getByTestId('branch-2'));
    expect(onSelect).toHaveBeenCalledWith(expect.objectContaining({ id: 2, name: 'Sucursal Centro' }));
  });

  it('marca la actual y la que se está cambiando', async () => {
    await renderWithTheme(<BranchList branches={user.branches} currentId={1} pendingId={2} disabled onSelect={jest.fn()} />);
    expect(screen.getByText('Actual')).toBeTruthy();
    expect(screen.getByText('Cambiando…')).toBeTruthy();
    expect(screen.getByLabelText('Restaurante Ejemplo, sucursal actual')).toBeTruthy();
  });

  it('deshabilitada no dispara selección', async () => {
    const onSelect = jest.fn();
    await renderWithTheme(<BranchList branches={user.branches} currentId={null} pendingId={null} disabled onSelect={onSelect} />);
    await fireEvent.press(screen.getByTestId('branch-2'));
    expect(onSelect).not.toHaveBeenCalled();
  });
});
