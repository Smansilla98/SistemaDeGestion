import { cashApi } from '@/features/cash/api';
import { catalogApi } from '@/features/catalog/api';
import { ordersApi } from '@/features/orders/api';
import { tablesApi } from '@/features/tables/api';
import { isApiError } from '@/services/api/errors';

import { done, expectError, loginAs, ok, ulid } from './harness';

(async () => {
  await loginAs('caja', 'caja123');
  const before = await cashApi.summary();
  ok('caja cerrada al inicio', before.session === null);
  const regs = await cashApi.registers();
  const openKey = ulid();
  await cashApi.open(regs[0]!.id, 500000, openKey);
  await cashApi.open(regs[0]!.id, 500000, openKey).then(
    (r) => ok('abrir caja idempotente', r.replayed, `replayed=${r.replayed}`),
    (e) => ok('abrir caja idempotente', false, isApiError(e) ? `${e.code} ${e.message}` : String(e)),
  );
  const s1 = await cashApi.summary();
  ok('caja abierta con esperado por medio', s1.session?.initialAmount === 500000 && s1.expected_by_method?.EFECTIVO === 500000, JSON.stringify(s1.expected_by_method));

  await loginAs('mozo', 'mozo123');
  const products = await catalogApi.sellable();
  const table = (await tablesApi.list()).find((t) => t.status === 'LIBRE')!;
  await ordersApi.create({ tableId: table.id, lines: [{ productId: products[0]!.id, variantId: null, quantity: 2 }] }, ulid());
  const cuenta = await tablesApi.cuenta(table.id);
  const methods = await cashApi.paymentMethods();
  ok('medios activos', methods.length > 0, methods.map((m) => m.type).join(','));
  await expectError('no-efectivo que supera el total', () => cashApi.payTable(table.id, [{ method: 'DEBITO', amount: cuenta.total + 100 }], null, ulid()), 'PAY_ERROR');
  const payKey = ulid();
  const pays = [{ method: 'DEBITO', amount: 10000, operationNumber: 'op-77' }, { method: 'EFECTIVO', amount: cuenta.total - 10000 + 50000 }];
  const paid = await cashApi.payTable(table.id, pays, null, payKey);
  ok('el mozo cobra la mesa dividida con vuelto', paid.data.change === 50000, `vuelto ${paid.data.change}`);
  const again = await cashApi.payTable(table.id, pays, null, payKey);
  ok('reintento del cobro no cobra dos veces', again.replayed);
  ok('mesa libre tras cobrar', (await tablesApi.list()).find((t) => t.id === table.id)!.status === 'LIBRE');

  // En Patuka el CAJERO tiene orders.write (config/rbac.php): sí puede vender. COCINA no tiene cash.write.
  await expectError('COCINA no puede hacer venta rápida (sin cash.write)', () => loginAs('cocina', 'cocina123').then(() => cashApi.quickSale({ customerName: 'X', lines: [{ productId: products[0]!.id, variantId: null, quantity: 1 }], payments: [{ method: 'EFECTIVO', amount: products[0]!.price }] }, ulid())), 'FORBIDDEN');
  await loginAs('mozo', 'mozo123');
  const qk = ulid();
  const sale = await cashApi.quickSale({ customerName: 'Juana', lines: [{ productId: products[0]!.id, variantId: null, quantity: 1 }], payments: [{ method: 'EFECTIVO', amount: products[0]!.price + 1000 }] }, qk);
  ok('venta rápida con vuelto', sale.data.change === 1000, sale.data.number);
  const sale2 = await cashApi.quickSale({ customerName: 'Juana', lines: [{ productId: products[0]!.id, variantId: null, quantity: 1 }], payments: [{ method: 'EFECTIVO', amount: products[0]!.price + 1000 }] }, qk);
  ok('venta rápida idempotente', sale2.replayed && sale2.data.order_id === sale.data.order_id);
  await loginAs('caja', 'caja123');
  const mk = ulid();
  await cashApi.movement({ type: 'EGRESO', amount: 20000, description: 'Hielo', sessionId: s1.session!.id }, mk);
  await loginAs('mozo', 'mozo123');
  const counter = await ordersApi.create({ customerName: 'Mostrador', lines: [{ productId: products[1]!.id, variantId: null, quantity: 1 }] }, ulid());
  const partial = await ordersApi.pay(counter.data.id, { payment_method: 'EFECTIVO', amount: 1 }, ulid());
  ok('pago parcial de pedido sin mesa', partial.data.status !== 'CERRADO' && partial.data.paid === 100);
  await loginAs('caja', 'caja123');
  const detail = await cashApi.sessionDetail(s1.session!.id);
  ok('detalle con movimientos y cobros', detail.movements.length === 1 && detail.payments.length >= 3, `${detail.payments.length} cobros`);
  await cashApi.deleteMovement(detail.movements[0]!.id);
  const s2 = await cashApi.summary();
  const exp = s2.expected_by_method ?? {};
  await expectError('cierre con diferencia sin motivo', () => cashApi.close({ counts: { ...exp, EFECTIVO: (exp.EFECTIVO ?? 0) - 500 }, reasons: {} }, ulid()), 'VALIDATION_ERROR');
  const closed = await cashApi.close({ counts: { ...exp, EFECTIVO: (exp.EFECTIVO ?? 0) - 500 }, reasons: { EFECTIVO: 'Faltó cambio' }, notes: 'e2e' }, ulid());
  ok('cierre con arqueo', closed.data.status === 'CERRADA' && closed.data.difference === -500, `diferencia ${closed.data.difference}`);
  const hist = await cashApi.sessionDetail(s1.session!.id);
  ok('historial con arqueo', hist.counts.some((c) => c.reason === 'Faltó cambio'));
  done();
})().catch((e) => {
  console.log('FAIL excepción', e);
  process.exitCode = 1;
});
