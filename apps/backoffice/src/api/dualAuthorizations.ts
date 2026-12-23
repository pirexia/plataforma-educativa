/** P-20 (`REQ-BO-007`, `api.md §2.8`): bandeja, detalle, aprobación y rechazo de solicitudes de doble autorización. */
import type { DataTablePageResponse, DataTableQuery } from '@/data-table'
import { apiFetch } from './client'
import type { DualAuthorization, PlatformAdminSummary } from './types'

const path = (publicId: string, suffix = '') =>
  `/dual-authorizations/${encodeURIComponent(publicId)}${suffix}`

export function listDualAuthorizations(
  query: DataTableQuery,
  signal?: AbortSignal,
): Promise<DataTablePageResponse<DualAuthorization>> {
  const params = new URLSearchParams()

  for (const [key, value] of Object.entries({
    ...query.filters,
    page: query.page,
    per_page: query.per_page,
  })) {
    if (value !== undefined) {
      params.set(key, String(value))
    }
  }

  const suffix = params.toString()

  return apiFetch(`/dual-authorizations${suffix === '' ? '' : `?${suffix}`}`, { signal })
}

export const getDualAuthorization = (publicId: string) =>
  apiFetch<DualAuthorization>(path(publicId))

export const approveDualAuthorization = (publicId: string, resolutionReason: string) =>
  apiFetch<DualAuthorization>(path(publicId, '/approval'), {
    method: 'POST',
    body: JSON.stringify(resolutionReason === '' ? {} : { resolution_reason: resolutionReason }),
  })

export const rejectDualAuthorization = (publicId: string, resolutionReason: string) =>
  apiFetch<DualAuthorization>(path(publicId, '/rejection'), {
    method: 'POST',
    body: JSON.stringify({ resolution_reason: resolutionReason }),
  })

/** Para el filtro «solicitada por» (`requested_by`); exige `admin.leer`. */
export const searchAdmins = async (
  q: string,
  signal?: AbortSignal,
): Promise<PlatformAdminSummary[]> =>
  (
    await apiFetch<{ data: PlatformAdminSummary[] }>(`/admins?${new URLSearchParams({ q })}`, {
      signal,
    })
  ).data

export const getAdmin = (publicId: string) =>
  apiFetch<PlatformAdminSummary>(`/admins/${encodeURIComponent(publicId)}`)
