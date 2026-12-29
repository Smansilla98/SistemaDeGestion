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

use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\CashRegister\CashRegisterController;
use App\Http\Controllers\InteractiveTutorialController;
use App\Http\Controllers\Kitchen\KitchenController;
use App\Http\Controllers\Order\OrderController;
use App\Http\Controllers\PrivacyPolicyController;
use App\Http\Controllers\Table\TableController;

/*
|--------------------------------------------------------------------------
| Rutas de Autenticación
|--------------------------------------------------------------------------
*/

Route::get('/privacidad', [PrivacyPolicyController::class, 'show'])->name('privacy');
Route::get('/privacidad.pdf', [PrivacyPolicyController::class, 'pdf'])->name('privacy.pdf');

// Web pública del espacio: talleres, agenda e inscripción online. Con sesión iniciada, al panel.
Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('dashboard')
        : app(\App\Http\Controllers\PublicSiteController::class)->home();
})->name('home');
Route::get('/taller/{workshop}', [\App\Http\Controllers\PublicSiteController::class, 'workshop'])->name('public.workshop');
Route::post('/taller/{workshop}/inscripcion', [\App\Http\Controllers\PublicSiteController::class, 'enroll'])
    ->middleware('throttle:6,1')->name('public.enroll');
Route::get('/nodo/{cycle}', [\App\Http\Controllers\PublicNodoController::class, 'show'])->whereNumber('cycle')->name('public.nodo');
Route::post('/nodo/{cycle}', [\App\Http\Controllers\PublicNodoController::class, 'store'])->whereNumber('cycle')
    ->middleware('throttle:6,1')->name('public.nodo.order');

Route::get('/login', [AuthController::class, 'showLoginForm'])->name('login');
Route::post('/login', [AuthController::class, 'login']);
Route::get('/register', [AuthController::class, 'showRegisterForm'])->name('register');
Route::post('/register', [AuthController::class, 'register']);
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

// Elección de sucursal: paso posterior al login para quien opera más de una.
Route::middleware('auth')->group(function () {
    Route::get('/sucursal', [\App\Http\Controllers\Branch\BranchController::class, 'select'])->name('branch.select');
    Route::post('/sucursal', [\App\Http\Controllers\Branch\BranchController::class, 'store'])->name('branch.store');
    // Modo día/noche de cada usuario (invierte blanco y negro en todo el panel).
    Route::post('/preferencias/tema', \App\Http\Controllers\Web\ThemeController::class)->name('preferences.theme');
});

/*
|--------------------------------------------------------------------------
| Rutas Protegidas
|--------------------------------------------------------------------------
*/

// Sesión en JSON para las islas React: sólo `auth` (sin entry.choice, que redirige a HTML).
Route::middleware('auth')->get('/json/sesion', \App\Http\Controllers\Web\SessionJsonController::class)->name('json.session');

Route::middleware(['auth', 'entry.choice', 'module.license'])->group(function () {

    Route::get('/entrada', [\App\Http\Controllers\Entry\EntryController::class, 'choose'])->name('entry.choose');
    Route::post('/entrada/demo', [\App\Http\Controllers\Entry\EntryController::class, 'demo'])->name('entry.demo');
    Route::post('/entrada/centro-cultural', [\App\Http\Controllers\Entry\EntryController::class, 'culture'])->name('entry.culture');
    Route::get('/entrada/modulos', [\App\Http\Controllers\Entry\EntryController::class, 'modules'])->name('entry.modules');
    Route::post('/entrada/modulos', [\App\Http\Controllers\Entry\EntryController::class, 'storeModules'])->name('entry.modules.store');
    Route::get('/entrada/presupuesto', [\App\Http\Controllers\Entry\EntryController::class, 'quote'])->name('entry.quote');
    Route::get('/entrada/presupuesto.pdf', [\App\Http\Controllers\Entry\EntryController::class, 'quotePdf'])->name('entry.quote.pdf');

    // Dashboard
    Route::get('/dashboard', [\App\Http\Controllers\DashboardController::class, 'index'])->name('dashboard');

    // Manual de uso: cada rol ve primero el suyo y puede consultar los demás.
    Route::get('/manual/{rol?}', \App\Http\Controllers\Manual\ManualController::class)->name('manual');

    // Notificaciones (campana y listado)
    Route::prefix('notifications')->name('notifications.')->group(function () {
        Route::get('/', [\App\Http\Controllers\NotificationController::class, 'index'])->name('index');
        Route::get('/preferencias', [\App\Http\Controllers\Community\MessageController::class, 'preferences'])->name('preferences');
        Route::get('/probar', [\App\Http\Controllers\NotificationTestController::class, 'index'])->name('test')->middleware('role:ADMIN,GERENTE');
        Route::post('/probar', [\App\Http\Controllers\NotificationTestController::class, 'send'])->name('test.send')->middleware(['role:ADMIN,GERENTE', 'throttle:10,1']);
        Route::post('/preferencias', [\App\Http\Controllers\Community\MessageController::class, 'savePreferences'])->name('preferences.save');
        Route::get('/{id}/read', [\App\Http\Controllers\NotificationController::class, 'markAsRead'])->name('read');
        Route::post('/read-all', [\App\Http\Controllers\NotificationController::class, 'markAllAsRead'])->name('read-all');
    });

    /*
    |--------------------------------------------------------------------------
    | Tutoriales (PDFs)
    |--------------------------------------------------------------------------
    */
    Route::prefix('tutorials')->name('tutorials.')->group(function () {
        Route::get('/', [\App\Http\Controllers\TutorialController::class, 'index'])->name('index');
        Route::post('/', [\App\Http\Controllers\TutorialController::class, 'store'])->name('store')->middleware('role:ADMIN,GERENTE');
        Route::delete('/{filename}', [\App\Http\Controllers\TutorialController::class, 'destroy'])->name('destroy')->middleware('role:ADMIN,GERENTE')->where('filename', '[^/]+');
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
        Route::get('/{table}/edit', [TableController::class, 'edit'])->name('edit');
        Route::get('/{table}/reserve', [\App\Http\Controllers\TableReservationController::class, 'create'])->name('reserve');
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
        Route::post('/{table}/reserve', [\App\Http\Controllers\TableReservationController::class, 'store'])->name('reserve.store');
        Route::put('/{table}/status', [TableController::class, 'updateStatus'])->name('update-status');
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
            Route::get('/kitchen', [\App\Http\Controllers\Order\OrderPrintController::class, 'kitchenTicket'])->name('kitchen');
            Route::get('/kitchen/auto', [\App\Http\Controllers\Order\OrderPrintController::class, 'kitchenTicketAuto'])->name('kitchen.auto');
            Route::get('/comanda', [\App\Http\Controllers\Order\OrderPrintController::class, 'comanda'])->name('comanda');
            Route::get('/invoice', [\App\Http\Controllers\Order\OrderPrintController::class, 'invoice'])->name('invoice');
            Route::get('/ticket', [\App\Http\Controllers\Order\OrderPrintController::class, 'ticket'])->name('ticket');
            Route::get('/item/{item}/ticket', [\App\Http\Controllers\Order\OrderPrintController::class, 'itemTicket'])->name('item-ticket');
            Route::get('/item/{item}/ticket/auto', [\App\Http\Controllers\Order\OrderPrintController::class, 'itemTicketAuto'])->name('item-ticket.auto');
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
        Route::get('/orders/{order}/print-comanda-data', [\App\Http\Controllers\Api\OrderApiController::class, 'printComandaData'])->name('orders.print-comanda-data');
    });

    /*
    |--------------------------------------------------------------------------
    | Gestión de Eventos
    |--------------------------------------------------------------------------
    */
    Route::prefix('events')->name('events.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Event\EventController::class, 'index'])->name('index');
        Route::get('/create', [\App\Http\Controllers\Event\EventController::class, 'create'])->name('create');
        Route::post('/', [\App\Http\Controllers\Event\EventController::class, 'store'])->name('store');
        Route::get('/{event}', [\App\Http\Controllers\Event\EventController::class, 'show'])->name('show');
        Route::get('/{event}/edit', [\App\Http\Controllers\Event\EventController::class, 'edit'])->name('edit');
        Route::put('/{event}', [\App\Http\Controllers\Event\EventController::class, 'update'])->name('update');
        Route::delete('/{event}', [\App\Http\Controllers\Event\EventController::class, 'destroy'])->name('destroy');
        Route::post('/{event}/etapas', [\App\Http\Controllers\Event\EventStageController::class, 'store'])->name('stages.store');
        Route::put('/{event}/etapas/{stage}', [\App\Http\Controllers\Event\EventStageController::class, 'update'])->name('stages.update');
        Route::delete('/{event}/etapas/{stage}', [\App\Http\Controllers\Event\EventStageController::class, 'destroy'])->name('stages.destroy');
        Route::put('/{event}/que-vende-la-casa', [\App\Http\Controllers\Event\EventVendorController::class, 'houseSells'])->name('house-sells');
        Route::post('/{event}/puestos', [\App\Http\Controllers\Event\EventVendorController::class, 'store'])->name('vendors.store');
        Route::put('/{event}/puestos/{vendor}', [\App\Http\Controllers\Event\EventVendorController::class, 'update'])->name('vendors.update');
        Route::post('/{event}/puestos/{vendor}/cobrar', [\App\Http\Controllers\Event\EventVendorController::class, 'collect'])->name('vendors.collect');
        Route::delete('/{event}/puestos/{vendor}', [\App\Http\Controllers\Event\EventVendorController::class, 'destroy'])->name('vendors.destroy');
    });

    /*
    |--------------------------------------------------------------------------
    | Gestión de Tipos de Descuentos
    |--------------------------------------------------------------------------
    */
    Route::prefix('discount-types')->name('discount-types.')->middleware('role:ADMIN')->group(function () {
        Route::get('/', [\App\Http\Controllers\DiscountType\DiscountTypeController::class, 'index'])->name('index');
        Route::get('/create', [\App\Http\Controllers\DiscountType\DiscountTypeController::class, 'create'])->name('create');
        Route::post('/', [\App\Http\Controllers\DiscountType\DiscountTypeController::class, 'store'])->name('store');
        Route::get('/{discountType}/edit', [\App\Http\Controllers\DiscountType\DiscountTypeController::class, 'edit'])->name('edit');
        Route::put('/{discountType}', [\App\Http\Controllers\DiscountType\DiscountTypeController::class, 'update'])->name('update');
        Route::delete('/{discountType}', [\App\Http\Controllers\DiscountType\DiscountTypeController::class, 'destroy'])->name('destroy');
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
        Route::get('/', [\App\Http\Controllers\Category\CategoryController::class, 'index'])->name('index');
        Route::get('/create', [\App\Http\Controllers\Category\CategoryController::class, 'create'])->name('create');
        Route::post('/', [\App\Http\Controllers\Category\CategoryController::class, 'store'])->name('store');
        Route::get('/{category}', [\App\Http\Controllers\Category\CategoryController::class, 'show'])->name('show');
        Route::get('/{category}/edit', [\App\Http\Controllers\Category\CategoryController::class, 'edit'])->name('edit');
        Route::put('/{category}', [\App\Http\Controllers\Category\CategoryController::class, 'update'])->name('update');
        Route::delete('/{category}', [\App\Http\Controllers\Category\CategoryController::class, 'destroy'])->name('destroy');
    });

    /*
    |--------------------------------------------------------------------------
    | Gestión de Sectores (Solo ADMIN)
    |--------------------------------------------------------------------------
    */
    Route::prefix('sectors')->name('sectors.')->middleware('role:ADMIN')->group(function () {
        Route::get('/', [\App\Http\Controllers\Sector\SectorController::class, 'index'])->name('index');
        Route::get('/create', [\App\Http\Controllers\Sector\SectorController::class, 'create'])->name('create');
        Route::post('/', [\App\Http\Controllers\Sector\SectorController::class, 'store'])->name('store');
        Route::get('/{sector}', [\App\Http\Controllers\Sector\SectorController::class, 'show'])->name('show');
        Route::get('/{sector}/edit', [\App\Http\Controllers\Sector\SectorController::class, 'edit'])->name('edit');
        Route::put('/{sector}', [\App\Http\Controllers\Sector\SectorController::class, 'update'])->name('update');
        Route::delete('/{sector}', [\App\Http\Controllers\Sector\SectorController::class, 'destroy'])->name('destroy');

        // Rutas para items de subsectores
        Route::post('/{sector}/items', [\App\Http\Controllers\Sector\SectorController::class, 'storeItem'])->name('items.store');
        Route::delete('/{sector}/items/{item}', [\App\Http\Controllers\Sector\SectorController::class, 'destroyItem'])->name('items.destroy');
    });

    Route::prefix('menus-especiales')->name('special-menus.')->group(function () {
        $sm = \App\Http\Controllers\Product\SpecialMenuController::class;
        Route::get('/', [$sm, 'index'])->name('index');
        Route::post('/', [$sm, 'store'])->name('store');
        Route::get('/{specialMenu}', [$sm, 'show'])->name('show');
        Route::put('/{specialMenu}', [$sm, 'update'])->name('update');
        Route::post('/{specialMenu}/productos', [$sm, 'saveItems'])->name('items');
        Route::delete('/{specialMenu}', [$sm, 'destroy'])->name('destroy');
    });

    Route::prefix('products')->name('products.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Product\ProductController::class, 'index'])->name('index');
        Route::get('/create', [\App\Http\Controllers\Product\ProductController::class, 'create'])->name('create');
        Route::post('/', [\App\Http\Controllers\Product\ProductController::class, 'store'])->name('store');
        // Matriz de precios (antes de /{product} para no colisionar)
        Route::get('/bulk-pricing', [\App\Http\Controllers\Product\ProductController::class, 'bulkPricing'])->name('bulk-pricing');
        Route::put('/bulk-pricing', [\App\Http\Controllers\Product\ProductController::class, 'bulkPricingUpdate'])->name('bulk-pricing.update');
        Route::get('/{product}', [\App\Http\Controllers\Product\ProductController::class, 'show'])->name('show');
        Route::get('/{product}/edit', [\App\Http\Controllers\Product\ProductController::class, 'edit'])->name('edit');
        Route::put('/{product}', [\App\Http\Controllers\Product\ProductController::class, 'update'])->name('update');
        Route::post('/{product}/ingredients', [\App\Http\Controllers\Product\ProductController::class, 'storeIngredient'])->name('ingredients.store');
        Route::delete('/{product}/ingredients/{ingredient}', [\App\Http\Controllers\Product\ProductController::class, 'destroyIngredient'])->name('ingredients.destroy');
        Route::put('/{product}/serving', [\App\Http\Controllers\Product\ProductController::class, 'updateServing'])->name('serving.update');
        Route::post('/{product}/variants', [\App\Http\Controllers\Product\ProductController::class, 'storeVariant'])->name('variants.store');
        Route::put('/{product}/variants/{modifier}', [\App\Http\Controllers\Product\ProductController::class, 'updateVariant'])->name('variants.update');
        Route::delete('/{product}/variants/{modifier}', [\App\Http\Controllers\Product\ProductController::class, 'destroyVariant'])->name('variants.destroy');
        Route::post('/{product}/variants/{modifier}/ingredients', [\App\Http\Controllers\Product\ProductController::class, 'storeVariantIngredient'])->name('variants.ingredients.store');
        Route::delete('/{product}/variants/{modifier}/ingredients/{ingredient}', [\App\Http\Controllers\Product\ProductController::class, 'destroyVariantIngredient'])->name('variants.ingredients.destroy');
        Route::delete('/{product}', [\App\Http\Controllers\Product\ProductController::class, 'destroy'])->name('destroy');
    });

    /*
    |--------------------------------------------------------------------------
    | Control de Stock
    |--------------------------------------------------------------------------
    */
    Route::prefix('stock')->name('stock.')->middleware('role:ADMIN,GERENTE,ENCARGADO,CAJERO,MOZO')->group(function () {
        Route::get('/', [\App\Http\Controllers\Stock\StockController::class, 'index'])->name('index');
        Route::get('/movements', [\App\Http\Controllers\Stock\StockController::class, 'movements'])->name('movements');
        Route::get('/movements/create', [\App\Http\Controllers\Stock\StockController::class, 'createMovement'])->name('create-movement');
        Route::post('/movements', [\App\Http\Controllers\Stock\StockController::class, 'storeMovement'])->name('store-movement');
    });

    // Listado unificado (Productos y stock): movimientos y mínimo del stock del bar desde el mismo lugar.
    Route::prefix('stock/espacio')->name('stock.espacio.')->middleware('role:ADMIN,GERENTE,ENCARGADO,CAJERO,MOZO')->group(function () {
        $e = \App\Http\Controllers\Stock\StockEspacioController::class;
        Route::post('/movimiento', [$e, 'movement'])->name('movement');
        Route::put('/productos/{product}/minimo', [$e, 'minimo'])->name('minimo')->middleware('role:ADMIN,GERENTE,ENCARGADO');
    });

    // Puesta a punto: frena pedidos, baja lo activo y fija el stock real contado.
    Route::prefix('stock/puesta-a-punto')->name('stock.reset.')->middleware('role:ADMIN,GERENTE,ENCARGADO')->group(function () {
        Route::get('/', [\App\Http\Controllers\Stock\StockResetController::class, 'index'])->name('index');
        Route::post('/', [\App\Http\Controllers\Stock\StockResetController::class, 'store'])->name('store');
    });

    Route::prefix('stock')->name('stock.')->middleware('role:MOZO,ADMIN,GERENTE,SUPERADMIN')->group(function () {
        Route::get('/mozo/ingreso-insumos', [\App\Http\Controllers\Stock\StockController::class, 'mozoInsumoCreate'])->name('mozo-insumos.create');
        Route::post('/mozo/ingreso-insumos', [\App\Http\Controllers\Stock\StockController::class, 'mozoInsumoStore'])->name('mozo-insumos.store');
    });

    /*
    |--------------------------------------------------------------------------
    | Rutas Mobile (/m)
    |--------------------------------------------------------------------------
    */
    Route::prefix('m')->name('m.')->group(function () {
        // En el celular se usa la misma web que en la computadora (Patuka). Las rutas viejas
        // quedan sólo para que los enlaces guardados lleven a la pantalla equivalente.
        Route::redirect('/dashboard', '/dashboard')->name('dashboard');

        Route::prefix('pedidos')->name('pedidos.')->group(function () {
            Route::get('/', fn () => redirect()->route('tables.index'))->name('index');
            Route::get('/{id}', fn (string $id) => redirect()->route('orders.show', $id))->whereNumber('id')->name('show');
        });

        Route::prefix('caja')->name('caja.')->group(function () {
            Route::get('/', fn () => redirect()->route('cash-register.index'))->name('resumen');
        });
    });

    /*
    |--------------------------------------------------------------------------
    | Reportes
    |--------------------------------------------------------------------------
    */
    Route::prefix('printers')->name('printers.')->middleware('role:ADMIN')->group(function () {
        Route::get('/', [\App\Http\Controllers\PrinterController::class, 'index'])->name('index');
        Route::get('/create', [\App\Http\Controllers\PrinterController::class, 'create'])->name('create');
        Route::post('/', [\App\Http\Controllers\PrinterController::class, 'store'])->name('store');
        Route::get('/{printer}/edit', [\App\Http\Controllers\PrinterController::class, 'edit'])->name('edit');
        Route::put('/{printer}', [\App\Http\Controllers\PrinterController::class, 'update'])->name('update');
        Route::delete('/{printer}', [\App\Http\Controllers\PrinterController::class, 'destroy'])->name('destroy');
        Route::post('/{printer}/test', [\App\Http\Controllers\PrinterController::class, 'test'])->name('test');
    });

    Route::delete('/reports/sales/cash-sessions/{session}', [\App\Http\Controllers\Report\ReportController::class, 'destroyCashSession'])
        ->name('reports.sales.destroy-cash-session')
        ->middleware('role:SUPERADMIN');

    /*
    |--------------------------------------------------------------------------
    | Monitor de uso de módulos (solo SUPERADMIN)
    |--------------------------------------------------------------------------
    */
    Route::prefix('module-usage')->name('module-usage.')->middleware('role:SUPERADMIN')->group(function () {
        Route::get('/', [\App\Http\Controllers\ModuleUsage\ModuleUsageController::class, 'index'])->name('index');
        Route::post('/', [\App\Http\Controllers\ModuleUsage\ModuleUsageController::class, 'updateLicenses'])->name('update');
    });

    Route::prefix('reports')->name('reports.')->middleware('role:ADMIN,GERENTE,CAJERO')->group(function () {
        Route::get('/', [\App\Http\Controllers\Report\ReportController::class, 'index'])->name('index');
        Route::get('/sales', [\App\Http\Controllers\Report\ReportController::class, 'sales'])->name('sales');
        Route::get('/sales/export', [\App\Http\Controllers\Report\ReportController::class, 'exportSales'])->name('sales.export');
        Route::get('/sales/export-pdf', [\App\Http\Controllers\Report\ReportController::class, 'exportSalesPdf'])->name('sales.export-pdf');
        Route::get('/products', [\App\Http\Controllers\Report\ReportController::class, 'products'])->name('products');
        Route::get('/products/export', [\App\Http\Controllers\Report\ReportController::class, 'exportProducts'])->name('products.export');
        Route::get('/orders/export', [\App\Http\Controllers\Report\ReportController::class, 'exportOrders'])->name('orders.export');
        Route::get('/staff', [\App\Http\Controllers\Report\ReportController::class, 'staff'])->name('staff');
    });

    /*
    |--------------------------------------------------------------------------
    | Gestión de Usuarios (Solo ADMIN)
    |--------------------------------------------------------------------------
    */
    Route::prefix('users')->name('users.')->middleware('role:ADMIN,GERENTE')->group(function () {
        Route::get('/', [\App\Http\Controllers\User\UserController::class, 'index'])->name('index');
        Route::get('/create', [\App\Http\Controllers\User\UserController::class, 'create'])->name('create');
        Route::post('/', [\App\Http\Controllers\User\UserController::class, 'store'])->name('store');
        Route::get('/{user}', [\App\Http\Controllers\User\UserController::class, 'show'])->name('show');
        Route::post('/{user}/reset-password', [\App\Http\Controllers\User\UserController::class, 'resetTemporaryPassword'])->name('reset-password');
        Route::get('/{user}/edit', [\App\Http\Controllers\User\UserController::class, 'edit'])->name('edit');
        Route::put('/{user}', [\App\Http\Controllers\User\UserController::class, 'update'])->name('update');
        Route::delete('/{user}', [\App\Http\Controllers\User\UserController::class, 'destroy'])->name('destroy');
    });

    /*
    |--------------------------------------------------------------------------
    | Gastos Fijos
    |--------------------------------------------------------------------------
    */
    Route::prefix('fixed-expenses')->name('fixed-expenses.')->group(function () {
        Route::get('/', [\App\Http\Controllers\FixedExpense\FixedExpenseController::class, 'index'])->name('index');
        Route::get('/create', [\App\Http\Controllers\FixedExpense\FixedExpenseController::class, 'create'])->name('create');
        Route::post('/', [\App\Http\Controllers\FixedExpense\FixedExpenseController::class, 'store'])->name('store');
        Route::get('/{fixedExpense}', [\App\Http\Controllers\FixedExpense\FixedExpenseController::class, 'show'])->name('show');
        Route::get('/{fixedExpense}/edit', [\App\Http\Controllers\FixedExpense\FixedExpenseController::class, 'edit'])->name('edit');
        Route::put('/{fixedExpense}', [\App\Http\Controllers\FixedExpense\FixedExpenseController::class, 'update'])->name('update');
        Route::delete('/{fixedExpense}', [\App\Http\Controllers\FixedExpense\FixedExpenseController::class, 'destroy'])->name('destroy');
    });

    /*
    |--------------------------------------------------------------------------
    | Actividades Recurrentes
    |--------------------------------------------------------------------------
    */
    Route::prefix('recurring-activities')->name('recurring-activities.')->group(function () {
        Route::get('/', [\App\Http\Controllers\RecurringActivity\RecurringActivityController::class, 'index'])->name('index');
        Route::get('/create', [\App\Http\Controllers\RecurringActivity\RecurringActivityController::class, 'create'])->name('create');
        Route::post('/', [\App\Http\Controllers\RecurringActivity\RecurringActivityController::class, 'store'])->name('store');
        Route::get('/{recurringActivity}', [\App\Http\Controllers\RecurringActivity\RecurringActivityController::class, 'show'])->name('show');
        Route::get('/{recurringActivity}/edit', [\App\Http\Controllers\RecurringActivity\RecurringActivityController::class, 'edit'])->name('edit');
        Route::put('/{recurringActivity}', [\App\Http\Controllers\RecurringActivity\RecurringActivityController::class, 'update'])->name('update');
        Route::delete('/{recurringActivity}', [\App\Http\Controllers\RecurringActivity\RecurringActivityController::class, 'destroy'])->name('destroy');
    });

    /*
    |--------------------------------------------------------------------------
    | Configuración (Solo ADMIN)
    |--------------------------------------------------------------------------
    */
    Route::prefix('configuration')->name('configuration.')->middleware('role:ADMIN,GERENTE')->group(function () {
        Route::get('/', [\App\Http\Controllers\ConfigurationController::class, 'index'])->name('index');
        Route::post('/visual', [\App\Http\Controllers\ConfigurationController::class, 'updateVisual'])->name('update-visual');
        Route::post('/web-publica', [\App\Http\Controllers\ConfigurationController::class, 'updatePublic'])->name('update-public');

        // Editor de la página principal por secciones (encabezado, contenido y pie).
        Route::prefix('web-publica')->name('public-page.')->controller(\App\Http\Controllers\PublicPageController::class)->group(function () {
            Route::get('/editor', 'edit')->name('edit');
            Route::get('/vista-previa', 'preview')->name('preview');
            Route::post('/secciones', 'store')->name('store');
            Route::post('/restablecer', 'reset')->name('reset');
            Route::put('/secciones/{section}', 'update')->name('update')->where('section', '[a-z0-9]+');
            Route::post('/secciones/{section}/mover', 'move')->name('move')->where('section', '[a-z0-9]+');
            Route::post('/secciones/{section}/visibilidad', 'toggle')->name('toggle')->where('section', '[a-z0-9]+');
            Route::post('/secciones/{section}/duplicar', 'duplicate')->name('duplicate')->where('section', '[a-z0-9]+');
            Route::delete('/secciones/{section}', 'destroy')->name('destroy')->where('section', '[a-z0-9]+');
        });
        Route::post('/reset-database', [\App\Http\Controllers\ConfigurationController::class, 'resetDatabase'])->name('reset-database');
        Route::post('/backups', [\App\Http\Controllers\BackupController::class, 'store'])->name('backups.store')->middleware('throttle:3,10');
        Route::get('/backups/{file}', [\App\Http\Controllers\BackupController::class, 'download'])->name('backups.download')->where('file', '[A-Za-z0-9._-]+');

        Route::prefix('payment-methods')->name('payment-methods.')->group(function () {
            Route::get('/', [\App\Http\Controllers\PaymentMethodConfigurationController::class, 'index'])->name('index');
            Route::post('/{type}', [\App\Http\Controllers\PaymentMethodConfigurationController::class, 'update'])->name('update');
            Route::post('/{config}/disable', [\App\Http\Controllers\PaymentMethodConfigurationController::class, 'disable'])->name('disable');
        });
    });

    /*
    |--------------------------------------------------------------------------
    | Sucursales del grupo (solo ADMIN)
    |--------------------------------------------------------------------------
    */
    Route::prefix('branches')->name('branches.')->middleware('role:ADMIN')->group(function () {
        Route::get('/', [\App\Http\Controllers\Branch\BranchController::class, 'index'])->name('index');
        Route::post('/', [\App\Http\Controllers\Branch\BranchController::class, 'create'])->name('create');
        Route::put('/{branch}', [\App\Http\Controllers\Branch\BranchController::class, 'update'])->name('update');
    });

    /*
    |--------------------------------------------------------------------------
    | Permisos por rol y por usuario (solo ADMIN)
    |--------------------------------------------------------------------------
    */
    Route::prefix('permissions')->name('permissions.')->middleware('role:ADMIN')->group(function () {
        Route::get('/', [\App\Http\Controllers\PermissionController::class, 'index'])->name('index');
        Route::post('/role', [\App\Http\Controllers\PermissionController::class, 'updateRole'])->name('update-role');
        Route::post('/user', [\App\Http\Controllers\PermissionController::class, 'updateUser'])->name('update-user');
        Route::get('/user/{user}/matrix', [\App\Http\Controllers\PermissionController::class, 'userMatrix'])->name('user-matrix');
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
        Route::get('/', [\App\Http\Controllers\Community\OrganizationController::class, 'show'])->name('show');
        Route::post('/tipo', [\App\Http\Controllers\Community\OrganizationController::class, 'updateKind'])->name('kind');
        Route::post('/miembros', [\App\Http\Controllers\Community\OrganizationController::class, 'storeMember'])->name('members.store');
        Route::patch('/miembros/{membership}', [\App\Http\Controllers\Community\OrganizationController::class, 'updateMember'])->name('members.update');
    });

    Route::prefix('mensajes')->name('messages.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Community\MessageController::class, 'index'])->name('index');
        Route::get('/nuevo', [\App\Http\Controllers\Community\MessageController::class, 'create'])->name('create');
        Route::post('/', [\App\Http\Controllers\Community\MessageController::class, 'store'])->name('store')->middleware('throttle:30,1');
        Route::get('/{message}', [\App\Http\Controllers\Community\MessageController::class, 'show'])->name('show');
    });

    Route::view('/mapa', 'mapa.index')->name('mapa.index');

    Route::prefix('tareas')->name('tareas.')->group(function () {
        $t = \App\Http\Controllers\Tareas\TareasController::class;
        Route::get('/', [$t, 'index'])->name('index');
        Route::post('/', [$t, 'store'])->name('store');
        Route::get('/configurar', [$t, 'configurar'])->name('configurar');
        Route::post('/areas', [$t, 'storeArea'])->name('areas.store');
        Route::put('/areas/{area}', [$t, 'updateArea'])->name('areas.update');
        Route::put('/areas/{area}/responsables', [$t, 'syncResponsables'])->name('areas.responsables');
        Route::post('/areas/{area}/plantillas', [$t, 'storePlantilla'])->name('plantillas.store');
        Route::put('/plantillas/{plantilla}/activo', [$t, 'togglePlantilla'])->name('plantillas.toggle');
        Route::put('/{tarea}', [$t, 'resolver'])->name('resolver');
    });

    Route::prefix('talleres')->name('workshops.')->group(function () {
        $c = \App\Http\Controllers\Community\WorkshopController::class;
        Route::get('/', [$c, 'index'])->name('index')->middleware('perm:workshops.view');
        Route::get('/rentabilidad', [$c, 'rentabilidad'])->name('rentabilidad')->middleware('perm:workshops.view');
        Route::get('/nuevo', [$c, 'create'])->name('create');
        Route::post('/', [$c, 'store'])->name('store');
        Route::get('/{workshop}', [$c, 'show'])->name('show');
        Route::get('/{workshop}/editar', [$c, 'edit'])->name('edit');
        Route::put('/{workshop}', [$c, 'update'])->name('update');
        Route::delete('/{workshop}', [$c, 'destroy'])->name('destroy');
        Route::post('/{workshop}/inscripciones', [$c, 'enroll'])->name('enroll');
        Route::post('/{workshop}/consumos', [$c, 'storeConsumo'])->name('consumos.store');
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
        Route::get('/', [\App\Http\Controllers\Community\AgendaController::class, 'index'])->name('index');
        Route::get('/categorias', [\App\Http\Controllers\Community\ActivityCategoryController::class, 'index'])->name('categories.index');
        Route::post('/categorias', [\App\Http\Controllers\Community\ActivityCategoryController::class, 'store'])->name('categories.store');
        Route::put('/categorias/{category}', [\App\Http\Controllers\Community\ActivityCategoryController::class, 'update'])->name('categories.update');
        Route::delete('/categorias/{category}', [\App\Http\Controllers\Community\ActivityCategoryController::class, 'destroy'])->name('categories.destroy');
        Route::post('/avisos', [\App\Http\Controllers\Community\AgendaController::class, 'storeNotice'])->name('notices.store');
        Route::delete('/avisos/{notice}', [\App\Http\Controllers\Community\AgendaController::class, 'destroyNotice'])->name('notices.destroy');
    });

    Route::prefix('contactos')->name('contacts.')->group(function () {
        $c = \App\Http\Controllers\Community\ContactController::class;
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
        $c = \App\Http\Controllers\Community\FormSourceController::class;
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
        $c = \App\Http\Controllers\Community\CampaignController::class;
        Route::get('/', [$c, 'index'])->name('index');
        Route::get('/nueva', [$c, 'create'])->name('create');
        Route::post('/', [$c, 'store'])->name('store');
        Route::get('/{campaign}', [$c, 'show'])->name('show');
        Route::post('/{campaign}/enviar', [$c, 'send'])->name('send');
    });

    Route::prefix('mercado')->name('market.')->group(function () {
        $e = \App\Http\Controllers\Market\EntrepreneurController::class;
        Route::get('/emprendedores', [$e, 'index'])->name('entrepreneurs.index');
        Route::get('/emprendedores/nuevo', [$e, 'create'])->name('entrepreneurs.create');
        Route::post('/emprendedores', [$e, 'store'])->name('entrepreneurs.store');
        Route::post('/emprendedores/grupos', [$e, 'storeGroup'])->name('entrepreneurs.groups.store');
        Route::get('/emprendedores/{entrepreneur}', [$e, 'show'])->name('entrepreneurs.show');
        Route::get('/emprendedores/{entrepreneur}/editar', [$e, 'edit'])->name('entrepreneurs.edit');
        Route::put('/emprendedores/{entrepreneur}', [$e, 'update'])->name('entrepreneurs.update');
        Route::post('/emprendedores/{entrepreneur}/manual-de-marca', [$e, 'brandManual'])->name('entrepreneurs.brand-manual');

        $p = \App\Http\Controllers\Market\ProductController::class;
        Route::get('/productos', [$p, 'index'])->name('products.index');
        Route::post('/productos', [$p, 'store'])->name('products.store');
        Route::get('/productos/{product}', [$p, 'show'])->name('products.show');
        Route::get('/productos/{product}/editar', [$p, 'edit'])->name('products.edit');
        Route::put('/productos/{product}', [$p, 'update'])->name('products.update');
        Route::put('/productos/{product}/minimo', [$p, 'minimo'])->name('products.minimo');
        Route::post('/productos/{product}/movimientos', [$p, 'move'])->name('products.move');

        $k = \App\Http\Controllers\Market\ConsignmentController::class;
        Route::get('/consignaciones', [$k, 'index'])->name('consignments.index');
        Route::get('/consignaciones/nueva', [$k, 'create'])->name('consignments.create');
        Route::post('/consignaciones', [$k, 'store'])->name('consignments.store');
        Route::get('/consignaciones/{consignment}', [$k, 'show'])->name('consignments.show');
        Route::post('/consignaciones/{consignment}/items/{item}/vendido', [$k, 'sellItem'])->name('consignments.sell');
        Route::post('/consignaciones/{consignment}/items/{item}/devolver', [$k, 'returnItem'])->name('consignments.return');
        Route::post('/consignaciones/{consignment}/liquidar', [$k, 'settle'])->name('consignments.settle');

        $y = \App\Http\Controllers\Market\CycleController::class;
        Route::get('/ciclos', [$y, 'index'])->name('cycles.index');
        Route::post('/ciclos', [$y, 'store'])->name('cycles.store');
        Route::get('/ciclos/{cycle}', [$y, 'show'])->name('cycles.show');
        Route::post('/ciclos/{cycle}/estado', [$y, 'updateStatus'])->name('cycles.status');
        Route::post('/ciclos/{cycle}/oferta', [$y, 'saveOffer'])->name('cycles.offer');
        Route::post('/ciclos/{cycle}/pedidos', [$y, 'storeOrder'])->name('cycles.orders.store');
        Route::post('/ciclos/{cycle}/pedidos/{order}/entregar', [$y, 'deliver'])->name('cycles.orders.deliver');
        Route::post('/ciclos/{cycle}/pedidos/{order}/cancelar', [$y, 'cancelOrder'])->name('cycles.orders.cancel');
    });

    Route::prefix('guia-de-comunicacion')->name('guide.')->group(function () {
        $gc = \App\Http\Controllers\Community\GuideController::class;
        Route::get('/', [$gc, 'index'])->name('index');
        Route::post('/guia-base', [$gc, 'install'])->name('install');
        Route::get('/nueva', [$gc, 'create'])->name('create');
        Route::post('/', [$gc, 'store'])->name('store');
        Route::get('/{section}/editar', [$gc, 'edit'])->name('edit');
        Route::put('/{section}', [$gc, 'update'])->name('update');
        Route::delete('/{section}', [$gc, 'destroy'])->name('destroy');
        Route::post('/{section}/mover', [$gc, 'move'])->name('move');
    });

    // Diseño: editor OpenDesign (SPA) + su API (resources/opendesign, DesignEditorController)
    Route::prefix('diseno')->name('design.')->group(function () {
        $g = \App\Http\Controllers\Design\DesignEditorController::class;
        Route::get('/', [$g, 'app'])->name('index');
        Route::get('/design/{id}', [$g, 'app'])->whereNumber('id')->name('editor');
        Route::get('/medios/{path}', [$g, 'media'])->where('path', '.*')->name('media');
        Route::prefix('api')->name('api.')->group(function () use ($g) {
            Route::get('designs', [$g, 'index'])->name('index');
            Route::post('designs', [$g, 'store'])->name('store');
            Route::get('designs/{design}', [$g, 'show'])->whereNumber('design')->name('show');
            Route::put('designs/{design}', [$g, 'update'])->whereNumber('design')->name('update');
            Route::delete('designs/{design}', [$g, 'destroy'])->whereNumber('design')->name('destroy');
            Route::post('designs/{design}/pages', [$g, 'storePage'])->whereNumber('design')->name('pages.store');
            Route::post('pages/{page}/duplicate', [$g, 'duplicatePage'])->whereNumber('page')->name('pages.duplicate');
            Route::put('pages/{page}', [$g, 'updatePage'])->whereNumber('page')->name('pages.update');
            Route::delete('pages/{page}', [$g, 'destroyPage'])->whereNumber('page')->name('pages.destroy');
            Route::get('templates', [$g, 'templates'])->name('templates');
            Route::get('templates/{id}', [$g, 'template'])->name('template');
            Route::post('uploads', [$g, 'upload'])->middleware('throttle:60,1')->name('uploads');
            Route::get('marca', [$g, 'brand'])->name('brand');
            Route::post('marca/kit', [$g, 'kitStore'])->middleware('throttle:30,1')->name('kit.store');
            Route::delete('marca/kit/{kit}', [$g, 'kitDestroy'])->whereNumber('kit')->name('kit.destroy');
        });
    });

    Route::prefix('documentos')->name('documents.')->group(function () {
        $d = \App\Http\Controllers\Documents\DocumentController::class;
        Route::get('/', [$d, 'index'])->name('index');
        Route::get('/nuevo', [$d, 'create'])->name('create');
        Route::post('/', [$d, 'store'])->name('store');
        Route::get('/{document}', [$d, 'show'])->name('show');
        Route::put('/{document}', [$d, 'update'])->name('update');
        Route::post('/{document}/versiones', [$d, 'storeVersion'])->name('versions.store');
        Route::get('/{document}/versiones/{version}/descargar', [$d, 'download'])->name('download');
    });

    Route::prefix('finanzas-actividades')->name('finance.')->group(function () {
        $f = \App\Http\Controllers\Finance\ActivityFinanceController::class;
        Route::get('/', [$f, 'index'])->name('index');
        Route::post('/reglas', [$f, 'storeRule'])->name('rules.store');
        Route::post('/movimientos/{entry}/anular', [$f, 'voidEntry'])->name('entries.void');
        Route::get('/{type}/{id}', [$f, 'show'])->whereIn('type', ['workshop', 'event'])->whereNumber('id')->name('activity');
        Route::post('/{type}/{id}/regla', [$f, 'setRule'])->whereIn('type', ['workshop', 'event'])->whereNumber('id')->name('activity.rule');
        Route::post('/{type}/{id}/movimientos', [$f, 'storeEntry'])->whereIn('type', ['workshop', 'event'])->whereNumber('id')->name('activity.entries.store');
        Route::post('/{type}/{id}/pagos', [$f, 'storePayout'])->whereIn('type', ['workshop', 'event'])->whereNumber('id')->name('activity.payouts.store');
    });
});
