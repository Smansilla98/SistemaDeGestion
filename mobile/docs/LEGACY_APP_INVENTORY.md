# Inventario de la app vieja (referencia para reconstruir)

> App de `mobile/` en `Conurbania` @ `7785ca4b` antes de la reconstrucción (rama `conurbania-mobile-v2`). El código sigue disponible con `git show 7785ca4b:mobile/<ruta>`. Sirve para verificar paridad: la v2 se mergea a `Conurbania` cuando cubra todo esto.

Tamaño: 12744 líneas en `app/` y 4114 en `src/` (cliente API `src/api/client.ts`: 952 líneas).

| Pantalla (`app/`) | Líneas | Llamadas a `api.*` | Etapa v2 |
|---|---|---|---|
| `app/admin/categories.tsx` | 277 | catalogCategories, createCatalogCategory, deleteCatalogCategory, updateCatalogCategory | E6 |
| `app/admin/clients.tsx` | 279 | clients, createClient, deleteClient, updateClient | E8 |
| `app/admin/discounts.tsx` | 278 | createDiscountType, deleteDiscountType, discountTypes, updateDiscountType | E6 |
| `app/admin/events.tsx` | 333 | deleteEvent, events, storeEvent, updateEvent | E8 |
| `app/admin/expenses.tsx` | 387 | deleteFixedExpense, fixedExpenses, storeFixedExpense, updateFixedExpense | E8 |
| `app/admin/index.tsx` | 214 | — | E8 |
| `app/admin/notifications.tsx` | 247 | markAllNotificationsRead, markNotificationRead, notifications | E7 |
| `app/admin/permissions.tsx` | 274 | permissionModules, updateRolePermissions, updateUserPermissions, userPermissionMatrix, users | E8 |
| `app/admin/recurring.tsx` | 386 | deleteRecurring, recurring, storeRecurring, updateRecurring | E8 |
| `app/admin/reports.tsx` | 365 | cashSessions, reportsProducts, reportsSales, reportsStaff | E7 |
| `app/admin/sectors.tsx` | 261 | catalogSectors, createCatalogSector, deleteCatalogSector, updateCatalogSector | E6 |
| `app/branch.tsx` | 144 | — | E2 |
| `app/cash/[id].tsx` | 281 | cashSessionDetail, deleteCashMovement | E5 |
| `app/contacts/form.tsx` | 168 | contact, deleteContact, saveContact | E-C2 |
| `app/contacts/index.tsx` | 95 | contacts | E-C2 |
| `app/forms/[id].tsx` | 176 | deleteForm, form, syncForm | E-C2 |
| `app/forms/index.tsx` | 154 | forms | E-C2 |
| `app/forms/new.tsx` | 97 | createForm | E-C2 |
| `app/index.tsx` | 17 | — | E2 |
| `app/_layout.tsx` | 148 | — | E2 |
| `app/login.tsx` | 288 | — | E2 |
| `app/order/[id].tsx` | 634 | addOrderItem, applyDiscount, cancelOrder, closeOrder, deleteOrder, discountTypes, order, paymentMethodsActive, payOrder, printKitchen, products, removeOrderItems, replaceOrderItem, sendToKitchen, stock, transitionOrder, updateOrder | E3 |
| `app/products/[id].tsx` | 237 | addVariant, categories, duplicateProduct, product, removeVariant, updateProduct | E6 |
| `app/products/index.tsx` | 176 | deleteProduct, products, updateProduct | E6 |
| `app/products/new.tsx` | 177 | categories, createProduct | E6 |
| `app/products/pricing.tsx` | 158 | bulkPricing, saveBulkPricing | E6 |
| `app/quick-sale.tsx` | 233 | createQuickSale, products, quickOrders | E5 |
| `app/radio/index.tsx` | 190 | radioAgenda, radioAvisos, radioLeerAviso | E-C1 |
| `app/stock/conteo.tsx` | 147 | stockConteo, stockConteoSave | E6 |
| `app/stock/reset.tsx` | 276 | stockReset, stockResetPreview | E6 |
| `app/table/[id].tsx` | 450 | freeTable, occupyTable, printAccount, tableCierre, tableCuenta, tableDetail, tables, transferTable | E3 |
| `app/tables/edit.tsx` | 153 | deleteTable, tableDetail, tablesLayout, updateTable | E3 |
| `app/tables/map.tsx` | 375 | createTable, saveTablesLayout, tablesLayout | E3 |
| `app/tables/reserve.tsx` | 87 | reserveTable | E3 |
| `app/(tabs)/agenda.tsx` | 143 | agenda | E9 / E-C3 |
| `app/(tabs)/caja.tsx` | 578 | cashMovement, cashRegisters, cashSessions, cashSummary, closeCash, openCash, paymentMethodsActive, payTable, tables | E5 |
| `app/(tabs)/cocina.tsx` | 370 | kitchenBoard, kitchenItemStatus | E4 |
| `app/(tabs)/dashboard.tsx` | 480 | dashboard | E7 |
| `app/(tabs)/_layout.tsx` | 159 | — | E2 |
| `app/(tabs)/mesas.tsx` | 345 | freeTable, occupyTable, tables, transferTable | E3 |
| `app/(tabs)/pedidos.tsx` | 184 | orders, sendToKitchen | E3 |
| `app/(tabs)/pedido.tsx` | 345 | createOrder, products, stock, tables | E3 |
| `app/(tabs)/stock.tsx` | 576 | createMozoInsumo, createStockMovement, mozoInsumos, stock, stockMovements, suppliers | E6 |
| `app/(tabs)/talleres.tsx` | 94 | workshops | E9 / E-C3 |
| `app/users/[id].tsx` | 215 | getUser, resetUserPassword, updateUser | E8 |
| `app/users/index.tsx` | 167 | deleteUser, users | E8 |
| `app/users/new.tsx` | 107 | createUser | E8 |
| `app/workshop/attendance.tsx` | 111 | attendance, saveAttendance | E9 / E-C3 |
| `app/workshop/enrollments.tsx` | 226 | cancelWorkshopEnrollment, deleteWorkshopEnrollment, enrollInWorkshop, workshopContacts, workshopEnrollments | E9 / E-C3 |
| `app/workshop/evaluations.tsx` | 221 | deleteWorkshopEvaluation, saveWorkshopEvaluation, workshopEnrollments, workshopEvaluations | E9 / E-C3 |
| `app/workshop/[id].tsx` | 261 | generateWorkshopSessions, updateWorkshopSession, workshop | E9 / E-C3 |

Infra reutilizada como idea (reescrita en v2): refresh single-flight (`src/api/client.ts:44-79`), `useIdempotencyKey` (`src/api/idempotency.ts`), cola offline con fallidos (`src/offline/queue.ts`, pendiente para E9), rutas de push (`src/notifications/rutas.ts`, pendiente para E7), paleta de `src/theme.ts`.

## Paridad de la v2 (2026-12-10)

Todas las pantallas de la tabla tienen equivalente en la v2 (`conurbania-mobile-v2`), con los mismos endpoints:

| App vieja | v2 |
|---|---|
| `admin/categories`, `admin/sectors`, `admin/discounts` | `/catalog` (pestañas categorías, sectores, descuentos) |
| `admin/clients`, `admin/events`, `admin/recurring`, `admin/expenses`, `admin/index` | `/admin/*` (ABM) y `/admin` |
| `admin/notifications` | `/notifications` + campana en el inicio |
| `admin/permissions` | `/users/permissions` (por rol) y `?userId=` (por usuario, con excepciones) |
| `admin/reports` | `/reports` (ventas, productos, personal; link al historial de cajas) |
| `branch`, `login`, `index`, `_layout` | `/select-branch`, `/login`, guards de `app/_layout.tsx` |
| `cash/[id]`, `(tabs)/caja` | `/cash`, `/cash/close`, `/cash/sessions/[id]`, `/cash/pay/[tableId]` |
| `contacts/*`, `forms/*` | `/contacts`, `/contacts/[id]`, `/forms`, `/forms/new`, `/forms/[id]` |
| `order/[id]`, `(tabs)/pedidos`, `(tabs)/pedido` | `/orders`, `/orders/[id]`, `/orders/new` |
| `products/*`, `products/pricing` | `/products`, `/products/[id]`, `/products/pricing` |
| `quick-sale` | `/quick-sale` |
| `radio/index` | `/radio` |
| `stock/conteo`, `stock/reset`, `(tabs)/stock` | `/stock`, `/stock/conteo`, `/stock/reset` |
| `table/[id]` (incl. cierre de mesa), `tables/edit`, `tables/map`, `tables/reserve`, `(tabs)/mesas` | `/tables`, `/tables/[id]` (cuenta, cierre, transferir…), `/tables/[id]/edit`, `/tables/editor`, `/tables/[id]/reserve` |
| `(tabs)/agenda`, `(tabs)/talleres`, `workshop/*` | `/agenda`, `/workshops`, `/workshops/[id]`, `…/enrollments`, `…/evaluations`, `…/attendance/[session]` |
| `(tabs)/cocina`, `(tabs)/dashboard` | `/kitchen`, `/dashboard` |
| `users/*` | `/users`, `/users/[id]` (`new` para alta) |
| Cola offline, rutas de push | `src/services/offline/queue.ts` (con idempotencia y fallidos), `src/features/notifications/routes.ts` |

Diferencias deliberadas: la contraseña temporal sólo la ofrece al superadmin (el backend la rechaza para el resto);
la cola offline sólo encola escrituras idempotentes (la vieja reintentaba cualquier cosa sin clave).
