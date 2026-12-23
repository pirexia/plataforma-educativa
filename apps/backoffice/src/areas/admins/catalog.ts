import type { PlatformAdmin, PlatformRole } from '@/api/types'

export const ROLES: PlatformRole[] = ['soporte', 'operaciones', 'comercial', 'superadministrador']

/**
 * La API no informa de la invitación: una cuenta que nunca ha entrado ni tiene segundo factor no tiene todavía contraseña
 * utilizable (se crea con una que nadie conoce y la fija el canje, `api.md §2.2`).
 */
export const activationPending = (admin: PlatformAdmin): boolean =>
  admin.last_login_at === null && !admin.mfa_enrolled

export const selectClass =
  'border-input bg-background focus-visible:ring-ring/50 aria-invalid:border-destructive min-h-11 w-full rounded-md border px-3 text-sm outline-none focus-visible:ring-3'
