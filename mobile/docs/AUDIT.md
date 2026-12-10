# AUDIT — Auditoría para la reconstrucción de la app móvil

> Etapa 1. Rama `main` (producto base) @ `25083281`, 2026-12-10. En esta rama (Conurbania) las limitaciones resueltas o distintas están anotadas con «**Conurbania @ `04b29a92`**».
> Citas `archivo:línea` sobre `main`. "A verificar" = no confirmado. "Capturado" = respuesta real obtenida ejecutando la API (ver [README](README.md)).

## 0. Resumen ejecutivo

- **Backend real**: Laravel 12 (`composer.json:16`), PHP ^8.2, Livewire 4 (solo una pantalla PWA), Blade + Bootstrap para la web. MySQL. Zona horaria `America/Argentina/Buenos_Aires` (`config/app.php:92`), locale `en` (`config/app.php:105`), por eso los mensajes de validación estándar salen en inglés (capturado: `"The items.0.quantity field must be at least 1."`).
- **Auth de la API**: JWT HS256 propio con `firebase/php-jwt` (`app/Core/JwtTokenService.php:106-125`) + refresh token opaco rotativo guardado hasheado en `refresh_tokens` (`app/Services/JwtAuthService.php:338-353`). Access TTL 3600 s, refresh 30 días (`config/jwt.php:186,194`).
- **Sanctum**: instalado (`composer.json:17`, trait `HasApiTokens` en `app/Models/User.php:18`, middleware stateful en `app/Http/Kernel.php:44`) pero **no se emite ningún token Sanctum** en todo `app/` (no hay `createToken`). Solo protege `GET /api/user` (`routes/api.php:45-47`) y la API legada `/api/v1/*` (`routes/api.php:65-84`), alcanzables únicamente con cookie de sesión SPA "stateful". Para mobile: **no existe**, ignorarla. Propuesta: deprecarla formalmente (ver §6).
- **API JWT**: **123 definiciones de ruta** (86 URIs únicas) en la tabla central `app/Core/ApiRouter.php` (6 de auth, 111 compartidas, 6 de usuarios), más `GET /api`, `GET /api/health`, `GET /api/user` y 10 rutas `v1` legadas. Todas responden con el sobre `{success, data, message?, meta?}` / `{success:false, message, code, errors?}` (`app/Core/ApiResponse.php`).
- **Roles reales**: 15. Operativos: `SUPERADMIN`, `ADMIN`, `GERENTE`, `CAJERO`, `MOZO`, `COCINA`, `SUPERVISOR`, `ENCARGADO`. Comunidad (por membresía): `COORDINADOR`, `PROFESOR`, `ALUMNO`, `EMPRENDEDOR`, `ARTISTA`, `MARKETING`, `INVENTARIO` (`app/Models/User.php:21-51`).
- **Estados**: mesa `LIBRE|OCUPADA|RESERVADA|CERRADA` (`app/Models/Table.php:16-22`); sesión de mesa `ABIERTA|CERRADA`; pedido `ABIERTO|ENVIADO|EN_PREPARACION|LISTO|ENTREGADO|CERRADO|CANCELADO` (`app/Enums/OrderStatus.php:7-13`); ítem `PENDIENTE|EN_PREPARACION|LISTO|ENTREGADO` (`app/Models/OrderItem.php:16-22`); sesión de caja `ABIERTA|CERRADA`.
- **Hallazgos críticos para mobile** (detalle en §5):
  1. Rate limit global **60 req/min por IP** que aplica a toda la API antes de autenticar: todos los dispositivos de un local detrás del mismo WiFi comparten el cupo (capturado: con 2 usuarios distintos, 429 a partir del request 58).
  2. Dos sistemas de permisos que no coinciden (API estática `config/rbac.php` vs web editable `PermissionService` + Policies con listas de roles propias).
  3. `PUT /api/orders/{id}` permite pisar `status`, `subtotal`, `discount` y `total` sin máquina de estados ni recálculo.
  4. El cobro de mesa por API no valida medio de pago, no tiene idempotencia ni lock, descarta `operation_number`/`notes` y no repara sesiones huérfanas (la web sí).
  5. Crear pedido por API **no imprime la comanda** y marcar "listo" por API **no notifica al mozo** (ambas cosas solo existen en la web).
  6. No hay tiempo real (broadcasting en `log`, eventos `ShouldBroadcast` definidos y nunca disparados): todo es polling.
  7. Falta por API: cobro de pedido sin mesa (para llevar/mostrador), extras/modificadores en ítems, sub-sectores (barra), recibo/cuenta, impresión, lock optimista.
- **`mobile/` actual**: Expo SDK 57 / RN 0.86 / React 19.2 / expo-router 57, ~13.900 líneas, sin tests, sin librería de datos (fetch + `useState` por pantalla), tokens en SecureStore **con fallback a AsyncStorage**, cola offline que no se usa, idempotencia mal generada, marca Conurbania hardcodeada en `main`. **Veredicto: reconstruir dentro de `mobile/` reemplazando**, rescatando piezas puntuales (§7).

---

## 1. Inventario de funcionalidades por módulo

Leyenda: **Web** = existe en Blade/Livewire (`routes/web.php`). **API** = existe en la API JWT (`app/Core/ApiRouter.php`). **Mobile actual** = la app de `mobile/` en `main` la usa. ✅ completo · ⚠️ parcial/con diferencias · ❌ no existe.

### 1.1 Autenticación, sucursal y cuenta

| Funcionalidad | Web | API | Mobile actual | Notas |
|---|---|---|---|---|
| Login usuario/contraseña | ✅ `routes/web.php:78-79` | ✅ `POST auth/login` | ✅ `app/login.tsx` | API bloquea usuarios demo (`JwtAuthService.php:187`). |
| Registro público | ✅ `routes/web.php:80-81` (roles comunidad/staff con aprobación) | ⚠️ `POST auth/register` | ❌ | La API crea **MOZO activo en el primer restaurante activo** sin aprobación (`JwtAuthService.php:229-243`). Riesgo de seguridad: ver §5.L18. |
| Refresh token rotativo | — (sesión) | ✅ `POST auth/refresh` | ✅ `src/api/client.ts:36-58` | Rotación con revocación (`JwtAuthService.php:257-281`). |
| Logout (revoca refresh) | ✅ | ✅ `POST auth/logout` | ✅ | El access token sigue válido hasta expirar (no hay blacklist). |
| Perfil + permisos + módulos | ✅ | ✅ `GET auth/me` | ✅ | `permissions` sale de `config/rbac.php` por rol, sin overrides por usuario (`JwtAuthService.php:374`). |
| Elegir sucursal / organización | ✅ `routes/web.php:86-87` | ✅ `POST auth/select-branch` | ✅ `app/branch.tsx` | La sucursal viaja en el JWT y se revalida en cada request (`AuthenticateJwt.php:47-57`). |
| Timeout de sesión por inactividad | ✅ `CheckSessionTimeout` | ❌ | ❌ | En mobile se resuelve con TTL de tokens. |
| Cambio de contraseña propio | A verificar (web) | ❌ | ❌ | Solo `users/{id}/reset-password` (admin). |

### 1.2 Salón: sectores y mesas

| Funcionalidad | Web | API | Mobile actual | Notas |
|---|---|---|---|---|
| Listado de mesas con estado, mozo, pedido actual | ✅ `tables.index` | ✅ `GET tables` | ✅ `app/(tabs)/mesas.tsx` | Filtro `sector_id`, orden `sort` (`TableOpsController.php:35-40`). Sin paginación ni `updated_since`. |
| Plano del salón (posiciones, fixtures) | ✅ `tables.layout` | ✅ `GET/POST tables/layout` | ✅ `app/tables/map.tsx` | Edición con roles hardcodeados (`TableOpsController.php:449-452`). |
| Detalle de mesa + pedidos abiertos + recibo | ✅ `tables.orders`, `close-summary` | ⚠️ `GET tables/{id}` | ✅ `app/table/[id].tsx` | `receipt` serializa modelos completos (ver API_CONTRACTS §2.3). |
| Ocupar mesa (abrir sesión) | ✅ `PUT tables/{t}/status` | ✅ `POST tables/{id}/occupy` | ✅ | |
| Liberar mesa | ✅ | ✅ `POST tables/{id}/free` | ✅ | Bloquea si hay pedidos abiertos (`TableOpsController.php:197-204`). |
| Transferir mesa (mover sesión y pedidos) | A verificar en web | ✅ `POST tables/{id}/transfer` | ✅ | Sin `lockForUpdate` (`TableOpsController.php:254-293`). |
| Unir / dividir mesas | ❌ | ❌ | ❌ | No existe en el producto. |
| Reservar mesa | ⚠️ `TableReservationController` | ⚠️ `POST tables/{id}/reserve` | ✅ `app/tables/reserve.tsx` | **No persiste la reserva**: solo cambia el estado a `RESERVADA` y devuelve el eco de lo validado (`TableOpsController.php:433-439`; web igual, `TableReservationController.php:51-54`). |
| ABM de mesas | ✅ | ✅ `POST/PUT/DELETE tables` | ✅ `app/tables/edit.tsx` | `PUT` permite setear `status` libremente (`TableOpsController.php:360`). |
| ABM de sectores | ✅ `sectors.*` (solo ADMIN) | ✅ `catalog/sectors` | ✅ `app/admin/sectors.tsx` | |
| Sub-sectores e ítems de sub-sector (barra, banquetas) | ✅ `sectors/{s}/items`, `tables/subsector-items/{item}/orders` | ❌ (solo `subsector_item_id` al crear pedido) | ❌ | No hay forma de listar sub-sectores por API. |
| Cobrar mesa (pagos múltiples + descuento) | ✅ `tables.process-payment` | ⚠️ `POST tables/{id}/pay` | ✅ `app/(tabs)/caja.tsx` | Diferencias web/API en §5.L5. |
| Recibo consolidado / ticket de cuenta | ✅ `consolidated-receipt`, `print-consolidated-receipt` | ⚠️ solo dentro de `GET tables/{id}` | ⚠️ | Sin endpoint de impresión. |

### 1.3 Pedidos

| Funcionalidad | Web | API | Mobile actual | Notas |
|---|---|---|---|---|
| Crear pedido en mesa (con ítems, enviar a cocina) | ✅ `tables.orders.store` | ✅ `POST orders` | ✅ `app/(tabs)/pedido.tsx` | La web imprime comanda; la API no (§5.L6). |
| Pedido sin mesa / para llevar (rápido) | ✅ `orders.quick.*` (crear, listar, cobrar) | ⚠️ `POST orders` con `customer_name` | ✅ crea; ❌ cobra | **No hay cobro de pedido sin mesa por API** (§5.L7). |
| Pedido en sub-sector (barra) | ✅ | ⚠️ `subsector_item_id` sin chequeo de tenant (`StoreOrderRequest.php:31`) | ❌ | |
| Listado de pedidos (filtros) | ✅ `orders.index` | ⚠️ `GET orders` (`status`, `table_id`) | ✅ `app/(tabs)/pedidos.tsx` | Filas crudas PDO, fechas sin zona horaria (§5.L13). |
| Detalle de pedido | ✅ | ✅ `GET orders/{id}` | ✅ `app/order/[id].tsx` | Incluye `user` completo (email). |
| Agregar ítem con variante | ✅ | ✅ `POST orders/{id}/items` | ✅ | |
| Agregar ítem con **extras/modificadores** | ✅ (`modifiers[]`, `OrderController.php:396-397`) | ❌ (no se valida `modifiers`) | ❌ | §5.L8. |
| Quitar ítems (repone stock) | ✅ `items-group.remove` | ✅ `POST orders/{id}/items/remove` | ✅ | API no bloquea pedidos cerrados en este endpoint. |
| Reemplazar ítem | ✅ `items-group.replace` | ✅ `POST orders/{id}/items/replace` | ✅ | |
| Enviar a cocina | ✅ | ✅ `POST orders/{id}/send-to-kitchen` | ✅ | |
| Cambiar estado (máquina de estados) | ✅ con `lock_version` opcional (`OrderController.php:496-513`) | ⚠️ `POST orders/{id}/transition` sin lock optimista | ✅ | |
| Aplicar descuento | ✅ | ✅ `POST orders/{id}/discount` | ✅ | Roles hardcodeados (`OrderOpsController.php:295`). |
| Anular pedido | ✅ | ⚠️ `POST orders/{id}/cancel` | ✅ | Anular sin `hard_delete` **no repone stock** (§BUSINESS_RULES). |
| Eliminar pedido | ✅ repone stock (`OrderController.php:629`) | ⚠️ `DELETE orders/{id}` **no repone stock** (`OrderRestService.php:248-249`) | ✅ usa el DELETE | Divergencia grave. |
| Cerrar pedido individual | ✅ | ⚠️ `POST orders/{id}/close` libera la mesa sin cerrar la sesión | ✅ | §BUSINESS_RULES 4.4. |
| Editar pedido (observaciones, cliente) | ✅ | ⚠️ `PUT orders/{id}` también acepta `status/subtotal/discount/total` | ✅ | §5.L4. |
| Imprimir comanda / ticket / factura | ✅ `orders/{o}/print/*` | ❌ | ❌ | |
| Historial de cambios de estado | ✅ (tabla `order_status_changes`) | ❌ | ❌ | Se graba (`Order.php:188-201`) pero no se expone. |

### 1.4 Cocina (KDS)

| Funcionalidad | Web | API | Mobile actual | Notas |
|---|---|---|---|---|
| Tablero de pedidos ENVIADO/EN_PREPARACION/LISTO | ✅ `kitchen.index`, `board.json` (rol COCINA/ADMIN) | ✅ `GET kitchen/board` | ⚠️ `app/(tabs)/cocina.tsx` **solo lectura**, polling 5 s | |
| Cambiar estado de ítem | ✅ | ✅ `POST kitchen/items/{id}/status` | ❌ | |
| Marcar pedido listo / cambiar estado de pedido desde KDS | ✅ `kitchen.mark-ready`, `update-order-status` | ⚠️ vía `orders/{id}/transition` (requiere `orders.write`) | ❌ | Al volver a preparación la web destilda ítems (`KitchenController.php:178-181`); la API no. |
| Aviso "pedido listo" al mozo (push + notificación DB) | ✅ (`KitchenController.php:241-249`) | ❌ ningún endpoint API lo dispara | ❌ | §5.L6. |
| Avisos de pedidos listos (polling) | ✅ `api.ready-orders` (web, sesión) | ❌ (la licencia mapea `notifications/ready-orders` pero la ruta API no existe: `config/sellable_modules.php`) | ❌ | |
| Filtro por sector | ✅ | ✅ `?sector=` | ❌ | |

### 1.5 Caja

| Funcionalidad | Web | API | Mobile actual | Notas |
|---|---|---|---|---|
| ABM de cajas | ✅ (solo ADMIN) | ✅ `cash/registers` (cualquiera con `cash.write`) | ✅ | La API no aplica `CashRegisterPolicy` (ADMIN-level en web). |
| Abrir sesión de caja | ✅ | ✅ `POST cash/registers/{id}/open` | ✅ | Sin lock: dos aperturas simultáneas pueden pasar (§BUSINESS_RULES 6). |
| Sesión actual / resumen / arqueo esperado | ✅ | ✅ `GET cash/session`, `GET cash/summary` | ✅ | `expected_amount` = solo efectivo + movimientos. |
| Movimientos manuales (ingreso/egreso) | ✅ | ✅ `POST/DELETE cash/movements` | ✅ | |
| Cerrar sesión (arqueo, diferencia) | ✅ | ✅ `POST cash/session/close` | ✅ | |
| Historial y detalle de sesiones | ✅ | ✅ `GET cash/sessions`, `GET cash/sessions/{id}` | ✅ `app/cash/[id].tsx` | Historial fijo 40 filas, sin paginación. |
| Cobrar pedido individual | ✅ `cash-register/orders/{o}/payment` | ❌ | ❌ | §5.L7. |
| Eliminar sesión de caja (reportes) | ✅ | ❌ | ❌ | |
| Medios de cobro (alias, CVU, QR) | ✅ `configuration/payment-methods` | ✅ `payment-method-configurations*` | ✅ | |

### 1.6 Catálogo, productos, stock

| Funcionalidad | Web | API | Mobile actual | Notas |
|---|---|---|---|---|
| Listado de productos con variantes | ✅ | ✅ `GET products` paginado | ✅ | Sin extras, sin stock disponible, sin nombre de categoría (§5.L8). |
| ABM de productos | ✅ | ✅ `products` | ✅ `app/products/*` | |
| Variantes (ABM) e insumos de variante | ✅ `products/{p}/variants*` | ❌ | ❌ | Solo lectura de variantes activas. |
| Recetas (insumos por producto, proporción por vaso) | ✅ `products/{p}/ingredients`, `serving` | ❌ | ❌ | `RecipeService`. |
| Precios masivos | ✅ `products/bulk-pricing` | ❌ | ❌ | |
| Categorías (listado simple / ABM) | ✅ (solo ADMIN) | ✅ `categories`, `catalog/categories` | ✅ | |
| Tipos de descuento | ✅ (solo ADMIN) | ✅ `catalog/discounts` | ✅ | |
| Clientes | A verificar en web | ✅ `clients` | ✅ `app/admin/clients.tsx` | |
| Stock: listado con mínimo y alerta | ✅ | ✅ `GET stock` (máx. 200) | ✅ | Cantidades enteras. |
| Movimientos de stock (entrada/salida/ajuste, compra) | ✅ | ✅ `GET/POST stock/movements` | ✅ | |
| Ingreso de insumos por mozo | ✅ | ✅ `stock/mozo-insumos` | ✅ | |
| Proveedores (listado) | ✅ | ✅ `GET stock/suppliers` | ✅ | |
| Puesta a punto (reset de stock) | ✅ | ✅ `GET/POST stock/reset` | ✅ `app/stock/reset.tsx` | Requiere escribir `PUESTA A PUNTO` (`StockResetService.php:33`). |

### 1.7 Reportes, dashboard, administración

| Funcionalidad | Web | API | Mobile actual | Notas |
|---|---|---|---|---|
| Dashboard operativo / gerencial | ✅ | ✅ `GET dashboard` | ✅ | `management` e `insights` solo para ADMIN/SUPERADMIN/GERENTE. |
| Reportes ventas / productos / personal | ✅ | ✅ `reports/*` | ✅ `app/admin/reports.tsx` | |
| Exportes Excel/PDF | ✅ | ✅ `reports/*/export*` | ✅ `src/api/download.ts` | Respuesta binaria, no JSON. |
| Export de pedidos | ✅ `reports.orders.export` | ❌ | ❌ | |
| Usuarios (ABM, reset de contraseña) | ✅ | ✅ `users` (solo ADMIN/GERENTE/SUPERADMIN) | ✅ `app/users/*` | |
| Matriz de permisos (rol / usuario) | ✅ | ✅ `permissions/*` | ✅ `app/admin/permissions.tsx` | **Edita permisos web que la API no usa** (§5.L2). |
| Notificaciones in-app | ✅ | ✅ `notifications*` | ✅ | Últimas 30, sin paginación. |
| Registro de dispositivo push (Expo) | — | ✅ `devices` | ✅ `AuthContext.tsx:53-55` | |
| Eventos, actividades recurrentes, gastos fijos | ✅ | ✅ | ✅ `app/admin/*` | |
| Impresoras (ABM, test) | ✅ (solo ADMIN) | ❌ | ❌ | Decisión previa: fuera de mobile v1 (`docs/MOBILE_PLATFORM.md`). |
| Configuración visual, backups, reset de base | ✅ | ❌ | ❌ | Solo web, correcto. |
| Sucursales (ABM) | ✅ (ADMIN) | ❌ | ❌ | |
| Licencias de módulos (monitor superadmin) | ✅ `module-usage.*` | ❌ (solo lectura vía `auth/me.modules`) | ⚠️ | |
| Tutoriales / manual | ✅ | ❌ | ❌ | |

### 1.8 Comunidad (módulos opt-in de `main`, no prioritarios para el POS)

| Funcionalidad | Web | API | Mobile actual |
|---|---|---|---|
| Agenda | ✅ | ✅ `GET agenda` | ✅ |
| Talleres: listado / detalle / asistencia | ✅ | ✅ `workshops*` | ✅ |
| Talleres: inscripciones, clases, evaluaciones | ✅ | ❌ (existen en Conurbania) | ❌ |
| Organización y miembros, mensajes, contactos, formularios, comunicaciones, mercado, documentos, finanzas de actividades | ✅ | ❌ | ❌ |

---

## 2. Funcionalidades que dependen solo de Blade/Livewire (sin API)

Livewire solo se usa en una pantalla (`app/Livewire/Mobile/TomaPedido.php`, PWA `/m`). El resto es Blade + controladores de sesión. Sin equivalente en la API JWT:

**Impacto alto en la operación móvil (POS):**
1. Cobro de pedido sin mesa / pedido rápido (`orders.quick.process-payment`, `cash-register.process-payment`).
2. Impresión de comanda de cocina (automática al crear pedido en mesa, `Table/TableController.php:209-219`), comanda, ticket, factura, ticket por ítem, recibo consolidado (`orders/{o}/print/*`, `tables/{t}/print-consolidated-receipt*`).
3. Aviso "pedido listo" (push Expo + notificación DB) al marcar LISTO/ENTREGADO desde el KDS (`Kitchen/KitchenController.php:183-185, 241-249`).
4. Feed de pedidos listos para el mozo (`kitchen/api/notifications/ready-orders`, web con sesión).
5. Extras/modificadores al agregar ítems (`Order/OrderController.php:396-397`).
6. Sub-sectores (barra/banquetas) y pedidos sobre ítems de sub-sector (`sectors/{s}/items`, `tables/subsector-items/{item}/orders`).
7. Lock optimista en cambio de estado (`lock_version`, `Order/OrderController.php:497-511`).
8. Auto-reparación de sesión antes de cobrar (`TableService::ensureSessionForClose`, usada en `Table/TableController.php:840`).
9. Destildar ítems al devolver un pedido a preparación (`Kitchen/KitchenController.php:178-181`).

**Impacto medio (gestión):** variantes ABM, recetas/insumos por producto y por variante, porción por vaso, precios masivos, impresoras, sucursales, licencias, backups, reset de base, configuración visual, export de pedidos, eliminación de sesión de caja, tutoriales.

**Comunidad:** organización/miembros, mensajes, contactos/difusión, formularios, mercado (emprendedores, consignaciones, ciclos), documentos, finanzas de actividades, inscripciones/clases/evaluaciones de talleres.

---

## 3. Funcionalidades consumibles hoy desde la API

Agrupadas por prioridad del roadmap (contratos completos en [API_CONTRACTS.md](API_CONTRACTS.md)):

| Dominio | Endpoints | Suficiente para v1 mobile |
|---|---|---|
| Auth/sucursal | `auth/login`, `refresh`, `logout`, `me`, `select-branch` | Sí. `register` no debe usarse. |
| Mesas | `tables`, `tables/layout`, `tables/{id}`, `occupy`, `free`, `transfer`, `reserve`, ABM | Sí para salón básico. Falta delta/tiempo real y sub-sectores. |
| Pedidos | `orders` (CRUD), `send-to-kitchen`, `transition`, `items`, `items/remove`, `items/replace`, `discount`, `cancel`, `close` | Parcial: faltan extras, impresión, lock optimista; `PUT` y `DELETE` peligrosos. |
| Cocina | `kitchen/board`, `kitchen/items/{id}/status` | Sí para KDS por polling. Falta aviso al mozo. |
| Caja | `cash/*`, `payment-method-configurations/active`, `tables/{id}/pay` | Parcial: falta cobro sin mesa, idempotencia y validación de medio. |
| Productos/Stock | `products`, `categories`, `stock*`, `catalog/*` | Lectura sí; gestión de variantes/recetas no. |
| Reportes/Admin | `dashboard`, `reports/*`, `users`, `permissions/*`, `notifications*`, `devices`, `events`, `recurring-activities`, `fixed-expenses`, `clients` | Sí. |
| Comunidad | `agenda`, `workshops*` | Lectura y asistencia. |

---

## 4. Relaciones del dominio (resumen; detalle en BUSINESS_RULES)

```text
Restaurant (tenant = sucursal; parent_id agrupa sucursales)
 ├─ Sector (type SECTOR | SUBSECTOR, layout_config.fixtures)
 │    ├─ Table (status, current_session_id, current_order_id, position_x/y)
 │    └─ SubsectorItem (barra/banqueta; status, current_session_id, current_order_id)
 ├─ TableSession (ABIERTA|CERRADA; waiter_id; 1 abierta por mesa: índice table_sessions_one_open_per_table)
 │    ├─ Order (status; number ORD-AAAA-NNNN; idempotency_key ULID; lock_version; montos decimal + *_cents)
 │    │    ├─ OrderItem (status; unit_price/subtotal + *_cents; product_name_snapshot)
 │    │    │    └─ OrderItemModifier (variante con price_modifier 0, o extra con delta)
 │    │    ├─ OrderStatusChange (auditoría de transiciones)
 │    │    └─ Payment (payment_method string, amount, cash_register_session_id, table_session_id)
 │    └─ Payment
 ├─ Category ─ Product (type PRODUCT|INSUMO, has_stock, price)
 │                 ├─ ProductModifier (kind VARIANT con price | EXTRA con price_modifier) ─ ingredients (insumos de la variante)
 │                 └─ ingredients (receta: insumos con cantidad)
 ├─ Stock (1 fila por producto/insumo; quantity entero) ─ StockMovement (ENTRADA|SALIDA|AJUSTE)
 ├─ CashRegister ─ CashRegisterSession (ABIERTA|CERRADA) ─ CashMovement (INGRESO|EGRESO), Payment
 ├─ PaymentMethodConfiguration (EFECTIVO|DEBITO|CREDITO|TRANSFERENCIA|QR; alias/CVU/QR)
 ├─ DiscountType (percentage)
 └─ User (role; restaurant_id = sucursal "home") ─ OrganizationMembership (rol en otra organización)
```

Aislamiento multi-tenant: cada controlador API filtra por `$request->user()->restaurant_id` (p. ej. `TableOpsController.php:538-546`). El `restaurant_id` efectivo puede cambiar por request según la sucursal elegida en el JWT (`User::useRestaurant`, `app/Models/User.php:110-126`).

---

## 5. Limitaciones de la API para mobile

Ordenadas por impacto en la operación. Cada una tiene propuesta en [IMPLEMENTATION_PLAN.md](IMPLEMENTATION_PLAN.md).

**L1 — Rate limiting por IP compartido por todo el local (crítico).** El grupo `api` aplica `throttle:api` (`app/Http/Kernel.php:45`) con `Limit::perMinute(60)->by($request->user()?->id ?: $request->ip())` (`app/Providers/RouteServiceProvider.php:29-31`). Ese middleware corre antes de `jwt.auth`, cuando `$request->user()` todavía es `null` (guard `web` sin sesión en el grupo API), así que **la clave es la IP**. Capturado con `php artisan serve` y dos usuarios distintos desde la misma IP: el request combinado nº 58 ya devuelve 429 (también `/api/health`). Un local con 4 tablets de cocina/salón haciendo polling cada 5 s consume 48 req/min solo en polling. Además el 429 sale como `{"code":"HTTP_ERROR","message":"Too Many Attempts."}` y **se pierden `Retry-After`/`X-RateLimit-*`** porque el handler re-renderiza `HttpException` sin headers (`app/Exceptions/Handler.php:137-139, 217-224`). El limitador `jwt-api` (120/min por usuario, `RouteServiceProvider.php:37-39`) sí está bien ubicado.

**L2 — Dos sistemas de permisos que no coinciden.** La API usa `config/rbac.php` por rol, estático (`app/Core/Rbac/RbacChecker.php:41-59`, `app/Http/Middleware/EnsurePermission.php:85`); la web usa `PermissionService::allowed` con overrides por usuario y por rol en BD (`app/Services/PermissionService.php:14-48`). Las pantallas `permissions/*` (web y API) editan la matriz web, que **no afecta a la API**. Encima, cada controlador aplica Policies con listas de roles propias que contradicen `rbac.php`: p. ej. GERENTE y CAJERO tienen `orders.write` pero `OrderPolicy::create` no los incluye (`app/Policies/OrderPolicy.php` `create`), capturado: GERENTE → 403 al crear pedido. `auth/me.permissions` no alcanza para decidir qué mostrar.

> **Conurbania @ `04b29a92`**: **resuelta en lo operativo.** `config/rbac.php` y `RbacChecker` no existen; `EnsurePermission` usa `Capabilities::allows` (`app/Http/Middleware/EnsurePermission.php:26`). `app/Core/Access/Capabilities.php:41-99` define cada clave: las operativas por listas de roles alineadas con las Policies (p. ej. `orders.write` = `PEDIDOS_CREAR` = SUPERADMIN/ADMIN/ENCARGADO/MOZO, línea 49, así que GERENTE ya no recibe un permiso que la policy rechaza; `tables.pay` = `TablePolicy::UPDATE_ROLES`, línea 54) y las de comunidad (`contacts.*`, `events.*`, `agenda.read`, `radio.*`, `workshops.*`) por `PermissionService::allowed` (líneas 82-98, 131-132), así que la matriz web **sí** afecta esas claves. `auth/me.permissions` = `Capabilities::keysFor` (`app/Services/JwtAuthService.php:229`). Las claves operativas siguen sin poder pisarse por usuario desde la matriz.

**L3 — Sin tiempo real.** `BROADCAST_CONNECTION=log` (`.env.example:43`). Existen `OrderCreated`, `OrderStatusChanged`, `KitchenOrderReady` como `ShouldBroadcast` (`app/Events/*`) pero ningún código los dispara. Todo debe ser polling (cocina, salón, caja), lo que agrava L1. No hay `updated_since`/ETag para polling incremental.

**L4 — `PUT /api/orders/{id}` saltea reglas de negocio.** Acepta `status`, `subtotal`, `discount`, `total` (`app/Requests/Api/UpdateOrderRequest.php:83-93`) y los guarda tal cual (`app/Services/OrderRestService.php:211-224`): sin `transitionTo`, sin auditoría, sin recálculo. La app actual lo usa (`mobile/src/api/client.ts:345-349`).

**L5 — Cobro de mesa por API más débil que la web.** `POST tables/{id}/pay` (`TableOpsController.php:502-536`): `payment_method` es string libre (web: `in:EFECTIVO,DEBITO,CREDITO,TRANSFERENCIA,QR,MIXTO`, `Table/TableController.php:852`); `operation_number` y `notes` no se validan y por lo tanto se descartan; no llama a `ensureSessionForClose` (web sí, `Table/TableController.php:840`); no hay `lockForUpdate` ni idempotencia (un reintento tras timeout puede cobrar dos veces si el primero no terminó; si terminó, el segundo falla con `422 PAY_ERROR "No hay pedidos activos para cerrar"`, capturado: la app debe interpretar ese error tras un reintento como "probablemente ya cobrado" y refrescar). La columna `payments.payment_method` es un ENUM MySQL (`EFECTIVO, DEBITO, CREDITO, TRANSFERENCIA, QR, MIXTO`, `database/migrations/2026_09_05_000001_fix_payments_payment_method_enum.php:31`): MySQL normaliza mayúsculas (capturado: `efectivo` quedó como `EFECTIVO`), pero cualquier otro valor revienta en la base y vuelve como mensaje genérico. Los pagos se guardan por el monto entregado, no por el aplicado: con total 16500 y 17000 en efectivo, `expected_amount` suma 17000 aunque se devolvieron 500 de vuelto (capturado: esperado 21700 = 5000 + 17000 − 300), así que el arqueo queda corrido por el vuelto (**A verificar** con el negocio; propuesta B5). Todos los `Payment` se asocian al primer pedido de la sesión (`TableService.php:338-341`). La caja usada es la última sesión abierta del local, no la del usuario (`TableService.php:263-266`).

> **Conurbania @ `04b29a92`**: **parcialmente resuelta.** `tables/{id}/pay` usa `permission:tables.pay` + `idempotent` (`app/Core/ApiRouter.php:105`), valida `payment_method` con `Rule::in(PaymentMethodConfiguration::types())` = EFECTIVO/DEBITO/CREDITO/TRANSFERENCIA/QR/MERCADOPAGO (`TableOpsController.php:596-601`, `PaymentMethodConfiguration.php:57-66`; MIXTO ya no se acepta) y bloquea la mesa y los pedidos con `lockForUpdate` (`TableService.php:223, 237`). MOZO, CAJERO y SUPERVISOR pueden cobrar (`TablePolicy::UPDATE_ROLES`, `TablePolicy.php:17`). **Sigue igual**: `operation_number`/`notes` se descartan (no están en las reglas; verificado: `validated()` excluye claves anidadas sin regla), no llama a `ensureSessionForClose`, el `Payment` se guarda por el monto entregado (`TableService.php:342-352`) y el esperado de efectivo suma ese monto (`CashRegisterService.php:84-110`), así que el vuelto sigue inflando el arqueo; caja = última abierta del local (`TableService.php:267-270`).

**L6 — Efectos de la web que la API no reproduce.** Crear pedido por API no imprime la comanda (la web imprime o encola `PrintKitchenTicket`, `Table/TableController.php:209-219`). Marcar LISTO por API (`kitchen/items/{id}/status` o `orders/{id}/transition`) no notifica al mozo (solo `KitchenController::notifyReady`, `Kitchen/KitchenController.php:241-249`). Resultado: un local que pase a operar con la app pierde comanda impresa y aviso de "listo".

> **Conurbania @ `04b29a92`**: **impresión resuelta por endpoint explícito, aviso no.** `POST orders/{id}/print/kitchen`, `POST orders/{orderId}/items/{itemId}/print/ticket` y `POST tables/{id}/print/cuenta` (`ApiRouter.php:67-69`, `PrintOpsController.php:21-61`) encolan en `PrintBridge` y devuelven `202 {job_id}`. Crear o enviar el pedido por API **no** imprime solo: la app tiene que llamar a `print/kitchen`. Marcar LISTO por API sigue sin notificar al mozo (`KitchenOpsController` no dispara notificaciones).

**L7 — Faltan endpoints operativos.** Cobro de pedido sin mesa / para llevar; listado de sub-sectores; recibo/cuenta imprimible; impresión; historial de estados; feed de pedidos listos; CRUD de variantes y recetas.

**L8 — Catálogo incompleto para tomar pedidos.** `GET products` devuelve filas crudas + `variants` activas (`id, product_id, name, price`, `ProductRepository.php:231`), sin extras (`kind=EXTRA`), sin stock disponible, sin nombre de categoría. Y aunque existieran, `POST orders` y `POST orders/{id}/items` no validan `modifiers` (`StoreOrderRequest.php:37-41`, `OrderOpsController.php:231-236`): **no se pueden vender extras desde la API**.

**L9 — Idempotencia frágil.** Solo `POST orders` la soporta (body `idempotency_key`). La columna es `ulid` (CHAR(26), `database/migrations/2026_09_04_120000_conurbania_integrity_layer.php:31`) pero la validación permite 64 (`StoreOrderRequest.php:34`): capturado, una UUID de 36 caracteres devuelve `422 CREATE_ERROR "No pudimos abrir el pedido"`. El chequeo previo está fuera del retry (`OrderService.php:49-57`): dos requests concurrentes con la misma clave terminan en 1062 reintentado 5 veces y error en vez de devolver el pedido existente. El replay devuelve `201` idéntico, sin indicar que es replay. Cobros, aperturas de caja, movimientos, transiciones: sin idempotencia.

> **Conurbania @ `04b29a92`**: **resuelta para cobros, igual para pedidos.** Middleware `idempotent` (`app/Http/Kernel.php:77`, `app/Http/Middleware/IdempotentRequest.php:25-70`): header `Idempotency-Key` (≤ 64, si no `422 IDEMPOTENCY_KEY_INVALID`), alcance restaurante + clave + método/ruta, replay con el mismo status/body y header `Idempotent-Replayed: true`, en curso → `409 IDEMPOTENCY_IN_PROGRESS`, reserva abandonada a los 120 s; solo guarda respuestas exitosas (un error libera la clave). Aplicado a `quick-orders` POST, `orders/{id}/payments`, `tables/{id}/pay`, `stock/conteo` POST (`ApiRouter.php:77, 78, 105, 155`). `POST orders` **no** lo usa (`ApiRouter.php:63`) y sigue con `idempotency_key` en el body, validación `max:64` (`StoreOrderRequest.php:34`) contra columna ULID (`2026_09_04_120000_conurbania_integrity_layer.php:31`).

**L10 — Concurrencia sin locks en operaciones de salón y caja.** `free`, `transfer`, `pay`, `cash/open`, `cash/session/close`, `kitchen/items/{id}/status`, `transition` no usan `lockForUpdate`. Sí lo usan `createOrder` (mesa, `OrderService.php:73`), `openTableSession` (`OrderService.php:203-209`) y los movimientos de stock (`StockService.php:28`). El lock optimista `lock_version` existe en el modelo pero la API no lo expone.

> **Conurbania @ `04b29a92`**: `OrderController@update` acepta `lock_version` (`UpdateOrderRequest.php:35`, `OrderRestService.php:126-128`) y responde `409 STALE_ORDER` (`OrderController.php:100-101`). `tables/{id}/pay` y `orders/{id}/payments` usan `lockForUpdate`.

**L11 — Errores no estandarizados.** Hay sobre común, pero: códigos genéricos por endpoint (`CREATE_ERROR`, `PAY_ERROR`, `TRANSITION_ERROR`) que mezclan reglas de negocio (stock insuficiente, variante faltante) con errores de infraestructura; varios controladores devuelven `$e->getMessage()` crudo de cualquier `Throwable` (`OrderController.php:75`, `OrderOpsController.php:178,207,241`); mensajes de validación en inglés (locale `en`); 403 con dos textos distintos (`EnsurePermission`: "No tenés permiso…", Handler: "No tienes permiso…"); 429 con `HTTP_ERROR`; errores de negocio sin campo estructurado (p. ej. stock: disponible/solicitado viene solo en el texto).

**L12 — Paginación y filtros inconsistentes.** Paginado real (`meta`) solo en `products`, `orders`, `clients`, `users` (`PaginationQueryDto`: default 15, máx 100). Listas con tope fijo sin paginar: `stock` (200), `stock/movements` (100), `cash/sessions` (40), `notifications` (30). Sin paginar: `tables`, `kitchen/board`, `categories`, etc. `orders` solo filtra `status` (uno) y `table_id`; no por fecha, mozo, ni varios estados.

**L13 — Formatos inconsistentes.** Fechas en tres formatos (capturado): Eloquent `toArray()` → UTC `2026-12-10T12:23:26.000000Z`; `toIso8601String()` → `2026-12-10T09:23:27-03:00`; filas PDO de `GET orders` → `2026-12-10 09:23:26` (hora local sin zona). Dinero como string decimal (`"14000.00"`) y a la vez entero en centavos (`subtotal_cents`), mientras otros endpoints devuelven float (`cash/summary`). Respuestas que serializan modelos completos con relaciones (p. ej. `user` con email en `orders/{id}`, `receipt` en `tables/{id}`). Booleanos como `0/1` en filas PDO (`GET products`: `"has_stock": 1`) y como `true/false` en Eloquent. Tipos JSON que cambian según el contenido: `payment_breakdown` es `[]` (array) sin pagos y `{"EFECTIVO": 17000}` (objeto) con pagos (capturado en `cash/summary`). `payment-method-configurations/active` sin configuración devuelve objetos **sin `id`** (modelos no guardados).

**L14 — Multi-sucursal implícita.** La sucursal activa vive en el JWT (`branch_selected`, `restaurant_id`). No hay header de sucursal; cambiarla exige `select-branch` y reemplazar ambos tokens. Si el usuario pierde acceso, el request sigue con su sucursal "home" sin avisar (`AuthenticateJwt.php:49-57`). `requires_branch_selection` no bloquea operar.

**L15 — Push limitado.** `POST devices` registra tokens Expo (`DeviceController.php:15-41`) y `SendExpoPushNotification` existe, pero solo se usa en el flujo web de "pedido listo" y en notificaciones de comunidad (`Notifier`). No hay push para pedido nuevo a cocina, cambios de mesa, ni preferencias por dispositivo.

**L16 — Sin versionado de API.** Rutas sin prefijo de versión (la `v1` es la legada Sanctum). `GET /api` anuncia `version: 1.0` (`routes/api.php:21`). No hay header de versión mínima de app ni mecanismo de "forzar actualización".

**L17 — OpenAPI desactualizado.** `docs/openapi.yaml` documenta 34 de las 86 URIs JWT; faltan 52 (entre ellas `auth/select-branch`, `tables/{id}/free|transfer|reserve`, `tables/layout`, todos los `orders/{id}/items*`, `discount`, `cancel`, `close`, `cash/movements`, `cash/sessions*`, `catalog/*`, `stock/reset`, `stock/mozo-insumos`, `reports/*`, `permissions/*`, `notifications*`, `payment-method-configurations*`). Documenta como vigentes `v1/*` (Sanctum) y dice "jwt-api 120/min" sin mencionar el límite global por IP.

**L18 — Seguridad.** `POST auth/register` es público y crea un MOZO activo en el primer restaurante activo (`JwtAuthService.php:229-243`): cualquiera con la URL de la API obtiene acceso de mozo a ese local. `StoreOrderRequest` valida `subsector_item_id` sin restringir al tenant (`StoreOrderRequest.php:31`). `orders/{id}/items/remove` no verifica que el pedido esté abierto (`OrderOpsController.php:250-276`).

**L19 — Sin recurso de "estado del local" para arrancar.** La app necesita varias llamadas para el arranque (me, tables, products, categories, payment methods, cash session). No hay endpoint de bootstrap ni ETag/caché HTTP.

**L20 — Stock con enteros.** `Stock.quantity` y los movimientos son enteros (`app/Models/Stock.php:21`); las recetas truncan con `(int)` (`StockService.php:163,181`). La app no debe mostrar decimales de insumos.

---

## 6. Extensiones por cliente (resumen; detalle completo en CLIENTS.md)

Las ramas `Conurbania` y `Patuka` son **independientes de `main`**: nunca se mergean entre sí. Lo que sigue documenta diferencias para que la arquitectura de `main` las contemple como extensiones.

### 6.1 Conurbania (87 commits por delante de `main`, 5 por detrás)

`git diff --stat origin/main origin/Conurbania -- app/Http/Controllers/Api routes/api.php app/Core mobile` → 68 archivos, +4540/−343.

**Backend API agregado** (controladores nuevos en `app/Http/Controllers/Api`): `ContactOpsController`, `FormsOpsController`, `PrintOpsController`, `ProductExtrasOpsController`, `QuickSaleOpsController`, `RadioOpsController` (Conur TV / radio), `WorkshopOpsController`. Rutas nuevas en `ApiRouter`:
- Operación POS genérica (candidatas a portar a `main` como propuesta propia, no por merge): `GET/POST quick-orders`, `POST orders/{id}/payments`, `POST orders/{id}/print/kitchen`, `POST orders/{orderId}/items/{itemId}/print/ticket`, `POST tables/{id}/print/cuenta`, `GET tables/{id}/cuenta`, `GET tables/{id}/cierre`, `GET/POST stock/conteo`, `GET reports/orders/export`, `products/bulk-pricing`, `products/{id}/duplicate`, `products/{id}/variants*`, `products/{id}/ingredients*`.
- Infra: `app/Http/Middleware/IdempotentRequest.php` (header `Idempotency-Key` con tabla `idempotency_keys`, replay de la respuesta, 409 si está en curso) y `app/Core/Access/Capabilities.php` (unifica permisos API con `PermissionService`; `config/rbac.php` y `RbacChecker` fueron eliminados). `tables/{id}/pay` pasa a `permission:tables.pay`.
- Propios del cliente: `contacts*`, `forms*`, `radio/*` (mi agenda, avisos), `workshops/{id}/enrollments|sessions|evaluations|contacts`.

**Mobile** en Conurbania: pantallas `quick-sale`, `radio/index`, `contacts/*`, `forms/*`, `workshop/enrollments|evaluations`, `stock/conteo`, `products/pricing`; `src/api/idempotency.ts` (clave estable por intención, hook `useIdempotencyKey`); `src/notifications/rutas.ts` (deep links desde push); cola offline revisada.

**Implicancia**: la arquitectura nueva debe permitir features por cliente (radio, contactos, formularios) como módulos opcionales registrados por configuración, y la capa de API debe tolerar que existan endpoints extra. Las soluciones genéricas de Conurbania (idempotencia por header, capacidades unificadas, cobro sin mesa, impresión) son la base natural de las propuestas de backend para `main`.

### 6.2 Patuka (56 commits por delante de `main`)

Diferencias de API: ninguna salvo el nombre en `GET /api` (`routes/api.php:19,35`). Mobile: `app.config.ts` con variante de marca por `APP_VARIANT=patuka` (nombre, slug, scheme, bundle `com.patuka.app`, proyecto EAS `EAS_PROJECT_ID_PATUKA`, íconos en `assets/patuka/`, colores) y perfiles extra en `eas.json`. Es exactamente el patrón white-label que adopta ARCHITECTURE (§10, ADR-08), pero en `main` debe vivir como configuración de marca, no como rama.

---

## 7. `mobile/` actual: diagnóstico y veredicto

> **Conurbania @ `04b29a92`**: el diagnóstico de abajo es de `mobile/` en `main`. En esta rama `mobile/` ya tiene corregido:
> - **Tokens**: `src/auth/storage.ts:1-30` usa solo SecureStore; si falla, no guarda la sesión (punto 6 resuelto).
> - **Idempotencia**: `src/api/idempotency.ts:12-25` (`useIdempotencyKey`, clave estable por fingerprint) usada en `app/(tabs)/pedido.tsx:51,145-155`; la clave tiene formato `ord-<base36>-<aleatorio>` (≤ 21 caracteres: entra en la columna CHAR(26), pero no es ULID). Header `Idempotency-Key` en cobros (`src/api/client.ts:307, 405, 934`) (punto 4 resuelto).
> - **Cola offline**: `src/offline/queue.ts:80-146` manda `Idempotency-Key`, separa fallidos (`FAILED_KEY`, línea 50) y solo encola por error de red real (punto 5 resuelto en lo principal; los datos de la cola siguen en AsyncStorage, que es aceptable porque no son credenciales).
> - **Sigue igual**: cliente monolítico (`src/api/client.ts`, 952 líneas), uso de `DELETE /orders/{id}` (`app/order/[id].tsx:397`, sin reponer stock) — `PUT` ahora solo con `observations` + `lock_version` (`app/order/[id].tsx:443`) —, cocina con `setInterval` fijo (`app/(tabs)/cocina.tsx:130`), sin tests, sin design system con tokens.
> - Pantallas extra: `quick-sale.tsx`, `radio/`, `contacts/`, `forms/`, `workshop/`, `stock/`, `products/` (pricing). El veredicto (reconstruir) se mantiene; `useIdempotencyKey` y la cola con fallidos se portan al núcleo (ARCHITECTURE §6-7).

### 7.1 Stack y estructura

| Ítem | Valor | Fuente |
|---|---|---|
| Expo SDK | ~57.0.22 | `mobile/package.json` |
| React Native | 0.86.3 | idem |
| React | 19.2.3 | idem |
| expo-router | ~57.0.21, `typedRoutes: true` | `package.json`, `app.config.ts` |
| TypeScript | ~5.9.2, `strict: true` | `tsconfig.json` |
| Estado/datos | `useState` + `useEffect`/`useFocusEffect` por pantalla; sin TanStack Query ni store | grep en `app/` |
| Tokens | `expo-secure-store` **con fallback a AsyncStorage** si falla | `src/auth/storage.ts:7-30` |
| Offline | `src/offline/queue.ts` (AsyncStorage + `expo-network`), flush cada 30 s | `src/auth/AuthContext.tsx:104` |
| Push | `expo-notifications`, registra token en `POST /devices` | `AuthContext.tsx:23-55` |
| Tests | Ninguno (ni Jest ni RNTL); `lint` = `tsc --noEmit` | `package.json` scripts |
| Tamaño | ~86 archivos, ~13.900 líneas TS/TSX | `wc -l` |
| Marca | Conurbania hardcodeada en `main`: slug `conurbania`, bundle `com.conurbania.app`, URL `conurbaniabar.up.railway.app`, projectId EAS, paleta teal de `conurbania.css` | `app.config.ts`, `src/config.ts:13-16`, `src/theme.ts:3` |

Pantallas: tabs `dashboard, agenda, talleres, mesas, pedido, pedidos, cocina, caja, stock` (`app/(tabs)/`) + `login, branch, table/[id], order/[id], tables/{map,edit,reserve}, cash/[id], products/{index,new,[id]}, stock/reset, users/{index,new,[id]}, admin/{categories,clients,discounts,events,expenses,notifications,permissions,recurring,reports,sectors}, workshop/{[id],attendance}`.

### 7.2 Problemas encontrados

1. **Cliente API monolítico** (`src/api/client.ts`, 765 líneas): un único objeto `api` con ~90 métodos, tipos manuales en `types.ts` (456 líneas) sin validación runtime; varios métodos hacen `fetch` directo saltándose `apiRequest` y su refresh (`client.ts:288, 325, 482, 509`).
2. **Refresh**: single-flight correcto (`client.ts:111-119`), pero ante cualquier respuesta no-OK del refresh borra tokens (incluido un 429 o 5xx transitorio, `client.ts:46-49`) y no hay evento global de "sesión expirada": cada pantalla ve un `ApiError`.
3. **Errores**: `ApiError` guarda `status`/`code` pero descarta `errors` de validación (`client.ts:121-124`), así que no se pueden mostrar errores por campo. Detección de error de red por texto del mensaje (`offline/queue.ts:101`).
4. **Idempotencia incorrecta**: la clave del pedido es `m-${Date.now()}-${mesa}` generada en cada toque de "Enviar" (`app/(tabs)/pedido.tsx:148`): un reintento manual tras timeout genera otra clave y **duplica el pedido**.
5. **Cola offline peligrosa y sin uso**: `mutateOrQueue` no se usa en ninguna pantalla, pero `flushOfflineQueue` corre cada 30 s; reintentaría POSTs sin idempotencia y, si un item falla por 4xx, queda en la cola para siempre (`queue.ts:66-74`).
6. **Tokens**: el fallback a AsyncStorage viola la regla de almacenamiento seguro (`storage.ts:7-30`).
7. **Cocina sin acciones**: el KDS es solo lectura (`app/(tabs)/cocina.tsx` usa solo `api.kitchenBoard`), polling fijo 5 s sin backoff ni pausa en background.
8. **Usa endpoints peligrosos**: `PUT /orders/{id}` y `DELETE /orders/{id}` (sin reposición de stock) desde `app/order/[id].tsx`.
9. **Sin design system real**: `src/ui/primitives.tsx` + carpeta `fintech/` con estilos ad hoc; colores hex embebidos en pantallas (19 ocurrencias en `app/`); sin modo oscuro (`userInterfaceStyle: 'light'`), sin tokens de tipografía/espaciado completos, orientación fija `portrait` (mala para tablets de cocina/caja).
10. **Permisos**: la UI decide por `permissions` de `auth/me` (`src/auth/permissions.ts`), que no refleja las Policies (L2): la app muestra acciones que el backend rechaza (p. ej. GERENTE crear pedido).
11. **Sin tests, sin lint real, sin CI mobile**; `typecheck` no verificado en esta auditoría (no hay `node_modules` en el worktree).
12. **Configuración**: URL de producción de un cliente como fallback (`src/config.ts:13-16`, `app.config.ts:8-11`); `.env.example` con projectId real.

### 7.3 Veredicto: qué se reutiliza, qué se refactoriza, qué se descarta

| Pieza | Decisión | Motivo |
|---|---|---|
| Versiones de Expo/RN/React/expo-router, `tsconfig` strict, `metro.config.js` | **Reutilizar** | Stack actual y soportado; no hay razón para cambiar. |
| `eas.json` (perfiles dev/preview/production) | **Refactorizar** | Mantener perfiles; quitar URL de cliente hardcodeada y parametrizar por marca. |
| `app.config.ts` | **Refactorizar** | Adoptar el patrón de variantes de marca de Patuka, con `main` neutral. |
| Lógica de refresh single-flight (`client.ts:34-58, 111-119`) | **Refactorizar** dentro del nuevo `services/api/client` | La idea es correcta; falta manejo de 429/5xx, evento de sesión expirada y cancelación. |
| Tipos de `src/api/types.ts` | **Refactorizar** como punto de partida de los esquemas Zod | Ahorra relevamiento, pero hay que alinearlos con API_CONTRACTS. |
| `src/auth/permissions.ts` (`canSeeTab`, `hasModule`) | **Refactorizar** | Reemplazar por capacidades del backend (propuesta B2). |
| Registro de push (`AuthContext.tsx:23-55`) | **Refactorizar** | Mover a `features/notifications`. |
| `src/auth/storage.ts` | **Descartar** | Fallback a AsyncStorage prohibido. |
| `src/offline/queue.ts` | **Descartar** | Sin idempotencia, sin clasificación de errores, sin uso. |
| Pantallas `app/**` (≈10.000 líneas) | **Descartar** (usar como referencia funcional) | Sin capa de datos, estilos ad hoc, endpoints peligrosos; rehacerlas por feature es más barato que adaptarlas. |
| `src/ui/*` (primitives, fintech, AppTopbar, DataTable) | **Descartar** | Reemplazo por design system con tokens claro/oscuro. |
| Fuentes Outfit / DM Mono, íconos | **Reutilizar** (a decidir por marca) | Ya integradas; definir en tokens. |

**¿Reconstruir dentro de `mobile/` o en carpeta nueva?** → **Dentro de `mobile/`, reemplazando**, en una rama de trabajo de `main`:
- Mantiene identidad EAS (projectId, owner, historial de builds, `appVersionSource: remote`), credenciales de tiendas y el path que ya usan CI, docs y las ramas cliente.
- Las ramas Conurbania/Patuka ya divergen en `mobile/`; una carpeta nueva duplicaría el problema y dejaría código muerto en `main`.
- La reconstrucción es incremental por etapas: la app vieja queda en el historial git y sus pantallas se consultan como referencia; no hace falta convivir en runtime (no hay usuarios de tienda en `main` que dependan de una build "puente" — **A verificar** con el usuario si hay builds de `main` publicadas).
- Riesgo a mitigar: durante la Etapa 2 la app queda sin features hasta reconstruir Mesas/Pedidos. Mitigación: trabajar en rama `mobile-v2` sobre `main` y mergear recién al completar Etapa 5 (ver IMPLEMENTATION_PLAN).
