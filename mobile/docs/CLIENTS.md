# CLIENTS — Variantes por cliente (main, Conurbania, Patuka)

> Las tres ramas **no se mergean entre sí**. Este documento describe qué difiere en cada una para que la app nueva tenga un núcleo común y extensiones por cliente (ver ARCHITECTURE §10).
> Hashes auditados: `main` @ `25083281`, `origin/Conurbania` @ `04b29a92` (87 commits por delante de main), `origin/Patuka` @ `95cfad3c` (56 commits por delante). Lectura con `git show origin/<rama>:<ruta>`.

## 0. Resumen comparativo

| Aspecto | main (producto base "Al Toque") | Conurbania | Patuka |
|---|---|---|---|
| Rutas API JWT (definiciones / URIs) | 123 / 86 | 166 / 117 | 123 / 86 (idéntica a main salvo nombre en `GET /api`) |
| Permisos API | `config/rbac.php` + `RbacChecker` | `Capabilities` unificado con `PermissionService` (se borraron `rbac.php` y `RbacChecker`) | `rbac.php` (igual a main) |
| Idempotencia | Campo `idempotency_key` solo en `POST /orders` (ULID) | Middleware `idempotent` por header `Idempotency-Key` + tabla `idempotency_keys` | Igual a main |
| Cobro | `tables/{id}/pay` (`cash.write`, sin idempotencia) | `tables/{id}/pay` (`tables.pay` + idempotent + enum validado), `orders/{id}/payments` (parcial), `quick-orders` | Igual a main |
| Impresión por API | No | Sí (`PrintBridge`, `print_jobs`, 202 con `job_id`) | No |
| Roles extra | — | `OPERADOR_RADIO`, `JEFE_OPERADORES` | — (registro con elección de rol, web) |
| Módulos propios | — | radio (Conur TV), contacts + forms | design, guide, special-menus, tareas por sector (solo web) |
| Rate limit | 60/min por IP en grupo `api` (AUDIT L1) | Igual (`RouteServiceProvider.php:29-39` idéntico) | Igual |
| App móvil (`mobile/`) | Marca Conurbania hardcodeada, nombre "Al Toque" | Marca Conurbania + pantallas extra + infra corregida | `APP_VARIANT=patuka` en `app.config.ts` |

---

## 1. main — producto base

- **Rol**: rama "núcleo". Es la referencia de API_CONTRACTS.md y BUSINESS_RULES.md.
- **Módulos y roles**: los 15 roles y módulos licenciables de BUSINESS_RULES §1-2 (`config/sellable_modules.php`, `config/rbac.php`).
- **Endpoints específicos**: ninguno fuera de API_CONTRACTS.
- **Solo web sin API**: ver AUDIT §2 (impresión de comanda, notificación "pedido listo", extras/modificadores, venta rápida/cobro sin mesa, sub-sectores, lock_version, reservas persistidas, mercado, documentos, finanzas, etc.).
- **Branding actual en `mobile/`** (`mobile/app.config.ts:21-64`): nombre "Al Toque", pero `slug: 'conurbania'`, `scheme: 'conurbania'`, `bundleIdentifier/package: 'com.conurbania.app'`, `projectId` EAS `8079310e-3205-4c1e-88d3-22964fb97c60` (`@smansilla/conurbania`), URL productiva `https://conurbaniabar.up.railway.app/api` (también en `eas.json` perfil `production`), colores `#4e8d99` / `#16343b`. **Es incorrecto para un producto base**: main publicaría sobre la ficha de Conurbania.
- **Propuesta de identidad**:
  | Campo | Valor propuesto |
  |---|---|
  | `APP_VARIANT` | `base` (default) |
  | Nombre | Al Toque |
  | slug / scheme | `altoque` / `altoque` (**A verificar** con el usuario) |
  | bundle / package | `com.enst.altoque` (**A verificar**) |
  | EAS projectId | nuevo, vía `EAS_PROJECT_ID` (no hardcodeado) |
  | API | `EXPO_PUBLIC_API_URL` obligatoria en staging/production; sin default productivo |
  | Tema | neutro (tokens base de ARCHITECTURE §8) |
- **Perfiles EAS propuestos**: `development`, `preview`, `production` (con `APP_VARIANT=base`).
- **Roadmap**: Etapas 2-10 completas del IMPLEMENTATION_PLAN, con las propuestas de backend B1-B12 implementadas en main.

---

## 2. Conurbania (bar + espacio cultural + radio "Conur TV")

### 2.1 Backend: diferencias con main

**Permisos**: `app/Core/Access/Capabilities.php` (con `tests/Feature/Access/CapabilitiesTest.php`) unifica API y web sobre `PermissionService` (overrides por usuario/rol + `config/permissions.php` role_defaults). Consecuencia: la matriz de permisos web **sí** afecta a la API (resuelve AUDIT L2 en esa rama). `auth/me.permissions` sigue siendo la fuente para la app.

**Idempotencia** (middleware `IdempotentRequest`, alias `idempotent`): header `Idempotency-Key`; respuestas guardadas en `idempotency_keys`; un replay responde igual con header `Idempotent-Replayed: true`; una clave en curso responde `409 IDEMPOTENCY_IN_PROGRESS`; una reserva colgada se libera a los 120 s. Aplicado en `quick-orders` POST, `orders/{id}/payments`, `tables/{id}/pay`, `stock/conteo` POST (`ApiRouter.php:77,78,105,155` de Conurbania).

**Endpoints que solo existen en Conurbania** (`origin/Conurbania:app/Core/ApiRouter.php`):
| Área | Ruta | Permiso | Línea |
|---|---|---|---|
| Venta rápida | `GET/POST /quick-orders` | `orders.read` / `orders.write`+`cash.write`+idempotent | 76-77 |
| Pagos de pedido | `POST /orders/{id}/payments` (pago parcial, `lockForUpdate`, cierra al completar; métodos incl. `MERCADOPAGO`) | `cash.write`+idempotent | 78 |
| Impresión | `POST /orders/{id}/print/kitchen`, `POST /orders/{orderId}/items/{itemId}/print/ticket`, `POST /tables/{id}/print/cuenta` (202 + `job_id`) | `orders.read` / `tables.read` | 67-69 |
| Mesa | `GET /tables/{id}/cuenta`, `GET /tables/{id}/cierre` | `tables.read` | 103-104 |
| Mesa | `POST /tables/{id}/pay` cambia a `tables.pay`+idempotent con enum validado | `tables.pay` | 105 |
| Productos | `GET/PUT /products/bulk-pricing`, duplicar, variantes, ingredientes | `products.read/write` | 49-50 y sig. |
| Stock | `GET/POST /stock/conteo` | `stock.write` | 154-155 |
| Contactos | `GET/POST /contacts`, `GET/PUT/PATCH/DELETE /contacts/{id}` | `contacts.read/write/update/delete` | 98-102 |
| Formularios | `GET/POST /forms`, `GET/DELETE /forms/{id}`, `POST /forms/{id}/sync` (throttle 20/min) | `contacts.*` | 193-197 |
| Radio | `GET /radio/mi-agenda`, `GET /radio/avisos`, `POST /radio/avisos/{id}/leer` | `radio.panel` | 172-174 |
| Talleres | `workshops/{id}/contacts`, `…/enrollments` (CRUD + cancel), sesiones, evaluaciones | `workshops.read/write` | 180-185 y sig. |

**Otros cambios de contrato**: `OrderController@update` exige `lock_version` → `409 STALE_ORDER`; cocina usa `nombreParaCocina()` (nombre corto para comanda); `cash/movements` acepta `payment_method`. Migraciones nuevas: `cash_session_counts`, `bill_requested_at` en sesiones, `MERCADOPAGO` en enum de pagos, `puesta_a_cero_ejecuciones`, `ejecuciones_unicas`, `idempotency_keys`, `print_jobs`, tablas de radio.

### 2.2 Roles y módulos propios
- `config/permissions.php` (Conurbania) agrega el módulo `radio` con permisos `view, create, update, delete, panel, horas, pagos, cuentas`.
- **OPERADOR_RADIO**: `radio.view/create/update/delete` + `radio.panel` + `agenda.view`.
- **JEFE_OPERADORES**: lo anterior + `radio.horas`, `radio.pagos`, `radio.cuentas`.
- `config/sellable_modules.php:100-106` (Conurbania): `radio` → label "Conur TV (radio)", grupo community, `offered: false`, `default: false`, `api: []`, `web: ['radio.']`. **Atención**: con `api: []`, `ModuleLicenseService::moduleForApiPath` (Conurbania, `ModuleLicenseService.php:159-175`) no asocia `radio/*` a ningún módulo, así que `EnsureLicensedModule.php:29-34` deja pasar la ruta sin chequear licencia: en la API, radio queda protegido solo por el permiso `radio.panel`. La app debe ocultar radio si `modules.radio` no está activo. `contacts` → `api: ['contacts','forms']`.
- La app debe tratar estos roles como roles "de comunidad": sin salón/caja, solo el módulo radio + agenda.

### 2.3 Solo web en Conurbania (sin API)
Gestión de radio completa (programas, operadores, disponibilidad, horas, pagos, generación de grilla); panel de puesta a cero; configuración de impresoras/PrintBridge; mercado/documentos/finanzas (como main). La app solo cubre el **panel del operador** (agenda + avisos).

### 2.4 `mobile/` en Conurbania
- `app.config.ts`: `name: 'Conurbania'`, slug/scheme `conurbania`, bundle `com.conurbania.app`, projectId `8079310e-…`.
- Pantallas extra: `quick-sale`, `radio/index`, `contacts/*`, `forms/*`, inscripciones/evaluaciones de talleres, `stock/conteo`, `products/pricing`.
- Infra ya corregida respecto de main: `src/api/idempotency.ts` (`useIdempotencyKey` con fingerprint del payload), `src/notifications/rutas.ts` (deep link desde push), `storage.ts` solo SecureStore (sin fallback a AsyncStorage), cola offline con `Idempotency-Key`, lista de fallidos y flush single-flight.
- Tema: verde `#1e8081` (primary), `#22565e` (secondary), `#c94a2d` (accent), fondos `#082822`.
- **Ideas a portar al núcleo**: `useIdempotencyKey` con fingerprint y la cola con lista de fallidos.

### 2.5 Identidad y EAS
| Campo | Valor |
|---|---|
| `APP_VARIANT` | `conurbania` |
| Nombre | Conurbania |
| slug / scheme | `conurbania` |
| bundle / package | `com.conurbania.app` (ya publicado: **no cambiar**) |
| EAS projectId | `8079310e-3205-4c1e-88d3-22964fb97c60` vía `EAS_PROJECT_ID` |
| API productiva | `https://conurbaniabar.up.railway.app/api` vía env del perfil |
| Íconos/splash | `assets/conurbania/*` (hoy en `assets/` raíz) |
| Perfiles EAS | `conurbania-preview`, `conurbania` (production), `conurbania-apk` |

### 2.6 Qué parte del roadmap aplica
Etapas 2-10 completas **más**: E5 usa `orders/{id}/payments` y `quick-orders` (no hace falta esperar B5/B6); E4 dispara `print/kitchen`; E3 usa `tables/{id}/cuenta` y `print/cuenta`; módulo extra **E-C1 Radio** (panel operador) y **E-C2 Contactos/Formularios**; stock con `conteo`. Idempotencia por header ya disponible (B3 resuelto en esa rama). Rate limit por IP (B1) sigue pendiente también allí.

---

## 3. Patuka (espacio cultural) — **variante principal de esta rama**

> Esta rama (`Patuka` @ `95cfad3c`) publica la app con `APP_VARIANT=patuka`. Las secciones 1 y 2 quedan como referencia de las otras variantes.

### 3.1 Backend: diferencias con main
- API JWT **idéntica** a main (123/86 rutas); solo cambia el nombre en `GET /api`. Sigue con `rbac.php`.
- Módulos **solo web**: `design` (editor gráfico + kit de marca), `guide` (guía de comunicación y sus secciones), `special-menus`, tareas por sector, `order_cycle_products`, `talleres_stock`. Ninguno tiene rutas API.
- Registro web con elección de rol: `RegisterRequest` exige `role` (`app/Http/Requests/Auth/RegisterRequest.php:24`); los roles de comunidad (ALUMNO, PROFESOR, ARTISTA, EMPRENDEDOR) quedan activos y los de equipo (COORDINADOR, GERENTE, ENCARGADO, MARKETING, INVENTARIO, CAJERO, MOZO, COCINA, SUPERVISOR) esperan aprobación (`app/Models/User.php:104-108`, `AuthController.php:58-69`). **No afecta la API**: `POST /api/auth/register` sigue creando un MOZO activo (ver API_CONTRACTS §1.6).
- Marca web: `config/app.php:16, 35-45` (nombre `Patuka`, tagline "Espacio cultural", módulos "Talleres · Agenda · Comunidad · Feria · Barra", logos en `public/brand/`); paleta en `resources/css/components/theme-fallbacks.css:3` (`--conurbania-primary: #111111`).
- Por lo tanto, para Patuka **todo lo que mejore la API en main hay que portarlo por cherry-pick** (no hay merge).

### 3.2 `mobile/` en Patuka
- `app.config.ts:26-49`: `APP_VARIANT=patuka` define `name: 'Patuka'`, slug/scheme `patuka`, bundle `com.patuka.app`, `projectId` desde `EAS_PROJECT_ID_PATUKA` (vacío si no está), API `https://patuka.up.railway.app/api`, íconos en `assets/patuka/*`, splash `#000000`.
- **Bug**: sin `APP_VARIANT` cae en un default con nombre `Al Toque` pero slug/scheme `conurbania`, bundle `com.conurbania.app` y projectId de Conurbania (`app.config.ts:51-64`); `src/config.ts:11-14` además cae en la URL de Conurbania. Un build sin la variable publicaría sobre la app de Conurbania.
- Tema: solo `extra.brandColor` (`app.config.ts:113`) pisa el color del prototipo `fx` (`src/theme.ts:106-107`); el resto sigue teal.
- Alcance funcional documentado en `docs/PATUKA.md:123-141`: Agenda (todos), Talleres con asistencia (coordinación, profes, gestión) y avisos push. Sin `EAS_PROJECT_ID_PATUKA` la app funciona pero no registra push (`docs/PATUKA.md:141`).
- `eas.json`: perfiles `patuka-preview` (líneas 64-79, APK interno) y `patuka` (80-96, app-bundle, `autoIncrement`), ambos con `APP_ENV=production`, `APP_VARIANT=patuka` y la URL de Patuka. **Riesgo**: los perfiles heredados `production` (33-48) y `production-apk` (49-63) no fijan `APP_VARIANT` y apuntan a `conurbaniabar.up.railway.app` (líneas 43 y 59): en esta rama un `eas build --profile production` genera la app de Conurbania. Además `patuka-preview` usa `APP_ENV=production` (no hay staging de Patuka). El alta del proyecto EAS está documentada (`APP_VARIANT=patuka npx eas-cli init`, `docs/PATUKA.md:136-139`).
- Paleta web: `#111111` / `#000000` / `#5c5c5c` (monocromo).

### 3.3 Identidad y EAS
| Campo | Valor |
|---|---|
| `APP_VARIANT` | `patuka` |
| bundle / package | `com.patuka.app` |
| EAS projectId | `EAS_PROJECT_ID_PATUKA` (procedimiento en `docs/PATUKA.md:136-139`; **A verificar** que el proyecto ya esté creado) |
| API | `https://patuka.up.railway.app/api` |
| Tema | monocromo `#111111` / `#000000` / `#5c5c5c` |
| Perfiles EAS | Hoy: `patuka-preview`, `patuka`. Propuesto: `patuka-development`, `patuka-preview` (con `APP_ENV=staging` si hay staging), `patuka` (production); quitar `production`/`production-apk` de esta rama o hacerlos fallar sin variante |

### 3.4 Qué parte del roadmap aplica
Según `docs/PATUKA.md:125-131` la app de Patuka hoy se usa para Agenda, Talleres (asistencia) y push; la marca web incluye "Barra" (`config/app.php:37`), así que el salón/caja puede aplicar (**A verificar** con el usuario). Orden sugerido para esta variante: Etapa 2 (fundaciones) → talleres/agenda/push del núcleo (adelantar esa parte de la Etapa 9 y la 7) → Mesas/Pedidos/Cocina/Caja si la barra opera con la app. Los módulos `design`, `guide`, `special-menus` quedan fuera de la app hasta que exista API.

---

## 4. Funcionalidades por cliente en la app (feature flags)

| Feature de la app | main | Conurbania | Patuka | Se habilita por |
|---|---|---|---|---|
| Mesas / pedidos / cocina / caja | ✓ | ✓ | ✓ (si licenciado) | `modules.tables/orders/kitchen/cash` + permisos |
| Cobro idempotente por header | tras B3 | ✓ | tras cherry-pick de B3 | capability de backend (`GET /api` o `auth/me`, ver B2) |
| Pago parcial / venta rápida | tras B6 | ✓ | tras cherry-pick | endpoint presente |
| Imprimir comanda/cuenta | tras B7 | ✓ | tras cherry-pick | endpoint presente |
| Radio (operador) | — | ✓ | — | variante `conurbania` + permiso `radio.panel` |
| Contactos / formularios | — | ✓ | — | variante + `modules.contacts` |
| Talleres (lectura/asistencia) | ✓ | ✓ (+ inscripciones) | ✓ | `modules.workshops` |

**Regla**: el código de una feature de cliente se *registra* solo en el build de esa variante; dentro de la variante, se *muestra* solo si `auth/me` trae el módulo y el permiso. Ver ARCHITECTURE §10.
