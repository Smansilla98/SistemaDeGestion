import { fireEvent, screen } from '@testing-library/react-native';
import { StyleSheet } from 'react-native';

import { renderWithTheme } from '@/test/helpers';

import { buildColors, fontFor, luminance } from '../theme/tokens';
import { Button, PriceDisplay, Select, StatusIndicator, Text } from '..';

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

  it('Lato: el peso se traduce a la familia (Lato no tiene 500/600)', async () => {
    expect(fontFor('400')).toEqual({ fontFamily: 'Lato_400Regular', fontWeight: 'normal' });
    expect(fontFor('500').fontFamily).toBe('Lato_400Regular');
    expect(fontFor('600').fontFamily).toBe('Lato_700Bold');
    expect(fontFor('bold').fontFamily).toBe('Lato_700Bold');
    await renderWithTheme(
      <>
        <Text variant="title">Título</Text>
        <Text>Cuerpo</Text>
        <Text style={{ fontWeight: '600' }}>Pisado</Text>
        <Text style={{ fontFamily: 'monospace' }}>Mono</Text>
      </>,
    );
    const fam = (txt: string) => StyleSheet.flatten(screen.getByText(txt).props.style).fontFamily;
    expect(fam('Título')).toBe('Lato_700Bold');
    expect(fam('Cuerpo')).toBe('Lato_400Regular');
    expect(fam('Pisado')).toBe('Lato_700Bold');
    expect(fam('Mono')).toBe('monospace');
  });

  it('tema claro papel y tinta: fondo papel, superficies blancas y contraste AA', () => {
    const light = buildColors({ primary: '#111111', onPrimary: '#ffffff', secondary: '#000000', accent: '#5c5c5c' }, 'light');
    expect(light.background).toBe('#f5f3ef');
    expect(light.surface).toBe('#ffffff');
    expect(light.primary).toBe('#111111');
    expect(light.info).toBe('#3d3a36');
    const contrast = (a: string, b: string) => {
      const [hi, lo] = [luminance(a), luminance(b)].sort((x, y) => y - x) as [number, number];
      return (hi + 0.05) / (lo + 0.05);
    };
    for (const c of [light.text, light.textMuted, light.success, light.warning, light.danger, light.info]) {
      expect(contrast(c, light.surface)).toBeGreaterThanOrEqual(4.5);
      expect(contrast(c, light.background)).toBeGreaterThanOrEqual(4.5);
    }
    expect(contrast(light.onPrimary, light.primary)).toBeGreaterThanOrEqual(4.5);
    // Borde de campos editables: componente no textual (WCAG 1.4.11).
    expect(contrast(light.fieldBorder, light.surface)).toBeGreaterThanOrEqual(3);
  });
});
