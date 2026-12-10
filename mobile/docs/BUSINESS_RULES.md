# BUSINESS_RULES — Reglas de negocio reales (rama `main`)

> Todo sale del código Laravel de `main` @ `25083281`. Citas `archivo:línea`. "A verificar" = no confirmado.
> Principio para la app: **el backend es la única fuente de verdad de precios, totales, stock, estados y arqueo**. La app muestra lo que devuelve el servidor y nunca recalcula para persistir (ver §8).

## 1. Roles

Constantes en `app/Models/User.php:21-51`; etiquetas en `User::roleLabels()` (`User.php:170-180`).

| Rol | Etiqueta | Ámbito | Sucursales que puede operar (`app/Support/BranchAccess.php:29-78`) |
|---|---|---|---|
| `SUPERADMIN` | Superadministrador | Plataforma | Todas las activas |
| `ADMIN` | Administrador | Local / grupo | Todas las del grupo (`MULTI_BRANCH_ROLES`, `BranchAccess.php:24`) + membresías |
| `GERENTE` | Gerente | Local | Su local + membresías |
| `CAJERO` | Cajero | Local | idem |
| `MOZO` | Mozo | Local | idem |
| `COCINA` | Cocina | Local | idem |
| `SUPERVISOR` | Supervisor | Local | idem |
| `ENCARGADO` | Encargado | Local | idem |
| `COORDINADOR`, `PROFESOR`, `ALUMNO`, `EMPRENDEDOR`, `ARTISTA`, `MARKETING`, `INVENTARIO` | Comunidad | Por membresía (`organization_memberships`) | Organización de la membresía |

> **Conurbania @ `04b29a92`**: se suman `OPERADOR_RADIO` ("Operador de radio") y `JEFE_OPERADORES` ("Jefe de operadores") (`app/Models/User.php:54-60, 188-189`), roles de comunidad (`User.php:297`). Permisos por defecto en `config/permissions.php:163-173`: OPERADOR_RADIO → `radio.view/create/update/delete`, `radio.panel`, `agenda.view`; JEFE_OPERADORES → lo mismo + `radio.horas`, `radio.pagos`, `radio.cuentas` (módulo `radio`, `config/permissions.php:31`). En la API solo les sirve `radio.panel` (`GET radio/mi-agenda`, `GET radio/avisos`, `POST radio/avisos/{id}/leer`) y `agenda.read`; no operan salón ni caja.

Rol efectivo por request: si la sucursal elegida no es la "home" y el usuario no es SUPERADMIN, el rol es el de la membresía activa en esa organización (`User::useRestaurant`, `User.php:110-126`; `getRoleAttribute`, `User.php:131-134`). El JWT trae un claim `role`, pero **el middleware no lo usa**: relee el usuario de la base en cada request (`app/Http/Middleware/AuthenticateJwt.php:39-45`), así que cambios de rol o desactivación aplican en el request siguiente (usuario inactivo → `401 USER_INVALID`).

## 2. Permisos: tres capas que hay que satisfacer a la vez

Un request JWT pasa, en orden:

1. **Licencia de módulo** del local (`module.license` → `app/Http/Middleware/EnsureLicensedModule.php:113-138`): por prefijo de ruta (`config/sellable_modules.php`). Sin licencia guardada, el módulo usa su `default` (los originales vienen prendidos). SUPERADMIN siempre pasa. Error: `403 MODULE_DISABLED`.
2. **Permiso API por rol** (`permission:<clave>` → `EnsurePermission.php:78-90` con `config/rbac.php`). Basta una de las claves listadas. Error: `403 FORBIDDEN` "No tenés permiso para esta acción".
3. **Policy / chequeo ad hoc** dentro del controlador (`Gate::authorize`, listas de roles hardcodeadas). Error: `403 FORBIDDEN` "No tienes permiso para realizar esta acción" (`app/Exceptions/Handler.php:208-212`).

La web, en cambio, usa `PermissionService::allowed` (override por usuario → ADMIN/SUPERADMIN todo → `role_permissions` en BD → `config/permissions.php` `role_defaults`; `app/Services/PermissionService.php:14-48`) más middlewares `role:` en las rutas. **Los cambios hechos en la matriz de permisos (web o `POST /api/permissions/*`) no impactan la API.**

> **Conurbania @ `04b29a92`**: la capa 2 cambia. `config/rbac.php` y `RbacChecker` no existen; `EnsurePermission` llama a `App\Core\Access\Capabilities::allows` (`app/Http/Middleware/EnsurePermission.php:26`). Reglas en `app/Core/Access/Capabilities.php:41-99`:
> - Claves operativas por lista de roles alineada con las Policies: `orders.write` = SUPERADMIN/ADMIN/ENCARGADO/MOZO (línea 49, igual que `OrderPolicy::create`: GERENTE y CAJERO ya no reciben un permiso que después se rechaza); `tables.read/write/pay` = `TablePolicy::VIEW_ROLES/UPDATE_ROLES` (líneas 51-54); `cash.read/write` y `payment-methods.read` = SUPERADMIN/ADMIN/GERENTE/ENCARGADO/CAJERO/MOZO (`CAJA`, líneas 29, 59-63); `kitchen.*` = SUPERADMIN/ADMIN/COCINA; `catalog.*` solo SUPERADMIN/ADMIN; `reports.read` incluye CAJERO.
> - Claves de comunidad por `PermissionService::allowed` (líneas 82-98): `contacts.*`, `clients.*`, `events.*`, `expenses.*`, `agenda.read`, `radio.view`, `radio.panel`, `workshops.*`. Para estas, **la matriz web sí impacta la API**.
> - SUPERADMIN pasa toda regla por roles (líneas 127-129). Clave desconocida = denegado.
> - `auth/me.permissions` = `Capabilities::keysFor($user)` (`app/Services/JwtAuthService.php:229`): en esta rama es una base confiable para mostrar u ocultar acciones (las Policies de 2.2 siguen aplicándose, pero ya no contradicen el permiso en pedidos y mesas).
> - La tabla 2.1 de abajo describe `main`; no aplica a esta rama.

### 2.1 Permisos API por rol (`config/rbac.php:45-160`)

`*` = todas las claves de `rbac.permissions` (`RbacChecker.php:51-56`).

| Clave | SUPERADMIN | ADMIN | GERENTE | CAJERO | MOZO | COCINA | SUPERVISOR | ENCARGADO |
|---|---|---|---|---|---|---|---|---|
| auth.me, devices.write, dashboard.read | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| products.read | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| products.write | ✓ | ✓ | ✓ | | | | | |
| orders.read | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| orders.write | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | | ✓ |
| clients.read | ✓ | ✓ | ✓ | ✓ | ✓ | | ✓ | ✓ |
| clients.write | ✓ | ✓ | ✓ | ✓ | | | | |
| tables.read | ✓ | ✓ | ✓ | ✓ | ✓ | | ✓ | ✓ |
| tables.write | ✓ | ✓ | ✓ | ✓ | ✓ | | | ✓ |
| kitchen.read / kitchen.write | ✓ | ✓ | | | | ✓ | | |
| cash.read | ✓ | ✓ | ✓ | ✓ | ✓ | | ✓ | ✓ |
| cash.write | ✓ | ✓ | ✓ | ✓ | | | | ✓ |
| payment-methods.read | ✓ | ✓ | ✓ | ✓ | ✓ | | ✓ | ✓ |
| payment-methods.write | ✓ | ✓ | ✓ | | | | | |
| stock.read | ✓ | ✓ | ✓ | ✓ | ✓ | | ✓ | ✓ |
| stock.write | ✓ | ✓ | ✓ | ✓ | ✓ | | | ✓ |
| stock.reset | ✓ | ✓ | ✓ | | | | | ✓ |
| stock_mozo.create | ✓ | ✓ | | | ✓ | | | |
| catalog.read / catalog.write | ✓ | ✓ | | | | | | |
| reports.read | ✓ | ✓ | | ✓ | | | ✓ | ✓ |
| users.read / users.write | ✓ | ✓ | ✓ | | | | | |
| events.read | ✓ | ✓ | ✓ | | | | ✓ | |
| events.write | ✓ | ✓ | ✓ | | | | | |
| expenses.read | ✓ | ✓ | | ✓ | | | | |
| expenses.write | ✓ | ✓ | | | | | | |
| agenda.read, workshops.read, workshops.attendance | ✓ | ✓ | ✓ | | | | | |

Comunidad (`rbac.php:153-159`): COORDINADOR `agenda.read, workshops.read, workshops.attendance, events.read`; PROFESOR `agenda.read, workshops.read, workshops.attendance`; ALUMNO/EMPRENDEDOR/INVENTARIO `agenda.read`; ARTISTA/MARKETING `agenda.read, events.read`. Todos con `auth.me, devices.write`.

### 2.2 Restricciones adicionales de Policies y controladores (la API las aplica además de 2.1)

| Acción API | Regla extra | Fuente | Efecto real |
|---|---|---|---|
| Listar/ver pedidos | `OrderPolicy::viewAny/view`: SUPERADMIN, ADMIN, GERENTE, ENCARGADO, MOZO, COCINA, CAJERO | `app/Policies/OrderPolicy.php` | SUPERVISOR tiene `orders.read` pero recibe 403. |
| Crear pedido | `OrderPolicy::create`: SUPERADMIN, ADMIN, ENCARGADO, MOZO | idem | **GERENTE, CAJERO, COCINA → 403** pese a `orders.write` (capturado: GERENTE 403). |
| Modificar pedido (ítems, estado, enviar, cancelar, cerrar, descuento) | `OrderPolicy::update`: SUPERADMIN/ADMIN/GERENTE/ENCARGADO/MOZO si el pedido no está CERRADO/CANCELADO; COCINA solo si está ENVIADO/EN_PREPARACION/LISTO | idem | CAJERO → 403. |
| Eliminar pedido (`DELETE`) | `OrderPolicy::delete`: SUPERADMIN/ADMIN/GERENTE siempre; MOZO/CAJERO solo ABIERTO/EN_PREPARACION/CANCELADO; más `OrderRestService::delete` exige sin pagos si no es "admin-like" | `OrderPolicy.php`, `OrderRestService.php:236-246` | MOZO y CAJERO pueden borrar pedidos ABIERTO/EN_PREPARACION/CANCELADO sin pagos; **no repone stock** (ver 4.4). |
| Descuento | Además: `canManageOrdersLikeAdmin()` o rol en ADMIN/SUPERADMIN/GERENTE/ENCARGADO | `OrderOpsController.php:292-297` | MOZO → 403. |
| Mesas: ver | `TablePolicy::VIEW_ROLES`: SUPERADMIN, ADMIN, GERENTE, ENCARGADO, MOZO, CAJERO, SUPERVISOR | `app/Policies/TablePolicy.php` | |
| Mesas: ocupar/liberar/transferir/reservar/editar/cobrar | `TablePolicy::update` (mismos roles + SUPERVISOR) | idem | SUPERVISOR pasa la policy pero no tiene `tables.write` → 403 en middleware. |
| Mesas: crear/borrar | `TablePolicy::create/delete`: SUPERADMIN, ADMIN, GERENTE, ENCARGADO | idem | CAJERO/MOZO → 403. |
| Editar plano | Roles hardcodeados SUPERADMIN, ADMIN, GERENTE, MOZO, ENCARGADO | `TableOpsController.php:449-452` | CAJERO → 403. |
| Cobrar mesa | `cash.write` + `TablePolicy::update` | `ApiRouter.php:78`, `TableOpsController.php:514` | **MOZO no puede cobrar** por API (capturado 403). En la web sí (`routes/web.php:163`, sin `role:`). |
| Caja (todas) | Solo `cash.read/write`; **no aplica `CashRegisterPolicy`** | `CashOpsController.php` | ENCARGADO/GERENTE pueden crear/borrar cajas por API (web: solo ADMIN, `routes/web.php:299-305`). |
| Borrar movimiento de caja | ADMIN/SUPERADMIN/GERENTE siempre; el resto solo los propios y con sesión abierta | `CashOpsController.php:458-475` | La respuesta de detalle trae `can_delete` por movimiento. |
| Productos: escribir | `ProductPolicy::create/update/delete`: SUPERADMIN, ADMIN, GERENTE | `app/Policies/ProductPolicy.php` | Coincide con `products.write`. |
| Stock: mozos | MOZO solo mueve productos de venta (ENTRADA/SALIDA) e insumos solo ENTRADA | `StockOpsController.php:164-183` | `422` con `errors.product_id`/`errors.type`. |
| Usuarios | Middleware `role:ADMIN,GERENTE,SUPERADMIN` + permisos; roles asignables según actor (`User::getAssignableRoles`) | `ApiRouter.php:173`, `StoreUserRequest.php` | |
| Dashboard | `management` e `insights` solo ADMIN/SUPERADMIN/GERENTE | `DashboardOpsController.php:31` | |

**Regla para la app**: no derivar acciones permitidas solo de `auth/me.permissions`. Mientras no exista el endpoint de capacidades (propuesta B2), usar la matriz efectiva de esta sección (intersección de 2.1 y 2.2) codificada en un único módulo `capabilities.ts`, y tratar cualquier 403 como verdad del servidor.

### 2.3 Matriz efectiva rol × acción operativa (API `main`)

> **Conurbania @ `04b29a92`**: diferencias principales con la matriz de abajo: GERENTE y CAJERO no tienen `orders.write` (antes lo tenían y la policy los rechazaba: el resultado efectivo no cambia); **MOZO, CAJERO y SUPERVISOR pueden cobrar mesa** (`tables.pay`); MOZO tiene `cash.write` (abrir/cerrar caja, movimientos, `orders/{id}/payments`, `quick-orders`); `stock.write` es solo SUPERADMIN/ADMIN/GERENTE/ENCARGADO (`Capabilities.php:33, 67-68`).

| Acción | SUPERADMIN | ADMIN | GERENTE | CAJERO | MOZO | COCINA | SUPERVISOR | ENCARGADO |
|---|---|---|---|---|---|---|---|---|
| Ver salón | ✓ | ✓ | ✓ | ✓ | ✓ | | ✓ | ✓ |
| Ocupar/liberar/transferir mesa | ✓ | ✓ | ✓ | ✓ | ✓ | | | ✓ |
| Crear pedido | ✓ | ✓ | | | ✓ | | | ✓ |
| Agregar/quitar ítems, enviar a cocina, transicionar | ✓ | ✓ | ✓ | | ✓ | (solo ENVIADO/EN_PREP/LISTO) | | ✓ |
| Descuento | ✓ | ✓ | ✓ | | | | | ✓ |
| KDS (ver y cambiar ítems) | ✓ | ✓ | | | | ✓ | | |
| Cobrar mesa | ✓ | ✓ | ✓ | ✓ | | | | ✓ |
| Abrir/cerrar caja, movimientos | ✓ | ✓ | ✓ | ✓ | | | | ✓ |
| Ver caja | ✓ | ✓ | ✓ | ✓ | ✓ | | ✓ | ✓ |
| Stock movimientos | ✓ | ✓ | ✓ | ✓ | ✓ (limitado) | | | ✓ |
| Puesta a punto | ✓ | ✓ | ✓ | | | | | ✓ |
| ABM productos | ✓ | ✓ | ✓ | | | | | |
| Catálogo (categorías/sectores/descuentos) | ✓ | ✓ | | | | | | |
| Reportes | ✓ | ✓ | | ✓ | | | ✓ | ✓ |
| Usuarios | ✓ | ✓ | ✓ | | | | | |

## 3. Mesa y sesión de mesa

### 3.1 Estados

- Mesa: `LIBRE`, `OCUPADA`, `RESERVADA`, `CERRADA` (`app/Models/Table.php:16-22,108-115`).
- Sesión de mesa (`table_sessions`): `ABIERTA`, `CERRADA` (`app/Models/TableSession.php:15-17`). Una sola abierta por mesa (índice único `table_sessions_one_open_per_table`, mencionado en `OrderService.php:196-201`).
- Punteros cacheados en la mesa: `current_session_id`, `current_order_id`. Pueden desincronizarse; el backend tiene auto-reparación en algunos caminos (`OrderService::openTableSession`, `TableService::ensureSessionForClose`).

### 3.2 Transiciones (API)

```text
LIBRE ──occupy / POST orders(table_id, ensure_table_occupied=true)──► OCUPADA (+ sesión ABIERTA)
LIBRE ──reserve──► RESERVADA          (no se guarda la reserva; solo el estado)
OCUPADA ──free (sin pedidos abiertos)──► LIBRE (+ sesión CERRADA)
OCUPADA ──pay (cobro total)──► LIBRE (+ sesión CERRADA, pedidos CERRADO)
OCUPADA(origen) ──transfer──► LIBRE ; LIBRE(destino) ──► OCUPADA (la sesión y pedidos abiertos se mueven)
cualquier ──PUT tables/{id} {status}──► cualquiera   (sin reglas; ver riesgo)
cualquier ──free──► LIBRE si no tiene pedidos abiertos (también saca de RESERVADA)
```

Reglas:
- `occupy` reusa la sesión si la mesa ya está OCUPADA con sesión abierta; si no, abre (o reusa una ABIERTA huérfana con `lockForUpdate`) y marca OCUPADA (`OrderService.php:167-188, 203-228`).
- `free` falla `422 HAS_OPEN_ORDERS` si hay pedidos no CERRADO/CANCELADO en la mesa (`TableOpsController.php:197-204`). Cierra la sesión en transacción.
- `transfer` exige origen OCUPADA (`422 INVALID_SOURCE`) y destino LIBRE (`422 INVALID_TARGET`); mueve la sesión (o crea una si el origen no tenía) y los pedidos abiertos (`TableOpsController.php:247-293`). Sin locks.
- `reserve` exige LIBRE (`422 NOT_AVAILABLE`) y `number_of_guests <= capacity`, `reservation_date >= hoy` (`TableOpsController.php:421-431`).
- `destroy` bloquea con pedido activo (`HAS_ORDER`) o sesión abierta (`HAS_SESSION`).
- Riesgo: `PUT tables/{id}` acepta `status` sin abrir/cerrar sesión (`TableOpsController.php:360,373`). La app **no** debe usarlo para cambiar estado.
- `CERRADA` no tiene flujo propio en la API; solo se setea por `PUT` (A verificar uso real en la web).

## 4. Pedido

### 4.1 Estados y transiciones permitidas (`app/Enums/OrderStatus.php:31-41`)

| Desde \ Hacia | ENVIADO | EN_PREPARACION | LISTO | ENTREGADO | CERRADO | CANCELADO |
|---|---|---|---|---|---|---|
| ABIERTO | ✓ | | | ✓ | ✓ | ✓ |
| ENVIADO | | ✓ | ✓ | ✓ | | ✓ |
| EN_PREPARACION | ✓ | | ✓ | ✓ | | ✓ |
| LISTO | | ✓ | | ✓ | | ✓ |
| ENTREGADO | | | | | ✓ | ✓ |
| CERRADO / CANCELADO | finales | | | | | |

- `transitionTo` a sí mismo es no-op; inválida → `InvalidOrderTransition` → API `422 TRANSITION_ERROR` con texto "Transición de pedido inválida: X → Y" (capturado).
- Cada transición registra `order_status_changes` con usuario y motivo (`app/Models/Order.php:172-201`).
- `allowsEditing()` = ABIERTO, ENVIADO, EN_PREPARACION (`OrderStatus.php:53-56`), pero **la API no lo usa**: permite agregar ítems hasta antes de CERRADO/CANCELADO (`OrderOpsController.php:227-229`). La app debe aplicar `allowsEditing` en la UI.
- Tablero de cocina: ENVIADO, EN_PREPARACION, LISTO (`OrderStatus.php:21-28`).
- `CERRADO` no se alcanza vía `transition` salvo desde ABIERTO o ENTREGADO; el cierre real ocurre por `close` (forzado, sin validar estado de origen salvo que no esté CERRADO, `OrderService.php:448-478`) o por cobro de mesa.

### 4.2 Creación (`POST orders` → `OrderService::createOrder`, `OrderService.php:47-162`)

1. Si viene `idempotency_key` y existe un pedido del local con esa clave → devuelve ese pedido (201, sin marca de replay).
2. Dentro de `Concurrency::retryOnConflict(5)` (transacción, reintento ante 1062/1213/1205, `app/Support/Concurrency.php:14-34`):
   - Número `ORD-AAAA-NNNN` por secuencia por local/año (`SequenceGenerator`).
   - Con `table_id`: `lockForUpdate` de la mesa; si `ensure_table_occupied` (default `true`) la ocupa y abre sesión.
   - Con `subsector_item_id`: abre sesión sin mesa en el ítem de sub-sector.
   - Sin mesa ni sub-sector: `customer_name` obligatorio (`StoreOrderRequest.php:45-58`).
   - Estado inicial `ABIERTO`; la mesa queda `OCUPADA` con `current_order_id` = este pedido.
   - Agrega cada ítem (4.3) y recalcula totales.
   - Notifica (DB) a usuarios COCINA y ADMIN del local (`OrderService.php:142-146`).
3. `send_to_kitchen=true` intenta `sendToKitchen` después; si falla, el pedido queda creado igual (`OrderRestService.php:186-192`).
4. Errores de negocio (stock, variante, producto inactivo/de otro local) → `422 CREATE_ERROR` con el mensaje.

### 4.3 Ítems, variantes y extras

- Producto debe ser del mismo local y activo; cantidad ≥ 1 entera (`OrderService.php:237-251`).
- **Variante** (`product_modifiers.kind = VARIANT`): si el producto tiene variantes activas es **obligatoria** (`"Elegí una variante para '<producto>'"`, capturado). Se toma de `variant_id` o, por compatibilidad, de un id de variante dentro de `modifiers[]` (`OrderService.php:327-345`). La variante **reemplaza** el precio: `unit_price = variant.price` (si no, `product.price`) (`OrderService.php:259-261`). Se guarda un `order_item_modifiers` con `price_modifier = 0` para mostrarla en cocina/tickets (`OrderService.php:289-295`). Snapshot de nombre `"Producto · Variante"` (`OrderService.php:273-277`).
- **Extras** (`kind = EXTRA`, activos): suman `price_modifier` por unidad: `subtotal = (unit_price + Σextras) × qty` (`OrderItem::calculateSubtotal`, `app/Models/OrderItem.php:105-121`). **La API no acepta extras** (no valida `modifiers`), solo la web.
- Estado inicial del ítem: `EN_PREPARACION` (aunque el pedido esté ABIERTO) (`OrderService.php:270`). `PENDIENTE` existe pero no se usa al crear.
- Montos: el backend guarda decimal y centavos (`unit_price_cents`, `line_total_cents`) usando `App\Domain\Money\Money`.
- Quitar ítems: repone stock por ítem y audita `item.voided` (`OrderService.php:395-419`).
- Reemplazar: quita + agrega en transacción, conserva cantidad/observaciones si no se mandan (`OrderOpsController.php:440-452`).

### 4.4 Totales, descuentos y cierre

- `Order::calculateTotal`: `subtotal = Σ line_total_cents`, `total = max(0, subtotal − discount)`, persiste decimal y centavos (`app/Models/Order.php:140-170`).
- Descuento de pedido: `DiscountType.percentage` sobre `subtotal`, redondeo a 2 decimales (`app/Models/DiscountType.php:39-42`); `discount_type_id` nulo quita el descuento; reemplaza (no acumula) (`OrderOpsController.php:308-329`). Auditado.
- Descuento al cobrar mesa: adicional, se prorratea por pedido según su subtotal (`TableService.php:244-284`).
- `close` (pedido individual): CERRADO + `closed_at`; con `freeTable` (default en la API) pone la mesa LIBRE y `current_order_id = null` **pero no cierra la sesión de mesa ni registra pago** (`OrderService.php:462-470`). Para mesas usar siempre `tables/{id}/pay`.
- `cancel`: transición a CANCELADO; **no repone stock**. Con `hard_delete=true` elimina el pedido reponiendo stock (`OrderOpsController.php:360-366`, `OrderService.php:424-446`).
- `DELETE orders/{id}`: borra ítems y pedido **sin reponer stock** (`OrderRestService.php:248-249`). Evitar desde la app; usar `cancel` con `hard_delete`.
- `updateItemStatus` (servicio) pasa el pedido a LISTO cuando **todos los ítems están ENTREGADO** y el pedido está EN_PREPARACION (`OrderService.php:386-390`); el controlador API agrega: si todos están LISTO/ENTREGADO y el pedido está EN_PREPARACION o ENVIADO → LISTO; si el pedido está ENVIADO y un ítem pasa a EN_PREPARACION → pedido EN_PREPARACION (`KitchenOpsController.php:95-103`).

### 4.5 Concurrencia

- Lock pesimista: mesa al crear pedido (`OrderService.php:73`), sesión de mesa al abrir (`OrderService.php:208`), stock al mover (`StockService.php:28`).
- Lock optimista `lock_version`: existe en `orders` y en la web (`Order/OrderController.php:497-511`, `StaleOrderException`); **no expuesto por la API** en `main`.
- Sin lock: cobro de mesa, liberar, transferir, cambio de estado de ítem/pedido, apertura/cierre de caja.

## 5. Cocina

- Tablero: pedidos del local en ENVIADO/EN_PREPARACION/LISTO ordenados por `created_at`, filtro opcional por sector de la mesa (`KitchenOpsController.php:24-33`).
- Estados de ítem permitidos en API: `EN_PREPARACION`, `LISTO`, `ENTREGADO` (`KitchenOpsController.php:89-91`).
- Derivación de estado de pedido: ver 4.4.
- Diferencias con la web KDS: la web notifica "pedido listo" (push Expo al mozo del pedido + notificación DB a MOZO/ENCARGADO/ADMIN/CAJERO) y destilda ítems al volver a preparación (`Kitchen/KitchenController.php:178-185, 241-249`). La API no.
- Tiempos: `sent_at` (o `created_at`) para calcular demora; `server_time` en la respuesta para corregir reloj del dispositivo.

## 6. Caja

> **Conurbania @ `04b29a92`**: cambios respecto de lo que sigue:
> - **Medios**: `PaymentMethodConfiguration::types()` = EFECTIVO, DEBITO, CREDITO, TRANSFERENCIA, QR, MERCADOPAGO (`app/Models/PaymentMethodConfiguration.php:57-66`); migración `2026_12_03_000003_add_mercadopago_to_payment_method_enums.php:16` agrega MERCADOPAGO a los enum. `tables/{id}/pay` y `orders/{id}/payments` validan contra esa lista (MIXTO rechazado); `quick-orders` acepta además MIXTO.
> - **Cobro de mesa**: `lockForUpdate` de mesa y pedidos (`TableService.php:223, 237`) + idempotencia por header. El resto del algoritmo es igual (`TableService.php:232-380`), incluido el `Payment` por monto entregado y la imputación a la última caja abierta.
> - **Pago parcial**: `POST orders/{id}/payments` registra un pago ≤ pendiente y cierra el pedido al completarse (`OrderOpsController.php:264-301`). Existe además venta rápida sin mesa (`quick-orders`, `QuickSaleOpsController.php:58-107`).
> - **Esperado por medio**: `CashRegisterService::esperadosPorMedio` (`CashRegisterService.php:84-110`) = cobros por medio ± movimientos de ese medio; EFECTIVO suma el fondo inicial. `expected_amount` = solo el de EFECTIVO. Los movimientos aceptan `payment_method` (sin medio = EFECTIVO).
> - **Arqueo por medio**: `closeSession` acepta `counts` (medio → contado) y `reasons`, exige motivo si un medio no cuadra y guarda filas en `cash_session_counts` (`CashRegisterService.php:45-75, 119-155`). **La API no lo expone**: `POST cash/session/close` solo valida `final_amount`, `notes`, `session_id` (`CashOpsController.php:247-251`), así que desde la app el cierre es solo por efectivo.
> - El vuelto sigue inflando el esperado de efectivo (A verificar con el negocio, propuesta B5).

- Ejemplo real (capturado): apertura con 5000, egreso 300, cobro de mesa 10000 + 7000 en efectivo con total 16500 → `change: 500`, `sales_total: 17000`, `expected_amount: 21700` (= 5000 + 17000 − 300; el vuelto no se descuenta del esperado: **A verificar** con el negocio si el efectivo esperado debería restar el vuelto entregado), cierre con 20000 → `difference: -1700`.
- **Abrir**: por caja (`cash_register_id`), rechaza si esa caja ya tiene sesión ABIERTA (`CashRegisterService.php:18-24`, `422 OPEN_CASH_ERROR` "Ya existe una sesión de caja abierta", capturado). Sin lock ni índice único: dos aperturas simultáneas podrían crear dos sesiones (A verificar índice en BD). Puede haber varias cajas abiertas en el local a la vez.
- **Sesión "actual"** para la API: la ABIERTA más reciente del local (`CashOpsController.php:118-133`), o la indicada por `session_id` en `summary`, `close`, `movements`.
- **Cobros de mesa** se imputan a la sesión ABIERTA más reciente del local, no a la del usuario (`TableService.php:263-266`). Sin caja abierta → `422 PAY_ERROR` "No hay una caja abierta…" (capturado).
- **Monto esperado** (arqueo) = `initial_amount + Σ pagos EFECTIVO + Σ INGRESO − Σ EGRESO` (`CashRegisterService.php:88-106`). Tarjeta/transferencia/QR solo informativos en `payment_breakdown`.
- **Cerrar**: guarda `final_amount`, `expected_amount`, `difference = final − expected`, `notes`, `closed_at`; rechaza si ya estaba cerrada (`CashRegisterService.php:39-63`). Se puede cerrar con mesas abiertas (no hay validación).
- **Movimientos**: `INGRESO`/`EGRESO`, solo en sesión ABIERTA (`CashRegisterService.php:111-128`). Borrado según 2.2.
- **Medios de pago**: `payments.payment_method` es ENUM MySQL `EFECTIVO, DEBITO, CREDITO, TRANSFERENCIA, QR, MIXTO` (`database/migrations/2026_09_05_000001_fix_payments_payment_method_enum.php:31`). La API de cobro valida solo `string`: un valor fuera del enum termina en error de base (mensaje genérico 422). La lista a mostrar sale de `GET payment-method-configurations/active` (si el local no configuró nada, devuelve EFECTIVO, DEBITO, CREDITO, TRANSFERENCIA; `PaymentMethodConfigurationService.php:32-57`). Usar siempre `type` de esa lista como `payment_method`.
- **Cobro de mesa** (`TableService::executeProcessTablePayment`, `TableService.php:229-389`), en una transacción:
  1. Pedidos activos de la sesión actual de la mesa; si no hay → "No hay pedidos activos para cerrar".
  2. Total = Σ subtotal − Σ descuentos − descuento adicional opcional (`discount_type_id`).
  3. Σ pagos ≥ total − 0,01; si no → mensaje "El total pagado ($X) es menor al total a pagar ($Y). Faltan $Z" (capturado).
  4. Vuelto = Σ pagos − total (se devuelve en `change`).
  5. Cierra cada pedido (CERRADO), crea un `Payment` por línea (todos con `order_id` del primer pedido, `table_session_id`, `cash_register_session_id`), cierra la sesión de mesa, mesa LIBRE.
  - Pagos mixtos: varias líneas en `payments[]`. No existe cobro parcial ni "dividir cuenta" en `main`.

## 7. Stock

- Un registro `stocks` por producto/insumo y local; cantidades **enteras** (`app/Models/Stock.php:21`).
- **Plan de consumo por venta** (`StockService::consumptionPlan`, `StockService.php:143-188`):
  - Producto con receta (`ingredients`): descuenta cada insumo `pivot.quantity × qty` (truncado a entero).
  - Sin receta y `has_stock`: descuenta el producto.
  - Variante/extras con insumos propios: suman sus insumos.
  - Sin receta y sin `has_stock`: no descuenta.
- **Cuándo**: al **agregar el ítem** (no al cobrar): se valida (`ensureStockForSale`) y se descuenta (`deductStockForSale`) en la misma transacción (`OrderService.php:257, 309-315`). Falta de stock → `422` "Stock insuficiente para 'X'. Disponible: N, Solicitado: M" (capturado) o, con receta, "Stock insuficiente de 'Insumo'. Disponible: N u, Necesario: M u".
- **Reposición**: al quitar/reemplazar ítems y al `cancel` con `hard_delete` (`restoreStockForSale`). **No** al `cancel` normal ni al `DELETE orders/{id}`.
- Movimientos manuales: `ENTRADA`, `SALIDA`, `AJUSTE` (`StockOpsController.php:146-157`); `SALIDA` valida stock suficiente (`StockService.php:42`). Entrada con proveedor/costo/fecha registra compra.
- **Puesta a punto** (`StockResetService`): previsualiza, exige confirmación literal `PUESTA A PUNTO`, cancela pedidos activos, cierra sesiones, libera mesas y fija conteos (`StockOpsController.php:340-375`). Operación destructiva: en la app debe pedir doble confirmación y rol habilitado.
- Recetas por proporción de vaso (`RecipeService`): la cantidad se precalcula al guardar la receta; la venta descuenta igual que una receta fija (`app/Services/RecipeService.php:11-17`).

## 8. Qué calcula el backend (la app NO debe duplicar para persistir)

| Cálculo | Dónde | Qué hace la app |
|---|---|---|
| Precio unitario (variante vs base) | `OrderService.php:259-261` | Mostrar precio de referencia del catálogo; usar el `unit_price` devuelto. |
| Subtotal de línea con extras | `OrderItem::calculateSubtotal` | Mostrar el devuelto. |
| Subtotal/descuento/total del pedido | `Order::calculateTotal` | Mostrar el devuelto (preferir `*_cents`). |
| Descuento por tipo y prorrateo en cobro | `DiscountType::calculateDiscount`, `TableService.php:244-284` | Puede mostrar una **estimación** marcada como tal; el monto final es el del servidor. |
| Total a cobrar de la mesa, vuelto | `TableService.php:241-261` | Prellenar con `receipt.totalAmount`; el vuelto final es `change` de la respuesta. |
| Esperado de caja y diferencia | `CashRegisterService.php:88-106` | Mostrar `expected_amount`/`difference` del servidor. |
| Disponibilidad de stock y consumo por receta | `StockService` | No bloquear localmente salvo como pista; el 422 manda. |
| Numeración de pedidos | `SequenceGenerator` | Nunca generar números locales. |
| Transiciones válidas | `OrderStatus::allowedNext` | Puede espejar la tabla 4.1 para habilitar botones; el servidor valida. |

Dinero: todos los montos en ARS con 2 decimales; preferir campos `*_cents` (enteros) cuando existan y formatear con `Intl.NumberFormat('es-AR', {style:'currency', currency:'ARS'})`. Nunca usar `float` para sumar montos en la app.
