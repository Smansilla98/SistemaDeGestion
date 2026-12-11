import { z } from 'zod';

import { toBool } from '@/core/format/dates';

/**
 * Contrato de auth (API_CONTRACTS §1; en Conurbania `JwtAuthService::userToPublicArray`,
 * `app/Services/JwtAuthService.php:213-236`, y `BranchAccess::toPublicArray`).
 */

export const branchSchema = z.object({
  id: z.number().int(),
  name: z.string(),
  address: z.string().nullable().optional().transform((v) => v ?? null),
  is_main: z.unknown().optional().transform((v) => toBool(v)),
  kind: z.string().nullable().optional().transform((v) => v ?? 'RESTAURANTE'),
});
export type Branch = z.infer<typeof branchSchema>;

/** `modules` es un mapa clave→bool; PHP serializa un mapa vacío como `[]`. */
const modulesSchema = z
  .union([z.record(z.string(), z.unknown()), z.array(z.unknown())])
  .optional()
  .transform((value): Record<string, boolean> => {
    if (!value || Array.isArray(value)) return {};
    return Object.fromEntries(Object.entries(value).map(([k, v]) => [k, toBool(v)]));
  });

export const userSchema = z.object({
  id: z.number().int(),
  name: z.string(),
  username: z.string(),
  email: z.string().nullable().optional().transform((v) => v ?? null),
  role: z.string(),
  restaurant_id: z.number().int().nullable(),
  restaurant_name: z.string().nullable().optional().transform((v) => v ?? null),
  home_restaurant_id: z.number().int().nullable().optional().transform((v) => v ?? null),
  branches: z.array(branchSchema).default([]),
  requires_branch_selection: z.boolean().default(false),
  is_active: z.unknown().optional().transform((v) => (v === undefined ? true : toBool(v))),
  permissions: z.array(z.string()).default([]),
  modules: modulesSchema,
});
export type SessionUser = z.infer<typeof userSchema>;

export const authPayloadSchema = z.object({
  access_token: z.string().min(10),
  token_type: z.string().optional(),
  expires_in: z.number().optional(),
  user: userSchema,
  refresh_token: z.string().min(10),
  refresh_expires_in: z.number().optional(),
});
export type AuthPayload = z.infer<typeof authPayloadSchema>;

export const logoutResultSchema = z.object({ revoked: z.boolean() }).passthrough();

export const loginFormSchema = z.object({
  username: z.string().trim().min(1, 'Ingresá tu usuario.').max(255, 'Máximo 255 caracteres.'),
  password: z.string().min(1, 'Ingresá tu contraseña.'),
});
export type LoginForm = z.infer<typeof loginFormSchema>;
