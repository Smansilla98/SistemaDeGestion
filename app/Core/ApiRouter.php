<?php

declare(strict_types=1);

namespace App\Core;

use App\Http\Controllers\Api\AdminExtrasOpsController;
use App\Http\Controllers\Api\AuthJwtController;
use App\Http\Controllers\Api\CashOpsController;
use App\Http\Controllers\Api\CatalogOpsController;
use App\Http\Controllers\Api\CategoryOpsController;
use App\Http\Controllers\Api\ClientController;
use App\Http\Controllers\Api\CommunityOpsController;
use App\Http\Controllers\Api\ContactOpsController;
use App\Http\Controllers\Api\DashboardOpsController;
use App\Http\Controllers\Api\DeviceController;
use App\Http\Controllers\Api\FormsOpsController;
use App\Http\Controllers\Api\KitchenOpsController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\OrderOpsController;
use App\Http\Controllers\Api\Paridad\AgendaOpsController;
use App\Http\Controllers\Api\Paridad\CampaignOpsController;
use App\Http\Controllers\Api\Paridad\DocumentOpsController;
use App\Http\Controllers\Api\Paridad\FinanceOpsController;
use App\Http\Controllers\Api\Paridad\MessageOpsController;
use App\Http\Controllers\Api\Paridad\OrganizationOpsController;
use App\Http\Controllers\Api\Paridad\WorkshopManageOpsController;
use App\Http\Controllers\Api\PaymentMethodOpsController;
use App\Http\Controllers\Api\PermissionOpsController;
use App\Http\Controllers\Api\PrintOpsController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\ProductExtrasOpsController;
use App\Http\Controllers\Api\QuickSaleOpsController;
use App\Http\Controllers\Api\RadioOpsController;
use App\Http\Controllers\Api\StockOpsController;
use App\Http\Controllers\Api\TableOpsController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\WorkshopOpsController;

/**
 * Tabla central método + path + middleware RBAC para la API JWT.
 *
 * @phpstan-type RouteDef array{methods: list<string>, uri: string, action: array{0: class-string, 1: string}, middleware?: list<string>}
 */
final class ApiRouter
{
    /**
     * @return list<RouteDef>
     */
    public static function sharedRestRoutes(): array
    {
        $jwt = ['jwt.auth', 'module.license', 'throttle:jwt-api', 'api.etag', 'api.format'];

        return [
            ['methods' => ['GET'], 'uri' => 'products', 'action' => [ProductController::class, 'index'], 'middleware' => array_merge($jwt, ['permission:products.read'])],
            ['methods' => ['GET'], 'uri' => 'products/bulk-pricing', 'action' => [ProductExtrasOpsController::class, 'bulkPricingIndex'], 'middleware' => array_merge($jwt, ['permission:products.read'])],
            ['methods' => ['PUT'], 'uri' => 'products/bulk-pricing', 'action' => [ProductExtrasOpsController::class, 'bulkPricingUpdate'], 'middleware' => array_merge($jwt, ['permission:products.write'])],
            ['methods' => ['GET'], 'uri' => 'products/{id}', 'action' => [ProductController::class, 'show'], 'middleware' => array_merge($jwt, ['permission:products.read'])],
            ['methods' => ['POST'], 'uri' => 'products', 'action' => [ProductController::class, 'store'], 'middleware' => array_merge($jwt, ['permission:products.write'])],
            ['methods' => ['PUT', 'PATCH'], 'uri' => 'products/{id}', 'action' => [ProductController::class, 'update'], 'middleware' => array_merge($jwt, ['permission:products.write'])],
            ['methods' => ['POST'], 'uri' => 'products/{id}/duplicate', 'action' => [ProductExtrasOpsController::class, 'duplicate'], 'middleware' => array_merge($jwt, ['permission:products.write'])],
            ['methods' => ['POST'], 'uri' => 'products/{id}/variants', 'action' => [ProductExtrasOpsController::class, 'storeVariant'], 'middleware' => array_merge($jwt, ['permission:products.write'])],
            ['methods' => ['DELETE'], 'uri' => 'products/{id}/variants/{modifier}', 'action' => [ProductExtrasOpsController::class, 'destroyVariant'], 'middleware' => array_merge($jwt, ['permission:products.write'])],
            ['methods' => ['POST'], 'uri' => 'products/{id}/ingredients', 'action' => [ProductExtrasOpsController::class, 'storeIngredient'], 'middleware' => array_merge($jwt, ['permission:products.write'])],
            ['methods' => ['DELETE'], 'uri' => 'products/{id}/ingredients/{ingredient}', 'action' => [ProductExtrasOpsController::class, 'destroyIngredient'], 'middleware' => array_merge($jwt, ['permission:products.write'])],
            ['methods' => ['DELETE'], 'uri' => 'products/{id}', 'action' => [ProductController::class, 'destroy'], 'middleware' => array_merge($jwt, ['permission:products.write'])],

            ['methods' => ['GET'], 'uri' => 'orders', 'action' => [OrderController::class, 'index'], 'middleware' => array_merge($jwt, ['permission:orders.read'])],
            ['methods' => ['GET'], 'uri' => 'orders/{id}', 'action' => [OrderController::class, 'show'], 'middleware' => array_merge($jwt, ['permission:orders.read'])],
            ['methods' => ['POST'], 'uri' => 'orders', 'action' => [OrderController::class, 'store'], 'middleware' => array_merge($jwt, ['permission:orders.write', 'idempotent'])],
            ['methods' => ['PUT', 'PATCH'], 'uri' => 'orders/{id}', 'action' => [OrderController::class, 'update'], 'middleware' => array_merge($jwt, ['permission:orders.write'])],
            ['methods' => ['DELETE'], 'uri' => 'orders/{id}', 'action' => [OrderController::class, 'destroy'], 'middleware' => array_merge($jwt, ['permission:orders.write'])],
            ['methods' => ['POST'], 'uri' => 'orders/{id}/send-to-kitchen', 'action' => [OrderOpsController::class, 'sendToKitchen'], 'middleware' => array_merge($jwt, ['permission:orders.write'])],
            ['methods' => ['POST'], 'uri' => 'orders/{id}/print/kitchen', 'action' => [PrintOpsController::class, 'kitchen'], 'middleware' => array_merge($jwt, ['permission:orders.read'])],
            ['methods' => ['POST'], 'uri' => 'orders/{orderId}/items/{itemId}/print/ticket', 'action' => [PrintOpsController::class, 'ticketItem'], 'middleware' => array_merge($jwt, ['permission:orders.read'])],
            ['methods' => ['POST'], 'uri' => 'tables/{id}/print/cuenta', 'action' => [PrintOpsController::class, 'cuenta'], 'middleware' => array_merge($jwt, ['permission:tables.read'])],
            ['methods' => ['POST'], 'uri' => 'orders/{id}/transition', 'action' => [OrderOpsController::class, 'transition'], 'middleware' => array_merge($jwt, ['permission:orders.write'])],
            ['methods' => ['POST'], 'uri' => 'orders/{id}/items', 'action' => [OrderOpsController::class, 'addItem'], 'middleware' => array_merge($jwt, ['permission:orders.write', 'idempotent'])],
            ['methods' => ['POST'], 'uri' => 'orders/{id}/items/remove', 'action' => [OrderOpsController::class, 'removeItems'], 'middleware' => array_merge($jwt, ['permission:orders.write'])],
            ['methods' => ['POST'], 'uri' => 'orders/{id}/items/replace', 'action' => [OrderOpsController::class, 'replaceItem'], 'middleware' => array_merge($jwt, ['permission:orders.write'])],
            ['methods' => ['POST'], 'uri' => 'orders/{id}/discount', 'action' => [OrderOpsController::class, 'applyDiscount'], 'middleware' => array_merge($jwt, ['permission:orders.write'])],
            ['methods' => ['POST'], 'uri' => 'orders/{id}/cancel', 'action' => [OrderOpsController::class, 'cancel'], 'middleware' => array_merge($jwt, ['permission:orders.write'])],
            ['methods' => ['GET'], 'uri' => 'quick-orders', 'action' => [QuickSaleOpsController::class, 'index'], 'middleware' => array_merge($jwt, ['permission:orders.read'])],
            ['methods' => ['POST'], 'uri' => 'quick-orders', 'action' => [QuickSaleOpsController::class, 'store'], 'middleware' => array_merge($jwt, ['permission:orders.write', 'permission:cash.write', 'idempotent'])],
            ['methods' => ['POST'], 'uri' => 'orders/{id}/payments', 'action' => [OrderOpsController::class, 'pay'], 'middleware' => array_merge($jwt, ['permission:cash.write', 'idempotent'])],
            ['methods' => ['POST'], 'uri' => 'orders/{id}/close', 'action' => [OrderOpsController::class, 'close'], 'middleware' => array_merge($jwt, ['permission:orders.write'])],

            ['methods' => ['GET'], 'uri' => 'clients', 'action' => [ClientController::class, 'index'], 'middleware' => array_merge($jwt, ['permission:clients.read'])],
            ['methods' => ['GET'], 'uri' => 'clients/{id}', 'action' => [ClientController::class, 'show'], 'middleware' => array_merge($jwt, ['permission:clients.read'])],
            ['methods' => ['POST'], 'uri' => 'clients', 'action' => [ClientController::class, 'store'], 'middleware' => array_merge($jwt, ['permission:clients.write'])],
            ['methods' => ['PUT', 'PATCH'], 'uri' => 'clients/{id}', 'action' => [ClientController::class, 'update'], 'middleware' => array_merge($jwt, ['permission:clients.write'])],
            ['methods' => ['DELETE'], 'uri' => 'clients/{id}', 'action' => [ClientController::class, 'destroy'], 'middleware' => array_merge($jwt, ['permission:clients.write'])],

            ['methods' => ['GET'], 'uri' => 'tables', 'action' => [TableOpsController::class, 'index'], 'middleware' => array_merge($jwt, ['permission:tables.read'])],
            ['methods' => ['POST'], 'uri' => 'tables', 'action' => [TableOpsController::class, 'store'], 'middleware' => array_merge($jwt, ['permission:tables.write'])],
            ['methods' => ['GET'], 'uri' => 'tables/layout', 'action' => [TableOpsController::class, 'layout'], 'middleware' => array_merge($jwt, ['permission:tables.read'])],
            ['methods' => ['POST'], 'uri' => 'tables/layout', 'action' => [TableOpsController::class, 'updateLayout'], 'middleware' => array_merge($jwt, ['permission:tables.write'])],
            ['methods' => ['GET'], 'uri' => 'tables/{id}', 'action' => [TableOpsController::class, 'show'], 'middleware' => array_merge($jwt, ['permission:tables.read'])],
            ['methods' => ['PUT', 'PATCH'], 'uri' => 'tables/{id}', 'action' => [TableOpsController::class, 'update'], 'middleware' => array_merge($jwt, ['permission:tables.write'])],
            ['methods' => ['DELETE'], 'uri' => 'tables/{id}', 'action' => [TableOpsController::class, 'destroy'], 'middleware' => array_merge($jwt, ['permission:tables.write'])],
            ['methods' => ['POST'], 'uri' => 'tables/{id}/reserve', 'action' => [TableOpsController::class, 'reserve'], 'middleware' => array_merge($jwt, ['permission:tables.write'])],
            ['methods' => ['POST'], 'uri' => 'tables/{id}/occupy', 'action' => [TableOpsController::class, 'occupy'], 'middleware' => array_merge($jwt, ['permission:tables.write'])],
            ['methods' => ['POST'], 'uri' => 'tables/{id}/free', 'action' => [TableOpsController::class, 'free'], 'middleware' => array_merge($jwt, ['permission:tables.write'])],
            ['methods' => ['POST'], 'uri' => 'tables/{id}/transfer', 'action' => [TableOpsController::class, 'transfer'], 'middleware' => array_merge($jwt, ['permission:tables.write'])],
            ['methods' => ['GET'], 'uri' => 'contacts', 'action' => [ContactOpsController::class, 'index'], 'middleware' => array_merge($jwt, ['permission:contacts.read'])],
            ['methods' => ['POST'], 'uri' => 'contacts', 'action' => [ContactOpsController::class, 'store'], 'middleware' => array_merge($jwt, ['permission:contacts.write'])],
            ['methods' => ['GET'], 'uri' => 'contacts/{id}', 'action' => [ContactOpsController::class, 'show'], 'middleware' => array_merge($jwt, ['permission:contacts.read'])],
            ['methods' => ['PUT', 'PATCH'], 'uri' => 'contacts/{id}', 'action' => [ContactOpsController::class, 'update'], 'middleware' => array_merge($jwt, ['permission:contacts.update'])],
            ['methods' => ['DELETE'], 'uri' => 'contacts/{id}', 'action' => [ContactOpsController::class, 'destroy'], 'middleware' => array_merge($jwt, ['permission:contacts.delete'])],
            ['methods' => ['GET'], 'uri' => 'tables/{id}/cierre', 'action' => [TableOpsController::class, 'cierre'], 'middleware' => array_merge($jwt, ['permission:tables.read'])],
            ['methods' => ['GET'], 'uri' => 'tables/{id}/cuenta', 'action' => [TableOpsController::class, 'cuenta'], 'middleware' => array_merge($jwt, ['permission:tables.read'])],
            ['methods' => ['POST'], 'uri' => 'tables/{id}/pay', 'action' => [TableOpsController::class, 'pay'], 'middleware' => array_merge($jwt, ['permission:tables.pay', 'idempotent'])],

            ['methods' => ['GET'], 'uri' => 'permissions/modules', 'action' => [PermissionOpsController::class, 'modules'], 'middleware' => array_merge($jwt, ['permission:users.read'])],
            ['methods' => ['GET'], 'uri' => 'permissions/users/{id}/matrix', 'action' => [PermissionOpsController::class, 'userMatrix'], 'middleware' => array_merge($jwt, ['permission:users.read'])],
            ['methods' => ['POST'], 'uri' => 'permissions/user', 'action' => [PermissionOpsController::class, 'updateUser'], 'middleware' => array_merge($jwt, ['permission:permissions.write'])],
            ['methods' => ['POST'], 'uri' => 'permissions/role', 'action' => [PermissionOpsController::class, 'updateRole'], 'middleware' => array_merge($jwt, ['permission:permissions.write'])],

            ['methods' => ['GET'], 'uri' => 'kitchen/board', 'action' => [KitchenOpsController::class, 'board'], 'middleware' => array_merge($jwt, ['permission:kitchen.read'])],
            ['methods' => ['POST'], 'uri' => 'kitchen/items/{itemId}/status', 'action' => [KitchenOpsController::class, 'updateItemStatus'], 'middleware' => array_merge($jwt, ['permission:kitchen.write'])],

            ['methods' => ['GET'], 'uri' => 'cash/registers', 'action' => [CashOpsController::class, 'registers'], 'middleware' => array_merge($jwt, ['permission:cash.read'])],
            ['methods' => ['POST'], 'uri' => 'cash/registers', 'action' => [CashOpsController::class, 'storeRegister'], 'middleware' => array_merge($jwt, ['permission:cash.registers'])],
            ['methods' => ['PUT', 'PATCH'], 'uri' => 'cash/registers/{id}', 'action' => [CashOpsController::class, 'updateRegister'], 'middleware' => array_merge($jwt, ['permission:cash.registers'])],
            ['methods' => ['DELETE'], 'uri' => 'cash/registers/{id}', 'action' => [CashOpsController::class, 'destroyRegister'], 'middleware' => array_merge($jwt, ['permission:cash.registers'])],
            ['methods' => ['GET'], 'uri' => 'cash/session', 'action' => [CashOpsController::class, 'currentSession'], 'middleware' => array_merge($jwt, ['permission:cash.read'])],
            ['methods' => ['GET'], 'uri' => 'cash/sessions', 'action' => [CashOpsController::class, 'sessions'], 'middleware' => array_merge($jwt, ['permission:cash.read'])],
            ['methods' => ['GET'], 'uri' => 'cash/sessions/{sessionId}', 'action' => [CashOpsController::class, 'sessionDetail'], 'middleware' => array_merge($jwt, ['permission:cash.read'])],
            ['methods' => ['GET'], 'uri' => 'cash/summary', 'action' => [CashOpsController::class, 'summary'], 'middleware' => array_merge($jwt, ['permission:cash.read'])],
            ['methods' => ['POST'], 'uri' => 'cash/registers/{registerId}/open', 'action' => [CashOpsController::class, 'open'], 'middleware' => array_merge($jwt, ['permission:cash.write', 'idempotent'])],
            ['methods' => ['POST'], 'uri' => 'cash/session/close', 'action' => [CashOpsController::class, 'close'], 'middleware' => array_merge($jwt, ['permission:cash.write', 'idempotent'])],
            ['methods' => ['POST'], 'uri' => 'cash/movements', 'action' => [CashOpsController::class, 'storeMovement'], 'middleware' => array_merge($jwt, ['permission:cash.write', 'idempotent'])],
            ['methods' => ['DELETE'], 'uri' => 'cash/movements/{id}', 'action' => [CashOpsController::class, 'destroyMovement'], 'middleware' => array_merge($jwt, ['permission:cash.write'])],

            ['methods' => ['GET'], 'uri' => 'payment-method-configurations', 'action' => [PaymentMethodOpsController::class, 'index'], 'middleware' => array_merge($jwt, ['permission:payment-methods.write'])],
            ['methods' => ['GET'], 'uri' => 'payment-method-configurations/active', 'action' => [PaymentMethodOpsController::class, 'active'], 'middleware' => array_merge($jwt, ['permission:payment-methods.read'])],
            ['methods' => ['POST'], 'uri' => 'payment-method-configurations', 'action' => [PaymentMethodOpsController::class, 'store'], 'middleware' => array_merge($jwt, ['permission:payment-methods.write'])],
            ['methods' => ['PUT', 'PATCH'], 'uri' => 'payment-method-configurations/{id}', 'action' => [PaymentMethodOpsController::class, 'update'], 'middleware' => array_merge($jwt, ['permission:payment-methods.write'])],
            ['methods' => ['DELETE'], 'uri' => 'payment-method-configurations/{id}', 'action' => [PaymentMethodOpsController::class, 'destroy'], 'middleware' => array_merge($jwt, ['permission:payment-methods.write'])],
            ['methods' => ['POST'], 'uri' => 'payment-method-configurations/{id}/qr-image', 'action' => [PaymentMethodOpsController::class, 'uploadQrImage'], 'middleware' => array_merge($jwt, ['permission:payment-methods.write'])],

            ['methods' => ['GET'], 'uri' => 'dashboard', 'action' => [DashboardOpsController::class, 'show'], 'middleware' => array_merge($jwt, ['permission:dashboard.read'])],

            ['methods' => ['GET'], 'uri' => 'categories', 'action' => [CategoryOpsController::class, 'index'], 'middleware' => array_merge($jwt, ['permission:products.read'])],
            ['methods' => ['GET'], 'uri' => 'catalog/categories', 'action' => [CatalogOpsController::class, 'categories'], 'middleware' => array_merge($jwt, ['permission:catalog.read'])],
            ['methods' => ['POST'], 'uri' => 'catalog/categories', 'action' => [CatalogOpsController::class, 'storeCategory'], 'middleware' => array_merge($jwt, ['permission:catalog.write'])],
            ['methods' => ['PUT', 'PATCH'], 'uri' => 'catalog/categories/{id}', 'action' => [CatalogOpsController::class, 'updateCategory'], 'middleware' => array_merge($jwt, ['permission:catalog.write'])],
            ['methods' => ['DELETE'], 'uri' => 'catalog/categories/{id}', 'action' => [CatalogOpsController::class, 'destroyCategory'], 'middleware' => array_merge($jwt, ['permission:catalog.write'])],
            ['methods' => ['GET'], 'uri' => 'catalog/sectors', 'action' => [CatalogOpsController::class, 'sectors'], 'middleware' => array_merge($jwt, ['permission:catalog.read'])],
            ['methods' => ['POST'], 'uri' => 'catalog/sectors', 'action' => [CatalogOpsController::class, 'storeSector'], 'middleware' => array_merge($jwt, ['permission:catalog.write'])],
            ['methods' => ['PUT', 'PATCH'], 'uri' => 'catalog/sectors/{id}', 'action' => [CatalogOpsController::class, 'updateSector'], 'middleware' => array_merge($jwt, ['permission:catalog.write'])],
            ['methods' => ['DELETE'], 'uri' => 'catalog/sectors/{id}', 'action' => [CatalogOpsController::class, 'destroySector'], 'middleware' => array_merge($jwt, ['permission:catalog.write'])],
            ['methods' => ['GET'], 'uri' => 'catalog/discounts', 'action' => [CatalogOpsController::class, 'discountTypes'], 'middleware' => array_merge($jwt, ['permission:catalog.read,tables.pay'])],
            ['methods' => ['POST'], 'uri' => 'catalog/discounts', 'action' => [CatalogOpsController::class, 'storeDiscountType'], 'middleware' => array_merge($jwt, ['permission:catalog.write'])],
            ['methods' => ['PUT', 'PATCH'], 'uri' => 'catalog/discounts/{id}', 'action' => [CatalogOpsController::class, 'updateDiscountType'], 'middleware' => array_merge($jwt, ['permission:catalog.write'])],
            ['methods' => ['DELETE'], 'uri' => 'catalog/discounts/{id}', 'action' => [CatalogOpsController::class, 'destroyDiscountType'], 'middleware' => array_merge($jwt, ['permission:catalog.write'])],

            ['methods' => ['GET'], 'uri' => 'stock', 'action' => [StockOpsController::class, 'index'], 'middleware' => array_merge($jwt, ['permission:stock.read'])],
            ['methods' => ['GET'], 'uri' => 'stock/movements', 'action' => [StockOpsController::class, 'movements'], 'middleware' => array_merge($jwt, ['permission:stock.read'])],
            ['methods' => ['POST'], 'uri' => 'stock/movements', 'action' => [StockOpsController::class, 'storeMovement'], 'middleware' => array_merge($jwt, ['permission:stock.write', 'idempotent'])],
            ['methods' => ['GET'], 'uri' => 'stock/conteo', 'action' => [StockOpsController::class, 'conteoIndex'], 'middleware' => array_merge($jwt, ['permission:stock.write'])],
            ['methods' => ['POST'], 'uri' => 'stock/conteo', 'action' => [StockOpsController::class, 'conteoStore'], 'middleware' => array_merge($jwt, ['permission:stock.write', 'idempotent'])],
            ['methods' => ['GET'], 'uri' => 'stock/reset', 'action' => [StockOpsController::class, 'resetPreview'], 'middleware' => array_merge($jwt, ['permission:stock.reset'])],
            ['methods' => ['POST'], 'uri' => 'stock/reset', 'action' => [StockOpsController::class, 'reset'], 'middleware' => array_merge($jwt, ['permission:stock.reset', 'idempotent'])],
            ['methods' => ['GET'], 'uri' => 'stock/suppliers', 'action' => [StockOpsController::class, 'suppliers'], 'middleware' => array_merge($jwt, ['permission:stock.read'])],
            ['methods' => ['GET'], 'uri' => 'stock/mozo-insumos', 'action' => [StockOpsController::class, 'mozoInsumos'], 'middleware' => array_merge($jwt, ['permission:stock_mozo.create,stock.write'])],
            ['methods' => ['POST'], 'uri' => 'stock/mozo-insumos', 'action' => [StockOpsController::class, 'storeMozoInsumo'], 'middleware' => array_merge($jwt, ['permission:stock_mozo.create,stock.write', 'idempotent'])],

            ['methods' => ['GET'], 'uri' => 'reports/sales', 'action' => [AdminExtrasOpsController::class, 'reportsSales'], 'middleware' => array_merge($jwt, ['permission:reports.read'])],
            ['methods' => ['GET'], 'uri' => 'reports/products', 'action' => [AdminExtrasOpsController::class, 'reportsProducts'], 'middleware' => array_merge($jwt, ['permission:reports.read'])],
            ['methods' => ['GET'], 'uri' => 'reports/staff', 'action' => [AdminExtrasOpsController::class, 'reportsStaff'], 'middleware' => array_merge($jwt, ['permission:reports.read'])],
            ['methods' => ['GET'], 'uri' => 'reports/sales/export', 'action' => [AdminExtrasOpsController::class, 'exportSalesExcel'], 'middleware' => array_merge($jwt, ['permission:reports.read'])],
            ['methods' => ['GET'], 'uri' => 'reports/orders/export', 'action' => [AdminExtrasOpsController::class, 'exportOrdersExcel'], 'middleware' => array_merge($jwt, ['permission:reports.read'])],
            ['methods' => ['GET'], 'uri' => 'reports/sales/export-pdf', 'action' => [AdminExtrasOpsController::class, 'exportSalesPdf'], 'middleware' => array_merge($jwt, ['permission:reports.read'])],
            ['methods' => ['GET'], 'uri' => 'reports/products/export', 'action' => [AdminExtrasOpsController::class, 'exportProductsExcel'], 'middleware' => array_merge($jwt, ['permission:reports.read'])],
            ['methods' => ['GET'], 'uri' => 'reports/staff/export', 'action' => [AdminExtrasOpsController::class, 'exportStaffExcel'], 'middleware' => array_merge($jwt, ['permission:reports.read'])],
            // Espacio cultural: agenda, talleres y asistencia (módulo «workshops»).
            ['methods' => ['GET'], 'uri' => 'agenda', 'action' => [CommunityOpsController::class, 'agenda'], 'middleware' => array_merge($jwt, ['permission:agenda.read'])],
            ['methods' => ['GET'], 'uri' => 'radio/mi-agenda', 'action' => [RadioOpsController::class, 'agenda'], 'middleware' => array_merge($jwt, ['permission:radio.panel'])],
            ['methods' => ['GET'], 'uri' => 'radio/avisos', 'action' => [RadioOpsController::class, 'avisos'], 'middleware' => array_merge($jwt, ['permission:radio.panel'])],
            ['methods' => ['POST'], 'uri' => 'radio/avisos/{id}/leer', 'action' => [RadioOpsController::class, 'leerAviso'], 'middleware' => array_merge($jwt, ['permission:radio.panel'])],
            ['methods' => ['GET'], 'uri' => 'workshops', 'action' => [CommunityOpsController::class, 'workshops'], 'middleware' => array_merge($jwt, ['permission:workshops.read'])],
            ['methods' => ['GET'], 'uri' => 'workshops/{id}', 'action' => [CommunityOpsController::class, 'workshop'], 'middleware' => array_merge($jwt, ['permission:workshops.read'])],
            ['methods' => ['GET'], 'uri' => 'workshops/{id}/sessions/{session}/attendance', 'action' => [CommunityOpsController::class, 'attendance'], 'middleware' => array_merge($jwt, ['permission:workshops.attendance'])],
            ['methods' => ['POST'], 'uri' => 'workshops/{id}/sessions/{session}/attendance', 'action' => [CommunityOpsController::class, 'storeAttendance'], 'middleware' => array_merge($jwt, ['permission:workshops.attendance'])],
            // Inscripciones, clases y evaluaciones (WorkshopService compartido con la web).
            ['methods' => ['GET'], 'uri' => 'workshops/{id}/contacts', 'action' => [WorkshopOpsController::class, 'contacts'], 'middleware' => array_merge($jwt, ['permission:workshops.write'])],
            ['methods' => ['GET'], 'uri' => 'workshops/{id}/enrollments', 'action' => [WorkshopOpsController::class, 'enrollments'], 'middleware' => array_merge($jwt, ['permission:workshops.read'])],
            ['methods' => ['POST'], 'uri' => 'workshops/{id}/enrollments', 'action' => [WorkshopOpsController::class, 'enroll'], 'middleware' => array_merge($jwt, ['permission:workshops.write'])],
            ['methods' => ['PUT', 'PATCH'], 'uri' => 'workshops/{id}/enrollments/{enrollment}', 'action' => [WorkshopOpsController::class, 'updateEnrollment'], 'middleware' => array_merge($jwt, ['permission:workshops.write'])],
            ['methods' => ['DELETE'], 'uri' => 'workshops/{id}/enrollments/{enrollment}', 'action' => [WorkshopOpsController::class, 'destroyEnrollment'], 'middleware' => array_merge($jwt, ['permission:workshops.write'])],
            ['methods' => ['POST'], 'uri' => 'workshops/{id}/enrollments/{enrollment}/cancel', 'action' => [WorkshopOpsController::class, 'cancelEnrollment'], 'middleware' => array_merge($jwt, ['permission:workshops.write'])],
            ['methods' => ['POST'], 'uri' => 'workshops/{id}/sessions/generate', 'action' => [WorkshopOpsController::class, 'generateSessions'], 'middleware' => array_merge($jwt, ['permission:workshops.write'])],
            ['methods' => ['PUT', 'PATCH'], 'uri' => 'workshops/{id}/sessions/{session}', 'action' => [WorkshopOpsController::class, 'updateSession'], 'middleware' => array_merge($jwt, ['permission:workshops.write'])],
            ['methods' => ['GET'], 'uri' => 'workshops/{id}/evaluations', 'action' => [WorkshopOpsController::class, 'evaluations'], 'middleware' => array_merge($jwt, ['permission:workshops.read'])],
            ['methods' => ['POST'], 'uri' => 'workshops/{id}/evaluations', 'action' => [WorkshopOpsController::class, 'storeEvaluation'], 'middleware' => array_merge($jwt, ['permission:workshops.attendance'])],
            ['methods' => ['PUT', 'PATCH'], 'uri' => 'workshops/{id}/evaluations/{evaluation}', 'action' => [WorkshopOpsController::class, 'updateEvaluation'], 'middleware' => array_merge($jwt, ['permission:workshops.attendance'])],
            ['methods' => ['DELETE'], 'uri' => 'workshops/{id}/evaluations/{evaluation}', 'action' => [WorkshopOpsController::class, 'destroyEvaluation'], 'middleware' => array_merge($jwt, ['permission:workshops.attendance'])],
            // Contactos y formularios (Google Forms vinculados a planilla). Módulo «contacts».
            ['methods' => ['GET'], 'uri' => 'forms', 'action' => [FormsOpsController::class, 'index'], 'middleware' => array_merge($jwt, ['permission:contacts.read'])],
            ['methods' => ['GET'], 'uri' => 'forms/{id}', 'action' => [FormsOpsController::class, 'show'], 'middleware' => array_merge($jwt, ['permission:contacts.read'])],
            ['methods' => ['POST'], 'uri' => 'forms', 'action' => [FormsOpsController::class, 'store'], 'middleware' => array_merge($jwt, ['permission:contacts.write'])],
            ['methods' => ['POST'], 'uri' => 'forms/{id}/sync', 'action' => [FormsOpsController::class, 'sync'], 'middleware' => array_merge($jwt, ['permission:contacts.write', 'throttle:20,1'])],
            ['methods' => ['DELETE'], 'uri' => 'forms/{id}', 'action' => [FormsOpsController::class, 'destroy'], 'middleware' => array_merge($jwt, ['permission:contacts.delete'])],
            ['methods' => ['GET'], 'uri' => 'events', 'action' => [AdminExtrasOpsController::class, 'events'], 'middleware' => array_merge($jwt, ['permission:events.read'])],
            ['methods' => ['POST'], 'uri' => 'events', 'action' => [AdminExtrasOpsController::class, 'storeEvent'], 'middleware' => array_merge($jwt, ['permission:events.write'])],
            ['methods' => ['PUT', 'PATCH'], 'uri' => 'events/{id}', 'action' => [AdminExtrasOpsController::class, 'updateEvent'], 'middleware' => array_merge($jwt, ['permission:events.write'])],
            ['methods' => ['DELETE'], 'uri' => 'events/{id}', 'action' => [AdminExtrasOpsController::class, 'destroyEvent'], 'middleware' => array_merge($jwt, ['permission:events.write'])],
            ['methods' => ['GET'], 'uri' => 'recurring-activities', 'action' => [AdminExtrasOpsController::class, 'recurring'], 'middleware' => array_merge($jwt, ['permission:events.read'])],
            ['methods' => ['POST'], 'uri' => 'recurring-activities', 'action' => [AdminExtrasOpsController::class, 'storeRecurring'], 'middleware' => array_merge($jwt, ['permission:events.write'])],
            ['methods' => ['PUT', 'PATCH'], 'uri' => 'recurring-activities/{id}', 'action' => [AdminExtrasOpsController::class, 'updateRecurring'], 'middleware' => array_merge($jwt, ['permission:events.write'])],
            ['methods' => ['DELETE'], 'uri' => 'recurring-activities/{id}', 'action' => [AdminExtrasOpsController::class, 'destroyRecurring'], 'middleware' => array_merge($jwt, ['permission:events.write'])],
            ['methods' => ['GET'], 'uri' => 'fixed-expenses', 'action' => [AdminExtrasOpsController::class, 'fixedExpenses'], 'middleware' => array_merge($jwt, ['permission:expenses.read'])],
            ['methods' => ['POST'], 'uri' => 'fixed-expenses', 'action' => [AdminExtrasOpsController::class, 'storeFixedExpense'], 'middleware' => array_merge($jwt, ['permission:expenses.write'])],
            ['methods' => ['PUT', 'PATCH'], 'uri' => 'fixed-expenses/{id}', 'action' => [AdminExtrasOpsController::class, 'updateFixedExpense'], 'middleware' => array_merge($jwt, ['permission:expenses.write'])],
            ['methods' => ['DELETE'], 'uri' => 'fixed-expenses/{id}', 'action' => [AdminExtrasOpsController::class, 'destroyFixedExpense'], 'middleware' => array_merge($jwt, ['permission:expenses.write'])],
            ['methods' => ['GET'], 'uri' => 'notifications', 'action' => [AdminExtrasOpsController::class, 'notifications'], 'middleware' => array_merge($jwt, ['permission:auth.me'])],
            ['methods' => ['POST'], 'uri' => 'notifications/{id}/read', 'action' => [AdminExtrasOpsController::class, 'markNotificationRead'], 'middleware' => array_merge($jwt, ['permission:auth.me'])],
            ['methods' => ['POST'], 'uri' => 'notifications/read-all', 'action' => [AdminExtrasOpsController::class, 'markAllNotificationsRead'], 'middleware' => array_merge($jwt, ['permission:auth.me'])],

            ['methods' => ['POST'], 'uri' => 'devices', 'action' => [DeviceController::class, 'store'], 'middleware' => array_merge($jwt, ['permission:devices.write'])],
            ['methods' => ['DELETE'], 'uri' => 'devices', 'action' => [DeviceController::class, 'destroy'], 'middleware' => array_merge($jwt, ['permission:devices.write'])],
            ['methods' => ['POST'], 'uri' => 'devices/test-push', 'action' => [DeviceController::class, 'testPush'], 'middleware' => array_merge($jwt, ['permission:devices.write'])],
        ];
    }

    /**
     * @return list<RouteDef>
     */
    public static function adminUserRestRoutes(): array
    {
        $jwt = ['jwt.auth', 'throttle:jwt-api', 'api.etag', 'api.format', 'role:ADMIN,GERENTE,SUPERADMIN'];

        return [
            ['methods' => ['GET'], 'uri' => 'users', 'action' => [UserController::class, 'index'], 'middleware' => array_merge($jwt, ['permission:users.read'])],
            ['methods' => ['GET'], 'uri' => 'users/{id}', 'action' => [UserController::class, 'show'], 'middleware' => array_merge($jwt, ['permission:users.read'])],
            ['methods' => ['POST'], 'uri' => 'users', 'action' => [UserController::class, 'store'], 'middleware' => array_merge($jwt, ['permission:users.write'])],
            ['methods' => ['PUT', 'PATCH'], 'uri' => 'users/{id}', 'action' => [UserController::class, 'update'], 'middleware' => array_merge($jwt, ['permission:users.write'])],
            ['methods' => ['POST'], 'uri' => 'users/{id}/reset-password', 'action' => [UserController::class, 'resetTemporaryPassword'], 'middleware' => array_merge($jwt, ['permission:users.write'])],
            ['methods' => ['DELETE'], 'uri' => 'users/{id}', 'action' => [UserController::class, 'destroy'], 'middleware' => array_merge($jwt, ['permission:users.write'])],
        ];
    }

    /**
     * @return list<RouteDef>
     */
    public static function authJwtRoutes(): array
    {
        return [
            ['methods' => ['POST'], 'uri' => 'auth/login', 'action' => [AuthJwtController::class, 'login'], 'middleware' => ['throttle:auth-jwt']],
            ['methods' => ['POST'], 'uri' => 'auth/register', 'action' => [AuthJwtController::class, 'register'], 'middleware' => ['throttle:auth-jwt']],
            ['methods' => ['POST'], 'uri' => 'auth/refresh', 'action' => [AuthJwtController::class, 'refresh'], 'middleware' => ['throttle:auth-jwt']],
            ['methods' => ['POST'], 'uri' => 'auth/logout', 'action' => [AuthJwtController::class, 'logout'], 'middleware' => ['throttle:auth-jwt']],
            ['methods' => ['GET'], 'uri' => 'auth/me', 'action' => [AuthJwtController::class, 'me'], 'middleware' => ['jwt.auth', 'throttle:jwt-api', 'api.etag', 'api.format', 'permission:auth.me']],
            ['methods' => ['POST'], 'uri' => 'auth/select-branch', 'action' => [AuthJwtController::class, 'selectBranch'], 'middleware' => ['jwt.auth', 'throttle:jwt-api', 'permission:auth.me']],
        ];
    }

    /**
     * Paridad web → app de los módulos de organización (documentos, mensajes, talleres, agenda,
     * finanzas, comunicaciones, organización). Se registra ANTES de sharedRestRoutes para que
     * las rutas fijas (workshops/teachers, campaigns/options…) ganen a las de {id}.
     *
     * @return list<RouteDef>
     */
    public static function paridadComunidadRoutes(): array
    {
        $jwt = ['jwt.auth', 'module.license', 'throttle:jwt-api', 'api.etag', 'api.format'];
        $r = static fn (array $methods, string $uri, string $controller, string $action, array $extra) => [
            'methods' => $methods, 'uri' => $uri, 'action' => [$controller, $action], 'middleware' => array_merge($jwt, $extra),
        ];

        return [
            // Documentos (licencia «documents»).
            $r(['GET'], 'documents', DocumentOpsController::class, 'index', ['permission:documents.read']),
            $r(['POST'], 'documents', DocumentOpsController::class, 'store', ['permission:documents.write']),
            $r(['GET'], 'documents/{id}', DocumentOpsController::class, 'show', ['permission:documents.read,documents.update']),
            $r(['PUT', 'PATCH'], 'documents/{id}', DocumentOpsController::class, 'update', ['permission:documents.update']),
            $r(['POST'], 'documents/{id}/versions', DocumentOpsController::class, 'storeVersion', ['permission:documents.update']),
            // Binario: sin api.etag/api.format (no es JSON).
            ['methods' => ['GET'], 'uri' => 'documents/{id}/versions/{version}/download', 'action' => [DocumentOpsController::class, 'download'],
                'middleware' => ['jwt.auth', 'module.license', 'throttle:jwt-api', 'permission:documents.read,documents.update']],

            // Mensajes internos y preferencias de avisos (sin licencia: como la web).
            $r(['GET'], 'messages/recipients', MessageOpsController::class, 'recipients', ['permission:messages.send']),
            $r(['GET'], 'messages', MessageOpsController::class, 'index', ['permission:messages.read']),
            $r(['POST'], 'messages', MessageOpsController::class, 'store', ['permission:messages.send', 'throttle:30,1']),
            $r(['GET'], 'messages/{id}', MessageOpsController::class, 'show', ['permission:messages.read']),
            $r(['GET'], 'notifications/preferences', MessageOpsController::class, 'preferences', ['permission:auth.me']),
            $r(['POST', 'PUT'], 'notifications/preferences', MessageOpsController::class, 'savePreferences', ['permission:auth.me']),

            // Talleres: alta, edición y baja (licencia «workshops»).
            $r(['GET'], 'workshops/teachers', WorkshopManageOpsController::class, 'teachers', ['permission:workshops.write,workshops.update']),
            $r(['GET'], 'workshops/form-options', WorkshopManageOpsController::class, 'formOptions', ['permission:workshops.write,workshops.update']),
            $r(['POST'], 'workshops', WorkshopManageOpsController::class, 'store', ['permission:workshops.write']),
            $r(['PUT', 'PATCH'], 'workshops/{id}', WorkshopManageOpsController::class, 'update', ['permission:workshops.update']),
            $r(['DELETE'], 'workshops/{id}', WorkshopManageOpsController::class, 'destroy', ['permission:workshops.delete']),

            // Agenda: avisos y categorías (licencia «workshops», prefijo agenda).
            $r(['GET'], 'agenda/notices', AgendaOpsController::class, 'notices', ['permission:agenda.write']),
            $r(['POST'], 'agenda/notices', AgendaOpsController::class, 'storeNotice', ['permission:agenda.write']),
            $r(['DELETE'], 'agenda/notices/{id}', AgendaOpsController::class, 'destroyNotice', ['permission:agenda.write']),
            $r(['GET'], 'agenda/categories', AgendaOpsController::class, 'categories', ['permission:agenda.read']),
            $r(['POST'], 'agenda/categories', AgendaOpsController::class, 'storeCategory', ['permission:agenda.write']),
            $r(['PUT', 'PATCH'], 'agenda/categories/{id}', AgendaOpsController::class, 'updateCategory', ['permission:agenda.write']),
            $r(['DELETE'], 'agenda/categories/{id}', AgendaOpsController::class, 'destroyCategory', ['permission:agenda.write']),

            // Finanzas de actividades (licencia «finance»).
            $r(['GET'], 'finance', FinanceOpsController::class, 'index', ['permission:finance.read']),
            $r(['POST'], 'finance/rules', FinanceOpsController::class, 'storeRule', ['permission:finance.write']),
            $r(['POST'], 'finance/entries/{id}/void', FinanceOpsController::class, 'voidEntry', ['permission:finance.settle']),
            $r(['GET'], 'finance/{type}/{id}', FinanceOpsController::class, 'show', ['permission:finance.read']),
            $r(['POST'], 'finance/{type}/{id}/entries', FinanceOpsController::class, 'storeEntry', ['permission:finance.write', 'idempotent']),
            $r(['POST'], 'finance/{type}/{id}/payouts', FinanceOpsController::class, 'storePayout', ['permission:finance.settle', 'idempotent']),
            $r(['POST'], 'finance/{type}/{id}/rule', FinanceOpsController::class, 'setRule', ['permission:finance.write']),

            // Comunicaciones y grupos de contactos (licencia «contacts»).
            $r(['GET'], 'campaigns/options', CampaignOpsController::class, 'options', ['permission:contacts.campaign']),
            $r(['GET'], 'campaigns', CampaignOpsController::class, 'index', ['permission:contacts.campaign']),
            $r(['POST'], 'campaigns', CampaignOpsController::class, 'store', ['permission:contacts.campaign']),
            $r(['GET'], 'campaigns/{id}', CampaignOpsController::class, 'show', ['permission:contacts.campaign']),
            $r(['POST'], 'campaigns/{id}/send', CampaignOpsController::class, 'send', ['permission:contacts.campaign', 'idempotent']),
            $r(['GET'], 'contact-groups', CampaignOpsController::class, 'groups', ['permission:contacts.read']),
            $r(['POST'], 'contact-groups', CampaignOpsController::class, 'storeGroup', ['permission:contacts.update']),
            $r(['POST'], 'contact-groups/add', CampaignOpsController::class, 'addToGroup', ['permission:contacts.update']),
            $r(['PUT', 'PATCH'], 'forms/{id}', FormsOpsController::class, 'update', ['permission:contacts.write']),
            $r(['POST'], 'forms/{id}/mapping', FormsOpsController::class, 'mapping', ['permission:contacts.write']),

            // Organización, sucursales, impresoras (sólo ADMIN, como la web) y tutoriales.
            $r(['GET'], 'organization', OrganizationOpsController::class, 'show', ['permission:organization.manage']),
            $r(['PUT', 'PATCH'], 'organization', OrganizationOpsController::class, 'update', ['permission:organization.manage']),
            $r(['POST'], 'organization/members', OrganizationOpsController::class, 'storeMember', ['permission:organization.manage']),
            $r(['PUT', 'PATCH'], 'organization/members/{id}', OrganizationOpsController::class, 'updateMember', ['permission:organization.manage']),
            $r(['GET'], 'branches', OrganizationOpsController::class, 'branches', ['permission:organization.manage']),
            $r(['POST'], 'branches', OrganizationOpsController::class, 'storeBranch', ['permission:organization.manage']),
            $r(['PUT', 'PATCH'], 'branches/{id}', OrganizationOpsController::class, 'updateBranch', ['permission:organization.manage']),
            $r(['GET'], 'printers', OrganizationOpsController::class, 'printers', ['permission:printers.manage']),
            $r(['POST'], 'printers', OrganizationOpsController::class, 'storePrinter', ['permission:printers.manage']),
            $r(['PUT', 'PATCH'], 'printers/{id}', OrganizationOpsController::class, 'updatePrinter', ['permission:printers.manage']),
            $r(['DELETE'], 'printers/{id}', OrganizationOpsController::class, 'destroyPrinter', ['permission:printers.manage']),
            $r(['GET'], 'tutorials', OrganizationOpsController::class, 'tutorials', ['permission:tutorials.read']),
        ];
    }
}
