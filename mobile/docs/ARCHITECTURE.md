# ARCHITECTURE — App móvil nueva (núcleo común + extensiones por cliente)

> Diseño objetivo para las Etapas 2-10. Se apoya en AUDIT.md (limitaciones L1-L20), API_CONTRACTS.md y CLIENTS.md. Las decisiones se registran como ADRs en §12.

## 1. Stack

| Pieza | Elección | Motivo |
|---|---|---|
| Runtime | Expo SDK 57 + React Native 0.86 + React 19.2 (versiones actuales de `mobile/package.json`) | Ya probadas en los builds EAS de las tres ramas. |
| Lenguaje | TypeScript `strict` + `noUncheckedIndexedAccess` | La API tiene formatos inconsistentes (AUDIT L13): el tipado obliga a normalizar. |
| Navegación | expo-router (typed routes) | Ya en uso; grupos por rol. |
| Datos remotos | TanStack Query v5 | Cache, polling, invalidación, reintentos y `AbortSignal` sin código propio. |
| Estado local | Zustand (sesión, sucursal, preferencias, borradores de pedido) | Pequeño, sin providers anidados, persistible por slice. Context solo para tema. |
| Validación | Zod (respuestas y formularios) | Normaliza fechas/dinero/booleanos en un único lugar (`schemas`). |
| Formularios | react-hook-form + zodResolver | Pocos formularios largos (caja, stock, producto). |
| Almacenamiento seguro | expo-secure-store **sin fallback** | AUDIT §7.2: el fallback a AsyncStorage expone el refresh token. |
| Persistencia no sensible | MMKV (`react-native-mmkv`) o AsyncStorage | Cache de catálogo y cola offline. **A verificar** compatibilidad de MMKV con SDK 57; si no, AsyncStorage. |
| IDs | `ulid` | Clave de idempotencia de 26 caracteres (columna CHAR(26), AUDIT L9). |
| Tests | Jest (`jest-expo`) + React Native Testing Library + MSW | Contratos simulados con las capturas reales. |
| Calidad | ESLint + Prettier + `tsc --noEmit` en CI | — |

## 2. Estructura de carpetas

```
mobile/
  app.config.ts                 # lee APP_VARIANT + APP_ENV (ver §10.2)
  eas.json                      # perfiles por variante × entorno
  app/                          # SOLO rutas (expo-router); cada archivo re-exporta una screen
    _layout.tsx                 # providers: Query, Theme, Session, ErrorBoundary
    (auth)/login.tsx
    (auth)/branch.tsx
    (restaurant)/_layout.tsx    # guard: sesión + sucursal elegida
    (restaurant)/tables/index.tsx, [id].tsx
    (restaurant)/orders/[id].tsx, new.tsx
    (restaurant)/kitchen/index.tsx
    (restaurant)/cash/index.tsx, close.tsx
    (restaurant)/stock/…
    (admin)/_layout.tsx         # guard: rol ADMIN/GERENTE/SUPERADMIN
    (admin)/users/…, reports/…, catalog/…
    (client)/radio/…            # rutas de extensión, solo existen en el build que registra el módulo
  src/
    core/
      config/env.ts             # apiUrl, appEnv, variant (desde Constants.expoConfig.extra)
      brand/                    # registry de marcas (§10.3)
      features/flags.ts         # useFeature('cash.pay.idempotent') (§10.4)
      session/                  # store Zustand + tokens SecureStore
    services/api/
      client.ts                 # fetch con timeout, AbortSignal, sobre ApiResponse
      interceptors.ts           # auth header, refresh single-flight, 401/429
      errors.ts                 # ApiError tipado (status, code, message, fieldErrors)
      endpoints/                # un archivo por dominio: auth.ts, tables.ts, orders.ts, kitchen.ts, cash.ts, stock.ts…
      idempotency.ts            # useIdempotencyKey (§6)
    features/<feature>/
      components/  hooks/  services/  schemas/  types/  screens/
    ui/                         # design system (§8)
    modules/                    # extensiones por cliente (§10.5)
      radio/  contacts/
    test/                       # fixtures = capturas reales de API_CONTRACTS
```

Reglas: `app/` no contiene lógica; `features/*` no importa de otra feature salvo por su `index.ts`; `core/` y `services/` no importan de `features/` ni de `modules/`.

## 3. Capa de red

- **Cliente único** (`services/api/client.ts`): `fetch` + `AbortController` con timeout por defecto 15 s (30 s para exports/archivos). Siempre `Accept: application/json`. Desenvuelve `{success, data, meta}` y convierte `{success:false}` o HTTP ≥ 400 en `ApiError`.
- **Endpoints tipados**: cada función de `endpoints/*.ts` recibe params tipados, devuelve el tipo parseado con Zod (en dev lanza si el schema falla; en prod registra y degrada).
- **Normalización** (en `schemas/`): fechas → `Date` aceptando `…Z`, `…-03:00` y `"YYYY-MM-DD HH:mm:ss"` (interpretada como America/Argentina/Buenos_Aires); dinero → enteros en centavos (usar `*_cents` cuando viene, si no `Math.round(Number(x)*100)`); booleanos `0/1` → `boolean`; `payment_breakdown: []` → `{}`.
- **Refresh single-flight** (reusar la lógica actual de `mobile/src/api/client.ts`): ante `401 INVALID_TOKEN` se hace un solo `POST /auth/refresh`; las demás requests esperan esa promesa y se reintentan una vez. `401 INVALID_REFRESH`/`USER_INVALID` o `403 ACCOUNT_DISABLED` → logout local + pantalla de login con mensaje.
- **Refresh proactivo**: si faltan < 120 s para `exp` (leído del JWT), refrescar antes de la request.

## 4. Manejo de errores

| Caso | Comportamiento |
|---|---|
| 401 `MISSING_TOKEN`/`INVALID_TOKEN` | Refresh single-flight; si falla, logout. |
| 401 `INVALID_REFRESH`, `USER_INVALID` | Logout, toast "Tu sesión venció". |
| 403 `FORBIDDEN` | Mensaje del backend; no reintentar. Además ocultar acciones sin permiso (`auth/me.permissions`), así el 403 es excepcional. |
| 403 `MODULE_DISABLED` | Refrescar `auth/me` y ocultar el módulo. |
| 403 `BRANCH_FORBIDDEN` | Volver a selección de sucursal. |
| 404 | Estado vacío "Ya no existe" + invalidar la lista padre. |
| 409 (`STALE_ORDER`, `IDEMPOTENCY_IN_PROGRESS`, `DATABASE_ERROR`) | Refetch del recurso y mostrar "Alguien lo cambió, revisá". `IDEMPOTENCY_IN_PROGRESS`: reintentar con la **misma** clave tras 1-2 s. |
| 422 `VALIDATION_ERROR` | Mapear `errors` a campos del formulario; traducir mensajes en inglés con un diccionario por regla (`required`, `min`, `exists`…) porque el backend tiene locale `en` (AUDIT L11). |
| 422 `<OP>_ERROR` | Mostrar `message` tal cual (ya está en español). |
| 429 | Sin `Retry-After` (AUDIT L1): backoff exponencial 2 s → 4 s → 8 s con jitter, pausar todos los polling 30 s y mostrar banner "Muchas solicitudes desde esta red". |
| 5xx | Reintento automático solo para GET (2 veces, backoff). Mutaciones: no reintentar salvo que lleven clave de idempotencia. Mostrar `ref` si viene. |
| Timeout / red | GET: reintento; mutación idempotente: reintento con la misma clave; mutación no idempotente: preguntar al usuario después de refetch del estado. |
| Abort | Silencioso (navegación). |

## 5. Datos: TanStack Query

- **Query keys** jerárquicas por sucursal: `['r', restaurantId, 'tables', {sectorId}]`, `['r', id, 'table', tableId]`, `['r', id, 'order', orderId]`, `['r', id, 'kitchen', {sector}]`, `['r', id, 'cash', 'summary']`, `['r', id, 'products', filtros]`. Cambiar de sucursal = `queryClient.clear()`.
- **Invalidación por mutación**: crear pedido → `tables`, `table/{id}`; agregar/quitar ítem → `order/{id}`, `table/{id}`, `stock`; cobrar → `tables`, `table/{id}`, `cash/summary`; estado de ítem en cocina → `kitchen`, `order/{id}`.
- **Optimistic updates** solo en acciones reversibles y frecuentes (estado de ítem en cocina, ocupar mesa). Nunca en cobro.
- **Presupuesto de polling** (60 req/min **por IP compartida** hasta B1): un local con 6 dispositivos en el mismo Wi-Fi tiene ~10 req/min por dispositivo.
  | Pantalla | Intervalo inicial | Condición |
  |---|---|---|
  | Cocina (`kitchen/board`) | 10 s | Solo con app en foreground y pantalla enfocada (`focusManager` + `AppState`). |
  | Salón (`tables`) | 20 s | Idem. |
  | Detalle de mesa | 15 s | Idem. |
  | Caja (`cash/summary`) | manual + al volver a la pantalla | — |
  Tras B1 (rate limit por usuario) bajar cocina a 5 s. Tras B7/broadcasting, reemplazar polling por push/websocket.
- **staleTime**: catálogo y categorías 5 min; medios de pago 10 min; mesas/pedidos 0.

## 6. Idempotencia

- Hook `useIdempotencyKey(scope, payload)`: genera un ULID al **abrir** la acción (no al tocar el botón), lo conserva mientras el `payload` (fingerprint estable con JSON ordenado) no cambie, y lo descarta solo tras éxito confirmado o cambio del payload. Idea tomada de `mobile/src/api/idempotency.ts` de Conurbania.
- **main/Patuka hoy**: `POST /orders` manda la clave en el body `idempotency_key` (ULID 26). Resto de mutaciones sin idempotencia: deshabilitar botón + bloquear re-submit + refetch antes de reintentar.
- **Tras B3 / en Conurbania**: header `Idempotency-Key` en cobros, pagos parciales, quick-orders, stock/conteo. Si la respuesta trae `Idempotent-Replayed: true`, tratarla como éxito normal.
- El cliente detecta el soporte por **capability** (§10.4), no por variante.

## 7. Offline

- **Principio**: la app es online-first. En un restaurante con Wi-Fi inestable se prioriza no duplicar ni perder pedidos sobre trabajar sin red.
- **Lecturas**: cache persistida de TanStack Query (catálogo, mesas, último tablero) para mostrar algo con banner "Sin conexión — datos de hh:mm".
- **Escrituras encolables** (solo con idempotencia de servidor): crear pedido (clave en body), agregar ítem (tras B3), estado de ítem en cocina. Cola persistida con: clave, payload, intentos, último error; flush single-flight al recuperar red; máximo 5 intentos con backoff; luego pasa a "fallidos" visibles para que el usuario reintente o descarte (patrón de la cola de Conurbania).
- **Nunca encolar**: cobros, cierre/apertura de caja, transferencia de mesa, descuentos, reset de stock.
- Se descarta la `queue.ts` actual de main (reintenta para siempre y sin clave, AUDIT §7).

## 8. Design system

- **Tokens** (`src/ui/tokens.ts`) por tema claro/oscuro: `color.{bg, surface, surfaceAlt, text, textMuted, primary, onPrimary, secondary, accent, success, warning, danger, info, border}`, `status.table.{LIBRE, OCUPADA, RESERVADA, CERRADA}`, `status.order.{…}`, `status.item.{…}`, `space` (4-pt), `radius`, `font` (tamaños con escala para tablet), `elevation`. La marca (§10.3) solo pisa `primary/secondary/accent` y logos; los colores de estado son del núcleo y con contraste AA verificado.
- **Componentes base**: `Screen`, `Header`, `Button` (primary/secondary/danger/ghost, loading), `IconButton`, `TextField`, `MoneyField` (centavos), `QuantityStepper`, `Select/Sheet`, `Chip`, `Badge`/`StatusPill`, `Card`, `ListItem`, `EmptyState`, `ErrorState`, `Skeleton`, `Toast`, `ConfirmDialog`, `OfflineBanner`, `PermissionGate`, `FeatureGate`.
- **Componentes de dominio**: `TableTile`, `TableMap` (layout con `position_x/y`, canvas 720×520), `OrderItemRow`, `ProductPicker` (con variantes), `KitchenTicket`, `PaymentSplitter`, `CashSummaryCard`.
- **Tablet**: layouts maestro-detalle desde 768 dp (salón + detalle de mesa; cocina en columnas por estado). `orientation: 'default'` en tablet, `portrait` en teléfono (A verificar si expo permite por dispositivo; si no, `default`).
- **Accesibilidad**: `accessibilityRole/Label` en todos los táctiles; target mínimo 48 dp; texto escalable (no fijar `allowFontScaling=false`); el estado nunca solo por color (texto + ícono); contraste AA.

## 9. Entornos, configuración y EAS

- Sin URLs hardcodeadas en código. `app.config.ts` lee `APP_VARIANT` y `APP_ENV`; la URL sale de `EXPO_PUBLIC_API_URL` o del registry de la variante para ese entorno. En `staging`/`production`, si falta la URL o la variante, **el build falla** (`throw` en `app.config.ts`).
- `extra`: `{ appEnv, variant, apiUrl, eas.projectId }`. `src/core/config/env.ts` es el único lector.
- Secretos (projectId EAS, Sentry DSN si se agrega) en EAS env/secrets por perfil.
- Versionado: `appVersionSource: remote` (ya en `eas.json`), `runtimeVersion: { policy: 'appVersion' }` para OTA por variante.

## 10. White-label: núcleo común + extensiones por cliente

### 10.1 Principio
Un solo código de app con: **núcleo** (auth, sucursal, mesas, pedidos, cocina, caja, stock, reportes, usuarios), **marcas** (datos: nombre, ids, colores, assets) y **módulos de cliente** (código: radio, contactos). Ninguna variante bifurca el núcleo con `if (variant === 'x')`; las diferencias se expresan como datos de marca o como capabilities.

### 10.2 `app.config.ts` por variante y entorno
```ts
// esquema, no código final
const variant = requireEnv('APP_VARIANT', { default: appEnv === 'development' ? 'base' : undefined });
const brand = brands[variant];             // src/core/brand/brands.ts (también importado en runtime)
export default ({ config }) => ({
  name: brand.name, slug: brand.slug, scheme: brand.scheme,
  ios: { bundleIdentifier: brand.bundleId }, android: { package: brand.bundleId },
  icon: brand.assets.icon, splash: { image: brand.assets.splash, backgroundColor: brand.splashBg },
  extra: { variant, appEnv, apiUrl: process.env.EXPO_PUBLIC_API_URL ?? brand.apiUrl[appEnv], eas: { projectId: process.env.EAS_PROJECT_ID } },
});
```
`eas.json`: perfiles `<variante>-development|preview|production` que fijan `APP_VARIANT`, `APP_ENV` y la URL. Se elimina el perfil `production` genérico.

### 10.3 Registry de marcas (`src/core/brand/brands.ts`)
```ts
type Brand = { id: 'base'|'conurbania'|'patuka'; name; slug; scheme; bundleId; apiUrl: Record<Env,string|undefined>;
  colors: { primary; secondary; accent; splashBg }; assets: { icon; adaptiveIcon; splash; logo };
  modules: ClientModuleId[];   // módulos de cliente que este build registra
};
```
Assets en `assets/brands/<id>/`. El tema se arma como `baseTokens ⊕ brand.colors` (claro/oscuro).

### 10.4 Feature flags
Tres fuentes, combinadas en `useFeature(id)`:
1. **Licencia** (`auth/me.modules`): ¿el local tiene el módulo?
2. **Permiso** (`auth/me.permissions`): ¿el usuario puede?
3. **Capability del backend**: ¿la rama desplegada soporta el contrato? (p. ej. `idempotency.header`, `orders.payments`, `print`). Hasta que exista B2 (lista `capabilities` en `GET /api` o `auth/me`), se infiere por variante en `brands.ts` como valor por defecto, y se pisa con lo que informe el backend apenas exista.

`<FeatureGate feature="cash.partialPayments">` y `<PermissionGate perm="cash.write">` envuelven UI; los menús se generan desde una tabla `features → rutas`.

### 10.5 Módulos de cliente (radio, contactos) sin bifurcar el núcleo
- Cada módulo vive en `src/modules/<id>/` y exporta un manifiesto: `{ id, requiredLicense, requiredPermission, routes, menuItems, queryKeys, pushHandlers }`.
- `src/modules/registry.ts` importa **solo** los módulos de `brand.modules` (import estático por variante vía un archivo generado `modules.generated.ts` en `app.config.ts`, para que el bundle de Patuka no incluya radio).
- Las rutas expo-router de módulo viven en `app/(client)/<id>/` y cada pantalla empieza con un guard que redirige si el módulo no está registrado o no está habilitado.
- El núcleo no conoce los módulos: solo itera el registry para armar menú, deep links de push y query keys a invalidar.

### 10.6 Sincronización del código entre ramas que no se mergean

**Opciones evaluadas**
| Opción | Pros | Contras |
|---|---|---|
| A. Cherry-pick de commits de `mobile/` desde main a cada rama | Sin infraestructura nueva; ya es como se trabaja | Conflictos acumulados; fácil olvidar commits; mezcla commits de backend y app |
| B. Copia de carpeta (`rsync mobile/` desde main) | Simple | Pisa cambios propios de la rama; sin historial |
| C. Paquete compartido (`@enst/altoque-core` en registry privado o git submodule) | Versión explícita del núcleo | Requiere publicar/versionar; submodules complican EAS y al equipo; el núcleo y la app evolucionan juntos en esta etapa |
| D. **`mobile/` idéntico en las tres ramas, con las variantes como datos + módulos registrados** y sincronización por **cherry-pick de commits que solo tocan `mobile/`** | Un solo árbol de app; las diferencias por cliente son archivos que no conflictan (`brands.ts`, `assets/brands/*`, `src/modules/*`) | Requiere disciplina: commits de app separados de backend |

**Elección: D.**
- **Actualización (aprobada por el usuario, 2026-12-10)**: la reconstrucción arranca por **Conurbania**, que ya usa la app en desarrollo con Expo. Vive en la rama `conurbania-mobile-v2` (creada desde `origin/Conurbania` @ `7785ca4b`) y se mergea a `Conurbania` cuando iguale a la app actual (inventario en `mobile/docs/LEGACY_APP_INVENTORY.md`). Después, `mobile/` se lleva a `main` y `Patuka` con cherry-pick de los commits solo-`mobile/` de esa rama (nunca merge entre `Conurbania`, `main` y `Patuka`).
- El árbol de `mobile/` es el mismo para todas las variantes (incluyendo `src/modules/radio` y las marcas `base` y `patuka`). Los módulos de cliente se registran solo en su variante, así que tenerlos en el árbol común no los expone en otros clientes.
- Regla de commits: un commit nunca mezcla `mobile/` con backend (`git diff --name-only` en un hook o check de CI).
- Para llevar la app a Conurbania/Patuka: `git cherry-pick` del rango de commits de `mobile/` (o `git checkout main -- mobile/` cuando el árbol de `mobile/` de la rama no tenga cambios propios). Como la rama cliente no edita `mobile/`, no hay conflictos. Se agrega un script `mobile/scripts/sync-from-main.sh` que muestra los commits de `mobile/` pendientes (`git log origin/<rama>..main -- mobile/`). **Ningún merge entre ramas.**
- Para que funcione, la app debe tolerar backends distintos: el contrato se detecta por capability (§10.4), no por rama.
- **Revisión**: si el núcleo se reusa en un cuarto producto, migrar a C (paquete) en ese momento.

## 11. Testing y calidad

- **Unit**: schemas Zod contra las capturas reales (`src/test/fixtures/*.json`), normalizadores de fecha/dinero, reducer de la cola offline, `useIdempotencyKey`, lógica de permisos.
- **Integración** (RNTL + MSW): flujos ocupar mesa → crear pedido → enviar a cocina → cobrar, con errores 401/403/422/429.
- **E2E** (opcional, Etapa 10): Maestro en un emulador contra un backend de staging con seed.
- **CI**: `tsc`, eslint, jest con cobertura mínima 70 % en `services/` y `features/*/hooks`; `expo-doctor`; build preview por variante en PR a main.

## 12. ADRs

| # | Decisión | Estado | Alternativas descartadas |
|---|---|---|---|
| ADR-01 | Reconstruir dentro de `mobile/` en la rama `conurbania-mobile-v2` (desde `Conurbania` @ `7785ca4b`; merge a `Conurbania` al alcanzar paridad con la app actual; luego cherry-pick solo-`mobile/` a `main` y `Patuka`), reusando versiones, tsconfig, eas y el refresh single-flight; descartar pantallas, `ui`, `storage.ts`, `queue.ts` | **Aceptado** (2026-12-10; antes: rama `mobile-v2` desde `main`) | Refactor incremental (deuda de `client.ts` de 765 líneas y claves de idempotencia que duplican pedidos, AUDIT §7) |
| ADR-02 | TanStack Query para estado servidor y Zustand para estado local | Propuesto | Redux Toolkit/RTK Query (más ceremonia), solo Context (re-renders, sin cache) |
| ADR-03 | Zod en el borde de red para normalizar formatos inconsistentes | Propuesto | Tipos TS sin validación (fallan en runtime con `0/1`, fechas sin zona) |
| ADR-04 | Dinero en centavos enteros en toda la app | Propuesto | `number` decimal (errores de redondeo) |
| ADR-05 | SecureStore estricto, sin fallback | Propuesto | Fallback AsyncStorage (expone refresh token) |
| ADR-06 | Online-first con cola solo para mutaciones idempotentes | Propuesto | Offline-first completo (requiere idempotencia y resolución de conflictos en todo el backend) |
| ADR-07 | Polling con presupuesto y pausa por foco hasta tener push/websocket | Propuesto | Broadcasting hoy (driver `log`, AUDIT L3) |
| ADR-08 | White-label por `APP_VARIANT` + brand registry + módulos registrados | Propuesto | Un repo/app por cliente; `if (variant)` en el núcleo |
| ADR-09 | Sincronización entre ramas: `mobile/` idéntico, se desarrolla en main, se lleva con cherry-pick de commits solo-`mobile/` | Propuesto | Paquete compartido/submódulo (prematuro), copia manual |
| ADR-10 | Feature flags = licencia ∧ permiso ∧ capability de backend | Propuesto | Flags por variante hardcodeados |
| ADR-11 | La app no usa endpoints peligrosos: `PUT orders` con status/totales, `DELETE orders`, `PUT tables.status`, `auth/register`, `orders/{id}/close` para mesas | Propuesto | — |
