# API_CONTRACTS — Contrato real de la API JWT (rama `main`)

> Fuente: `app/Core/ApiRouter.php` (tabla de rutas), controladores en `app/Http/Controllers/Api/`, FormRequests en `app/Requests/Api/`, servicios. Rama `main` @ `25083281`.
> **Capturado** = JSON real obtenido ejecutando la API (datos de prueba). **Derivado** = leído del código, no ejecutado.
> **Conurbania @ `04b29a92`**: esta rama tiene 166 definiciones / 117 URIs (`app/Core/ApiRouter.php`). Las diferencias con `main` están marcadas en cada sección y las rutas propias en §11.
> Ordenado por prioridad: Auth/sucursal → Mesas → Pedidos → Cocina → Caja → Productos/Stock → Reportes/Usuarios/Admin → Comunidad.

## 0. Convenciones transversales

**Base URL**: `{API_URL}` = `https://<host>/api`. Sin versionado en el path.

**Headers de request**
| Header | Uso |
|---|---|
| `Authorization: Bearer <access_token>` | Todas salvo `auth/login|register|refresh|logout`, `/`, `/health`. |
| `Accept: application/json` | Siempre (garantiza respuestas JSON del handler de errores). |
| `Content-Type: application/json` | Bodies JSON. `multipart/form-data` solo en `payment-method-configurations/{id}/qr-image`. |
| `Idempotency-Key` | **Conurbania @ `04b29a92`**: opcional en rutas con middleware `idempotent` (§11). Máx. 64 caracteres; usar ULID. |
| `X-Device-Name` | Opcional en login/refresh/select-branch: se guarda en el refresh token (`JwtAuthService.php:348`). |

**Middlewares de cada ruta** (`ApiRouter.php:38`; **Conurbania @ `04b29a92`**: `ApiRouter.php:45`): `jwt.auth` → `module.license` → `throttle:jwt-api` → `permission:<clave>` (→ `idempotent` en las rutas de dinero). **Conurbania @ `04b29a92`**: `permission:` se resuelve con `App\Core\Access\Capabilities::allows` (`EnsurePermission.php:26`), no con `config/rbac.php` (eliminado). Usuarios: `jwt.auth`, `throttle:jwt-api`, `role:ADMIN,GERENTE,SUPERADMIN`, `permission:` (`ApiRouter.php:173`). Todas además pasan por el grupo `api` con `throttle:api` (60/min por IP, ver AUDIT L1).

**Sobre de éxito** (`app/Core/ApiResponse.php:18-29`)
```json
{ "success": true, "data": <objeto|lista|null>, "message": "opcional" }
```
**Sobre paginado** (`ApiResponse.php:34-58`) — `?page=1&per_page=15` (máx. 100, `PaginationQueryDto`)
```json
{ "success": true, "data": [ ... ], "meta": { "current_page": 1, "per_page": 15, "total": 1, "last_page": 1, "from": 1, "to": 1 } }
```
**Sobre de error** (`ApiResponse.php:63-77`)
```json
{ "success": false, "message": "texto para mostrar", "code": "CODIGO", "errors": { "campo": ["mensaje"] } }
```

**Errores transversales**
| HTTP | `code` | Origen | Capturado |
|---|---|---|---|
| 401 | `MISSING_TOKEN` | Sin `Bearer` (`AuthenticateJwt.php:24-31`) | ✓ `{"success":false,"message":"Token no proporcionado","code":"MISSING_TOKEN"}` |
| 401 | `INVALID_TOKEN` | Firma/exp inválida (`AuthenticateJwt.php:33-37`) | ✓ "Token inválido o expirado" |
| 401 | `USER_INVALID` | Usuario borrado o inactivo (`AuthenticateJwt.php:41-43`) | Derivado |
| 401 | `UNAUTHENTICATED` | `AuthenticationException` en JSON (`Handler.php:142-145`) | ✓ en `GET /api/user` |
| 403 | `MODULE_DISABLED` | Licencia (`EnsureLicensedModule.php:131-133`) | Derivado |
| 403 | `FORBIDDEN` | Permiso API: "No tenés permiso para esta acción" (`EnsurePermission.php:86`) | ✓ |
| 403 | `FORBIDDEN` | Policy: "No tienes permiso para realizar esta acción" (`Handler.php:211`) | ✓ |
| 403 | `NO_RESTAURANT` | Usuario sin `restaurant_id` | Derivado |
| 404 | `NOT_FOUND` | Recurso de otro local o inexistente / ruta inexistente | ✓ "Mesa no encontrada" |
| 409 | `IDEMPOTENCY_IN_PROGRESS` | **Conurbania @ `04b29a92`**: misma `Idempotency-Key` todavía procesándose: "La operación ya se está procesando. Reintentá en unos segundos." (`IdempotentRequest.php:53-57`). Reintentar con la **misma** clave. | Derivado |
| 409 | `STALE_ORDER` | **Conurbania @ `04b29a92`**: `lock_version` desactualizado en `PUT orders/{id}` (`OrderController.php:100-101`) | Derivado |
| 422 | `IDEMPOTENCY_KEY_INVALID` | **Conurbania @ `04b29a92`**: clave > 64 (`IdempotentRequest.php:34-36`) | Derivado |
| 409 | `DATABASE_ERROR` | Duplicado 1062 no manejado (`Handler.php:176-197`) | Derivado |
| 422 | `VALIDATION_ERROR` | `ValidationException`; `errors` por campo, **mensajes en inglés** (locale `en`) | ✓ |
| 422 | `<OPERACION>_ERROR` | Error de negocio capturado en el controlador; `message` es el texto a mostrar | ✓ |
| 429 | `HTTP_ERROR` | Throttle; `"Too Many Attempts."`, **sin `Retry-After`** | ✓ |
| 500 | `SERVER_ERROR` / `DATABASE_ERROR` | Genérico (`Handler.php:147-157`); `DATABASE_ERROR` incluye `ref` = header `X-Request-Id` | Derivado |

**Replay idempotente** (**Conurbania @ `04b29a92`**): la respuesta exitosa guardada se devuelve igual, con header `Idempotent-Replayed: true` (`IdempotentRequest.php:46-51`). Solo se guardan respuestas 2xx: tras un 4xx/5xx la clave queda libre.

**Tipos y formatos** (ver AUDIT L13): dinero como string decimal `"14000.00"` + entero `*_cents` en modelos; float en resúmenes. Fechas: modelos → UTC `2026-12-10T12:23:26.000000Z`; resúmenes → `2026-12-10T09:23:27-03:00`; `GET orders`/`GET products` → `2026-12-10 09:23:26` (hora Argentina sin zona). Booleanos `0/1` en `GET products`.

---

## 1. Auth y sucursal

### 1.1 `POST /auth/login`
- Middleware: `throttle:auth-jwt` (15/min por IP). Controlador `AuthJwtController@login` (`AuthJwtController.php:169-188`).
- Request: `{ "username": "string, req, max 255", "password": "string, req" }`
- Response 200 (capturado, recortado):
```json
{
  "success": true,
  "data": {
    "access_token": "eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9…",
    "token_type": "Bearer",
    "expires_in": 3600,
    "user": {
      "id": 2, "name": "Mozo Demo", "username": "mozo_cap", "email": "…", "role": "MOZO",
      "restaurant_id": 1, "restaurant_name": "Local Demo", "home_restaurant_id": 1,
      "branches": [ { "id": 1, "name": "Local Demo", "address": "…", "is_main": true, "kind": "RESTAURANTE" } ],
      "requires_branch_selection": false,
      "is_active": true,
      "permissions": ["auth.me","dashboard.read","products.read","orders.read","orders.write","clients.read","tables.read","tables.write","cash.read","payment-methods.read","stock.read","stock.write","stock_mozo.create","devices.write"],
      "modules": { "tables": true, "orders": true, "kitchen": true, "cash": true, "catalog": true, "stock": true, "reports": true, "events": true, "fixed-expenses": true, "workshops": false, "contacts": false, "market": false, "documents": false, "finance": false }
    },
    "refresh_token": "<64 caracteres opacos>",
    "refresh_expires_in": 2592000
  }
}
```
- Claims del JWT (`JwtTokenService.php:111-120`): `iss, sub (user id string), iat, nbf, exp, role, restaurant_id, branch_selected`.
- Errores: `422 VALIDATION_ERROR` (capturado), `401 INVALID_CREDENTIALS` "Credenciales inválidas." (capturado), `403 ACCOUNT_DISABLED`, `404 USER_NOT_FOUND`, bloqueo de usuarios demo (`DemoLogin::abortIfMatched`, A verificar formato).

### 1.2 `POST /auth/refresh`
- Request: `{ "refresh_token": "string, req, min 32" }`. Response: igual a login con tokens nuevos (capturado).
- **Rotación estricta**: el refresh usado queda revocado; reusarlo → `401 INVALID_REFRESH` "Refresh token inválido o expirado." (capturado). Conserva la sucursal elegida si sigue teniendo acceso (`JwtAuthService.php:274-280`). Usuario inactivo → `403 ACCOUNT_DISABLED`.

### 1.3 `POST /auth/logout`
- Request: `{ "refresh_token": "string|null" }`. Response: `{ "success": true, "data": { "revoked": true }, "message": "Sesión cerrada" }`. No invalida el access token (vive hasta `exp`).

### 1.4 `GET /auth/me` — permiso `auth.me`
- Response: el objeto `user` de 1.1 (capturado). `requires_branch_selection` = más de una sucursal y el token no tiene `branch_selected`.

### 1.5 `POST /auth/select-branch` — permiso `auth.me`
- Request: `{ "restaurant_id": int req, "refresh_token": "string|null" }` (revoca el refresh indicado).
- Response: igual a login, con tokens atados a la sucursal (`branch_selected: true`).
- Errores: `403 BRANCH_FORBIDDEN` "No tenés acceso a esa sucursal." (capturado).

### 1.6 `POST /auth/register` — **no usar desde la app**
- Request: `{ name, username, password (min 8), password_confirmation }`. Crea un **MOZO activo** en el primer restaurante activo (`JwtAuthService.php:229-243`). 201 con tokens. Errores `USERNAME_TAKEN`, `NO_RESTAURANT` (503). Ver AUDIT L18.

### 1.7 Salud
- `GET /` → `{ success, data: { name, api: "jwt", version: "1.0", docs, endpoints[] }, message: "API Al Toque OK" }` (`routes/api.php:17-36`).
- `GET /health` → `{ success, data: { status: "ok", time: ISO8601 } }`. Ambas cuentan para el throttle por IP.

---

## 2. Mesas

Controlador `TableOpsController`. Licencia `tables`.

### 2.1 `GET /tables` — `tables.read` + `TablePolicy::viewAny`
- Query: `sector_id` (int, opcional), `sort` (criterio de `Table::sortOptions()`, opcional; default número natural).
- Response 200 (capturado):
```json
{ "success": true, "data": [
  { "id": 1, "number": "1", "status": "LIBRE", "capacity": 4, "sector": "Salón", "sector_id": 1,
    "current_session_id": null, "current_order_id": null, "waiter": null, "position_x": 50, "position_y": 50 }
] }
```
- Sin paginación. `status ∈ LIBRE|OCUPADA|RESERVADA|CERRADA`. `waiter` = nombre del mozo de la sesión actual.

### 2.2 `GET /tables/layout` — `tables.read`
- Query: `sector_id`, `sort`. Si no se manda sector usa el primero activo.
- Response (capturado): `{ sector_id, sectors: [{id,name}], tables: [{id,number,status,capacity,position_x,position_y,waiter,current_order_id}], fixtures: {<id>: {x,y}} | [], canvas: {width: 720, height: 520} }`.

### 2.3 `GET /tables/{id}` — `tables.read` + `TablePolicy::view`
- Response (capturado, estructura):
```json
{ "success": true, "data": {
  "table": { "id": 1, "number": "1", "status": "OCUPADA", "capacity": 4, "sector": "Salón", "sector_id": 1, "current_session_id": 1, "current_order_id": 1, "waiter": "Mozo Demo" },
  "orders": [ { "<Order completo>": "…", "items": [ { "<OrderItem>": "…", "product": { "<Product>": "…" } } ], "user": { "id": 2, "name": "Mozo Demo" } } ],
  "receipt": {
    "table": { "<Table + sector + current_session.waiter>": "…" },
    "closedOrders": [ { "<Order + items.product.category + items.modifiers + user (con email) + payments>": "…" } ],
    "consolidatedItems": [ { "product_id": 1, "product_name": "Pizza", "quantity": 1, "unit_price": 9000, "subtotal": 9000, "modifiers": [], "observations": "sin aceitunas" } ],
    "totalAmount": 16500, "totalSubtotal": 16500, "totalDiscount": 0,
    "payments": [ ]
  }
} }
```
- `orders` = pedidos no CERRADO/CANCELADO de la sesión actual. `receipt` (`TableService::getConsolidatedReceiptData`, `TableService.php:22-136`) agrupa ítems **por `product_id`** (pierde la variante en el agrupado) y, sin sesión actual, muestra la última sesión cerrada (capturado tras cobrar). `receipt` puede ser `null`. **Para la app**: usar `orders` para operar y `receipt.totalAmount` como total a cobrar; ignorar el resto del `receipt` (payload pesado y con datos personales).
- Errores: `404 NOT_FOUND` "Mesa no encontrada" (capturado).

### 2.4 `POST /tables/{id}/occupy` — `tables.write` + `TablePolicy::update`
- Body vacío. Response 200 `message: "Mesa ocupada"`, `data` = Table completo con `sector` y `current_session.waiter` (capturado). Idempotente de hecho (si ya está ocupada con sesión abierta no hace nada). Error `422 OCCUPY_ERROR`.

### 2.5 `POST /tables/{id}/free` — `tables.write` + `update`
- Response 200 `"Mesa liberada"`, `data` = Table. Error `422 HAS_OPEN_ORDERS` "La mesa tiene pedidos abiertos. Cobrálos o anulalos antes de liberar."

### 2.6 `POST /tables/{id}/transfer` — `tables.write` + `update` (origen y destino)
- Request: `{ "target_table_id": int req, distinto de id }`.
- Response 200 `"Mesa transferida"`, `data: { from: Table, to: Table }`. Errores: `404`, `422 INVALID_SOURCE` (origen no OCUPADA), `422 INVALID_TARGET` (destino no LIBRE), `422 TRANSFER_ERROR`.

### 2.7 `POST /tables/{id}/reserve` — `tables.write` + `update`
- Request: `{ customer_name: string req max 255, customer_phone: string req max 20, reservation_date: date req >= hoy, reservation_time: req, number_of_guests: int req 1..capacity }`.
- Response 200 `"Mesa reservada"`, `data: { table: Table, reservation: <eco del body> }`. **No persiste la reserva**. Error `422 NOT_AVAILABLE`.

### 2.8 ABM y plano
| Método y ruta | Permiso | Request | Response / errores |
|---|---|---|---|
| `POST /tables` | `tables.write` + `TablePolicy::create` | `sector_id` int req (del local), `number` string req, `capacity` int ≥1 req, `position_x/y` int ≥0 | 201 `"Mesa creada"`, Table+sector; `422 INVALID_SECTOR` |
| `PUT/PATCH /tables/{id}` | `tables.write` + `update` | `sector_id`, `number`, `capacity`, `position_x/y`, `status` (cualquier estado) | 200 `"Mesa actualizada"`. **No usar `status`.** |
| `DELETE /tables/{id}` | `tables.write` + `delete` | — | 200 `"Mesa eliminada"`, `data: null`; `422 HAS_ORDER`, `422 HAS_SESSION` |
| `POST /tables/layout` | `tables.write` + roles SUPERADMIN/ADMIN/GERENTE/MOZO/ENCARGADO | `sector_id` req, `tables[]: {id, position_x, position_y}` req, `fixtures[]: {id string, position_x, position_y}` | 200 `"Layout actualizado"`, `data: null` |

### 2.9 `POST /tables/{id}/pay` — `cash.write` + `TablePolicy::update` (ver Caja §5.6)

---

## 3. Pedidos

Controladores `OrderController` (CRUD) y `OrderOpsController` (operaciones). Licencia `orders`.

### 3.0 Objeto `Order` (modelo serializado, capturado)
```json
{
  "id": 1, "idempotency_key": "01JABCDEFGHJKMNPQRSTVWXYZ0", "restaurant_id": 1, "table_id": 1, "subsector_item_id": null,
  "table_session_id": 1, "user_id": 2, "number": "ORD-2026-0001", "status": "ENVIADO", "lock_version": 0,
  "subtotal": "14000.00", "subtotal_cents": 1400000, "discount": "0.00", "discount_cents": 0, "total": "14000.00", "total_cents": 1400000,
  "observations": null, "customer_name": null, "sent_at": "2026-12-10T12:23:27.000000Z", "kitchen_printed_at": null, "closed_at": null,
  "created_at": "2026-12-10T12:23:26.000000Z", "updated_at": "2026-12-10T12:23:27.000000Z"
}
```
**`OrderItem`** (capturado): `{ id, order_id, product_id, product_name_snapshot: "Pizza · Muzzarella", quantity, unit_price: "9000.00", unit_price_cents, subtotal: "9000.00", line_total_cents, observations, status: "EN_PREPARACION", created_at, updated_at, product?: Product, modifiers?: [ { id, order_item_id, product_modifier_id, name: "Muzzarella", price_modifier: "0.00", created_at, updated_at } ] }`.

### 3.1 `GET /orders` — `orders.read` + `OrderPolicy::viewAny`
- Query: `status` (uno), `table_id`, `page`, `per_page` (≤100). Orden `created_at DESC` (`OrderRepository.php:61`).
- Response paginada (capturado): filas **crudas** de `orders` (mismas claves que 3.0, fechas `"2026-12-10 09:23:26"` sin zona, **sin ítems ni mesa**).

### 3.2 `GET /orders/{id}` — `orders.read` (+ `view` si existe)
- Response (capturado): `{ "order": Order + table (Table) + user (User completo con email) + items[ + product + modifiers ], "items": [ OrderItem + product + modifiers ] }` (ítems duplicados en dos lugares).

### 3.3 `POST /orders` — `orders.write` + `OrderPolicy::create` (SUPERADMIN, ADMIN, ENCARGADO, MOZO)
- Request (`app/Requests/Api/StoreOrderRequest.php:21-59`):
```json
{
  "table_id": 1,                         // int, opcional, debe ser del local
  "subsector_item_id": null,             // int, opcional (sin chequeo de local)
  "customer_name": "Juan",               // obligatorio si no hay mesa ni sub-sector
  "observations": "texto ≤ 5000",
  "idempotency_key": "ULID de 26 chars", // ver advertencia
  "ensure_table_occupied": true,         // default true: ocupa la mesa y abre sesión
  "send_to_kitchen": true,               // tras crear, pasa a ENVIADO
  "items": [                             // opcional, min 1 si viene
    { "product_id": 1, "variant_id": 1, "quantity": 1, "observations": "≤ 500" }
  ]
}
```
- **Advertencia idempotencia**: la columna es ULID CHAR(26). Una clave más larga (p. ej. UUID de 36) da `422 CREATE_ERROR "No pudimos abrir el pedido. Reintentá en unos segundos."` (capturado). Usar ULID.
- Response 201 (capturado): `data` = Order (3.0) **sin ítems** cuando `send_to_kitchen=true`. Replay con la misma clave → 201 con el mismo pedido (capturado), sin indicador de replay.
- Errores (capturados): `422 VALIDATION_ERROR` (`items.0.product_id`, `items.0.quantity`, `customer_name` "El nombre del cliente es obligatorio cuando el pedido no tiene mesa."); `422 CREATE_ERROR` "Elegí una variante para 'Pizza'"; `422 CREATE_ERROR` "Stock insuficiente para 'Coca 500'. Disponible: 8, Solicitado: 50"; `403 FORBIDDEN` (GERENTE).
- No acepta extras (`modifiers`). No imprime comanda.

### 3.4 `PUT/PATCH /orders/{id}` — `orders.write` + `OrderPolicy::update` — **restringir en la app a `observations` y `customer_name`**

> **Conurbania @ `04b29a92`**: acepta además `lock_version` (int ≥ 0, `UpdateOrderRequest.php:35`). Si viene, la escritura solo aplica si nadie cambió el pedido desde esa versión (`OrderRestService.php:126-128`); si no, `409 STALE_ORDER` (`OrderController.php:100-101`). La app de esta rama ya lo manda (`mobile/app/order/[id].tsx:443`). El resto (status/totales sin reglas) sigue igual.
- Request (`UpdateOrderRequest.php:83-93`): `status` (cualquiera), `observations`, `customer_name`, `subtotal`, `discount`, `total`. Guarda sin reglas (AUDIT L4).
- Response: Order + table + user + items.product. `404 NOT_FOUND`. Pedido CERRADO/CANCELADO → 403 (capturado).

### 3.5 `DELETE /orders/{id}` — `orders.write` + `OrderPolicy::delete` — **no usar** (no repone stock)
- Response `{ "deleted": true }`, `"Eliminado"`. `422 DELETE_ERROR` "Solo se pueden eliminar pedidos ABIERTO, EN_PREPARACION o CANCELADO" / "…con pagos asociados" (no admin).

### 3.6 `POST /orders/{id}/send-to-kitchen` — `orders.write` + `update`
- Body vacío. Transición a ENVIADO, `sent_at = now`, todos los ítems a EN_PREPARACION (`OrderService.php:366-375`). Response 200 `"Enviado a cocina"`, Order + items.product + table. Error `422 SEND_KITCHEN_ERROR` (p. ej. transición inválida).

### 3.7 `POST /orders/{id}/transition` — `orders.write` + `update`
- Request: `{ "status": "ABIERTO|ENVIADO|EN_PREPARACION|LISTO|ENTREGADO|CERRADO|CANCELADO", "note": "≤ 500" }`. Valida contra `OrderStatus::allowedNext`.
- Response: Order + items.product + table. Error `422 TRANSITION_ERROR` "Transición de pedido inválida: ENVIADO → ABIERTO" (capturado). No acepta `lock_version`.

### 3.8 `POST /orders/{id}/items` — `orders.write` + `update`
- Request: `{ product_id: req exists, variant_id: int|null, quantity: int ≥1 req, observations: ≤500 }` (`OrderOpsController.php:231-236`).
- Response 201 `"Ítem agregado"` (capturado): `{ item: OrderItem + product, order: Order + items.product + table }`.
- Errores: `422 ORDER_LOCKED` (CERRADO/CANCELADO), `422 ADD_ITEM_ERROR` (variante, stock, producto inactivo/ajeno).

### 3.9 `POST /orders/{id}/items/remove` — `orders.write` + `update`
- Request: `{ "item_ids": [int, …] }` (min 1). Repone stock. Response `"Ítems eliminados"`, Order + items.product + table. Error `422 REMOVE_ITEM_ERROR`. No valida estado del pedido.

### 3.10 `POST /orders/{id}/items/replace` — `orders.write` + `update`
- Request: `{ order_item_id: int req, product_id: req, variant_id?: int, quantity?: int ≥1, observations?: ≤1000 }`.
- Response `"Ítem reemplazado"`, `{ item, order }`. Errores `422 ORDER_LOCKED`, `INVALID_ITEM`, `INVALID_PRODUCT`, `REPLACE_ITEM_ERROR`.

### 3.11 `POST /orders/{id}/discount` — `orders.write` + `update` + rol ADMIN/SUPERADMIN/GERENTE/ENCARGADO
- Request: `{ discount_type_id: int|null (exists), reason?: ≤255 }`. `null` quita el descuento.
- Response `"Descuento aplicado"`, Order + items.product + table. Errores `403 FORBIDDEN` "No tenés permiso para aplicar descuentos", `422 ORDER_LOCKED`, `422 INVALID_DISCOUNT`.

### 3.12 `POST /orders/{id}/cancel` — `orders.write` + `update`
- Request: `{ reason?: ≤255, hard_delete?: bool }`. Sin `hard_delete`: CANCELADO (no repone stock), response Order `"Pedido anulado"`. Con `hard_delete: true`: elimina reponiendo stock, `data: null`, `"Pedido eliminado"`. Error `422 CANCEL_ERROR`.

### 3.13 `POST /orders/{id}/close` — `orders.write` + `update`
- Body vacío. CERRADO + libera la mesa **sin cerrar la sesión ni registrar pago**. Response `"Pedido cerrado"`. Error `422 CLOSE_ERROR` "El pedido ya está cerrado". Para mesas usar `tables/{id}/pay`.

---

## 4. Cocina

Controlador `KitchenOpsController`. Licencia `kitchen`.

### 4.1 `GET /kitchen/board` — `kitchen.read` (ADMIN, SUPERADMIN, COCINA)
- Query: `sector` (id de sector de la mesa).
- Response 200 (capturado):
```json
{ "success": true, "data": {
  "counts": { "ENVIADO": 1, "EN_PREPARACION": 0, "LISTO": 0 },
  "orders": [ {
    "id": 1, "number": "ORD-2026-0001", "status": "ENVIADO", "sent_at": "2026-12-10T09:23:27-03:00",
    "table": "1", "place": "Mesa 1", "sector": "Salón", "waiter": "Mozo Demo", "observations": null, "items_count": 3,
    "items": [ { "id": 1, "name": "Pizza", "quantity": 1, "status": "EN_PREPARACION", "observations": "sin aceitunas",
                 "modifiers": [ { "id": 1, "name": "Muzzarella", "price_modifier": "0.00" } ] } ],
    "updated_at": "2026-12-10T09:23:27-03:00"
  } ],
  "server_time": "2026-12-10T09:23:27-03:00"
} }
```
- `place` = nombre de mesa, ítem de sub-sector, `customer_name` o "Barra". `name` del ítem es el nombre del producto (la variante viene en `modifiers`). Sin paginación ni filtro incremental.

### 4.2 `POST /kitchen/items/{itemId}/status` — `kitchen.write`
- Request: `{ "status": "EN_PREPARACION|LISTO|ENTREGADO" }`.
- Response 200 (capturado): `{ item: OrderItem + product, order: Order }`. Efectos: ver BUSINESS_RULES 4.4 (capturado: un ítem LISTO de tres → pedido sigue ENVIADO).
- Errores: `404` "Ítem no encontrado", `422 VALIDATION_ERROR`. Una transición inválida de pedido derivada no está capturada en `try` → 500 `SERVER_ERROR` (A verificar caso real).
- No dispara push "pedido listo".

---

## 5. Caja

Controlador `CashOpsController` + `TableOpsController@pay`. Licencia `cash` (salvo `tables/{id}/pay`: licencia `tables`).

### 5.1 `GET /cash/registers` — `cash.read`
- Query: `all=1` incluye inactivas. Response (capturado): `[ { "id": 1, "name": "Caja 1", "is_active": true } ]`.
- ABM: `POST /cash/registers` `{name req, is_active?}` → 201 `"Caja creada"`; `PUT/PATCH /cash/registers/{id}` → `"Caja actualizada"`; `DELETE /cash/registers/{id}` → `422 HAS_OPEN_SESSION` / `422 HAS_SESSIONS`. Permiso `cash.write`.

### 5.2 `POST /cash/registers/{registerId}/open` — `cash.write`
- Request: `{ "initial_amount": number ≥0 req }`.
- Response 201 `"Caja abierta"` (capturado): `{ restaurant_id, cash_register_id, user_id, initial_amount: "5000.00", status: "ABIERTA", opened_at, updated_at, created_at, id }`.
- Errores: `404`, `422 OPEN_CASH_ERROR` "Ya existe una sesión de caja abierta" (capturado).

### 5.3 `GET /cash/session` — `cash.read`
- Response (capturado): sesión ABIERTA más reciente del local con `cash_register {id,name}` y `user {id,name}`, o `data: null`.

### 5.4 `GET /cash/summary` — `cash.read`
- Query: `session_id` opcional.
- Response (capturado):
```json
{ "success": true, "data": {
  "session": { "id": 1, "initial_amount": "5000.00", "status": "ABIERTA", "opened_at": "…Z", "cash_register": { "id": 1, "name": "Caja 1" }, "user": { "id": 4, "name": "Cajero Demo" }, "…": "…" },
  "sales_total": 17000, "payments_count": 2, "expected_amount": 21700,
  "payment_breakdown": { "EFECTIVO": 17000 },
  "open_sessions": [ { "id": 1, "status": "ABIERTA", "register": "Caja 1", "cash_register_id": 1, "user": "Cajero Demo", "initial_amount": 5000, "opened_at": "2026-12-10T09:32:25-03:00" } ]
} }
```
- Sin sesión: `{ session: null, sales_total: 0, payments_count: 0, expected_amount: 0, open_sessions: [] }` (sin `payment_breakdown`). Con sesión sin pagos, `payment_breakdown` es `[]`.

### 5.5 `POST /cash/movements` / `DELETE /cash/movements/{id}` — `cash.write`
- Request: `{ type: "INGRESO|EGRESO" req, amount: number ≥0.01 req, description: string req ≤255, reference?: ≤255, session_id?: int }`.
- Response 201 `"Movimiento registrado"` (capturado): `{ restaurant_id, cash_register_session_id, user_id, type, amount: "300.00", description, reference, created_at, updated_at, id }`.
- Errores: `422 NO_OPEN_SESSION`, `422 CASH_MOVEMENT_ERROR`. Borrar: `403 FORBIDDEN` según `can_delete`, `"Movimiento eliminado"`.

### 5.6 `POST /tables/{id}/pay` — `cash.write` + `TablePolicy::update`

> **Conurbania @ `04b29a92`**: la ruta es `permission:tables.pay` + `idempotent` (`ApiRouter.php:105`); `tables.pay` = `TablePolicy::UPDATE_ROLES` (SUPERADMIN, ADMIN, GERENTE, ENCARGADO, MOZO, CAJERO, SUPERVISOR; `Capabilities.php:54`, `TablePolicy.php:17`), así que **MOZO puede cobrar**. `payments.*.payment_method` se valida con `Rule::in(PaymentMethodConfiguration::types())` = `EFECTIVO|DEBITO|CREDITO|TRANSFERENCIA|QR|MERCADOPAGO` (`TableOpsController.php:596-601`); un valor fuera de la lista da `422 VALIDATION_ERROR` (no error de base) y **`MIXTO` ya no se acepta**. Mandar `Idempotency-Key`; un reintento con la misma clave tras éxito devuelve la misma respuesta con `Idempotent-Replayed: true` en vez de "No hay pedidos activos". Mesa y pedidos con `lockForUpdate` (`TableService.php:223, 237`). Siguen descartándose `operation_number`/`notes` y el pago se guarda por el monto entregado. Para cobrar en partes, usar `orders/{id}/payments` (§11.2).
- Request (`TableOpsController.php:516-521`):
```json
{ "payments": [ { "payment_method": "EFECTIVO", "amount": 10000 }, { "payment_method": "DEBITO", "amount": 6500 } ],
  "discount_type_id": null }
```
  `payment_method` = `type` de `payment-method-configurations/active` (EFECTIVO|DEBITO|CREDITO|TRANSFERENCIA|QR|MIXTO). `operation_number`/`notes` **se ignoran**.
- Response 200 `"Mesa cobrada"` (capturado): `{ "success": true, "message": "Mesa cerrada y pago procesado exitosamente. Cambio: $500.00", "session_id": 1, "change": 500 }` (nota: `data.success` duplicado dentro de `data`).
- Errores (capturados, todos `422 PAY_ERROR`): "No hay una caja abierta. Abrí una sesión de caja antes de cobrar la mesa."; "El total pagado ($1) es menor al total a pagar ($16500). Faltan $16,499.00"; "No hay pedidos activos para cerrar" (reintento tras cobro exitoso). `403 FORBIDDEN` para MOZO (capturado).
- Sin idempotencia ni lock (AUDIT L5, L9).

> **Conurbania @ `04b29a92`**: `POST /cash/movements` acepta además `payment_method` (opcional, mismos tipos que el cobro; `CashOpsController.php:391-398`); sin él, el movimiento cuenta como EFECTIVO en el esperado (`CashRegisterService.php:100-104`). `expected_amount` = esperado **solo de efectivo** (`CashOpsController.php:228`, `CashRegisterService::calculateExpectedAmount`).

### 5.7 `POST /cash/session/close` — `cash.write`
- Request: `{ final_amount: number ≥0 req, notes?: ≤500, session_id?: int }`.
- Response 200 `"Caja cerrada"` (capturado): sesión con `final_amount: "20000.00"`, `expected_amount: "21700.00"`, `difference: "-1700.00"`, `status: "CERRADA"`, `closed_at`, `notes`, más `payment_breakdown`.
- Errores: `422 NO_OPEN_SESSION`, `422 CLOSE_CASH_ERROR` "La sesión ya está cerrada".

### 5.8 Historial
- `GET /cash/sessions` — últimas 40: `[ { id, status, register, user, initial_amount, final_amount, opened_at, closed_at } ]` (floats, fechas `-03:00`).
- `GET /cash/sessions/{sessionId}` (capturado): `{ session: Session + cash_register + user + payments[+order.table] + cash_movements[+user], sales_total, ingresos, egresos, expected_amount, payment_breakdown, payments: [{id, amount, payment_method, order_number, table, created_at}], movements: [{id, type, amount, description, reference, user_id, can_delete, created_at}], sales_detail: [{id, number, total, customer_name, table, user, created_at, items: [{id, product, product_id, quantity, unit_price, subtotal, has_stock}]}] }`.

### 5.9 Medios de cobro
| Ruta | Permiso | Notas |
|---|---|---|
| `GET /payment-method-configurations/active` | `payment-methods.read` | Capturado sin configuración: `[ { restaurant_id, type: "EFECTIVO", label: "Efectivo", is_active: true, sort_order: 0, qr_image_url: null }, … DEBITO, CREDITO, TRANSFERENCIA ]` **sin `id`**. Con configuración: filas guardadas activas (`alias, cvu, cbu, account_holder, cuit, instructions, qr_image_url`…). |
| `GET /payment-method-configurations` | `payment-methods.write` | Todas. |
| `POST /payment-method-configurations` | `payment-methods.write` | `type` req ∈ EFECTIVO/DEBITO/CREDITO/TRANSFERENCIA/QR (upsert por tipo), `label, is_active, sort_order, alias, cvu (≤30), cbu (≤30), account_holder, cuit (≤15), instructions (≤1000), remove_qr_image`. 201. |
| `PUT/PATCH …/{id}` | idem | Tipo bloqueado. |
| `DELETE …/{id}` | idem | Desactiva, no borra. |
| `POST …/{id}/qr-image` | idem | multipart `qr_image` jpeg/png/jpg/webp ≤2 MB. |

---

## 6. Productos, catálogo y stock

### 6.1 `GET /products` — `products.read` + `ProductPolicy::viewAny`
- Query: `type` (PRODUCT|INSUMO), `category_id`, `is_active`, `search` (nombre/descripción), `page`, `per_page`.
- Response paginada (capturado): filas crudas + `variants`:
```json
{ "id": 1, "restaurant_id": 1, "category_id": 1, "type": "PRODUCT", "name": "Pizza", "description": "…", "price": "1000.00",
  "cost_price": null, "unit": null, "serving_size": null, "unit_cost": null, "supplier_id": null, "image": null,
  "has_stock": 0, "stock_minimum": 0, "is_active": 1, "created_at": "2026-12-10 09:32:23", "updated_at": "…",
  "variants": [ { "id": 1, "name": "Muzzarella", "price": 9000 } ] }
```
  Sin extras, sin stock actual, sin nombre de categoría.
- `GET /products/{id}`: misma fila. `POST /products` (`products.write` + policy): `StoreProductRequest` — `type` req PRODUCT|INSUMO; `category_id` req si PRODUCT; `name` req; `description`; `price` req si PRODUCT; `cost_price` ≥0.01; `image` (string URL ≤500); `has_stock`; `stock_minimum`; `is_active`; `unit` req si INSUMO; `unit_cost`; `supplier_id`. `PUT/PATCH` parcial; `DELETE` → `409 CONFLICT` si tiene ítems de pedido.

### 6.2 Categorías y catálogo
| Ruta | Permiso | Response |
|---|---|---|
| `GET /categories` | `products.read` | `[ { id, name } ]` activas (capturado). |
| `GET/POST /catalog/categories`, `PUT/PATCH/DELETE /catalog/categories/{id}` | `catalog.read/write` | `name, description, display_order (0..9999), is_active`. |
| `GET/POST /catalog/sectors`, `PUT/PATCH/DELETE /catalog/sectors/{id}` | idem (licencia `tables`) | `name, description, is_active` (crea `type=SECTOR`). |
| `GET/POST /catalog/discounts`, `PUT/PATCH/DELETE /catalog/discounts/{id}` | idem | `name, percentage (0..100), description, is_active`. **Para elegir descuento al cobrar, MOZO/CAJERO no tienen `catalog.read`**: A verificar cómo la app actual lista descuentos para esos roles. |

### 6.3 Stock (licencia `stock`)
| Ruta | Permiso | Request | Response |
|---|---|---|---|
| `GET /stock` | `stock.read` | `type` (PRODUCT/INSUMO), `search` | Máx. 200 (capturado): `[ { id, name, type, current_stock: 7, stock_minimum: 2, is_low_stock: false, unit } ]`. MOZO ve solo productos salvo `type=INSUMO`. |
| `GET /stock/movements` | `stock.read` | `product_id`, `date_from`, `date_to` | Últimos 100: `{ id, type, quantity, previous_stock, new_stock, reason, … }`. |
| `POST /stock/movements` | `stock.write` | `product_id` req, `type` ENTRADA/SALIDA/AJUSTE req, `quantity` int ≥1 req, `reason`, `reference`, `supplier_id`, `new_supplier_name`, `unit_cost`, `purchase_date`, `invoice_number` | 201 `"Movimiento registrado"` (capturado): `{ …, previous_stock: 7, new_stock: 12, reference: "mobile", product: {id,name}, user: {id,name}, purchase: null }`. Errores `422` por reglas de mozo, `403` producto ajeno, stock insuficiente en SALIDA. |
| `GET/POST /stock/mozo-insumos` | `stock_mozo.create` o `stock.write` | POST `{ product_id, quantity, reason? }` | Ingreso de insumo (ENTRADA, `reference: mobile_mozo_insumo`). |
| `GET /stock/suppliers` | `stock.read` | — | Proveedores del local. |
| `GET /stock/reset` | `stock.reset` | — | Preview + `confirmation: "PUESTA A PUNTO"` + `history` (5). |
| `POST /stock/reset` | `stock.reset` | `{ counts?: [{product_id, quantity 0..1e8}], notes?, confirmation: "PUESTA A PUNTO" }` | 201 `{ id, created_at, user, orders_cancelled, orders_cancelled_total, sessions_closed, tables_freed, products_adjusted, notes }`; `422 CONFIRMATION_REQUIRED`, `422 STOCK_RESET_ERROR`. |

---

## 7. Reportes, dashboard, usuarios, administración

| Ruta | Permiso | Request | Response (derivado salvo indicación) |
|---|---|---|---|
| `GET /dashboard` | `dashboard.read` | — | Capturado (MOZO): `{ role, operational: { mesas_libres, mesas_ocupadas, total_tables, pedidos_pendientes, ventas_sesion, tiene_sesion_abierta, low_stock_products }, management: null, insights: null }`. ADMIN/SUPERADMIN/GERENTE: `management` (incluye `recent_stock_movements`) e `insights`. |
| `GET /reports/sales` | `reports.read` | `date_from`, `date_to` (default últimos 30 días) | `{ date_from, date_to, total_sales, total_orders, sales_by_day: [{day,total,count}], sales_by_method: [{payment_method,total}] }` (pedidos CERRADO). |
| `GET /reports/products` | idem | idem | `{ date_from, date_to, top_products: [{id,name,total_quantity,total_revenue}] }` (top 20). |
| `GET /reports/staff` | idem | idem | `{ …, sales_by_staff: [{id,name,total_orders,total_sales}] }`. |
| `GET /reports/sales/export`, `/sales/export-pdf`, `/products/export`, `/staff/export` | idem | idem | Archivo binario (xlsx/pdf). Descargar con `expo-file-system` + token. |
| `GET /users` | `users.read` + rol ADMIN/GERENTE/SUPERADMIN | `page`, `per_page` | Paginado. Oculta SUPERADMIN según actor. |
| `GET /users/{id}`, `POST /users`, `PUT/PATCH /users/{id}`, `DELETE /users/{id}`, `POST /users/{id}/reset-password` | `users.read/write` + rol | Store: `name, username (único), email?, password (min 8), role ∈ asignables por actor, is_active` | — |
| `GET /permissions/modules`, `GET /permissions/users/{id}/matrix`, `POST /permissions/user`, `POST /permissions/role` | `users.read/write` | `permissions: {clave: bool}` | **Matriz web; no cambia la API** (AUDIT L2). |
| `GET /notifications` | `auth.me` | — | Últimas 30: `[ { id (uuid), type, data, read_at, created_at } ]`. |
| `POST /notifications/{id}/read`, `POST /notifications/read-all` | `auth.me` | — | `"Leída"` / `"Todas leídas"`. |
| `POST /devices` | `devices.write` | `{ token req ≤512, platform: ios|android|web req, app_version? }` | 201 `{ id, platform }` `"Dispositivo registrado"`. Upsert por token. |
| `DELETE /devices` | idem | `{ token }` | `{ deleted: true }`. |
| `POST /devices/test-push` | idem + rol ADMIN/SUPERADMIN/GERENTE | `{ title ≤120, body ≤500 }` | `{ queued: n }`; `422 NO_DEVICES`. |
| `GET/POST /clients`, `GET/PUT/PATCH/DELETE /clients/{id}` | `clients.read/write` | `name req, phone, email, notes` | Paginado en index. |
| `GET/POST /events`, `PUT/PATCH/DELETE /events/{id}` | `events.read/write` | `name, description, date, time, expected_attendance, status ∈ PROGRAMADO/EN_CURSO/FINALIZADO/CANCELADO` | — |
| `GET/POST /recurring-activities`, `…/{id}` | `events.read/write` | `name, description, day_of_week ∈ MONDAY…SUNDAY, start_time, end_time, expected_attendance, start_date, end_date, is_active` | — |
| `GET/POST /fixed-expenses`, `…/{id}` | `expenses.read/write` | `name, description, type GASTO/INGRESO, category, amount, frequency MENSUAL/QUINCENAL/SEMANAL/DIARIO/ANUAL, due_day 1..31, start_date, end_date, is_active` | — |

## 8. Comunidad (licencia `workshops`)

| Ruta | Permiso |
|---|---|
| `GET /agenda` | `agenda.read` |
| `GET /workshops`, `GET /workshops/{id}` | `workshops.read` |
| `GET/POST /workshops/{id}/sessions/{session}/attendance` | `workshops.attendance` |

## 9. Rutas fuera de la API JWT (no usar desde la app)

- `GET /api/user` (Sanctum) y `/api/v1/tables|orders|products` (Sanctum, `routes/api.php:45-84`): sin emisión de tokens Sanctum; responden `401 UNAUTHENTICATED` (capturado para `/api/user`).
- Rutas web JSON con sesión/CSRF (`kitchen/board.json`, `api/notifications/ready-orders`, `api/orders/{order}/print-comanda-data`, `orders/quick/api*`): requieren cookie de sesión web; no son consumibles con JWT.

## 10. Discrepancias con `docs/openapi.yaml`

- Cubre 34 de 86 URIs JWT; faltan 52 (lista en AUDIT L17).
- Documenta `v1/*` (Sanctum) como vigentes.
- No documenta el throttle global por IP ni el formato real de 429.
- Propuesta: regenerar el OpenAPI desde `ApiRouter` + este documento y validarlo en CI con tests de contrato (IMPLEMENTATION_PLAN, B12).

---

## 11. Rutas propias de Conurbania (`origin/Conurbania` @ `04b29a92`)

Todas con `jwt.auth`, `module.license`, `throttle:jwt-api` (`ApiRouter.php:45`). Respuestas **derivadas del código** (no capturadas). Ver CLIENTS §2.

### 11.1 Venta rápida (sin mesa)
- `GET /quick-orders` — `orders.read` (`ApiRouter.php:76`). Response: `{ caja_abierta: {id} | null, pedidos: [ { id, number, customer_name, status, total (float), items_count, created_at (ISO -03:00) } ] }` — pedidos sin mesa ni sub-sector, no cerrados (`QuickSaleOpsController.php:22-56`).
- `POST /quick-orders` — `orders.write` + `cash.write` + `idempotent` (`ApiRouter.php:77`). Request (`QuickSaleOpsController.php:65-78`): `{ cash_register_session_id?, customer_name (req, 2..255), items: [ { product_id, variant_id?, quantity 1..999, observations? ≤500 } ] (min 1), payments: [ { payment_method ∈ EFECTIVO|DEBITO|CREDITO|TRANSFERENCIA|QR|MIXTO|MERCADOPAGO, amount ≥0.01, operation_number? ≤255, notes? ≤500 } ] (min 1) }`. Response 201 `"Venta rápida registrada."`: `{ order_id, number, total, total_paid, change }` (`QuickSaleOpsController.php:101-107`). Errores: `422 NO_OPEN_CASH`, `422 QUICK_SALE_ERROR`, `422 STOCK_INSUFICIENTE` (`QuickSaleOpsController.php:90-98`). Nota: acá sí se aceptan `MIXTO` y `operation_number`.

### 11.2 Pago parcial de un pedido
- `POST /orders/{id}/payments` — `cash.write` + `idempotent` (`ApiRouter.php:78`). Request (`OrderOpsController.php:257-261`): `{ payment_method ∈ types() (incl. MERCADOPAGO), amount ≥0.01, reference? ≤255 }`. En transacción con `lockForUpdate` del pedido y de la sesión de caja; rechaza montos mayores al pendiente; cuando lo pagado ≥ total, pasa el pedido a CERRADO (`OrderOpsController.php:264-301`). **No libera la mesa ni cierra la sesión de mesa** (A verificar flujo de mesa con pagos parciales; usar `tables/{id}/pay` para cerrar mesa). Response 200 `"Pago registrado"`: `{ order_id, status, total, paid }`. Errores `404 NOT_FOUND`, `422 PAY_ERROR` ("El pedido ya está cerrado o cancelado.", "Abrí la caja antes de cobrar.", "El monto excede el pendiente del pedido ($X).").

### 11.3 Impresión (`PrintBridge`, tabla `print_jobs`)
| Ruta | Permiso | Response |
|---|---|---|
| `POST /orders/{id}/print/kitchen` (`ApiRouter.php:67`) | `orders.read` | 202 `{ job_id }` "Comanda enviada a imprimir" (`PrintOpsController.php:21-31`) |
| `POST /orders/{orderId}/items/{itemId}/print/ticket` (68) | `orders.read` | 202 `{ job_id }` "Ticket enviado a imprimir" (`PrintOpsController.php:34-48`) |
| `POST /tables/{id}/print/cuenta` (69) | `tables.read` | 202 `{ job_id }` "Cuenta enviada a imprimir" (`PrintOpsController.php:51-61`) |
Errores `404 NOT_FOUND`. 202 = encolado, no impreso (A verificar si hay endpoint de estado del job: no existe en `ApiRouter`).

### 11.4 Mesa: cuenta y cierre
- `GET /tables/{id}/cuenta` — `tables.read` + `TablePolicy::view` (`ApiRouter.php:104`, `TableOpsController.php:547-580`): `{ table: {id, number, sector}, items: [ {product_id, product_name, quantity, unit_price, subtotal} ], subtotal, discount, total, payments: [ {payment_method, amount} ] }` (floats). Reemplaza al `receipt` pesado de `GET tables/{id}` para la pantalla de cobro.
- `GET /tables/{id}/cierre` — idem (`ApiRouter.php:103`, `TableOpsController.php:513-544`): `{ table: {id, number}, orders: [ {id, number, total, items_count, closed_at} ] (últimos 10 CERRADO), total }`.

### 11.5 Productos y stock
| Ruta | Permiso | Línea |
|---|---|---|
| `GET /products/bulk-pricing`, `PUT /products/bulk-pricing` | `products.read` / `products.write` | 49-50 |
| `POST /products/{id}/duplicate` | `products.write` | 54 |
| `POST /products/{id}/variants`, `DELETE /products/{id}/variants/{modifier}` | `products.write` | 55-56 |
| `POST /products/{id}/ingredients`, `DELETE /products/{id}/ingredients/{ingredient}` | `products.write` | 57-58 |
| `GET /stock/conteo` → `{ rows: [...] }`; `POST /stock/conteo` `{ contados?: {product_id: int 0..1e8}, nota? ≤255 }` → `{ ajustados }` | `stock.write` (+ `idempotent` en POST) | 154-155 (`StockOpsController.php:141-170`) |
| `GET /reports/orders/export` | `reports.read` | 166 |
Request/response de `ProductExtrasOpsController`: **A verificar** (no relevado en detalle).

### 11.6 Contactos y formularios (licencia `contacts`, api `['contacts','forms']`)
- `GET/POST /contacts`, `GET/PUT/PATCH/DELETE /contacts/{id}` — `contacts.read/write/update/delete` (`ApiRouter.php:98-102`). Store: `name` req ≤255, `kind` ∈ `Contact::KINDS`, `alias`, `email`, `phone` ≤40, `document` ≤30, `birth_date`, `notes` ≤5000 (`ContactOpsController.php:101-108`).
- `GET /forms` (filtro `estado`), `GET /forms/{id}`, `POST /forms` (`name`, `target` ∈ `FormSource::TARGETS`, `sheet_url` URL de planilla), `POST /forms/{id}/sync` (throttle 20/min), `DELETE /forms/{id}` — `contacts.*` (`ApiRouter.php:193-197`, `FormsOpsController.php:43, 67-69`).

### 11.7 Radio (panel del operador)
Permiso `radio.panel` (`Capabilities.php:95`, vía `PermissionService`). **Sin chequeo de licencia en API** (módulo `radio` con `api: []`, CLIENTS §2.2).
- `GET /radio/mi-agenda` (`ApiRouter.php:172`, `RadioOpsController.php:19-32`): `{ operador: {id, name} | null, emisiones: [...], disponibilidad: [...], programas: [...] }` (forma interna de `RadioPanelService`: **A verificar** campos).
- `GET /radio/avisos` (173): lista de `RadioPanelService::avisos($user)` (A verificar campos).
- `POST /radio/avisos/{id}/leer` (174): `data: null`, `"Aviso leído."`; `404` "Aviso no encontrado" si no es del usuario (`RadioOpsController.php:39-48`).

### 11.8 Talleres (extensiones)
`GET /workshops/{id}/contacts` (`workshops.write`, 180); `GET/POST /workshops/{id}/enrollments`, `PUT/PATCH/DELETE …/{enrollment}`, `POST …/{enrollment}/cancel` (`workshops.read/write`, 181-185); `POST /workshops/{id}/sessions/generate`, `PUT/PATCH /workshops/{id}/sessions/{session}` (`workshops.write`, 186-187); `GET/POST /workshops/{id}/evaluations`, `PUT/PATCH/DELETE …/{evaluation}` (`workshops.read` / `workshops.attendance`, 188-191). Payloads: **A verificar** en `WorkshopOpsController`.
