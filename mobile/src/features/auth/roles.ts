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

export function roleLabel(role: string): string {
  return ROLE_LABELS[role] ?? role.charAt(0) + role.slice(1).toLowerCase().replace(/_/g, ' ');
}
