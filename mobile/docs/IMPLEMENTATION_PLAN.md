# IMPLEMENTATION_PLAN — Roadmap de la app móvil (Etapas 2-10) y plan por cliente

> Prioridad de negocio: **MESAS → PEDIDOS → COCINA → CAJA**. La app se reconstruye en la rama `conurbania-mobile-v2` (desde `Conurbania` @ `7785ca4b`) y se mergea a `Conurbania` cuando iguala a la app actual (ADR-01, actualizado 2026-12-10); después se lleva a `main` y `Patuka` por cherry-pick de commits solo-`mobile/`. Estimaciones en días-persona de un dev mobile con experiencia en Expo; **orientativas**.
> Referencias: AUDIT L1-L20, API_CONTRACTS §n, BUSINESS_RULES §n, ARCHITECTURE §n/ADR-nn, CLIENTS §n.

## 0. Propuestas de backend (no implementadas; requieren aprobación)

Cada propuesta se hace primero en `main` y se lleva a Conurbania/Patuka por **cherry-pick** (nunca merge). En Conurbania varias ya existen (columna "Conurbania").

> **Conurbania @ `04b29a92`**: **B3 (para cobros), B6, B7 (impresión) y B8 ya están hechas en esta rama** — `idempotent` en `quick-orders`, `orders/{id}/payments`, `tables/{id}/pay`, `stock/conteo` (`app/Core/ApiRouter.php:77, 78, 105, 155`); `quick-orders` y `orders/{id}/payments` (76-78); `print/kitchen|ticket|cuenta` (67-69); `lock_version` → `409 STALE_ORDER` (`OrderController.php:100-101`). Falta en esta rama: B3 en `POST orders` y `orders/{id}/items` (`ApiRouter.php:63`), aviso "listo" de B7, el vuelto y `operation_number` de B5, B1, B4, B9-B13. B2 está hecha a medias: `Capabilities` existe y `auth/me.permissions` lo usa, pero no hay lista de `features` del backend.

> **Conurbania — aplicado el 2026-12-10 (aprobado por el usuario; ver `tests/Feature/Api/BackendAppMovilTest.php`):**
> - **B1 hecha**: el limitador `api` toma el usuario del Bearer JWT (`RouteServiceProvider::jwtUserId`): 120/min por usuario, 60/min por IP sólo sin token. El 429 conserva `Retry-After`/`X-RateLimit-*` con `code: TOO_MANY_REQUESTS` (`Handler::handleHttpException`).
> - **B3 completa**: `idempotent` también en `POST orders`, `orders/{id}/items`, `cash/registers/{id}/open`, `cash/session/close`, `cash/movements`, `stock/movements`. `POST orders` acepta claves de hasta 64 (UUID): si supera 26 se deriva una estable de 26 (`StoreOrderRequest::prepareForValidation`); sin clave en el cuerpo usa el header.
> - **B5 vuelto**: el vuelto sale sólo del efectivo (`App\Services\Cash\PaymentChange`). `payments.amount` = aplicado (lo que queda en caja); `payments.tendered_amount` = entregado cuando hubo vuelto. Pagos no-efectivo que superan el total → 422. Esperado por medio (EFECTIVO, MERCADOPAGO, DEBITO, CREDITO, TRANSFERENCIA, QR) con ingresos/egresos de cada medio (`CashRegisterService::esperadosPorMedio`). `tables/{id}/pay` ahora guarda `operation_number` y `notes`. Decisión del negocio: el MOZO cobra (se mantiene).
> - **B7 aviso "listo" hecho**: `App\Services\Kitchen\OrderReadyNotifier`, usado por la cocina web, `kitchen/items/{id}/status` y `orders/{id}/transition` → LISTO.
> - **B10 hecha (temporal)**: `POST auth/register` → 403 `REGISTER_DISABLED` salvo `API_REGISTER_ENABLED=true`.
> - **B11 opt-in**: header `X-Api-Format: 2` → fechas ISO 8601 con zona del local, `is_*`/`has_*` booleanos, `payment_breakdown` siempre objeto (`ApiResponseFormat`). Sin el header, idéntico a antes (la app actual sigue funcionando). Dinero: la app normaliza a centavos (ADR).
> - **B13 con ETag**: todos los GET JWT devuelven `ETag` y 304 con `If-None-Match` (`ApiEtag`). Se descartó `updated_since`: tablero de cocina y salón son fotos completas y un delta no informa lo que desaparece.
> - Decisión: la API de radio se protege sólo por permiso (`radio.panel`), sin chequeo de licencia — intencional.

| # | Propuesta | Resuelve | Conurbania | Bloquea etapa |
|---|---|---|---|---|
| **B1** | Rate limit por usuario: sacar `throttle:api` del grupo `api` para rutas JWT (o resolver el usuario del JWT antes del limitador) y conservar `jwt-api` 120/min por `sub`; devolver `Retry-After` y `X-RateLimit-*` en el 429 (`Handler.php` preservando headers de `ThrottleRequestsException`); código `RATE_LIMITED`. | L1 | Pendiente (mismo `RouteServiceProvider`) | 4 (cocina con polling) |
| **B2** | Capacidades unificadas: portar el patrón `app/Core/Access/Capabilities.php` de Conurbania (API y web sobre `PermissionService`) y exponer en `auth/me` una lista `capabilities` efectiva (permiso ∧ policy) y `features` del backend (p. ej. `idempotency.header`, `orders.payments`, `print`). | L2 | Parcial (Capabilities y `auth/me.permissions` sí; sin `features`) | 2 (deseable), 3 |
| **B3** | Idempotencia por header: portar `IdempotentRequest` + tabla `idempotency_keys` de Conurbania y aplicarlo a `orders` POST, `orders/{id}/items` POST, `tables/{id}/pay`, `cash/registers/{id}/open`, `cash/session/close`, `cash/movements` POST, `stock/movements` POST. Corregir `StoreOrderRequest` a `size:26` o ampliar la columna (L9). | L9 | **Hecha** para cobros/conteo; falta `orders` | 3, 5 |
| **B4** | Extras/modificadores por API: incluir `extras` en `GET products` y aceptar `modifiers: [{product_modifier_id}]` en `POST orders` y `orders/{id}/items` reutilizando el servicio de la web. | L8 | A verificar | 3 (si el local vende extras) |
| **B5** | Cobro de mesa: validar `payment_method` con el enum; guardar el monto aplicado (no el entregado) o registrar `change` y descontarlo del esperado; persistir `operation_number`/`notes`; `lockForUpdate` sobre la sesión; llamar a `ensureSessionForClose`; permiso consistente con la web para MOZO (decisión del negocio). | L5, L10 | Parcial (enum, lock, idempotent, `tables.pay`); vuelto y `operation_number` pendientes | 5 |
| **B6** | Cobro sin mesa / pago parcial: portar `quick-orders` y `orders/{id}/payments`. | L7 | **Hecha** | 5 (opcional) |
| **B7** | Efectos web en la API: imprimir comanda al crear/enviar (o `POST orders/{id}/print/kitchen` como en Conurbania) y disparar la notificación "pedido listo" + push al mozo desde el servicio (no desde el controlador web). | L6, L15 | **Hecha** la impresión; aviso "listo" no | 4 |
| **B8** | Concurrencia optimista: exponer `lock_version` en `Order` y aceptarlo en mutaciones de pedido → `409 STALE_ORDER`. | L10 | **Hecha** (en `update`) | 3 (deseable) |
| **B9** | Endpoints seguros: `PUT orders/{id}` solo `observations`/`customer_name`; `DELETE orders/{id}` repone stock o se elimina de la API; `cancel` repone stock; `close` cierra la sesión si es el último pedido; `items/remove` rechaza pedidos cerrados; `subsector_item_id` con tenant. | L4, L18 | Parcial | 3 |
| **B10** | Cerrar `auth/register` (deshabilitar o exigir invitación). | L18 | A verificar | 2 |
| **B11** | Formatos: fechas siempre ISO 8601 con zona; dinero siempre en centavos enteros (o siempre string); booleanos reales; `payment_breakdown` siempre objeto; `payment-methods/active` con `id`; mensajes de validación en `es` (locale); código `RATE_LIMITED`; errores de negocio con `code` específico (`INSUFFICIENT_STOCK`, `VARIANT_REQUIRED`, `NO_OPEN_CASH`…). | L11, L13 | No | — (la app normaliza igual) |
| **B12** | OpenAPI regenerado desde `ApiRouter` + tests de contrato (Pest) que validen las respuestas contra el esquema; `GET /api` con `min_app_version`. | L16, L17 | No | 10 |
| **B13** | Sincronización eficiente: `updated_since` en `kitchen/board`, `tables`, `orders` y/o ETag; endpoint `GET /bootstrap` (me + mesas + catálogo + medios de pago + caja). | L3, L12, L19 | No | 4 (deseable) |

---

## Etapa 2 — Fundaciones (núcleo, auth, sucursal, white-label)

- **Rama**: `conurbania-mobile-v2` (worktree propio). Variante de desarrollo y verificación: `conurbania` contra la API de Conurbania (Capabilities, `auth/me.permissions` confiable, idempotencia por header disponible).
- **Alcance**: reconstruir `mobile/` desde cero (ADR-01), guardando el inventario de la app vieja en `docs/LEGACY_APP_INVENTORY.md`; identidad de Conurbania intacta (`com.conurbania.app`, projectId EAS existente, perfiles `conurbania-preview`/`conurbania`/`conurbania-apk`, más alias de los nombres viejos); `app.config.ts` por `APP_VARIANT`/`APP_ENV` con brand registry (`base`, `conurbania`, `patuka`) y `eas.json` por variante; cliente de red, errores, refresh single-flight, SecureStore estricto, TanStack Query, Zustand de sesión; tema con tokens + marca; design system base (§8); login, selección de sucursal, logout, `auth/me`; `FeatureGate`/`PermissionGate` + `capabilities.ts` (matriz efectiva de BUSINESS_RULES §2); registro de módulos vacío; registro de push (`POST /devices`).
- **Endpoints**: `auth/login`, `auth/refresh`, `auth/logout`, `auth/me`, `auth/select-branch`, `devices` POST/DELETE, `GET /api`.
- **Backend**: B10 (cerrar register), B2 deseable.
- **Criterios de finalización**: login/refresh/logout/cambio de sucursal funcionando en iOS y Android para las 3 variantes; builds `preview` de las 3 variantes con bundle/íconos correctos; ningún token fuera de SecureStore; 401/403/429 manejados según ARCHITECTURE §4; `tsc` y eslint en verde.
- **Tests**: unit de schemas con fixtures capturadas (login, me, refresh, errores), refresh single-flight (N requests concurrentes → 1 refresh), normalizadores; RNTL de login y selector de sucursal.
- **Riesgos**: bundle ids/proyectos EAS mal configurados publicando sobre otra app (mitigación: el build falla sin variante); SecureStore en Android con datos grandes (guardar solo tokens).
- **Estimación**: 6-8 días.
- **Estado (2026-12-10, Conurbania)**: implementada en `conurbania-mobile-v2`. Verificado: `tsc`, eslint, Jest (15 suites / 141 tests), `scripts/check-variants.js` (3 variantes + casos negativos), `expo export` android de `conurbania`, y el cliente real contra el backend local (login, select-branch, 403 ajena, refresh single-flight, ETag/304, devices, logout, refresh revocado). Pendiente del criterio: builds `preview` en dispositivo para las 3 variantes (requiere EAS) y prueba manual iOS/Android.
- **Ajustes por el backend aplicado (cd2010b4)**: la app manda siempre `X-Api-Format: 2`; el 429 `TOO_MANY_REQUESTS` usa el mensaje del backend y `Retry-After` (el reintento de TanStack Query lo respeta); el cliente soporta GET condicional (`conditional: true` → `If-None-Match`, 304 = mismos datos) para el polling de etapas 3-5; los ETag se olvidan al cambiar de sucursal o cerrar sesión; Radio se habilita sólo por permiso `radio.panel` (sin licencia), igual que la API; `auth/register` no se usa.

## Etapa 3 — Mesas (salón) y pedidos de mesa

- **Alcance**: salón por sector (lista y plano `tables/layout`), estados con color+texto, ocupar/liberar/transferir, detalle de mesa con pedidos de la sesión; crear pedido (con `ensure_table_occupied`), agregar/quitar/reemplazar ítems con variantes y observaciones, enviar a cocina, anular (`cancel`), descuento (roles habilitados); polling con presupuesto (§5).
- **Endpoints**: `tables`, `tables/layout` GET, `tables/{id}` GET, `occupy`, `free`, `transfer`; `products` (paginado, búsqueda), `categories`; `orders` POST, `orders/{id}` GET, `items` POST, `items/remove`, `items/replace`, `send-to-kitchen`, `transition` (ENTREGADO), `discount`, `cancel`; `catalog/discounts` (si hay permiso).
- **Backend**: B9 (al menos `items/remove` y `cancel` con stock), B3 para `items` POST, B4 si se venden extras, B8 deseable.
- **Criterios**: flujo completo "ocupar → pedir → enviar → agregar → entregar" sin pedidos duplicados ante doble toque, red lenta o reintento (clave ULID estable); errores de stock/variante mostrados con el mensaje del backend; GERENTE/CAJERO no ven "Nuevo pedido" si la policy no lo permite; funciona en tablet (maestro-detalle).
- **Tests**: `useIdempotencyKey` (misma clave en reintento, nueva al cambiar el carrito); integración MSW del flujo; 422 de stock; transición inválida.
- **Riesgos**: `GET products` sin extras ni stock (L8); `tables/{id}` con `receipt` pesado (usar solo `orders`); 60 req/min por IP (L1).
- **Estimación**: 10-12 días.
- **Estado (2026-12-10, Conurbania)**: implementada (`2d6186e5`). E2E de API `scripts/e2e/e3-salon-pedidos.ts` en verde contra el backend real.

## Etapa 4 — Cocina (KDS)

- **Alcance**: tablero por estado (columnas en tablet), filtro por sector, cambio de estado por ítem y por pedido, tiempo desde `sent_at` calculado con `server_time`, aviso sonoro/visual de pedido nuevo (diff entre polls), modo "pantalla siempre encendida" (`expo-keep-awake`).
- **Endpoints**: `kitchen/board`, `kitchen/items/{itemId}/status`, `orders/{id}/transition` (LISTO a nivel pedido).
- **Backend**: **B1 obligatorio** antes de llevar cocina a producción con varias pantallas; B7 (impresión/aviso "listo"); B13 deseable.
- **Criterios**: un local con 2 pantallas de cocina + 4 mozos en el mismo Wi-Fi no recibe 429 en 1 h de uso (test de carga en staging); al marcar LISTO el mozo se entera (push tras B7, o badge por polling); acciones con actualización optimista y rollback.
- **Tests**: reducer de diff de pedidos nuevos; optimistic update + rollback ante 422/500; pausa de polling en background.
- **Riesgos**: sin B1 la cocina se bloquea por 429; sin B7 el local pierde la comanda impresa al dejar la web.
- **Estimación**: 6-8 días.
- **Estado (2026-12-10, Conurbania)**: implementada (`b37e6b87`). E2E `e4-cocina.ts` en verde (ETag/304, sincronía de estados, aviso al mozo).

## Etapa 5 — Caja y cobro

- **Alcance**: abrir caja, resumen en vivo, cobro de mesa con pago dividido entre medios y vuelto, descuento al cobrar, movimientos (ingreso/egreso), cierre con arqueo y diferencia, historial de sesiones; reintento seguro del cobro ("No hay pedidos activos para cerrar" tras reintento → refrescar y mostrar "Ya estaba cobrada").
- **Endpoints**: `cash/registers`, `cash/registers/{id}/open`, `cash/session`, `cash/summary`, `cash/movements` POST/DELETE, `cash/session/close`, `cash/sessions`, `cash/sessions/{id}`, `payment-method-configurations/active`, `tables/{id}/pay`.
- **Backend**: **B5 y B3 obligatorios** para cobro en producción; B6 opcional (venta rápida).
- **Criterios**: imposible cobrar dos veces la misma mesa con doble toque o reintento; montos en centavos sin errores de redondeo; arqueo coincide con la web para el mismo set de pagos; MOZO ve u oculta "Cobrar" según la decisión del negocio. (El merge ya no depende de esta etapa: ver ADR-01 y §11.2.)
- **Tests**: `PaymentSplitter` (suma, vuelto solo en efectivo), mapeo de errores `PAY_ERROR`, normalización de `payment_breakdown`.
- **Riesgos**: vuelto inflando el esperado (L5) hasta B5; caja tomada = última abierta del local, no la del usuario.
- **Estimación**: 7-9 días.
- **Estado (2026-12-10, Conurbania)**: implementada (`e2ec00a5` backend arqueo, `b97ada0a` app). E2E `e5-caja.ts` en verde.

## Etapa 6 — Productos y stock

- **Alcance**: consulta de stock con bajo mínimo, movimientos (entrada/salida/ajuste), ingreso de insumos por mozo, ABM de productos (admin), categorías/sectores/descuentos (catálogo).
- **Endpoints**: `stock`, `stock/movements` GET/POST, `stock/mozo-insumos`, `stock/suppliers`, `products` CRUD, `catalog/*`.
- **Backend**: B3 en `stock/movements`; B11 (booleanos).
- **Criterios**: cantidades enteras (L20); validaciones de mozo respetadas; listado paginado con búsqueda.
- **Tests**: formularios con react-hook-form + zod; errores 422 por campo.
- **Estimación**: 5-6 días.
- **Estado (2026-12-10, Conurbania)**: implementada (`9ff8d98e` backend extras, `fb91570f` app): productos, variantes/extras, precios masivos, catálogo, stock, conteo, puesta a punto, insumos del mozo. E2E `e6-productos-stock.ts` en verde. Recetas/ingredientes: el endpoint existe pero el detalle no los devuelve (la app vieja tampoco los tenía).

## Etapa 7 — Dashboard, reportes y notificaciones

- **Alcance**: dashboard por rol, reportes de ventas/productos/personal con rango de fechas, descarga/compartir de exportaciones (xlsx/pdf), centro de notificaciones, deep links desde push.
- **Endpoints**: `dashboard`, `reports/*`, `reports/*/export*`, `notifications*`.
- **Criterios**: exportes descargados con token y abiertos con el share sheet; push abre la pantalla correcta.
- **Estimación**: 4-5 días.
- **Estado (2026-12-10, Conurbania)**: implementada (`6d6409b7`): resumen por rol, reportes por rango, bandeja con campana, deep links desde push, Firebase (FCM V1) por variable de archivo de EAS. E2E `e7-resumen-notificaciones.ts` en verde. Exportes Excel/PDF: siguen en la web.

## Etapa 8 — Administración (usuarios, permisos, clientes, eventos, gastos fijos, medios de pago)

- **Alcance**: ABM de usuarios y reset de contraseña; matriz de permisos **solo lectura** hasta B2 (la matriz no afecta la API en main/Patuka); clientes; eventos y actividades recurrentes; gastos fijos; configuración de medios de pago con QR.
- **Endpoints**: `users*`, `permissions/*`, `clients*`, `events*`, `recurring-activities*`, `fixed-expenses*`, `payment-method-configurations*`.
- **Estimación**: 5-6 días.
- **Estado (2026-12-10, Conurbania)**: implementada (`94512f88` backend categorías de gastos, `197c9d6c` app). Matriz de permisos editable (por rol y por usuario; Conurbania ya aplica la matriz en la API). QR de medios de cobro: se sube desde la web. E2E `e8-administracion.ts` en verde.

## Etapa 9 — Offline, robustez y comunidad del núcleo

- **Alcance**: cola persistida de mutaciones idempotentes con lista de fallidos (ARCHITECTURE §7); cache persistida de lecturas; banner offline; talleres (agenda, asistencia) del núcleo.
- **Endpoints**: los de etapas anteriores + `agenda`, `workshops*`.
- **Backend**: B3 completo.
- **Criterios**: modo avión durante la toma de pedido → al volver la red el pedido se crea una sola vez; fallidos visibles y descartables.
- **Estimación**: 5-7 días.
- **Estado (2026-12-10, Conurbania)**: implementada (`212f60ec`); talleres/agenda en `cdf50172` (E-C3). E2E `e9-offline.ts`: el pedido hecho sin red se crea una sola vez.

## Etapa 10 — Calidad, accesibilidad, release

- **Alcance**: auditoría de accesibilidad, rendimiento (listas grandes con FlashList), E2E con Maestro de los flujos críticos, Sentry (opcional), OTA por variante, `min_app_version` (B12), publicación en stores por variante.
- **Criterios**: flujos críticos E2E en verde en CI; crash-free > 99,5 % en beta; checklist de stores por variante.
- **Estimación**: 5-7 días.

**Total núcleo**: ~53-68 días-persona (sin backend).

---
- **Estado (2026-12-10, Conurbania)**: auditoría de accesibilidad (sin botones anidados en tarjetas, roles en todos los táctiles), `min_app_version` (B12) en `/health` con pantalla de actualización, flujos Maestro en `.maestro/` (no ejecutados: requieren emulador y build), `docs/STORE_CHECKLIST.md`. Pendiente: correr Maestro en CI, Sentry, FlashList si las listas crecen.

## 11. Plan por cliente

### 11.1 main (producto base "Al Toque")
- Recibe todas las etapas y todas las propuestas B1-B13.
- Corrige identidad: `APP_VARIANT=base`, bundle propio, sin projectId/URL de Conurbania (CLIENTS §1). **A verificar** nombre/bundle con el usuario.

### 11.2 Conurbania
- **Rama de trabajo**: `conurbania-mobile-v2` (desde `origin/Conurbania` @ `7785ca4b`). Conurbania es la **primera** variante reconstruida: la v2 se mergea a `Conurbania` cuando cubra todas las pantallas de `docs/LEGACY_APP_INVENTORY.md` (E2 → E3 → E4 → E5 → E6 → E-C1/E-C2/E-C3 → E7 → E8 → E9). Hasta entonces la app vieja sigue siendo la que se publica desde `Conurbania`.
- **Después del merge**: `mobile/` se lleva a `main` y `Patuka` con cherry-pick de los commits solo-`mobile/` de `conurbania-mobile-v2` (ARCHITECTURE §10.6). Las capacidades que esas ramas no tengan (idempotencia por header, pagos parciales, impresión) quedan apagadas por capability.
- **Diferencias de etapas**:
  - E3: usar `lock_version` (409 `STALE_ORDER` ya existe), `tables/{id}/cuenta`.
  - E4: botón "Reimprimir comanda" (`orders/{id}/print/kitchen`), `print/ticket` por ítem.
  - E5: cobro con header `Idempotency-Key` y permiso `tables.pay`; pago parcial `orders/{id}/payments`; venta rápida `quick-orders`; `MERCADOPAGO`; `tables/{id}/print/cuenta`; `cash/movements` con `payment_method`.
  - E6: `stock/conteo`, `products/bulk-pricing`, variantes e ingredientes.
  - **E-C1 Radio** (tras E5, 3-4 días): módulo `src/modules/radio` con panel del operador (`radio/mi-agenda`, `radio/avisos`, `leer`), visible para `OPERADOR_RADIO`/`JEFE_OPERADORES` con `radio.panel`; deep links de avisos por push. Gestión de radio sigue en web.
  - **E-C2 Contactos y formularios** (3-4 días): `contacts*`, `forms*` (sync con throttle 20/min).
  - **E-C3 Talleres extendido** (2-3 días): inscripciones, sesiones, evaluaciones.
- **Backend**: B1 sigue pendiente también en Conurbania (cherry-pick); B3/B5/B6/B7/B8 ya resueltos allí (verificar vuelto de B5).
- **Identidad**: `APP_VARIANT=conurbania`, bundle `com.conurbania.app` y projectId `8079310e-…` (no cambiar, app publicada). Perfiles `conurbania-preview`, `conurbania`, `conurbania-apk`.
- **Estimación adicional**: 8-11 días.

### 11.3 Patuka

**Estado (2026-12-11, rama `patuka-v2`): implementado.** La app v2 de Conurbania se trajo con copia de código, sin
merge entre ramas, y se adaptó a Patuka. La versión es la 2.0.0.

- **Sincronización.** `mobile/` sale de la app v2 de `origin/Conurbania`. Las mejoras futuras se traen igual:
  cherry-pick de commits que solo tocan `mobile/`, o copia de archivos. Las ramas no se mergean entre sí.
  El registro de marca de esta rama tiene una sola variante (`patuka`). Las otras marcas no existen acá, así que un
  build no puede caer en la identidad de otro cliente.
- **Identidad.**
  - Nombre "Patuka", `com.patuka.app`, slug y scheme `patuka`, owner `smansilla`.
  - projectId desde `EAS_PROJECT_ID` (también acepta `EAS_PROJECT_ID_PATUKA` de la v1).
  - API `https://patuka.up.railway.app/api` en producción.
  - Assets de `assets/patuka/`.
  - `APP_VARIANT=patuka` obligatorio y sin default.
- **Perfiles de `eas.json`.**
  - `patuka-development`.
  - `patuka-preview`: APK con la API de producción.
  - `patuka`: AAB con `autoIncrement`.
  - `development`, `preview` y `production` son alias de los anteriores.
  - `npm run config:check` falla si algún perfil apunta a otra marca.
- **Diseño.** Tema monocromo: neutros en gris puro; estados verde #2d6a4f, ámbar #9a5b13 y rojo #b3261e, iguales
  que la web; info en gris. Tipografía Lato (`@expo-google-fonts/lato`); el peso 600 o más usa la negrita.
- **Módulos.**
  - Núcleo completo: mesas, pedidos, cocina, caja con cobro y vuelto, venta rápida, stock, productos, catálogo,
    resumen, reportes, usuarios y administración.
  - Comunidad: talleres con inscripciones, clases, asistencia y evaluaciones; agenda; contactos y formularios
    (módulo `contacts`).
  - Fuera: **radio** (es de Conurbania).
  - Siguen solo en la web: `design`, `guide`, `special-menus`, `tareas`, `order_cycle_products` y `talleres_stock`.
- **Contratos de backend** (`backendFeatures`): `idempotency.header`, `orders.payments`, `orders.quick`,
  `orders.lockVersion` y `tables.account`.
  - **Sin `print`**: Patuka no tiene impresión por API (PrintBridge). La app oculta "Imprimir comanda",
    "Imprimir cuenta" e "Imprimir ticket del ítem".
- **Diferencias de reglas con Conurbania**, porque los permisos salen de `config/rbac.php` de Patuka:
  - El conteo de stock pide `stock.reset` (el MOZO tiene `stock.write`).
  - Los medios de cobro no incluyen Mercado Pago.
  - CAJERO y COCINA tienen `orders.write`: el CAJERO puede hacer venta rápida y COCINA podría cambiar el estado
    del pedido. Es el comportamiento que ya tenía Patuka y no se cambió.
- **Backend portado (aditivo).**
  - Límite de uso por usuario.
  - `Idempotency-Key`.
  - ETag y `X-Api-Format: 2`.
  - Vuelto solo en efectivo.
  - Aviso push de pedido LISTO.
  - Cobro de mesa para MOZO (`tables.pay`).
  - Venta rápida, pagos parciales, cuenta y cierre de mesa, conteo de stock, arqueo por medio de pago,
    exportación de pedidos.
  - Productos: precios masivos, duplicar, variantes e ingredientes.
  - Talleres extendido y contactos/formularios.
  - `auth/register` cerrado (B10, `API_REGISTER_ENABLED=false`).
  - `min_app_version` en `/health`.
  - Migraciones nuevas: `cash_movements.payment_method`, `cash_session_counts`, `idempotency_keys` y
    `payments.tendered_amount`.
- **Verificación.**
  - Backend: suite Pest completa.
  - App: tsc, eslint, jest (235 tests), `config:check` y `expo export` de Android.
  - e2e de API (`scripts/e2e/*.ts`, 9 scripts) contra el backend local.
- **Pendiente (lo hace el usuario).**
  - `eas init` y `EAS_PROJECT_ID`.
  - App Android en Firebase, `GOOGLE_SERVICES_JSON` y clave FCM V1 en EAS.
  - Variables de Railway: `MOBILE_MIN_APP_VERSION` y `API_REGISTER_ENABLED`.
  - Ficha de la tienda: `docs/STORE_CHECKLIST.md`.

## 12. Riesgos transversales

| Riesgo | Mitigación |
|---|---|
| Propuestas de backend no aprobadas | La app funciona sin ellas en modo degradado (polling lento, cobro con confirmación y refetch), pero Cocina (B1) y Caja (B3/B5) no deberían ir a producción sin ellas. |
| Divergencia de contrato entre ramas | Capabilities en `auth/me` (B2) + tests de contrato por rama (B12). |
| Cherry-picks olvidados | Script `sync-from-main.sh` + checklist en cada release por variante. |
| Publicar con bundle equivocado | `app.config.ts` falla sin `APP_VARIANT` en staging/production. |
