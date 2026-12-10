import { useState } from 'react';

import { type Cents, centsToInput, parseMoneyInput } from '@/core/format/money';
import { Input } from '@/ui';

/** Campo de importe: acepta "1.500,50" o "1500.5"; devuelve centavos (null si no es válido). */
export function MoneyInput({
  label,
  value,
  onChange,
  error,
  testID,
  hint,
}: {
  label: string;
  value: Cents | null;
  onChange: (cents: Cents | null) => void;
  error?: string;
  testID?: string;
  hint?: string;
}) {
  const [text, setText] = useState(value == null ? '' : centsToInput(value));
  const [lastValue, setLastValue] = useState(value);
  // Si el valor cambia desde afuera (botón "el resto"), se refleja en el texto.
  if (value !== lastValue) {
    setLastValue(value);
    if (value !== parseMoneyInput(text)) setText(value == null ? '' : centsToInput(value));
  }
  const invalid = text.trim() !== '' && parseMoneyInput(text) === null;
  return (
    <Input
      label={label}
      value={text}
      keyboardType="decimal-pad"
      testID={testID}
      hint={hint}
      error={invalid ? 'Importe inválido' : error}
      onChangeText={(v) => {
        setText(v);
        const cents = parseMoneyInput(v);
        setLastValue(cents);
        onChange(cents);
      }}
    />
  );
}
