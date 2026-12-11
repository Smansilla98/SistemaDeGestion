import { fixture } from '@/test/helpers';

import { errorFromResponse, parseRetryAfter } from '../errors';
import { translateValidationMessage } from '../validationMessages';

const headers = (h: Record<string, string> = {}) => ({ get: (k: string) => h[k.toLowerCase()] ?? null });

describe('errorFromResponse con respuestas reales capturadas', () => {
  it('401 MISSING_TOKEN', () => {
    const e = errorFromResponse(401, fixture('me_missing_token_401'));
    expect(e.kind).toBe('unauthorized');
    expect(e.code).toBe('MISSING_TOKEN');
    expect(e.message).toBe('Token no proporcionado');
  });

  it('401 INVALID_CREDENTIALS en login', () => {
    const e = errorFromResponse(401, fixture('login_invalid_401'));
    expect(e.code).toBe('INVALID_CREDENTIALS');
  });

  it('403 BRANCH_FORBIDDEN', () => {
    const e = errorFromResponse(403, fixture('select_branch_forbidden_403'));
    expect(e.kind).toBe('forbidden');
    expect(e.message).toBe('No tenés acceso a esa sucursal.');
  });

  it('422 VALIDATION_ERROR: errores por campo traducidos y mensaje del primero', () => {
    const e = errorFromResponse(422, fixture('login_validation_422'));
    expect(e.kind).toBe('validation');
    expect(e.fieldErrors).toEqual({ username: ['Completá este campo.'], password: ['Completá este campo.'] });
    expect(e.message).toBe('Completá este campo.');
  });

  it('422 de devices: "selected ... is invalid"', () => {
    const e = errorFromResponse(422, fixture('devices_validation_422'));
    expect(e.fieldError('platform')).toBe('El valor elegido no es válido.');
  });

  it('422 de negocio (código propio) conserva el mensaje en español', () => {
    const e = errorFromResponse(422, { success: false, message: 'Stock insuficiente para "Coca"', code: 'CREATE_ERROR' });
    expect(e.kind).toBe('business');
    expect(e.message).toBe('Stock insuficiente para "Coca"');
    expect(e.isTransient).toBe(false);
  });

  it('409 IDEMPOTENCY_IN_PROGRESS es transitorio (reintentar con la misma clave)', () => {
    const e = errorFromResponse(409, { success: false, message: 'La operación ya se está procesando.', code: 'IDEMPOTENCY_IN_PROGRESS' });
    expect(e.kind).toBe('conflict');
    expect(e.isTransient).toBe(true);
  });

  it('409 STALE_ORDER no es transitorio', () => {
    expect(errorFromResponse(409, { success: false, message: 'x', code: 'STALE_ORDER' }).isTransient).toBe(false);
  });

  it('429 del throttle (formato real: HTTP_ERROR "Too Many Attempts.") → mensaje en español', () => {
    const e = errorFromResponse(429, { success: false, message: 'Too Many Attempts.', code: 'HTTP_ERROR' }, headers());
    expect(e.kind).toBe('rate_limited');
    expect(e.message).toMatch(/Demasiadas solicitudes/);
    expect(e.retryAfterMs).toBeUndefined();
    expect(e.isTransient).toBe(true);
  });

  it('429 TOO_MANY_REQUESTS (límite por usuario, cd2010b4): mensaje del backend y Retry-After', () => {
    const msg = 'Demasiadas solicitudes. Esperá unos segundos y reintentá.';
    const e = errorFromResponse(429, { success: false, message: msg, code: 'TOO_MANY_REQUESTS' }, headers({ 'retry-after': '7' }));
    expect(e.kind).toBe('rate_limited');
    expect(e.code).toBe('TOO_MANY_REQUESTS');
    expect(e.message).toBe(msg);
    expect(e.retryAfterMs).toBe(7000);
  });

  it('500 DATABASE_ERROR con ref', () => {
    const e = errorFromResponse(500, { success: false, message: 'Error', code: 'DATABASE_ERROR', ref: 'req-1' });
    expect(e.kind).toBe('server');
    expect(e.ref).toBe('req-1');
  });

  it('cuerpo no JSON', () => {
    const e = errorFromResponse(502, null);
    expect(e.kind).toBe('server');
    expect(e.message).toMatch(/servidor/);
  });
});

describe('parseRetryAfter', () => {
  it('segundos y fecha HTTP', () => {
    expect(parseRetryAfter('3')).toBe(3000);
    expect(parseRetryAfter(new Date(10_000).toUTCString(), 0)).toBe(10_000);
    expect(parseRetryAfter(null)).toBeUndefined();
  });
});

describe('translateValidationMessage', () => {
  it.each([
    ['The password field must be at least 8 characters.', 'Tiene que tener al menos 8 caracteres.'],
    ['The username has already been taken.', 'Ya está en uso.'],
    ['The items.0.quantity field must be at least 1.', 'Tiene que ser al menos 1.'],
    ['El nombre del cliente es obligatorio cuando el pedido no tiene mesa.', 'El nombre del cliente es obligatorio cuando el pedido no tiene mesa.'],
  ])('%s', (input, out) => {
    expect(translateValidationMessage(input)).toBe(out);
  });
});
