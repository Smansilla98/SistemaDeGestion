-- Diagnóstico y recuperación de pedidos/mesas afectados por una PUESTA A PUNTO.
-- La puesta a punto cancela TODOS los pedidos activos (ABIERTO, ENVIADO, LISTO, ENTREGADO...),
-- cierra sesiones y libera mesas. No borra pagos ni movimientos de caja.
--
-- ORDEN: 1) correr la sección DIAGNÓSTICO (sólo lectura). 2) revisar. 3) sólo después,
-- la sección RECUPERACIÓN, dentro de una transacción, primero con ROLLBACK.

-- =====================================================================
-- 1) DIAGNÓSTICO (solo lectura). Reemplazar :restaurant_id y la fecha.
-- =====================================================================
SELECT sr.id AS reset_id, sr.created_at, sr.user_id, sr.orders_cancelled,
       sr.orders_cancelled_total_cents, sr.sessions_closed, sr.tables_freed, sr.products_adjusted
FROM stock_resets sr
WHERE sr.restaurant_id = :restaurant_id
  AND sr.created_at >= '2026-12-07 00:00:00'
ORDER BY sr.created_at;

-- Pedidos cancelados por la puesta a punto, con el estado en el que estaban y lo que ya se había cobrado.
SELECT o.id AS order_id, o.number, o.table_id, o.total,
       osc.from_status AS estado_previo, osc.reason, osc.created_at AS cancelado_en,
       COALESCE((SELECT SUM(p.amount) FROM payments p WHERE p.order_id = o.id), 0) AS ya_cobrado
FROM order_status_changes osc
JOIN orders o ON o.id = osc.order_id
WHERE osc.to_status = 'CANCELADO'
  AND osc.reason LIKE 'Puesta a punto #%'
  AND o.restaurant_id = :restaurant_id
ORDER BY osc.created_at;

-- Ítems de esos pedidos (para rearmar la comanda si hiciera falta).
SELECT oi.order_id, oi.product_name_snapshot, oi.quantity, oi.subtotal, oi.status
FROM order_items oi
WHERE oi.order_id IN (
    SELECT osc.order_id FROM order_status_changes osc
    WHERE osc.to_status = 'CANCELADO' AND osc.reason LIKE 'Puesta a punto #%'
)
ORDER BY oi.order_id, oi.id;

-- Sesiones de mesa cerradas por la puesta a punto.
SELECT ts.id, ts.table_id, ts.status, ts.started_at, ts.ended_at
FROM table_sessions ts
WHERE ts.restaurant_id = :restaurant_id
  AND ts.ended_at >= '2026-12-07 00:00:00'
  AND ts.status = 'CERRADA';

-- Cantidades anteriores de stock por producto (antes de cada puesta a punto).
SELECT sri.stock_reset_id, sri.product_id, sri.previous_quantity, sri.counted_quantity
FROM stock_reset_items sri
JOIN stock_resets sr ON sr.id = sri.stock_reset_id
WHERE sr.restaurant_id = :restaurant_id
  AND sr.created_at >= '2026-12-07 00:00:00';

-- =====================================================================
-- 2) RECUPERACIÓN (NO ejecutar sin revisar el diagnóstico).
--    Reabre sólo los pedidos cancelados por la puesta a punto que NO tenían cobros.
--    Los que tenían cobros parciales hay que decidirlos a mano: ya hay dinero registrado.
-- =====================================================================
START TRANSACTION;

-- Pedidos a restaurar: último cambio a CANCELADO por puesta a punto, sin pagos.
CREATE TEMPORARY TABLE tmp_pedidos_recuperables AS
SELECT osc.order_id, osc.from_status
FROM order_status_changes osc
JOIN orders o ON o.id = osc.order_id
WHERE osc.to_status = 'CANCELADO'
  AND osc.reason LIKE 'Puesta a punto #%'
  AND o.restaurant_id = :restaurant_id
  AND o.created_at >= '2026-12-07 00:00:00'
  AND NOT EXISTS (SELECT 1 FROM payments p WHERE p.order_id = o.id);

UPDATE orders o
JOIN tmp_pedidos_recuperables t ON t.order_id = o.id
SET o.status = t.from_status, o.closed_at = NULL
WHERE o.status = 'CANCELADO';

INSERT INTO order_status_changes (order_id, from_status, to_status, user_id, reason, created_at)
SELECT t.order_id, 'CANCELADO', t.from_status, NULL, 'Recuperado tras puesta a punto (script)', NOW()
FROM tmp_pedidos_recuperables t;

-- Revisar: SELECT COUNT(*) FROM tmp_pedidos_recuperables;  luego COMMIT; o ROLLBACK;
ROLLBACK;
-- COMMIT;
