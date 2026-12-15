<?php

declare(strict_types=1);

namespace App\Core;

use App\Http\Controllers\Api\MarketConsignmentOpsController;
use App\Http\Controllers\Api\MarketCycleOpsController;
use App\Http\Controllers\Api\MarketOpsController;

/**
 * Rutas JWT de Mercado y de la administración de Conur TV (paridad con /mercado y /radio de la web).
 * Mismos middlewares que ApiRouter::sharedRestRoutes(); la licencia sale de config/sellable_modules.php.
 *
 * @phpstan-import-type RouteDef from ApiRouter
 */
final class ApiRouterMercadoRadio
{
    /**
     * @return list<RouteDef>
     */
    public static function routes(): array
    {
        $jwt = ['jwt.auth', 'module.license', 'throttle:jwt-api', 'api.etag', 'api.format'];
        $m = static fn (string ...$extra): array => array_merge($jwt, $extra);

        return [
            // Mercado: emprendedores.
            ['methods' => ['GET'], 'uri' => 'market/entrepreneurs', 'action' => [MarketOpsController::class, 'entrepreneurs'], 'middleware' => $m('permission:market.read')],
            ['methods' => ['POST'], 'uri' => 'market/entrepreneurs', 'action' => [MarketOpsController::class, 'storeEntrepreneur'], 'middleware' => $m('permission:market.create', 'idempotent')],
            ['methods' => ['GET'], 'uri' => 'market/entrepreneurs/{id}', 'action' => [MarketOpsController::class, 'entrepreneur'], 'middleware' => $m('permission:market.read')],
            ['methods' => ['PUT', 'PATCH'], 'uri' => 'market/entrepreneurs/{id}', 'action' => [MarketOpsController::class, 'updateEntrepreneur'], 'middleware' => $m('permission:market.update')],
            // Mercado: productos y stock.
            ['methods' => ['GET'], 'uri' => 'market/products', 'action' => [MarketOpsController::class, 'products'], 'middleware' => $m('permission:market.read')],
            ['methods' => ['POST'], 'uri' => 'market/products', 'action' => [MarketOpsController::class, 'storeProduct'], 'middleware' => $m('permission:market.create', 'idempotent')],
            ['methods' => ['GET'], 'uri' => 'market/products/{id}', 'action' => [MarketOpsController::class, 'product'], 'middleware' => $m('permission:market.read')],
            ['methods' => ['PUT', 'PATCH'], 'uri' => 'market/products/{id}', 'action' => [MarketOpsController::class, 'updateProduct'], 'middleware' => $m('permission:market.update')],
            ['methods' => ['POST'], 'uri' => 'market/products/{id}/movements', 'action' => [MarketOpsController::class, 'storeMovement'], 'middleware' => $m('permission:market.update', 'idempotent')],
            // Mercado: consignaciones y liquidación.
            ['methods' => ['GET'], 'uri' => 'market/consignments', 'action' => [MarketConsignmentOpsController::class, 'index'], 'middleware' => $m('permission:market.read')],
            ['methods' => ['POST'], 'uri' => 'market/consignments', 'action' => [MarketConsignmentOpsController::class, 'store'], 'middleware' => $m('permission:market.create', 'idempotent')],
            ['methods' => ['GET'], 'uri' => 'market/consignments/{id}', 'action' => [MarketConsignmentOpsController::class, 'show'], 'middleware' => $m('permission:market.read')],
            ['methods' => ['POST'], 'uri' => 'market/consignments/{id}/items/{item}/return', 'action' => [MarketConsignmentOpsController::class, 'returnItem'], 'middleware' => $m('permission:market.update', 'idempotent')],
            ['methods' => ['POST'], 'uri' => 'market/consignments/{id}/settle', 'action' => [MarketConsignmentOpsController::class, 'settle'], 'middleware' => $m('permission:market.settle', 'idempotent')],
            // Mercado: ciclos de pedido.
            ['methods' => ['GET'], 'uri' => 'market/cycles', 'action' => [MarketCycleOpsController::class, 'index'], 'middleware' => $m('permission:market.read')],
            ['methods' => ['POST'], 'uri' => 'market/cycles', 'action' => [MarketCycleOpsController::class, 'store'], 'middleware' => $m('permission:market.create', 'idempotent')],
            ['methods' => ['GET'], 'uri' => 'market/cycles/{id}', 'action' => [MarketCycleOpsController::class, 'show'], 'middleware' => $m('permission:market.read')],
            ['methods' => ['POST'], 'uri' => 'market/cycles/{id}/status', 'action' => [MarketCycleOpsController::class, 'updateStatus'], 'middleware' => $m('permission:market.update')],
            ['methods' => ['POST'], 'uri' => 'market/cycles/{id}/orders', 'action' => [MarketCycleOpsController::class, 'storeOrder'], 'middleware' => $m('permission:market.update', 'idempotent')],
            ['methods' => ['POST'], 'uri' => 'market/cycles/{id}/orders/{order}/deliver', 'action' => [MarketCycleOpsController::class, 'deliver'], 'middleware' => $m('permission:market.update', 'idempotent')],
            ['methods' => ['POST'], 'uri' => 'market/cycles/{id}/orders/{order}/cancel', 'action' => [MarketCycleOpsController::class, 'cancelOrder'], 'middleware' => $m('permission:market.update')],
        ];
    }
}
