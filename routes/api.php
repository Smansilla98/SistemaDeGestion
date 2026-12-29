<?php

use App\Core\ApiResponse;
use App\Core\ApiRouter;
use App\Core\ApiRouterMercadoRadio;
use App\Http\Controllers\Api\OrderApiController;
use App\Http\Controllers\Api\ProductApiController as LegacyProductApiController;
use App\Http\Controllers\Api\TableApiController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API (prefijo /api, middleware group "api" desde RouteServiceProvider)
|--------------------------------------------------------------------------
*/

/** Health / discovery — evita 404 al abrir /api en el navegador o healthchecks. */
Route::get('/', function () {
    return ApiResponse::success([
        'name' => config('app.name', 'Conurbania'),
        'api' => 'jwt',
        'version' => '1.0',
        'docs' => url('/docs'),
        'endpoints' => [
            'POST /api/auth/login',
            'POST /api/auth/refresh',
            'POST /api/auth/logout',
            'GET  /api/auth/me',
            'GET  /api/tables',
            'GET  /api/orders',
            'GET  /api/products',
            'GET  /api/kitchen/board',
            'GET  /api/cash/summary',
            'POST /api/devices',
        ],
    ], 200, 'API Conurbania OK');
})->name('api.health');

Route::get('/health', function () {
    // La usa el hosting para saber si el servicio responde: sin base de datos no sirve.
    try {
        DB::select('SELECT 1');
    } catch (Throwable) {
        return ApiResponse::error('Base de datos no disponible', 503, 'DB_UNAVAILABLE');
    }

    return ApiResponse::success([
        'status' => 'ok',
        'time' => now()->toIso8601String(),
        // Aditivo (B12): versión mínima de la app móvil. Si la instalada es menor, la app pide actualizar.
        'min_app_version' => config('services.mobile.min_app_version'),
    ]);
})->name('api.health.check');

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

/** Registro de rutas desde tablas (método + URI + middleware). */
$register = static function (array $routes): void {
    foreach ($routes as $route) {
        Route::middleware($route['middleware'])->match($route['methods'], $route['uri'], $route['action']);
    }
};

$register(ApiRouter::authJwtRoutes());
// Antes de sharedRestRoutes: sus rutas fijas (workshops/teachers…) tienen que ganarle a {id}.
$register(ApiRouter::paridadComunidadRoutes());
$register(ApiRouter::sharedRestRoutes());
$register(ApiRouter::adminUserRestRoutes());

/*
| Mercado (emprendedores, productos, consignaciones, ciclos) y administración de Conur TV.
| Bloque propio: ver App\Core\ApiRouterMercadoRadio.
*/
$register(ApiRouterMercadoRadio::routes());

/*
|--------------------------------------------------------------------------
| API v1 legada (Sanctum) — clientes existentes
|--------------------------------------------------------------------------
*/
Route::prefix('v1')->middleware('auth:sanctum')->group(function () {
    Route::prefix('tables')->name('api.tables.')->group(function () {
        Route::get('/', [TableApiController::class, 'index'])->name('index');
        Route::get('/{table}', [TableApiController::class, 'show'])->name('show');
        Route::get('/sector/{sectorId}', [TableApiController::class, 'bySector'])->name('by-sector');
    });

    Route::prefix('orders')->name('api.orders.')->group(function () {
        Route::get('/', [OrderApiController::class, 'index'])->name('index');
        Route::get('/{order}', [OrderApiController::class, 'show'])->name('show');
        Route::post('/', [OrderApiController::class, 'store'])->name('store');
        Route::post('/{order}/items', [OrderApiController::class, 'addItem'])->name('add-item');
    });

    Route::prefix('products')->name('api.products.')->group(function () {
        Route::get('/', [LegacyProductApiController::class, 'index'])->name('index');
        Route::get('/{product}', [LegacyProductApiController::class, 'show'])->name('show');
        Route::get('/category/{categoryId}', [LegacyProductApiController::class, 'byCategory'])->name('by-category');
    });
});
