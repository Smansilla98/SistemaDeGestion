import { fireEvent, screen, waitFor } from '@testing-library/react-native';

import { errorFromResponse } from '@/services/api/errors';
import { fixture, renderWithTheme } from '@/test/helpers';

import { LoginFormView } from '../components/LoginForm';

describe('LoginFormView', () => {
  it('valida campos vacíos sin llamar al servidor', async () => {
    const onSubmit = jest.fn(async () => undefined);
    await renderWithTheme(<LoginFormView onSubmit={onSubmit} submitting={false} />);
    await fireEvent.press(screen.getByTestId('login-submit'));
    expect(await screen.findByText('Ingresá tu usuario.')).toBeTruthy();
    expect(screen.getByText('Ingresá tu contraseña.')).toBeTruthy();
    expect(onSubmit).not.toHaveBeenCalled();
  });

  it('envía usuario recortado y contraseña', async () => {
    const onSubmit = jest.fn(async () => undefined);
    await renderWithTheme(<LoginFormView onSubmit={onSubmit} submitting={false} />);
    await fireEvent.changeText(screen.getByTestId('login-username'), '  admin ');
    await fireEvent.changeText(screen.getByTestId('login-password'), 'admin123');
    await fireEvent.press(screen.getByTestId('login-submit'));
    await waitFor(() => expect(onSubmit).toHaveBeenCalledWith({ username: 'admin', password: 'admin123' }));
  });

  it('credenciales inválidas (401 real) → mensaje claro', async () => {
    const onSubmit = jest.fn(async () => {
      throw errorFromResponse(401, fixture('login_invalid_401'));
    });
    await renderWithTheme(<LoginFormView onSubmit={onSubmit} submitting={false} />);
    await fireEvent.changeText(screen.getByTestId('login-username'), 'admin');
    await fireEvent.changeText(screen.getByTestId('login-password'), 'mala');
    await fireEvent.press(screen.getByTestId('login-submit'));
    expect(await screen.findByText('Usuario o contraseña incorrectos.')).toBeTruthy();
  });

  it('422 del servidor → errores por campo en español', async () => {
    const onSubmit = jest.fn(async () => {
      throw errorFromResponse(422, fixture('login_validation_422'));
    });
    await renderWithTheme(<LoginFormView onSubmit={onSubmit} submitting={false} />);
    await fireEvent.changeText(screen.getByTestId('login-username'), 'x');
    await fireEvent.changeText(screen.getByTestId('login-password'), 'y');
    await fireEvent.press(screen.getByTestId('login-submit'));
    expect((await screen.findAllByText('Completá este campo.')).length).toBeGreaterThanOrEqual(2);
  });

  it('muestra el aviso de sesión vencida', async () => {
    await renderWithTheme(<LoginFormView onSubmit={jest.fn()} submitting={false} notice="Tu sesión venció. Volvé a ingresar." />);
    expect(screen.getByText('Tu sesión venció. Volvé a ingresar.')).toBeTruthy();
  });

  it('mientras envía, el botón queda ocupado y no reenvía', async () => {
    const onSubmit = jest.fn(async () => undefined);
    await renderWithTheme(<LoginFormView onSubmit={onSubmit} submitting />);
    const button = screen.getByTestId('login-submit');
    expect(button.props.accessibilityState).toMatchObject({ disabled: true, busy: true });
  });
});
