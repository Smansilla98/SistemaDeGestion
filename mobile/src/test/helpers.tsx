import { render, type RenderOptions } from '@testing-library/react-native';
import type { ReactElement, ReactNode } from 'react';
import { SafeAreaProvider } from 'react-native-safe-area-context';

import { getBrand } from '@/core/brand/brands';
import { __setEnvForTests } from '@/core/config/env';
import { ThemeProvider, ToastProvider } from '@/ui';

/** Env de runtime para tests (equivale a APP_VARIANT=patuka APP_ENV=development). */
export function setTestEnv(variant: 'patuka' = 'patuka'): void {
  __setEnvForTests({
    variant,
    appEnv: 'development',
    apiUrl: 'http://api.test/api',
    easProjectId: null,
    appVersion: '1.0.0',
    brand: getBrand(variant),
  });
}

function Providers({ children }: { children: ReactNode }) {
  return (
    <SafeAreaProvider initialMetrics={{ frame: { x: 0, y: 0, width: 390, height: 844 }, insets: { top: 0, left: 0, right: 0, bottom: 0 } }}>
      <ThemeProvider brandColors={getBrand('patuka').colors} scheme="light">
        <ToastProvider>{children}</ToastProvider>
      </ThemeProvider>
    </SafeAreaProvider>
  );
}

export function renderWithTheme(ui: ReactElement, options?: RenderOptions) {
  return render(ui, { wrapper: Providers, ...options });
}

/** JWT sin firma válida, solo para que el cliente lea `exp`. */
export function makeJwt(expSecondsFromNow: number, nowMs: number = Date.now()): string {
  const enc = (o: object) =>
    Buffer.from(JSON.stringify(o)).toString('base64').replace(/=+$/, '').replace(/\+/g, '-').replace(/\//g, '_');
  const exp = Math.floor(nowMs / 1000) + expSecondsFromNow;
  return `${enc({ typ: 'JWT', alg: 'HS256' })}.${enc({ sub: '1', exp, iat: exp - 3600, restaurant_id: 1, branch_selected: true })}.firma`;
}

export type FakeResponseInit = { status?: number; body?: unknown; headers?: Record<string, string> };

export function jsonResponse({ status = 200, body = {}, headers = {} }: FakeResponseInit): Response {
  return new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json', ...headers } });
}

/**
 * Carga un fixture de respuesta real de la API. Se capturaron contra el backend de Conurbania, que comparte
 * el contrato de la API con Patuka (los endpoints que usa la app se portaron con los mismos tests).
 */
export function fixture<T = unknown>(name: string): T {
  // eslint-disable-next-line @typescript-eslint/no-require-imports
  return require(`./fixtures/api/${name}.json`) as T;
}
