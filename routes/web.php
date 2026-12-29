<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
| Documentación OpenAPI + UI Swagger (público; en producción restringir por IP o auth si aplica)
| specUrl relativo: mismo origen que la página (evita CORS si APP_URL ≠ host público).
| Si la UI está en otro dominio, define OPENAPI_CORS_ORIGINS en .env (ver config/openapi.php).
*/
Route::get('/docs', function () {
    return view('docs.swagger', [
        'specUrl' => '/docs/openapi.yaml',
    ]);
})->name('docs.swagger');

Route::get('/docs/openapi.yaml', function (Request $request) {
    $path = base_path('docs/openapi.yaml');
    abort_unless(is_file($path), 404);

    $response = response()->file($path, [
        'Content-Type' => 'application/yaml; charset=UTF-8',
    ]);

    $origin = (string) $request->header('Origin', '');
    $allowed = config('openapi.cors_origins', []);

    if ($origin !== '' && $allowed !== [] && in_array($origin, $allowed, true)) {
        $response->headers->set('Access-Control-Allow-Origin', $origin);
        $response->headers->set('Access-Control-Allow-Methods', 'GET, OPTIONS');
        $response->headers->set('Access-Control-Max-Age', '86400');
        $response->headers->set('Vary', 'Origin');
    }

    return $response;
})->name('docs.openapi');

Route::options('/docs/openapi.yaml', function (Request $request) {
    $origin = (string) $request->header('Origin', '');
    $allowed = config('openapi.cors_origins', []);

    if ($origin === '' || $allowed === [] || ! in_array($origin, $allowed, true)) {
        return response('', 204);
    }

    return response('', 204)->withHeaders([
        'Access-Control-Allow-Origin' => $origin,
        'Access-Control-Allow-Methods' => 'GET, OPTIONS',
        'Access-Control-Max-Age' => '86400',
        'Vary' => 'Origin',
    ]);
})->name('docs.openapi.options');

use App\Http\Controllers\Api\OrderApiController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\Branch\BranchController;
use App\Http\Controllers\CashRegister\CashRegisterController;
use App\Http\Controllers\Category\CategoryController;
use App\Http\Controllers\Community\ActivityCategoryController;
use App\Http\Controllers\Community\AgendaController;
use App\Http\Controllers\Community\CampaignController;
use App\Http\Controllers\Community\ContactController;
use App\Http\Controllers\Community\FormSourceController;
use App\Http\Controllers\Community\MessageController;
use App\Http\Controllers\Community\OrganizationController;
use App\Http\Controllers\Community\WorkshopController;
use App\Http\Controllers\ConfigurationController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DiscountType\DiscountTypeController;
use App\Http\Controllers\Documents\DocumentController;
use App\Http\Controllers\Entry\EntryController;
use App\Http\Controllers\Event\EventController;
use App\Http\Controllers\Event\EventPlanillaController;
use App\Http\Controllers\Event\EventStageController;
use App\Http\Controllers\Finance\ActivityFinanceController;
use App\Http\Controllers\FixedExpense\FixedExpenseController;
use App\Http\Controllers\InteractiveTutorialController;
use App\Http\Controllers\Kitchen\KitchenController;
use App\Http\Controllers\Manual\ManualController;
use App\Http\Controllers\Market\ConsignmentController;
use App\Http\Controllers\Market\CycleController;
use App\Http\Controllers\Market\EntrepreneurController;
use App\Http\Controllers\Mobile\MobileCajaController;
use App\Http\Controllers\Mobile\MobileDashboardController;
use App\Http\Controllers\Mobile\MobilePedidosController;
use App\Http\Controllers\ModuleUsage\ModuleUsageController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\NotificationTestController;
use App\Http\Controllers\Order\OrderController;
use App\Http\Controllers\Order\OrderPrintController;
use App\Http\Controllers\PaymentMethodConfigurationController;
use App\Http\Controllers\PermissionController;
use App\Http\Controllers\Print\PrintJobController;
use App\Http\Controllers\PrinterController;
use App\Http\Controllers\PrivacyPolicyController;
use App\Http\Controllers\Product\AgruparVariantesController;
use App\Http\Controllers\Product\EdicionMasivaController;
use App\Http\Controllers\Product\ProductController;
use App\Http\Controllers\Radio\RadioConfigController;
use App\Http\Controllers\Radio\RadioController;
use App\Http\Controllers\Radio\RadioHorasController;
use App\Http\Controllers\Radio\RadioOperatorController;
use App\Http\Controllers\Radio\RadioOperatorPanelController;
use App\Http\Controllers\Radio\RadioPagosController;
use App\Http\Controllers\Radio\RadioProgramController;
use App\Http\Controllers\Recuperacion\RecuperacionPedidosController;
use App\Http\Controllers\RecurringActivity\RecurringActivityController;
use App\Http\Controllers\Report\ReportController;
use App\Http\Controllers\RespaldoExcelController;
use App\Http\Controllers\Sector\SectorController;
use App\Http\Controllers\Stock\ConteoStockController;
use App\Http\Controllers\Stock\StockController;
use App\Http\Controllers\Stock\StockResetController;
use App\Http\Controllers\Table\TableController;
use App\Http\Controllers\TableReservationController;
use App\Http\Controllers\TutorialController;
use App\Http\Controllers\User\UserController;
use App\Http\Controllers\Web\SessionJsonController;

/*
|--------------------------------------------------------------------------
| Rutas de Autenticación
|--------------------------------------------------------------------------
*/

Route::get('/privacidad', [PrivacyPolicyController::class, 'show'])->name('privacy');
Route::get('/privacidad.pdf', [PrivacyPolicyController::class, 'pdf'])->name('privacy.pdf');

// Conurbania es una instalación de cliente: sin portada comercial (la del demo es landing.blade.php en main).
Route::get('/', function () {
    return redirect()->route(auth()->check() ? 'dashboard' : 'login');
})->name('home');

Route::get('/login', [AuthController::class, 'showLoginForm'])->name('login');
Route::post('/login', [AuthController::class, 'login']);
Route::get('/register', [AuthController::class, 'showRegisterForm'])->name('register');
Route::post('/register', [AuthController::class, 'register']);
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

// Elección de sucursal: paso posterior al login para quien opera más de una.
Route::middleware('auth')->group(function () {
    Route::get('/sucursal', [BranchController::class, 'select'])->name('branch.select');
    Route::post('/sucursal', [BranchController::class, 'store'])->name('branch.store');
});

/*
|--------------------------------------------------------------------------
| Rutas Protegidas
|--------------------------------------------------------------------------
*/

// Sesión en JSON para las islas React: sólo `auth` (sin entry.choice, que redirige a HTML).
Route::middleware('auth')->get('/json/sesion', SessionJsonController::class)->name('json.session');

Route::middleware(['auth', 'detect.mobile', 'entry.choice', 'module.license'])->group(function () {

    // Puente de impresión: la app pide, la web del equipo con la impresora imprime.
    Route::prefix('print-jobs')->name('print-jobs.')->group(function () {
        Route::get('/pending', [PrintJobController::class, 'pendientes'])->name('pending');
        Route::post('/{job}/claim', [PrintJobController::class, 'reclamar'])->name('claim');
        Route::post('/{job}/printed', [PrintJobController::class, 'impresa'])->name('printed');
    });

    Route::get('/entrada', [EntryController::class, 'choose'])->name('entry.choose');
    Route::post('/entrada/demo', [EntryController::class, 'demo'])->name('entry.demo');
    Route::post('/entrada/centro-cultural', [EntryController::class, 'culture'])->name('entry.culture');
    Route::get('/entrada/modulos', [EntryController::class, 'modules'])->name('entry.modules');
    Route::post('/entrada/modulos', [EntryController::class, 'storeModules'])->name('entry.modules.store');
    Route::get('/entrada/presupuesto', [EntryController::class, 'quote'])->name('entry.quote');
    Route::get('/entrada/presupuesto.pdf', [EntryController::class, 'quotePdf'])->name('entry.quote.pdf');

    // Dashboard
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Manual de uso: cada rol ve primero el suyo y puede consultar los demás.
    Route::get('/manual/{rol?}', ManualController::class)->name('manual');

    // Notificaciones (campana y listado)
    Route::prefix('notifications')->name('notifications.')->group(function () {
        Route::get('/', [NotificationController::class, 'index'])->name('index');
        Route::get('/preferencias', [MessageController::class, 'preferences'])->name('preferences');
        Route::get('/probar', [NotificationTestController::class, 'index'])->name('test')->middleware('role:ADMIN,GERENTE');
        Route::post('/probar', [NotificationTestController::class, 'send'])->name('test.send')->middleware(['role:ADMIN,GERENTE', 'throttle:10,1']);
        Route::post('/preferencias', [MessageController::class, 'savePreferences'])->name('preferences.save');
        Route::get('/{id}/read', [NotificationController::class, 'markAsRead'])->name('read');
        Route::post('/read-all', [NotificationController::class, 'markAllAsRead'])->name('read-all');
    });

    /*
    |--------------------------------------------------------------------------
    | Tutoriales (PDFs)
    |--------------------------------------------------------------------------
    */
    Route::prefix('tutorials')->name('tutorials.')->group(function () {
        Route::get('/', [TutorialController::class, 'index'])->name('index');
        Route::post('/', [TutorialController::class, 'store'])->name('store')->middleware('role:ADMIN,GERENTE');
        Route::delete('/{filename}', [TutorialController::class, 'destroy'])->name('destroy')->middleware('role:ADMIN,GERENTE')->where('filename', '[^/]+');
    });

    /*
    |--------------------------------------------------------------------------
    | Tutoriales Interactivos (overlay + tooltips)
    |--------------------------------------------------------------------------
    */
    Route::prefix('tutorials')->name('tutorials.')->group(function () {
        Route::get('/interactive/steps', [InteractiveTutorialController::class, 'steps'])->name('interactive.steps');
    });

    /*
    |--------------------------------------------------------------------------
    | Gestión de Mesas
    |--------------------------------------------------------------------------
    */
    Route::prefix('tables')->name('tables.')->group(function () {
        Route::get('/', [TableController::class, 'index'])->name('index');
        Route::get('/layout/{sectorId?}', [TableController::class, 'layout'])->name('layout');
        Route::get('/mozo', [TableController::class, 'mozo'])->name('mozo');
        Route::post('/{table}/bill-request', [TableController::class, 'billRequest'])->name('bill-request');
        Route::get('/{table}/edit', [TableController::class, 'edit'])->name('edit');
        Route::get('/{table}/reserve', [TableReservationController::class, 'create'])->name('reserve');
        Route::get('/{table}/orders', [TableController::class, 'tableOrders'])->name('orders');
        Route::post('/{table}/orders', [TableController::class, 'storeOrder'])->middleware('idempotent')->name('orders.store');
        Route::post('/subsector-items/{item}/orders', [TableController::class, 'storeOrderFromSubsectorItem'])->middleware('idempotent')->name('subsector-items.orders.store');
        Route::get('/{table}/close-summary', [TableController::class, 'closeSummary'])->name('close-summary');
        Route::get('/{table}/consolidated-receipt', [TableController::class, 'consolidatedReceipt'])->name('consolidated-receipt');
        Route::get('/{table}/print-consolidated-receipt', [TableController::class, 'printConsolidatedReceipt'])->name('print-consolidated-receipt');
        Route::get('/{table}/print-consolidated-receipt-auto', [TableController::class, 'printConsolidatedReceiptAuto'])->name('print-consolidated-receipt-auto');
        Route::get('/{table}/close', [TableController::class, 'showCloseTable'])->name('show-close');
        Route::post('/{table}/close', [TableController::class, 'closeTable'])->name('close');
        Route::post('/{table}/process-payment', [TableController::class, 'processPayment'])->name('process-payment');
        Route::post('/', [TableController::class, 'store'])->name('store');
        Route::post('/layout', [TableController::class, 'updateLayout'])->name('update-layout');
        Route::post('/{table}/reserve', [TableReservationController::class, 'store'])->name('reserve.store');
        Route::put('/{table}/status', [TableController::class, 'updateStatus'])->name('update-status');
        Route::post('/{table}/transfer', [TableController::class, 'transfer'])->name('transfer');
        Route::put('/{table}', [TableController::class, 'update'])->name('update');
        Route::delete('/{table}', [TableController::class, 'destroy'])->name('destroy');
    });

    /*
    |--------------------------------------------------------------------------
    | Gestión de Pedidos
    |--------------------------------------------------------------------------
    */
    Route::prefix('orders')->name('orders.')->group(function () {
        Route::get('/', [OrderController::class, 'index'])->name('index');
        Route::get('/create/{tableId?}', [OrderController::class, 'create'])->name('create');
        Route::post('/', [OrderController::class, 'store'])->middleware('idempotent')->name('store');

        // Pedido rápido (consumo inmediato sin mesa) - DEBE IR ANTES de /{order}
        // Pedidos rápidos
        Route::prefix('quick')->name('quick.')->group(function () {
            Route::get('/', [OrderController::class, 'quickOrder'])->name('index');
            Route::get('/api', [OrderController::class, 'quickOrdersApi'])->name('api');
            Route::get('/api/customers', [OrderController::class, 'quickOrdersCustomersApi'])->name('api.customers');
            Route::get('/api/{order}', [OrderController::class, 'quickOrderDetailsApi'])->name('api.details');
            Route::post('/', [OrderController::class, 'storeQuickOrder'])->middleware('idempotent')->name('store');
            Route::get('/{order}', [OrderController::class, 'showQuickOrder'])->name('show');
            Route::get('/{order}/close', [OrderController::class, 'closeQuickOrder'])->name('close');
            Route::post('/{order}/process-payment', [OrderController::class, 'processQuickPayment'])->name('process-payment');
        });

        // Mantener ruta antigua para compatibilidad
        Route::get('/quick-order', [OrderController::class, 'quickOrder'])->name('quick-order');
        Route::post('/quick-order', [OrderController::class, 'processQuickOrder'])->name('process-quick-order');

        Route::get('/{order}', [OrderController::class, 'show'])->name('show');
        Route::post('/{order}/items', [OrderController::class, 'addItem'])->name('add-item');
        // Acciones sobre items agrupados (para "cambiar/eliminar subitems" en vista de show)
        Route::post('/{order}/items/group/remove', [OrderController::class, 'removeItemGroup'])->name('items-group.remove');
        Route::post('/{order}/items/group/replace', [OrderController::class, 'replaceItemGroup'])->name('items-group.replace');
        Route::put('/{order}/status', [OrderController::class, 'updateStatus'])->name('update-status');
        Route::post('/{order}/discount', [OrderController::class, 'applyDiscount'])->name('discount.apply');
        Route::put('/items/{item}/status', [OrderController::class, 'updateItemStatus'])->name('update-item-status');
        Route::post('/{order}/send-to-kitchen', [OrderController::class, 'sendToKitchen'])->name('send-to-kitchen');
        Route::post('/{order}/close', [OrderController::class, 'close'])->name('close');
        Route::get('/{order}/summary', [OrderController::class, 'summary'])->name('summary');
        Route::delete('/{order}', [OrderController::class, 'destroy'])->name('destroy');

        // Rutas de impresión
        Route::prefix('{order}/print')->name('print.')->group(function () {
            Route::get('/kitchen', [OrderPrintController::class, 'kitchenTicket'])->name('kitchen');
            Route::get('/kitchen/auto', [OrderPrintController::class, 'kitchenTicketAuto'])->name('kitchen.auto');
            Route::get('/comanda', [OrderPrintController::class, 'comanda'])->name('comanda');
            Route::get('/invoice', [OrderPrintController::class, 'invoice'])->name('invoice');
            Route::get('/ticket', [OrderPrintController::class, 'ticket'])->name('ticket');
            Route::get('/item/{item}/ticket', [OrderPrintController::class, 'itemTicket'])->name('item-ticket');
            Route::get('/item/{item}/ticket/auto', [OrderPrintController::class, 'itemTicketAuto'])->name('item-ticket.auto');
        });
    });

    /*
    |--------------------------------------------------------------------------
    | Vista de Cocina
    |--------------------------------------------------------------------------
    */
    Route::prefix('kitchen')->name('kitchen.')->middleware('role:COCINA,ADMIN')->group(function () {
        Route::get('/', [KitchenController::class, 'index'])->name('index');
        Route::get('/board.json', [KitchenController::class, 'boardJson'])->name('board-json');
        Route::post('/items/{item}/status', [KitchenController::class, 'updateItemStatus'])->name('update-item-status');
        Route::post('/orders/{order}/ready', [KitchenController::class, 'markOrderReady'])->name('mark-ready');
        Route::put('/orders/{order}/status', [KitchenController::class, 'updateOrderStatus'])->name('update-order-status');
    });

    /*
    |--------------------------------------------------------------------------
    | API para Notificaciones (MÓDULO 3)
    |--------------------------------------------------------------------------
    */
    Route::prefix('api')->name('api.')->group(function () {
        Route::get('/notifications/ready-orders', [KitchenController::class, 'getReadyOrdersNotifications'])->name('ready-orders');
        Route::get('/orders/{order}/print-comanda-data', [OrderApiController::class, 'printComandaData'])->name('orders.print-comanda-data');
    });

    /*
    |--------------------------------------------------------------------------
    | Gestión de Eventos
    |--------------------------------------------------------------------------
    */
    Route::prefix('events')->name('events.')->group(function () {
        Route::get('/', [EventController::class, 'index'])->name('index');
        Route::get('/create', [EventController::class, 'create'])->name('create');
        $pl = EventPlanillaController::class;
        Route::get('/planilla', [$pl, 'semana'])->name('planilla');
        Route::post('/planilla', [$pl, 'guardarSemana'])->name('planilla.guardar');
        Route::get('/planilla/importar', [$pl, 'importarForm'])->name('planilla.importar');
        Route::post('/planilla/importar', [$pl, 'previsualizar'])->name('planilla.previsualizar');
        Route::post('/planilla/importar/aplicar', [$pl, 'aplicarImportacion'])->name('planilla.aplicar');
        Route::post('/planilla/importar/descartar', [$pl, 'descartarImportacion'])->name('planilla.descartar');
        Route::get('/planilla/exportar', [$pl, 'exportar'])->name('planilla.exportar');
        Route::post('/', [EventController::class, 'store'])->name('store');
        Route::get('/{event}', [EventController::class, 'show'])->name('show');
        Route::get('/{event}/edit', [EventController::class, 'edit'])->name('edit');
        Route::put('/{event}', [EventController::class, 'update'])->name('update');
        Route::delete('/{event}', [EventController::class, 'destroy'])->name('destroy');
        Route::post('/{event}/etapas', [EventStageController::class, 'store'])->name('stages.store');
        Route::put('/{event}/etapas/{stage}', [EventStageController::class, 'update'])->name('stages.update');
        Route::delete('/{event}/etapas/{stage}', [EventStageController::class, 'destroy'])->name('stages.destroy');
    });

    /*
    |--------------------------------------------------------------------------
    | Gestión de Tipos de Descuentos
    |--------------------------------------------------------------------------
    */
    Route::prefix('discount-types')->name('discount-types.')->middleware('role:ADMIN')->group(function () {
        Route::get('/', [DiscountTypeController::class, 'index'])->name('index');
        Route::get('/create', [DiscountTypeController::class, 'create'])->name('create');
        Route::post('/', [DiscountTypeController::class, 'store'])->name('store');
        Route::get('/{discountType}/edit', [DiscountTypeController::class, 'edit'])->name('edit');
        Route::put('/{discountType}', [DiscountTypeController::class, 'update'])->name('update');
        Route::delete('/{discountType}', [DiscountTypeController::class, 'destroy'])->name('destroy');
    });

    /*
    |--------------------------------------------------------------------------
    | Módulo de Caja
    |--------------------------------------------------------------------------
    */
    Route::prefix('cash-register')->name('cash-register.')->middleware('role:CAJERO,ADMIN,GERENTE,ENCARGADO,MOZO')->group(function () {
        Route::get('/', [CashRegisterController::class, 'index'])->name('index');
        Route::post('/sessions', [CashRegisterController::class, 'openSession'])->name('open-session');
        Route::get('/sessions/{session}', [CashRegisterController::class, 'session'])->name('session');
        Route::post('/sessions/{session}/close', [CashRegisterController::class, 'closeSession'])->name('close-session');
        Route::post('/sessions/{session}/movements', [CashRegisterController::class, 'storeMovement'])->name('session.store-movement');
        Route::post('/orders/{order}/payment', [CashRegisterController::class, 'processPayment'])->name('process-payment');
        Route::delete('/movements/{movement}', [CashRegisterController::class, 'destroyMovement'])->name('destroy-movement');

        // CRUD de cajas (solo ADMIN)
        Route::middleware('role:ADMIN')->group(function () {
            Route::get('/create', [CashRegisterController::class, 'create'])->name('create');
            Route::post('/', [CashRegisterController::class, 'store'])->name('store');
            Route::get('/{cashRegister}/edit', [CashRegisterController::class, 'edit'])->name('edit');
            Route::put('/{cashRegister}', [CashRegisterController::class, 'update'])->name('update');
            Route::delete('/{cashRegister}', [CashRegisterController::class, 'destroy'])->name('destroy');
        });
    });

    /*
    |--------------------------------------------------------------------------
    | Gestión de Productos
    |--------------------------------------------------------------------------
    */
    Route::prefix('categories')->name('categories.')->middleware('role:ADMIN')->group(function () {
        Route::get('/', [CategoryController::class, 'index'])->name('index');
        Route::get('/create', [CategoryController::class, 'create'])->name('create');
        Route::post('/', [CategoryController::class, 'store'])->name('store');
        Route::get('/{category}', [CategoryController::class, 'show'])->name('show');
        Route::get('/{category}/edit', [CategoryController::class, 'edit'])->name('edit');
        Route::put('/{category}', [CategoryController::class, 'update'])->name('update');
        Route::delete('/{category}', [CategoryController::class, 'destroy'])->name('destroy');
    });

    /*
    |--------------------------------------------------------------------------
    | Gestión de Sectores (Solo ADMIN)
    |--------------------------------------------------------------------------
    */
    Route::prefix('sectors')->name('sectors.')->middleware('role:ADMIN')->group(function () {
        Route::get('/', [SectorController::class, 'index'])->name('index');
        Route::get('/create', [SectorController::class, 'create'])->name('create');
        Route::post('/', [SectorController::class, 'store'])->name('store');
        Route::get('/{sector}', [SectorController::class, 'show'])->name('show');
        Route::get('/{sector}/edit', [SectorController::class, 'edit'])->name('edit');
        Route::put('/{sector}', [SectorController::class, 'update'])->name('update');
        Route::delete('/{sector}', [SectorController::class, 'destroy'])->name('destroy');

        // Rutas para items de subsectores
        Route::post('/{sector}/items', [SectorController::class, 'storeItem'])->name('items.store');
        Route::delete('/{sector}/items/{item}', [SectorController::class, 'destroyItem'])->name('items.destroy');
    });

    Route::prefix('products')->name('products.')->group(function () {
        Route::get('/', [ProductController::class, 'index'])->name('index');
        Route::get('/create', [ProductController::class, 'create'])->name('create');
        Route::post('/', [ProductController::class, 'store'])->name('store');
        // Matriz de precios (antes de /{product} para no colisionar)
        Route::get('/bulk-pricing', [ProductController::class, 'bulkPricing'])->name('bulk-pricing');
        Route::get('/exportar-revision', [ProductController::class, 'exportRevision'])->name('export-revision');
        Route::get('/exportar-json', [ProductController::class, 'exportJson'])->name('export-json');
        Route::put('/bulk-pricing', [ProductController::class, 'bulkPricingUpdate'])->name('bulk-pricing.update');
        Route::get('/agrupar-variantes', [AgruparVariantesController::class, 'index'])->name('agrupar-variantes');
        Route::post('/agrupar-variantes', [AgruparVariantesController::class, 'store'])->name('agrupar-variantes.store')->middleware('throttle:20,1');
        Route::get('/edicion-masiva', [EdicionMasivaController::class, 'edit'])->name('edicion-masiva');
        Route::put('/edicion-masiva', [EdicionMasivaController::class, 'update'])->name('edicion-masiva.update')->middleware('throttle:30,1');
        Route::get('/{product}', [ProductController::class, 'show'])->name('show');
        Route::get('/{product}/edit', [ProductController::class, 'edit'])->name('edit');
        Route::put('/{product}', [ProductController::class, 'update'])->name('update');
        Route::post('/{product}/duplicar', [ProductController::class, 'duplicate'])->name('duplicate');
        Route::post('/{product}/ingredients', [ProductController::class, 'storeIngredient'])->name('ingredients.store');
        Route::delete('/{product}/ingredients/{ingredient}', [ProductController::class, 'destroyIngredient'])->name('ingredients.destroy');
        Route::put('/{product}/serving', [ProductController::class, 'updateServing'])->name('serving.update');
        Route::post('/{product}/variants', [ProductController::class, 'storeVariant'])->name('variants.store');
        Route::put('/{product}/variants/{modifier}', [ProductController::class, 'updateVariant'])->name('variants.update');
        Route::delete('/{product}/variants/{modifier}', [ProductController::class, 'destroyVariant'])->name('variants.destroy');
        Route::post('/{product}/variants/{modifier}/ingredients', [ProductController::class, 'storeVariantIngredient'])->name('variants.ingredients.store');
        Route::delete('/{product}/variants/{modifier}/ingredients/{ingredient}', [ProductController::class, 'destroyVariantIngredient'])->name('variants.ingredients.destroy');
        Route::delete('/{product}', [ProductController::class, 'destroy'])->name('destroy');
    });

    /*
    |--------------------------------------------------------------------------
    | Control de Stock
    |--------------------------------------------------------------------------
    */
    Route::prefix('stock')->name('stock.')->middleware('role:ADMIN,GERENTE,ENCARGADO,CAJERO,MOZO')->group(function () {
        Route::get('/', [StockController::class, 'index'])->name('index');
        Route::get('/movements', [StockController::class, 'movements'])->name('movements');
        Route::get('/movements/create', [StockController::class, 'createMovement'])->name('create-movement');
        Route::post('/movements', [StockController::class, 'storeMovement'])->name('store-movement');
    });

    // Conteo de inventario: solo ajusta las diferencias contra el stock del sistema.
    Route::prefix('stock/conteo')->name('stock.conteo.')->middleware('role:ADMIN,GERENTE,ENCARGADO')->group(function () {
        Route::get('/', [ConteoStockController::class, 'index'])->name('index');
        Route::post('/', [ConteoStockController::class, 'store'])->name('store');
    });

    // Puesta a punto: frena pedidos, baja lo activo y fija el stock real contado.
    Route::prefix('stock/puesta-a-punto')->name('stock.reset.')->middleware('role:ADMIN,GERENTE,ENCARGADO')->group(function () {
        Route::get('/', [StockResetController::class, 'index'])->name('index');
        Route::post('/', [StockResetController::class, 'store'])->name('store');
    });

    Route::prefix('stock')->name('stock.')->middleware('role:MOZO,ADMIN,GERENTE,SUPERADMIN')->group(function () {
        Route::get('/mozo/ingreso-insumos', [StockController::class, 'mozoInsumoCreate'])->name('mozo-insumos.create');
        Route::post('/mozo/ingreso-insumos', [StockController::class, 'mozoInsumoStore'])->name('mozo-insumos.store');
    });

    /*
    |--------------------------------------------------------------------------
    | Rutas Mobile (/m)
    |--------------------------------------------------------------------------
    */
    Route::prefix('m')->name('m.')->group(function () {
        Route::get('/dashboard', [MobileDashboardController::class, 'index'])->name('dashboard');

        Route::prefix('pedidos')->name('pedidos.')->group(function () {
            Route::get('/', [MobilePedidosController::class, 'index'])->name('index');
            Route::post('/', [MobilePedidosController::class, 'store'])->name('store');
            Route::get('/{id}', [MobilePedidosController::class, 'show'])->name('show');
        });

        Route::prefix('caja')->name('caja.')->group(function () {
            Route::get('/', [MobileCajaController::class, 'resumen'])->name('resumen');
        });
    });

    /*
    |--------------------------------------------------------------------------
    | Reportes
    |--------------------------------------------------------------------------
    */
    Route::prefix('printers')->name('printers.')->middleware('role:ADMIN')->group(function () {
        Route::get('/', [PrinterController::class, 'index'])->name('index');
        Route::get('/create', [PrinterController::class, 'create'])->name('create');
        Route::post('/', [PrinterController::class, 'store'])->name('store');
        Route::get('/{printer}/edit', [PrinterController::class, 'edit'])->name('edit');
        Route::put('/{printer}', [PrinterController::class, 'update'])->name('update');
        Route::delete('/{printer}', [PrinterController::class, 'destroy'])->name('destroy');
        Route::post('/{printer}/test', [PrinterController::class, 'test'])->name('test');
    });

    Route::delete('/reports/sales/cash-sessions/{session}', [ReportController::class, 'destroyCashSession'])
        ->name('reports.sales.destroy-cash-session')
        ->middleware('role:SUPERADMIN');

    /*
    |--------------------------------------------------------------------------
    | Monitor de uso de módulos (solo SUPERADMIN)
    |--------------------------------------------------------------------------
    */
    Route::prefix('module-usage')->name('module-usage.')->middleware('role:SUPERADMIN')->group(function () {
        Route::get('/', [ModuleUsageController::class, 'index'])->name('index');
        Route::post('/', [ModuleUsageController::class, 'updateLicenses'])->name('update');
    });

    /*
    |--------------------------------------------------------------------------
    | Recuperación de pedidos a un momento exacto (solo SUPERADMIN)
    |--------------------------------------------------------------------------
    */
    Route::prefix('recuperacion')->name('recuperacion.')->middleware('role:SUPERADMIN')->group(function () {
        Route::get('/', [RecuperacionPedidosController::class, 'index'])->name('index');
        Route::post('/restaurar', [RecuperacionPedidosController::class, 'restore'])->name('restore');
    });

    Route::prefix('reports')->name('reports.')->middleware('role:ADMIN,GERENTE,CAJERO')->group(function () {
        Route::get('/', [ReportController::class, 'index'])->name('index');
        Route::get('/sales', [ReportController::class, 'sales'])->name('sales');
        Route::get('/sales/export', [ReportController::class, 'exportSales'])->name('sales.export');
        Route::get('/sales/export-pdf', [ReportController::class, 'exportSalesPdf'])->name('sales.export-pdf');
        Route::get('/products', [ReportController::class, 'products'])->name('products');
        Route::get('/products/export', [ReportController::class, 'exportProducts'])->name('products.export');
        Route::get('/orders/export', [ReportController::class, 'exportOrders'])->name('orders.export');
        Route::get('/staff', [ReportController::class, 'staff'])->name('staff');
    });

    /*
    |--------------------------------------------------------------------------
    | Gestión de Usuarios (Solo ADMIN)
    |--------------------------------------------------------------------------
    */
    Route::prefix('users')->name('users.')->middleware('role:ADMIN,GERENTE')->group(function () {
        Route::get('/', [UserController::class, 'index'])->name('index');
        Route::get('/create', [UserController::class, 'create'])->name('create');
        Route::post('/', [UserController::class, 'store'])->name('store');
        Route::get('/{user}', [UserController::class, 'show'])->name('show');
        Route::post('/{user}/reset-password', [UserController::class, 'resetTemporaryPassword'])->name('reset-password');
        Route::get('/{user}/edit', [UserController::class, 'edit'])->name('edit');
        Route::put('/{user}', [UserController::class, 'update'])->name('update');
        Route::delete('/{user}', [UserController::class, 'destroy'])->name('destroy');
    });

    /*
    |--------------------------------------------------------------------------
    | Gastos Fijos
    |--------------------------------------------------------------------------
    */
    Route::prefix('fixed-expenses')->name('fixed-expenses.')->group(function () {
        Route::get('/', [FixedExpenseController::class, 'index'])->name('index');
        Route::get('/create', [FixedExpenseController::class, 'create'])->name('create');
        Route::post('/', [FixedExpenseController::class, 'store'])->name('store');
        Route::get('/{fixedExpense}', [FixedExpenseController::class, 'show'])->name('show');
        Route::get('/{fixedExpense}/edit', [FixedExpenseController::class, 'edit'])->name('edit');
        Route::put('/{fixedExpense}', [FixedExpenseController::class, 'update'])->name('update');
        Route::delete('/{fixedExpense}', [FixedExpenseController::class, 'destroy'])->name('destroy');
    });

    /*
    |--------------------------------------------------------------------------
    | Actividades Recurrentes
    |--------------------------------------------------------------------------
    */
    Route::prefix('recurring-activities')->name('recurring-activities.')->group(function () {
        Route::get('/', [RecurringActivityController::class, 'index'])->name('index');
        Route::get('/create', [RecurringActivityController::class, 'create'])->name('create');
        Route::post('/', [RecurringActivityController::class, 'store'])->name('store');
        Route::get('/{recurringActivity}', [RecurringActivityController::class, 'show'])->name('show');
        Route::get('/{recurringActivity}/edit', [RecurringActivityController::class, 'edit'])->name('edit');
        Route::put('/{recurringActivity}', [RecurringActivityController::class, 'update'])->name('update');
        Route::delete('/{recurringActivity}', [RecurringActivityController::class, 'destroy'])->name('destroy');
    });

    /*
    |--------------------------------------------------------------------------
    | Configuración (Solo ADMIN)
    |--------------------------------------------------------------------------
    */
    Route::prefix('configuration')->name('configuration.')->middleware('role:ADMIN,GERENTE')->group(function () {
        Route::get('/', [ConfigurationController::class, 'index'])->name('index');
        Route::post('/visual', [ConfigurationController::class, 'updateVisual'])->name('update-visual');
        Route::post('/reset-database', [ConfigurationController::class, 'resetDatabase'])->name('reset-database');
        Route::get('/respaldo-excel', [RespaldoExcelController::class, 'download'])->name('respaldo-excel')->middleware('role:ADMIN');
        Route::post('/backups', [BackupController::class, 'store'])->name('backups.store')->middleware('throttle:3,10');
        Route::get('/backups/{file}', [BackupController::class, 'download'])->name('backups.download')->where('file', '[A-Za-z0-9._-]+');

        Route::prefix('payment-methods')->name('payment-methods.')->group(function () {
            Route::get('/', [PaymentMethodConfigurationController::class, 'index'])->name('index');
            Route::post('/{type}', [PaymentMethodConfigurationController::class, 'update'])->name('update');
            Route::post('/{config}/disable', [PaymentMethodConfigurationController::class, 'disable'])->name('disable');
        });
    });

    /*
    |--------------------------------------------------------------------------
    | Sucursales del grupo (solo ADMIN)
    |--------------------------------------------------------------------------
    */
    Route::prefix('branches')->name('branches.')->middleware('role:ADMIN')->group(function () {
        Route::get('/', [BranchController::class, 'index'])->name('index');
        Route::post('/', [BranchController::class, 'create'])->name('create');
        Route::put('/{branch}', [BranchController::class, 'update'])->name('update');
    });

    /*
    |--------------------------------------------------------------------------
    | Permisos por rol y por usuario (solo ADMIN)
    |--------------------------------------------------------------------------
    */
    Route::prefix('permissions')->name('permissions.')->middleware('role:ADMIN')->group(function () {
        Route::get('/', [PermissionController::class, 'index'])->name('index');
        Route::post('/role', [PermissionController::class, 'updateRole'])->name('update-role');
        Route::post('/user', [PermissionController::class, 'updateUser'])->name('update-user');
        Route::get('/user/{user}/matrix', [PermissionController::class, 'userMatrix'])->name('user-matrix');
    });

    /*
    |--------------------------------------------------------------------------
    | Organizaciones culturales, educativas y comerciales
    |--------------------------------------------------------------------------
    | Integración con lo resuelto en adminChilingo (docs/INTEGRACION_ADMINCHILINGO.md).
    | Cada módulo se habilita por organización (config/sellable_modules.php) y cada
    | acción exige su permiso (config/permissions.php) en el controlador.
    */
    Route::prefix('organizacion')->name('organization.')->middleware('role:ADMIN')->group(function () {
        Route::get('/', [OrganizationController::class, 'show'])->name('show');
        Route::post('/tipo', [OrganizationController::class, 'updateKind'])->name('kind');
        Route::post('/miembros', [OrganizationController::class, 'storeMember'])->name('members.store');
        Route::patch('/miembros/{membership}', [OrganizationController::class, 'updateMember'])->name('members.update');
    });

    Route::prefix('mensajes')->name('messages.')->group(function () {
        Route::get('/', [MessageController::class, 'index'])->name('index');
        Route::get('/nuevo', [MessageController::class, 'create'])->name('create');
        Route::post('/', [MessageController::class, 'store'])->name('store')->middleware('throttle:30,1');
        Route::get('/{message}', [MessageController::class, 'show'])->name('show');
    });

    Route::prefix('talleres')->name('workshops.')->group(function () {
        $c = WorkshopController::class;
        Route::get('/', [$c, 'index'])->name('index')->middleware('perm:workshops.view');
        Route::get('/nuevo', [$c, 'create'])->name('create');
        Route::post('/', [$c, 'store'])->name('store');
        Route::get('/{workshop}', [$c, 'show'])->name('show');
        Route::get('/{workshop}/editar', [$c, 'edit'])->name('edit');
        Route::put('/{workshop}', [$c, 'update'])->name('update');
        Route::delete('/{workshop}', [$c, 'destroy'])->name('destroy');
        Route::post('/{workshop}/inscripciones', [$c, 'enroll'])->name('enroll');
        Route::post('/{workshop}/inscripciones/{enrollment}/cancelar', [$c, 'cancelEnrollment'])->name('enrollments.cancel');
        Route::put('/{workshop}/inscripciones/{enrollment}', [$c, 'updateEnrollment'])->name('enrollments.update');
        Route::delete('/{workshop}/inscripciones/{enrollment}', [$c, 'destroyEnrollment'])->name('enrollments.destroy');
        Route::post('/{workshop}/clases/generar', [$c, 'generateSessions'])->name('sessions.generate');
        Route::post('/{workshop}/clases/{session}', [$c, 'updateSession'])->name('sessions.update');
        Route::get('/{workshop}/clases/{session}/asistencia', [$c, 'attendance'])->name('attendance');
        Route::post('/{workshop}/clases/{session}/asistencia', [$c, 'storeAttendance'])->name('attendance.store');
        Route::post('/{workshop}/evaluaciones', [$c, 'storeEvaluation'])->name('evaluations.store');
        Route::put('/{workshop}/evaluaciones/{evaluation}', [$c, 'updateEvaluation'])->name('evaluations.update');
        Route::delete('/{workshop}/evaluaciones/{evaluation}', [$c, 'destroyEvaluation'])->name('evaluations.destroy');
    });

    Route::prefix('agenda')->name('agenda.')->group(function () {
        Route::get('/', [AgendaController::class, 'index'])->name('index');
        Route::get('/categorias', [ActivityCategoryController::class, 'index'])->name('categories.index');
        Route::post('/categorias', [ActivityCategoryController::class, 'store'])->name('categories.store');
        Route::put('/categorias/{category}', [ActivityCategoryController::class, 'update'])->name('categories.update');
        Route::delete('/categorias/{category}', [ActivityCategoryController::class, 'destroy'])->name('categories.destroy');
        Route::post('/avisos', [AgendaController::class, 'storeNotice'])->name('notices.store');
        Route::delete('/avisos/{notice}', [AgendaController::class, 'destroyNotice'])->name('notices.destroy');
    });

    Route::prefix('radio')->name('radio.')->group(function () {
        $r = RadioController::class;
        $p = RadioProgramController::class;
        $o = RadioOperatorController::class;
        Route::get('/', [$r, 'index'])->name('index');
        Route::get('/mi-panel', [RadioOperatorPanelController::class, 'index'])->name('panel');
        Route::post('/mi-panel/avisos/{aviso}/leer', [RadioOperatorPanelController::class, 'leerAviso'])->name('panel.avisos.leer');
        Route::post('/emisiones', [$r, 'storeSlot'])->name('slots.store');
        Route::post('/emisiones/{slot}/cancelar', [$r, 'cancelSlot'])->name('slots.cancel');
        Route::get('/emisiones/{slot}/editar', [$r, 'editSlot'])->name('slots.edit');
        Route::put('/emisiones/{slot}', [$r, 'updateSlot'])->name('slots.update');
        Route::post('/avisos/{aviso}/enviado', [$r, 'marcarWhatsappEnviado'])->name('avisos.enviado');
        Route::get('/configuracion', [RadioConfigController::class, 'edit'])->name('configuracion');
        Route::put('/configuracion', [RadioConfigController::class, 'update'])->name('configuracion.update');
        Route::get('/generar', [$r, 'generarForm'])->name('generar');
        Route::post('/generar/previsualizar', [$r, 'previsualizar'])->name('generar.previsualizar');
        Route::post('/generar', [$r, 'aplicarGeneracion'])->name('generar.aplicar');

        Route::get('/programas', [$p, 'index'])->name('programas.index');
        Route::get('/programas/nuevo', [$p, 'create'])->name('programas.create');
        Route::post('/programas', [$p, 'store'])->name('programas.store');
        Route::get('/programas/{programa}/editar', [$p, 'edit'])->name('programas.edit');
        Route::put('/programas/{programa}', [$p, 'update'])->name('programas.update');
        Route::delete('/programas/{programa}', [$p, 'destroy'])->name('programas.destroy');

        Route::get('/operadores', [$o, 'index'])->name('operadores.index');
        Route::post('/operadores', [$o, 'store'])->name('operadores.store');
        Route::get('/operadores/{operador}/editar', [$o, 'edit'])->name('operadores.edit');
        Route::put('/operadores/{operador}', [$o, 'update'])->name('operadores.update');
        Route::delete('/operadores/{operador}', [$o, 'destroy'])->name('operadores.destroy');
        Route::post('/operadores/{operador}/disponibilidad', [$o, 'storeDisponibilidad'])->name('operadores.disponibilidad.store');
        Route::delete('/operadores/{operador}/disponibilidad/{ventana}', [$o, 'destroyDisponibilidad'])->name('operadores.disponibilidad.destroy');
        Route::post('/operadores/{operador}/cuenta', [$o, 'storeCuenta'])->name('operadores.cuenta.store');
        Route::put('/operadores/{operador}/cuenta', [$o, 'updateCuenta'])->name('operadores.cuenta.update');

        $h = RadioHorasController::class;
        Route::get('/horas', [$h, 'index'])->name('horas.index');
        Route::post('/horas', [$h, 'store'])->name('horas.store');
        Route::post('/horas/importar', [$h, 'importar'])->name('horas.importar');
        Route::put('/horas/tarifa', [$h, 'tarifa'])->name('horas.tarifa');
        Route::post('/horas/liquidar/{operador}', [$h, 'liquidar'])->name('horas.liquidar');
        Route::put('/horas/{hora}', [$h, 'update'])->name('horas.update');
        Route::delete('/horas/{hora}', [$h, 'destroy'])->name('horas.destroy');

        $pg = RadioPagosController::class;
        Route::get('/pagos', [$pg, 'index'])->name('pagos.index');
        Route::post('/pagos', [$pg, 'store'])->name('pagos.store');
        Route::get('/pagos/{pago}', [$pg, 'show'])->name('pagos.show');
        Route::post('/pagos/{pago}/comprobante', [$pg, 'adjuntar'])->name('pagos.adjuntar');
        Route::get('/pagos/{pago}/comprobante', [$pg, 'comprobante'])->name('pagos.comprobante');
        Route::delete('/pagos/{pago}', [$pg, 'destroy'])->name('pagos.destroy');
    });

    Route::prefix('contactos')->name('contacts.')->group(function () {
        $c = ContactController::class;
        Route::get('/', [$c, 'index'])->name('index');
        Route::get('/nuevo', [$c, 'create'])->name('create');
        Route::post('/', [$c, 'store'])->name('store');
        Route::get('/importar', [$c, 'importForm'])->name('import');
        Route::post('/importar', [$c, 'import'])->name('import.store');
        Route::get('/exportar', [$c, 'export'])->name('export');
        Route::post('/grupos', [$c, 'storeGroup'])->name('groups.store');
        Route::post('/grupos/agregar', [$c, 'addToGroup'])->name('groups.add');
        Route::get('/{contact}/editar', [$c, 'edit'])->name('edit');
        Route::put('/{contact}', [$c, 'update'])->name('update');
        Route::delete('/{contact}', [$c, 'destroy'])->name('destroy');
    });

    Route::prefix('formularios')->name('forms.')->group(function () {
        $c = FormSourceController::class;
        Route::get('/', [$c, 'index'])->name('index');
        Route::get('/nuevo', [$c, 'create'])->name('create');
        Route::post('/', [$c, 'store'])->name('store')->middleware('throttle:20,1');
        Route::get('/{form}', [$c, 'show'])->name('show');
        Route::get('/{form}/editar', [$c, 'edit'])->name('edit');
        Route::put('/{form}', [$c, 'update'])->name('update');
        Route::post('/{form}/mapeo', [$c, 'mapping'])->name('mapping');
        Route::post('/{form}/sincronizar', [$c, 'sync'])->name('sync')->middleware('throttle:20,1');
        Route::delete('/{form}', [$c, 'destroy'])->name('destroy');
    });

    Route::prefix('comunicaciones')->name('campaigns.')->group(function () {
        $c = CampaignController::class;
        Route::get('/', [$c, 'index'])->name('index');
        Route::get('/nueva', [$c, 'create'])->name('create');
        Route::post('/', [$c, 'store'])->name('store');
        Route::get('/{campaign}', [$c, 'show'])->name('show');
        Route::post('/{campaign}/enviar', [$c, 'send'])->name('send');
    });

    Route::prefix('mercado')->name('market.')->group(function () {
        $e = EntrepreneurController::class;
        Route::get('/emprendedores', [$e, 'index'])->name('entrepreneurs.index');
        Route::get('/emprendedores/nuevo', [$e, 'create'])->name('entrepreneurs.create');
        Route::post('/emprendedores', [$e, 'store'])->name('entrepreneurs.store');
        Route::post('/emprendedores/grupos', [$e, 'storeGroup'])->name('entrepreneurs.groups.store');
        Route::get('/emprendedores/{entrepreneur}', [$e, 'show'])->name('entrepreneurs.show');
        Route::get('/emprendedores/{entrepreneur}/editar', [$e, 'edit'])->name('entrepreneurs.edit');
        Route::put('/emprendedores/{entrepreneur}', [$e, 'update'])->name('entrepreneurs.update');
        Route::post('/emprendedores/{entrepreneur}/manual-de-marca', [$e, 'brandManual'])->name('entrepreneurs.brand-manual');

        $p = App\Http\Controllers\Market\ProductController::class;
        Route::get('/productos', [$p, 'index'])->name('products.index');
        Route::post('/productos', [$p, 'store'])->name('products.store');
        Route::get('/productos/{product}', [$p, 'show'])->name('products.show');
        Route::put('/productos/{product}', [$p, 'update'])->name('products.update');
        Route::post('/productos/{product}/movimientos', [$p, 'move'])->name('products.move');

        $k = ConsignmentController::class;
        Route::get('/consignaciones', [$k, 'index'])->name('consignments.index');
        Route::get('/consignaciones/nueva', [$k, 'create'])->name('consignments.create');
        Route::post('/consignaciones', [$k, 'store'])->name('consignments.store');
        Route::get('/consignaciones/{consignment}', [$k, 'show'])->name('consignments.show');
        Route::post('/consignaciones/{consignment}/items/{item}/devolver', [$k, 'returnItem'])->name('consignments.return');
        Route::post('/consignaciones/{consignment}/liquidar', [$k, 'settle'])->name('consignments.settle');

        $y = CycleController::class;
        Route::get('/ciclos', [$y, 'index'])->name('cycles.index');
        Route::post('/ciclos', [$y, 'store'])->name('cycles.store');
        Route::get('/ciclos/{cycle}', [$y, 'show'])->name('cycles.show');
        Route::post('/ciclos/{cycle}/estado', [$y, 'updateStatus'])->name('cycles.status');
        Route::post('/ciclos/{cycle}/pedidos', [$y, 'storeOrder'])->name('cycles.orders.store');
        Route::post('/ciclos/{cycle}/pedidos/{order}/entregar', [$y, 'deliver'])->name('cycles.orders.deliver');
        Route::post('/ciclos/{cycle}/pedidos/{order}/cancelar', [$y, 'cancelOrder'])->name('cycles.orders.cancel');
    });

    Route::prefix('documentos')->name('documents.')->group(function () {
        $d = DocumentController::class;
        Route::get('/', [$d, 'index'])->name('index');
        Route::get('/nuevo', [$d, 'create'])->name('create');
        Route::post('/', [$d, 'store'])->name('store');
        Route::get('/{document}', [$d, 'show'])->name('show');
        Route::put('/{document}', [$d, 'update'])->name('update');
        Route::post('/{document}/versiones', [$d, 'storeVersion'])->name('versions.store');
        Route::get('/{document}/versiones/{version}/descargar', [$d, 'download'])->name('download');
    });

    Route::prefix('finanzas-actividades')->name('finance.')->group(function () {
        $f = ActivityFinanceController::class;
        Route::get('/', [$f, 'index'])->name('index');
        Route::post('/reglas', [$f, 'storeRule'])->name('rules.store');
        Route::post('/movimientos/{entry}/anular', [$f, 'voidEntry'])->name('entries.void');
        Route::get('/{type}/{id}', [$f, 'show'])->whereIn('type', ['workshop', 'event'])->whereNumber('id')->name('activity');
        Route::post('/{type}/{id}/regla', [$f, 'setRule'])->whereIn('type', ['workshop', 'event'])->whereNumber('id')->name('activity.rule');
        Route::post('/{type}/{id}/movimientos', [$f, 'storeEntry'])->whereIn('type', ['workshop', 'event'])->whereNumber('id')->name('activity.entries.store');
        Route::post('/{type}/{id}/pagos', [$f, 'storePayout'])->whereIn('type', ['workshop', 'event'])->whereNumber('id')->name('activity.payouts.store');
    });
});
