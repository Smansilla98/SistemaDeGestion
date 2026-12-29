import type { StatusTone } from '@/ui';

import { TABLE_STATUS_LABEL, type Table, type TableStatus } from './api';

export const TABLE_TONE: Record<TableStatus, StatusTone> = {
  LIBRE: 'success',
  OCUPADA: 'primary',
  RESERVADA: 'warning',
  CERRADA: 'neutral',
};

const PLURAL: Record<TableStatus, string> = { LIBRE: 'libres', OCUPADA: 'ocupadas', RESERVADA: 'reservadas', CERRADA: 'cerradas' };

/** Mesa ocupada que pidió la cuenta. */
export function pideCuenta(table: Table): boolean {
  return table.status === 'OCUPADA' && table.billRequestedAt !== null;
}

/** "43 libres · 3 ocupadas · 1 pide la cuenta · 1 reservada" (solo los estados presentes). */
export function tablesSummary(tables: readonly Table[]): string {
  const parts = (['LIBRE', 'OCUPADA', 'RESERVADA', 'CERRADA'] as TableStatus[])
    .map((s) => {
      const n = tables.filter((tb) => tb.status === s).length;
      return n ? `${n} ${n === 1 ? TABLE_STATUS_LABEL[s].toLowerCase() : PLURAL[s]}` : null;
    })
    .filter(Boolean);
  const cuenta = tables.filter(pideCuenta).length;
  if (cuenta) parts.splice(2, 0, `${cuenta} ${cuenta === 1 ? 'pide' : 'piden'} la cuenta`);
  return parts.length ? parts.join(' · ') : 'Sin mesas';
}
