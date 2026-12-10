import type { StatusTone } from '@/ui';

import type { TableStatus } from './api';

export const TABLE_TONE: Record<TableStatus, StatusTone> = {
  LIBRE: 'success',
  OCUPADA: 'danger',
  RESERVADA: 'warning',
  CERRADA: 'neutral',
};
