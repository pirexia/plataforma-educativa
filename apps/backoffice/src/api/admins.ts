/** `REQ-BO-007`, `api.md §2.2`: administradores de plataforma (P-60). La reautenticación la pide el `403` en el cliente HTTP. */
import type { DataTablePageResponse, DataTableQuery } from '@/data-table'
import { apiFetch } from './client'
import type { NewPlatformAdmin, PlatformAdmin, PlatformAdminStatus, PlatformRole } from './types'

const path = (publicId: string, suffix = '') => `/admins/${encodeURIComponent(publicId)}${suffix}`

/** Sin filtro por rol: la API no lo tiene. */
export function listAdmins(
  query: DataTableQuery,
  signal?: AbortSignal,
): Promise<DataTablePageResponse<PlatformAdmin>> {
  const params = new URLSearchParams()

  for (const [key, value] of Object.entries({
    ...query.filters,
    q: query.q,
    page: query.page,
    per_page: query.per_page,
  })) {
    if (value !== undefined && value !== '') {
      params.set(key, String(value))
    }
  }

  const suffix = params.toString()

  return apiFetch(`/admins${suffix === '' ? '' : `?${suffix}`}`, { signal })
}

export const createAdmin = (admin: NewPlatformAdmin) =>
  apiFetch<PlatformAdmin>('/admins', { method: 'POST', body: JSON.stringify(admin) })

export const getPlatformAdmin = (publicId: string) => apiFetch<PlatformAdmin>(path(publicId))

/** Solo nombre e idioma: la API no cambia el correo. */
export const updateAdmin = (publicId: string, changes: { name: string; locale: string }) =>
  apiFetch<PlatformAdmin>(path(publicId), { method: 'PATCH', body: JSON.stringify(changes) })

/** Conjunto completo de roles. */
export const putAdminRoles = (publicId: string, roles: PlatformRole[], reason: string) =>
  apiFetch<PlatformAdmin>(path(publicId, '/roles'), {
    method: 'PUT',
    body: JSON.stringify({ roles, reason }),
  })

export const putAdminStatus = (publicId: string, status: PlatformAdminStatus, reason: string) =>
  apiFetch<PlatformAdmin>(path(publicId, '/status'), {
    method: 'POST',
    body: JSON.stringify({ status, reason }),
  })

export const deleteAdmin = (publicId: string, reason: string) =>
  apiFetch<null>(path(publicId), { method: 'DELETE', body: JSON.stringify({ reason }) })

export const resetAdminMfa = (publicId: string) =>
  apiFetch<null>(path(publicId, '/mfa'), { method: 'DELETE' })
