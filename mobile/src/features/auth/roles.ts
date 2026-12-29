/** Etiquetas de rol (`User::roleLabels`, `app/Models/User.php` de Conurbania). */
const ROLE_LABELS: Record<string, string> = {
  SUPERADMIN: 'Superadministrador',
  ADMIN: 'Administrador',
  GERENTE: 'Gerente',
  CAJERO: 'Cajero',
  MOZO: 'Mozo',
  COCINA: 'Cocina',
  SUPERVISOR: 'Supervisor',
  ENCARGADO: 'Encargado',
  COORDINADOR: 'Coordinador',
  PROFESOR: 'Profesor',
  ALUMNO: 'Alumno',
  EMPRENDEDOR: 'Emprendedor',
  ARTISTA: 'Artista',
  MARKETING: 'Marketing',
  INVENTARIO: 'Inventario',
  OPERADOR_RADIO: 'Operador de radio',
  JEFE_OPERADORES: 'Jefe de operadores',
};

/**
 * Acciones que el servidor decide por rol (OrderPolicy y TablePolicy) y no por permiso del token.
 * Se usan para no mostrar botones que terminan en «sin permiso».
 */
const ORDER_CREATE_ROLES = ['SUPERADMIN', 'ADMIN', 'GERENTE', 'ENCARGADO', 'MOZO'];
const FLOOR_MANAGE_ROLES = ['SUPERADMIN', 'ADMIN', 'GERENTE', 'ENCARGADO'];

/** Abrir pedidos de mesa (el cajero no abre; cocina sólo avanza estados). */
export const canTakeOrders = (role: string | undefined): boolean => !!role && ORDER_CREATE_ROLES.includes(role);
/** Sumar o quitar productos de un pedido abierto: también el cajero, que carga los pedidos rápidos. */
export const canEditOrders = (role: string | undefined): boolean => canTakeOrders(role) || role === 'CAJERO';
/** Crear o eliminar mesas y editar el salón. También, aplicar descuentos a un pedido. */
export const canManageFloor = (role: string | undefined): boolean => !!role && FLOOR_MANAGE_ROLES.includes(role);

/** El mozo sólo cierra pedidos ya cobrados (misma regla que el servidor). */
export const canCloseUnpaid = (role: string | undefined): boolean => role !== 'MOZO';

export function roleLabel(role: string): string {
  return ROLE_LABELS[role] ?? role.charAt(0) + role.slice(1).toLowerCase().replace(/_/g, ' ');
}
