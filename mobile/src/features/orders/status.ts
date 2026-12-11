import type { StatusTone } from '@/ui';

import type { OrderStatus } from './api';

export const ORDER_TONE: Record<OrderStatus, StatusTone> = {
  ABIERTO: 'info',
  ENVIADO: 'warning',
  EN_PREPARACION: 'warning',
  LISTO: 'success',
  ENTREGADO: 'neutral',
  CERRADO: 'neutral',
  CANCELADO: 'danger',
};
