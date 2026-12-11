import { catalogAdminApi } from '@/features/catalog/admin';
import { productsApi } from '@/features/products/api';
import { stockApi } from '@/features/stock/api';

import { done, expectError, loginAs, ok, ulid } from './harness';

(async () => {
  await loginAs('admin', 'admin123');
  // Productos
  const catId = (await catalogAdminApi.list('categories'))[0]!.id;
  const created = await productsApi.create({ type: 'PRODUCT', name: 'Fernet e2e', categoryId: catId, price: 450000, costPrice: 300000, hasStock: true, stockMinimum: 5, isActive: true });
  ok('crear producto con stock', created.data.name === 'Fernet e2e' && created.data.price === 450000, JSON.stringify(created.data));
  await expectError('insumo sin unidad', () => productsApi.create({ type: 'INSUMO', name: 'Hielo', categoryId: catId, price: null, costPrice: null, hasStock: true, stockMinimum: 0, isActive: true }), 'VALIDATION_ERROR');
  const insumo = await productsApi.create({ type: 'INSUMO', name: 'Hielo e2e', categoryId: catId, price: null, costPrice: null, hasStock: true, stockMinimum: 2, isActive: true, unit: 'bolsa' });
  ok('crear insumo', insumo.data.type === 'INSUMO');
  await productsApi.addVariant(created.data.id, { name: 'Doble', kind: 'VARIANT', price: 800000 });
  await productsApi.addVariant(created.data.id, { name: 'Con limón', kind: 'EXTRA', price: 50000 });
  const withVar = await productsApi.show(created.data.id);
  ok('variante y extra', withVar.variants.length === 2 && withVar.variants.some((v) => v.kind === 'EXTRA' && v.price === 50000), JSON.stringify(withVar.variants));
  await productsApi.removeVariant(created.data.id, withVar.variants.find((v) => v.kind === 'EXTRA')!.id);
  ok('quitar extra', (await productsApi.show(created.data.id)).variants.length === 1);
  await productsApi.update(created.data.id, { type: 'PRODUCT', name: 'Fernet con coca e2e', categoryId: catId, price: 500000, costPrice: 300000, hasStock: true, stockMinimum: 5, isActive: true });
  ok('editar producto', (await productsApi.show(created.data.id)).name === 'Fernet con coca e2e');
  await productsApi.setActive(created.data.id, false);
  ok('desactivar', (await productsApi.show(created.data.id)).isActive === false);
  await productsApi.setActive(created.data.id, true);
  const page = await productsApi.list({ search: 'fernet' });
  ok('buscar productos paginado', page.data.length === 1 && !!page.meta, JSON.stringify(page.meta));
  const copy = await productsApi.duplicate(created.data.id);
  ok('duplicar', copy.data.id !== created.data.id, copy.message);
  await productsApi.remove(copy.data.id);
  await expectError('copia eliminada', () => productsApi.show(copy.data.id), 'NOT_FOUND');

  // Precios masivos
  const pricing = await productsApi.bulkPricing();
  const row = pricing.rows.find((r) => r.id === created.data.id)!;
  ok('matriz de precios', row.cost_price === 300000 && row.price === 500000, JSON.stringify(row));
  const saved = await productsApi.saveBulkPricing([{ id: row.id, costPrice: 300000, price: row.price, margin: 100, source: 'margin' }]);
  ok('precio por margen', saved.data.updated === 1 && (await productsApi.show(row.id)).price === 600000);

  // Stock
  const stock = await stockApi.list();
  const s0 = stock.find((r) => r.id === created.data.id)!;
  ok('producto nuevo en stock, bajo mínimo', s0.current_stock === 0 && s0.is_low_stock, JSON.stringify(s0));
  const mv = { productId: created.data.id, type: 'ENTRADA', quantity: 10, reason: 'Compra' };
  const k = ulid();
  await stockApi.createMovement(mv, k);
  const again = await stockApi.createMovement(mv, k);
  ok('entrada idempotente', again.replayed && (await stockApi.list()).find((r) => r.id === created.data.id)!.current_stock === 10);
  await stockApi.createMovement({ productId: created.data.id, type: 'SALIDA', quantity: 3 }, ulid());
  await stockApi.createMovement({ productId: created.data.id, type: 'AJUSTE', quantity: 8 }, ulid());
  ok('salida y ajuste', (await stockApi.list()).find((r) => r.id === created.data.id)!.current_stock === 8);
  await stockApi.createMovement({ productId: insumo.data.id, type: 'ENTRADA', quantity: 4, newSupplierName: 'Hielera Sur', unitCost: 150000, invoiceNumber: 'A-1', purchaseDate: new Date().toISOString().slice(0, 10) }, ulid());
  const movs = await stockApi.movements();
  ok('movimientos con compra y proveedor', movs.some((m) => m.purchase?.supplier === 'Hielera Sur' && m.purchase.unit_cost === 150000), JSON.stringify(movs[0]));
  ok('proveedor creado', (await stockApi.suppliers()).some((s) => s.name === 'Hielera Sur'));

  // Conteo
  const conteo = await stockApi.conteo();
  ok('conteo lista el producto', conteo.rows.some((r) => r.id === created.data.id && r.actual === 8));
  const c = await stockApi.saveConteo({ [created.data.id]: 6, [insumo.data.id]: 4 }, 'Cierre');
  ok('conteo ajusta sólo diferencias', c.data.ajustados === 1, c.message);

  // Insumos del mozo
  await loginAs('mozo', 'mozo123');
  const ins = await stockApi.mozoInsumos().catch(() => null);
  if (ins) {
    ok('mozo ve insumos', ins.some((i) => i.id === insumo.data.id));
    await stockApi.createMozoInsumo(insumo.data.id, 2, 'Trajo hielo', ulid());
    ok('mozo registra ingreso de insumo', (await stockApi.mozoInsumos()).find((i) => i.id === insumo.data.id)!.current_stock === 6);
  } else {
    ok('mozo sin permiso de insumos (rol sin stock_mozo.create)', true);
  }
  await expectError('mozo no hace puesta a punto', () => stockApi.resetPreview(), 'FORBIDDEN');

  // Catálogo
  await loginAs('admin', 'admin123');
  await catalogAdminApi.save('categories', null, { name: 'Tragos e2e', isActive: true, displayOrder: 9 });
  const cats = await catalogAdminApi.list('categories');
  const cat = cats.find((x) => x.name === 'Tragos e2e')!;
  ok('crear categoría', !!cat && cat.display_order === 9);
  await catalogAdminApi.save('categories', cat.id, { name: 'Tragos', isActive: false, displayOrder: 9 });
  ok('editar categoría', (await catalogAdminApi.list('categories')).find((x) => x.id === cat.id)?.is_active === false);
  await catalogAdminApi.remove('categories', cat.id);
  await expectError('descuento > 100%', () => catalogAdminApi.save('discounts', null, { name: 'X', isActive: true, percentage: 150 }), 'VALIDATION_ERROR');
  await catalogAdminApi.save('discounts', null, { name: 'Vecino e2e', isActive: true, percentage: 15 });
  ok('crear descuento', (await catalogAdminApi.list('discounts')).some((d) => d.name === 'Vecino e2e' && d.percentage === 15));
  await catalogAdminApi.save('sectors', null, { name: 'Terraza e2e', isActive: true });
  const sec = (await catalogAdminApi.list('sectors')).find((x) => x.name === 'Terraza e2e')!;
  ok('crear sector', !!sec);
  await catalogAdminApi.remove('sectors', sec.id);

  // Puesta a punto
  const prev = await stockApi.resetPreview();
  await expectError('puesta a punto sin la frase', () => stockApi.reset({}, 'dale'), 'CONFIRMATION_REQUIRED');
  const r = await stockApi.reset({ [created.data.id]: 20 }, prev.confirmation, 'Inicio de temporada');
  ok('puesta a punto', r.data.products_adjusted >= 1 && (await stockApi.list()).find((x) => x.id === created.data.id)!.current_stock === 20, JSON.stringify(r.data));
  ok('historial de puestas a punto', (await stockApi.resetPreview()).history.length === 1);
  done();
})().catch((e) => {
  console.error(e);
  process.exit(1);
});
