/**
 * Convierte la URL web de una notificación en una ruta de la app.
 * Sólo mapea destinos que existen en la app; cualquier otra URL devuelve null (la notificación sólo se marca leída).
 */
const REGLAS: { patron: RegExp; ruta: (m: RegExpMatchArray) => string }[] = [
  { patron: /^\/orders\/(\d+)\/?$/, ruta: (m) => `/order/${m[1]}` },
  { patron: /^\/talleres\/(\d+)\/?$/, ruta: (m) => `/workshop/${m[1]}` },
  { patron: /^\/formularios\/(\d+)\/?$/, ruta: (m) => `/forms/${m[1]}` },
  { patron: /^\/products\/(\d+)\/?$/, ruta: (m) => `/products/${m[1]}` },
  { patron: /^\/contactos\/?$/, ruta: () => '/contacts' },
  { patron: /^\/radio\/?$/, ruta: () => '/radio' },
];

export function rutaDesdeNotificacion(data?: Record<string, unknown>): string | null {
  const url = typeof data?.url === 'string' ? data.url : null;
  if (!url) return null;
  let path: string;
  try {
    path = new URL(url, 'https://app.invalid').pathname;
  } catch {
    return null;
  }
  for (const regla of REGLAS) {
    const m = path.match(regla.patron);
    if (m) return regla.ruta(m);
  }
  return null;
}
