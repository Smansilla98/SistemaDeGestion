import { fireEvent, screen } from '@testing-library/react-native';

import { renderWithTheme } from '@/test/helpers';

import { buildColors, luminance } from '../theme/tokens';
import { Button, PriceDisplay, Select, StatusIndicator } from '..';

describe('design system', () => {
  it('Button: rol accesible y onPress', async () => {
    const onPress = jest.fn();
    await renderWithTheme(<Button label="Guardar" onPress={onPress} />);
    await fireEvent.press(screen.getByRole('button', { name: 'Guardar' }));
    expect(onPress).toHaveBeenCalled();
  });

  it('PriceDisplay formatea centavos', async () => {
    await renderWithTheme(<PriceDisplay cents={1650000} />);
    expect(screen.getByText('$ 16.500')).toBeTruthy();
  });

  it('StatusIndicator tiene texto (no solo color)', async () => {
    await renderWithTheme(<StatusIndicator label="Libre" tone="success" />);
    expect(screen.getByLabelText('Libre')).toBeTruthy();
  });

  it('Select abre la hoja y elige', async () => {
    const onChange = jest.fn();
    await renderWithTheme(
      <Select label="Medio de pago" value={null} onChange={onChange} options={[{ value: 'EFECTIVO', label: 'Efectivo' }, { value: 'QR', label: 'QR' }]} />,
    );
    await fireEvent.press(screen.getByLabelText('Medio de pago: Elegí una opción'));
    await fireEvent.press(screen.getByLabelText('QR'));
    expect(onChange).toHaveBeenCalledWith('QR');
  });

  it('tema oscuro aclara marcas muy oscuras (Patuka) y elige texto legible', async () => {
    const dark = buildColors({ primary: '#111111', onPrimary: '#ffffff', secondary: '#000', accent: '#5c5c5c' }, 'dark');
    expect(luminance(dark.primary)).toBeGreaterThan(0.45);
    expect(dark.onPrimary).toBe('#111111');
    const light = buildColors({ primary: '#1e8081', onPrimary: '#ffffff', secondary: '#22565e', accent: '#c94a2d' }, 'light');
    expect(light.primary).toBe('#1e8081');
    expect(light.onPrimary).toBe('#ffffff');
  });
});
