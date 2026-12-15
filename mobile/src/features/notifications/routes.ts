/**
 * Destino en la app de una notificación (push o bandeja). El backend manda `order_id` (pedido listo)
 * o `url` con la ruta de la web (absoluta). Se traduce la ruta web a la pantalla equivalente;
 * lo desconocido abre la bandeja. Los módulos de cliente pueden sumar sus rutas.
 */

export const NOTIFICATIONS_ROUTE = '/notifications';

type Rule = [RegExp, (m: RegExpMatchArray) => string];

const RULES: Rule[] = [
  [/^\/(?:api\/v1\/)?orders\/(\d+)/, (m) => `/orders/${m[1]}`],
  [/^\/orders\/?$/, () => '/orders'],
  [/^\/tables\/(\d+)/, (m) => `/tables/${m[1]}`],
  [/^\/tables\/?$/, () => '/tables'],
  [/^\/kitchen/, () => '/kitchen'],
  [/^\/(?:cash-register|caja)/, () => '/cash'],
  [/^\/stock/, () => '/stock'],
  [/^\/talleres\/(\d+)/, (m) => `/workshops/${m[1]}`],
  [/^\/talleres\/?$/, () => '/workshops'],
  [/^\/agenda/, () => '/agenda'],
  [/^\/formularios\/(\d+)/, (m) => `/forms/${m[1]}`],
  [/^\/formularios\/?$/, () => '/forms'],
  [/^\/(?:contacts|contactos)/, () => '/contacts'],
  // Conur TV (administración): las rutas de la web /radio/<sección>. "/radio" a secas (grilla) y "/radio/mi-panel"
  // siguen abriendo el panel del operador, que es quien recibe los avisos de la grilla.
  [/^\/radio\/programas/, () => '/conurtv/programs'],
  [/^\/radio\/operadores/, () => '/conurtv/operators'],
  [/^\/radio\/horas/, () => '/conurtv/hours'],
  [/^\/radio\/pagos\/(\d+)/, (m) => `/conurtv/payments/${m[1]}`],
  [/^\/radio\/pagos\/?$/, () => '/conurtv/payments'],
  [/^\/radio\/(?:emisiones|generar|configuracion)/, () => '/conurtv'],
  [/^\/radio/, () => '/radio'],
  // Mercado: la web usa /mercado/<sección> (se aceptan también los nombres en inglés).
  [/^\/(?:mercado|market)\/(?:consignaciones|consignments)\/(\d+)/, (m) => `/market/consignments/${m[1]}`],
  [/^\/(?:mercado|market)\/(?:consignaciones|consignments)/, () => '/market/consignments'],
  [/^\/(?:mercado|market)\/(?:productos|products)\/(\d+)/, (m) => `/market/products/${m[1]}`],
  [/^\/(?:mercado|market)\/(?:productos|products)/, () => '/market/products'],
  [/^\/(?:mercado|market)\/(?:ciclos|cycles)\/(\d+)/, (m) => `/market/cycles/${m[1]}`],
  [/^\/(?:mercado|market)\/(?:ciclos|cycles)/, () => '/market/cycles'],
  [/^\/(?:mercado|market)\/(?:emprendedores|entrepreneurs)\/(\d+)/, (m) => `/market/entrepreneurs/${m[1]}`],
  [/^\/(?:mercado|market)\/(?:emprendedores|entrepreneurs)/, () => '/market/entrepreneurs'],
  [/^\/(?:mercado|market)\/?$/, () => '/market'],
  [/^\/m\/pedidos\/(\d+)/, (m) => `/orders/${m[1]}`],
  [/^\/m\/pedidos\/?$/, () => '/orders'],
  [/^\/m\/caja/, () => '/cash'],
  [/^\/(?:m\/)?dashboard/, () => '/dashboard'],
  [/^\/events/, () => '/admin/events'],
  [/^\/recurring-activities/, () => '/admin/recurring'],
  [/^\/fixed-expenses/, () => '/admin/expenses'],
  [/^\/reports/, () => '/reports'],
  [/^\/products\/(\d+)/, (m) => `/products/${m[1]}`],
  [/^\/products\/?$/, () => '/products'],
  [/^\/users/, () => '/users'],
];

/** Path de una URL absoluta o relativa ("https://x/orders/1?a=b" → "/orders/1"). */
export function pathOf(url: string): string | null {
  const trimmed = url.trim();
  if (!trimmed) return null;
  const m = trimmed.match(/^[a-z][a-z0-9+.-]*:\/\/[^/]+(\/[^?#]*)?/i);
  const path = m ? (m[1] ?? '/') : trimmed.split(/[?#]/)[0]!;
  return path.startsWith('/') ? path : `/${path}`;
}

export function routeForNotification(data: Record<string, unknown> | null | undefined, moduleResolvers: ((path: string) => string | null)[] = []): string {
  if (!data) return NOTIFICATIONS_ROUTE;
  const orderId = Number(data.order_id);
  if (Number.isInteger(orderId) && orderId > 0) return `/orders/${orderId}`;
  const path = typeof data.url === 'string' ? pathOf(data.url) : null;
  if (path) {
    for (const [re, to] of RULES) {
      const m = path.match(re);
      if (m) return to(m);
    }
    for (const resolve of moduleResolvers) {
      const r = resolve(path);
      if (r) return r;
    }
  }
  return NOTIFICATIONS_ROUTE;
}
