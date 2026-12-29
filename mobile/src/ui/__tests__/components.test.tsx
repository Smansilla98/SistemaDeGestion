import { fireEvent, render, screen } from '@testing-library/react-native';

import { getBrand } from '@/core/brand/brands';
import { renderWithTheme } from '@/test/helpers';

import { ThemeProvider } from '../theme/ThemeProvider';
import { buildColors, fontFamilyFor, luminance } from '../theme/tokens';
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

  it('roles de color con contraste AA en claro y oscuro (Conurbania)', () => {
    const ratio = (a: string, b: string) => {
      const [hi, lo] = [luminance(a), luminance(b)].sort((x, y) => y - x) as [number, number];
      return (hi + 0.05) / (lo + 0.05);
    };
    for (const scheme of ['light', 'dark'] as const) {
      const c = buildColors(getBrand('conurbania').colors, scheme);
      expect(ratio(c.text, c.background)).toBeGreaterThanOrEqual(4.5);
      expect(ratio(c.textMuted, c.surface)).toBeGreaterThanOrEqual(4.5);
      expect(ratio(c.link, c.surface)).toBeGreaterThanOrEqual(4.5);
      expect(ratio(c.onPrimaryStrong, c.primaryStrong)).toBeGreaterThanOrEqual(4.5);
      expect(ratio(c.onPrimaryStrongMuted, c.primaryStrong)).toBeGreaterThanOrEqual(4.5);
      expect(ratio(c.selectedFg, c.selectedBg)).toBeGreaterThanOrEqual(4.5);
      expect(ratio(c.onAlert, c.alert)).toBeGreaterThanOrEqual(4.5);
      expect(ratio(c.alertText, c.alertBg)).toBeGreaterThanOrEqual(4.5);
      expect(ratio(c.attentionText, c.attentionBg)).toBeGreaterThanOrEqual(4.5);
      expect(ratio(c.onAttention, c.attention)).toBeGreaterThanOrEqual(4.5);
    }
    // Valores exactos del diseño aprobado en claro.
    const light = buildColors(getBrand('conurbania').colors, 'light');
    expect([light.background, light.primaryStrong, light.selectedBg, light.alert]).toEqual(['#f2f4f3', '#17494e', '#d5ece9', '#c2410c']);
  });

  it('con Figtree cargada, el peso elige la familia y no se manda fontWeight', async () => {
    expect(fontFamilyFor('800')).toBe('Figtree_800ExtraBold');
    expect(fontFamilyFor('bold')).toBe('Figtree_700Bold');
    expect(fontFamilyFor(undefined)).toBe('Figtree_400Regular');
    await render(
      <ThemeProvider brandColors={getBrand('conurbania').colors} scheme="light" customFonts>
        <Text style={{ fontWeight: '600' }}>Hola</Text>
      </ThemeProvider>,
    );
    const style = screen.getByText('Hola').props.style as { fontFamily?: string; fontWeight?: string };
    expect(style.fontFamily).toBe('Figtree_600SemiBold');
    expect(style.fontWeight).toBeUndefined();
  });
});
