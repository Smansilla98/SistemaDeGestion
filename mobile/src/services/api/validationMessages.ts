/**
 * El backend tiene locale `en` (AUDIT L11): los mensajes de validación estándar de Laravel
 * llegan en inglés. Se traducen los más comunes; los mensajes propios (ya en español) pasan igual.
 */

type Rule = { pattern: RegExp; to: (m: RegExpMatchArray) => string };

const RULES: Rule[] = [
  { pattern: /^The .+ field is required\.?$/i, to: () => 'Completá este campo.' },
  { pattern: /^The .+ field is required when .+\.?$/i, to: () => 'Completá este campo.' },
  { pattern: /^The .+ field must be at least (\d+) characters\.?$/i, to: (m) => `Tiene que tener al menos ${m[1]} caracteres.` },
  { pattern: /^The .+ field must not be greater than (\d+) characters\.?$/i, to: (m) => `Puede tener hasta ${m[1]} caracteres.` },
  { pattern: /^The .+ field must be at least (\d+)\.?$/i, to: (m) => `Tiene que ser al menos ${m[1]}.` },
  { pattern: /^The .+ field must not be greater than (\d+)\.?$/i, to: (m) => `No puede ser mayor que ${m[1]}.` },
  { pattern: /^The .+ field must be an integer\.?$/i, to: () => 'Tiene que ser un número entero.' },
  { pattern: /^The .+ field must be a number\.?$/i, to: () => 'Tiene que ser un número.' },
  { pattern: /^The .+ field must be a string\.?$/i, to: () => 'Tiene que ser un texto.' },
  { pattern: /^The .+ field must be a valid email address\.?$/i, to: () => 'Ingresá un email válido.' },
  { pattern: /^The .+ field must be a valid date\.?$/i, to: () => 'Ingresá una fecha válida.' },
  { pattern: /^The .+ field must be an array\.?$/i, to: () => 'Formato inválido.' },
  { pattern: /^The .+ field confirmation does not match\.?$/i, to: () => 'La confirmación no coincide.' },
  { pattern: /^The .+ has already been taken\.?$/i, to: () => 'Ya está en uso.' },
  { pattern: /^The selected .+ is invalid\.?$/i, to: () => 'El valor elegido no es válido.' },
  { pattern: /^Too Many Attempts\.?$/i, to: () => 'Demasiados intentos. Esperá unos segundos.' },
];

export function translateValidationMessage(message: string): string {
  const trimmed = message.trim();
  for (const rule of RULES) {
    const m = trimmed.match(rule.pattern);
    if (m) return rule.to(m);
  }
  return trimmed;
}
