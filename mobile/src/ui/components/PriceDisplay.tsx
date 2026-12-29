import { type Cents, formatCents } from '@/core/format/money';

import { Text, type TextVariant } from './Text';

/** Muestra un monto en centavos con formato es-AR ("$ 14.000,50"). */
export function PriceDisplay({
  cents,
  variant = 'body',
  showZeroDecimals = false,
  strike = false,
}: {
  cents: Cents;
  variant?: TextVariant;
  showZeroDecimals?: boolean;
  strike?: boolean;
}) {
  const text = formatCents(cents, { hideZeroDecimals: !showZeroDecimals });
  return (
    <Text
      variant={variant}
      tone={cents < 0 ? 'danger' : 'default'}
      style={[{ fontVariant: ['tabular-nums'] }, strike ? { textDecorationLine: 'line-through' } : null]}
      accessibilityRole="text"
      accessibilityLabel={text.replace('$', 'pesos')}
    >
      {text}
    </Text>
  );
}
