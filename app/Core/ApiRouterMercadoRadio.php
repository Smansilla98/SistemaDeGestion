<?php

declare(strict_types=1);

namespace App\Core;

use App\Http\Controllers\Api\MarketConsignmentOpsController;
use App\Http\Controllers\Api\MarketCycleOpsController;
use App\Http\Controllers\Api\MarketOpsController;
use App\Http\Controllers\Api\RadioAdminOpsController;
use App\Http\Controllers\Api\RadioHoursOpsController;
use App\Http\Controllers\Api\RadioTeamOpsController;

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

            // Conur TV: grilla semanal y emisiones.
            ['methods' => ['GET'], 'uri' => 'radio/grid', 'action' => [RadioAdminOpsController::class, 'grid'], 'middleware' => $m('permission:radio.view')],
            ['methods' => ['POST'], 'uri' => 'radio/slots', 'action' => [RadioAdminOpsController::class, 'storeSlot'], 'middleware' => $m('permission:radio.create', 'idempotent')],
            ['methods' => ['PUT', 'PATCH'], 'uri' => 'radio/slots/{id}', 'action' => [RadioAdminOpsController::class, 'updateSlot'], 'middleware' => $m('permission:radio.update')],
            ['methods' => ['POST'], 'uri' => 'radio/slots/{id}/cancel', 'action' => [RadioAdminOpsController::class, 'cancelSlot'], 'middleware' => $m('permission:radio.update')],
            // Comparte prefijo con el panel del operador (sin licencia): la licencia se fuerza acá.
            ['methods' => ['POST'], 'uri' => 'radio/avisos/{id}/sent', 'action' => [RadioAdminOpsController::class, 'markWhatsappSent'], 'middleware' => $m('module.license:radio', 'permission:radio.update')],
            // Conur TV: planilla de programas.
            ['methods' => ['GET'], 'uri' => 'radio/programs', 'action' => [RadioAdminOpsController::class, 'programs'], 'middleware' => $m('permission:radio.view')],
            ['methods' => ['POST'], 'uri' => 'radio/programs', 'action' => [RadioAdminOpsController::class, 'storeProgram'], 'middleware' => $m('permission:radio.create')],
            ['methods' => ['GET'], 'uri' => 'radio/programs/{id}', 'action' => [RadioAdminOpsController::class, 'program'], 'middleware' => $m('permission:radio.view')],
            ['methods' => ['PUT', 'PATCH'], 'uri' => 'radio/programs/{id}', 'action' => [RadioAdminOpsController::class, 'updateProgram'], 'middleware' => $m('permission:radio.update')],
            ['methods' => ['DELETE'], 'uri' => 'radio/programs/{id}', 'action' => [RadioAdminOpsController::class, 'destroyProgram'], 'middleware' => $m('permission:radio.delete')],
            // Conur TV: operadores, disponibilidad y cuenta de la app.
            ['methods' => ['GET'], 'uri' => 'radio/operators', 'action' => [RadioTeamOpsController::class, 'index'], 'middleware' => $m('permission:radio.view')],
            ['methods' => ['POST'], 'uri' => 'radio/operators', 'action' => [RadioTeamOpsController::class, 'store'], 'middleware' => $m('permission:radio.create')],
            ['methods' => ['GET'], 'uri' => 'radio/operators/{id}', 'action' => [RadioTeamOpsController::class, 'show'], 'middleware' => $m('permission:radio.view')],
            ['methods' => ['PUT', 'PATCH'], 'uri' => 'radio/operators/{id}', 'action' => [RadioTeamOpsController::class, 'update'], 'middleware' => $m('permission:radio.update')],
            ['methods' => ['DELETE'], 'uri' => 'radio/operators/{id}', 'action' => [RadioTeamOpsController::class, 'destroy'], 'middleware' => $m('permission:radio.delete')],
            ['methods' => ['POST'], 'uri' => 'radio/operators/{id}/availability', 'action' => [RadioTeamOpsController::class, 'storeAvailability'], 'middleware' => $m('permission:radio.update')],
            ['methods' => ['DELETE'], 'uri' => 'radio/operators/{id}/availability/{window}', 'action' => [RadioTeamOpsController::class, 'destroyAvailability'], 'middleware' => $m('permission:radio.update')],
            ['methods' => ['POST'], 'uri' => 'radio/operators/{id}/account', 'action' => [RadioTeamOpsController::class, 'storeAccount'], 'middleware' => $m('permission:radio.cuentas')],
            ['methods' => ['PUT', 'PATCH'], 'uri' => 'radio/operators/{id}/account', 'action' => [RadioTeamOpsController::class, 'updateAccount'], 'middleware' => $m('permission:radio.cuentas')],
            // Conur TV: banco de horas.
            ['methods' => ['GET'], 'uri' => 'radio/hours', 'action' => [RadioHoursOpsController::class, 'index'], 'middleware' => $m('permission:radio.horas')],
            ['methods' => ['POST'], 'uri' => 'radio/hours', 'action' => [RadioHoursOpsController::class, 'store'], 'middleware' => $m('permission:radio.horas', 'idempotent')],
            ['methods' => ['POST'], 'uri' => 'radio/hours/import', 'action' => [RadioHoursOpsController::class, 'import'], 'middleware' => $m('permission:radio.horas')],
            ['methods' => ['PUT'], 'uri' => 'radio/hours/rate', 'action' => [RadioHoursOpsController::class, 'rate'], 'middleware' => $m('permission:radio.pagos')],
            ['methods' => ['POST'], 'uri' => 'radio/hours/settle/{operator}', 'action' => [RadioHoursOpsController::class, 'settle'], 'middleware' => $m('permission:radio.pagos', 'idempotent')],
            ['methods' => ['PUT', 'PATCH'], 'uri' => 'radio/hours/{id}', 'action' => [RadioHoursOpsController::class, 'update'], 'middleware' => $m('permission:radio.horas')],
            ['methods' => ['DELETE'], 'uri' => 'radio/hours/{id}', 'action' => [RadioHoursOpsController::class, 'destroy'], 'middleware' => $m('permission:radio.horas')],
            // Conur TV: pagos con comprobante. Ver un pago o su comprobante: quien maneja pagos o el propio operador.
            ['methods' => ['GET'], 'uri' => 'radio/payments', 'action' => [RadioHoursOpsController::class, 'payments'], 'middleware' => $m('permission:radio.pagos')],
            ['methods' => ['POST'], 'uri' => 'radio/payments', 'action' => [RadioHoursOpsController::class, 'storePayment'], 'middleware' => $m('permission:radio.pagos', 'idempotent')],
            ['methods' => ['GET'], 'uri' => 'radio/payments/{id}', 'action' => [RadioHoursOpsController::class, 'payment'], 'middleware' => $m('permission:radio.pagos,radio.panel')],
            ['methods' => ['POST'], 'uri' => 'radio/payments/{id}/receipt', 'action' => [RadioHoursOpsController::class, 'attachReceipt'], 'middleware' => $m('permission:radio.pagos')],
            ['methods' => ['GET'], 'uri' => 'radio/payments/{id}/receipt', 'action' => [RadioHoursOpsController::class, 'receipt'], 'middleware' => $m('permission:radio.pagos,radio.panel')],
            ['methods' => ['DELETE'], 'uri' => 'radio/payments/{id}', 'action' => [RadioHoursOpsController::class, 'destroyPayment'], 'middleware' => $m('permission:radio.pagos')],
        ];
    }
}
