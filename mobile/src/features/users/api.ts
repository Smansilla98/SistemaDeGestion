import { z } from 'zod';

import { zBool, zList, zStr } from '@/core/schemas/common';
import { http } from '@/services/api/http';

/** Usuarios y permisos (`UserController`, `PermissionOpsController`). */

export const userSchema = z.looseObject({ id: z.number(), name: z.string(), username: z.string(), email: zStr, role: z.string(), is_active: zBool.catch(true), last_login_at: zStr });
export type AdminUser = z.infer<typeof userSchema>;

const moduleSchema = z.looseObject({ key: z.string(), label: z.string(), actions: z.array(z.string()) });
export type PermissionModule = z.infer<typeof moduleSchema>;

export const permissionModulesSchema = z.looseObject({
  modules: z.array(moduleSchema),
  action_labels: z.record(z.string(), z.string()).catch({}),
  roles: z.array(z.string()).catch([]),
  matrix_by_role: z.record(z.string(), z.record(z.string(), z.boolean())).catch({}),
});
export type PermissionModules = z.infer<typeof permissionModulesSchema>;

export const userMatrixSchema = z.looseObject({
  user: z.looseObject({ id: z.number(), name: z.string(), username: zStr, role: z.string() }),
  matrix: z.record(z.string(), z.boolean()),
  overrides: z.preprocess((v) => (Array.isArray(v) && v.length === 0 ? {} : v), z.record(z.string(), z.unknown())).catch({}),
  modules: z.array(moduleSchema),
  action_labels: z.record(z.string(), z.string()).catch({}),
});
export type UserMatrix = z.infer<typeof userMatrixSchema>;

export type UserInput = { name: string; username: string; email?: string; password?: string; role: string; isActive: boolean };

const body = (u: UserInput, isNew: boolean) => ({
  name: u.name.trim(),
  username: u.username.trim(),
  email: u.email?.trim() || null,
  role: u.role,
  is_active: u.isActive,
  ...(isNew || u.password ? { password: u.password } : {}),
});

/** Todas las claves "modulo.accion" de la matriz. */
export const permissionKeys = (modules: PermissionModule[]) => modules.flatMap((m) => m.actions.map((a) => `${m.key}.${a}`));

/** El backend toma lo que falta como `false`: siempre se manda la matriz completa. */
export function fullMatrix(modules: PermissionModule[], values: Record<string, boolean>): Record<string, boolean> {
  return Object.fromEntries(permissionKeys(modules).map((k) => [k, !!values[k]]));
}

export const usersApi = {
  list: () => http.get('/users', zList(userSchema), { query: { per_page: 200 } }),
  show: (id: number) => http.get(`/users/${id}`, userSchema),
  create: (u: UserInput) => http.send('POST', '/users', body(u, true), userSchema),
  update: (id: number, u: UserInput) => http.send('PUT', `/users/${id}`, body(u, false), userSchema),
  resetPassword: (id: number) => http.send('POST', `/users/${id}/reset-password`, {}, z.looseObject({ temporary_password: z.string() })),
  remove: (id: number) => http.send('DELETE', `/users/${id}`, undefined, z.unknown()),
  modules: () => http.get('/permissions/modules', permissionModulesSchema),
  userMatrix: (id: number) => http.get(`/permissions/users/${id}/matrix`, userMatrixSchema),
  saveUserPermissions: (userId: number, modules: PermissionModule[], values: Record<string, boolean>) =>
    http.send('POST', '/permissions/user', { user_id: userId, permissions: fullMatrix(modules, values) }, z.unknown()),
  saveRolePermissions: (role: string, modules: PermissionModule[], values: Record<string, boolean>) =>
    http.send('POST', '/permissions/role', { role, permissions: fullMatrix(modules, values) }, z.unknown()),
};
