/** Etiquetas de rol (`config/rbac.php` y `User::roleLabels` de Patuka). */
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
};

export function roleLabel(role: string): string {
  return ROLE_LABELS[role] ?? role.charAt(0) + role.slice(1).toLowerCase().replace(/_/g, ' ');
}
