/** `REQ-BO-001`, `api.md §2.4`, `§2.5`, `§2.9` y `§3.3`: inventario, alta, ficha y ciclo de vida de centros. */
import type { DataTableCursorResponse, DataTablePageResponse, DataTableQuery } from '@/data-table'
import { apiFetch, apiFetchWithStatus } from './client'
import type {
  AdminActionLogEntry,
  ClonedTenant,
  LifecycleEvent,
  NewClone,
  NewTenant,
  Tenant,
  TransitionInput,
} from './types'

export function listTenants(
  query: DataTableQuery,
  signal?: AbortSignal,
): Promise<DataTablePageResponse<Tenant>> {
  const params = new URLSearchParams()

  for (const [key, value] of Object.entries({
    ...query.filters,
    q: query.q,
    sort: query.sort,
    page: query.page,
    per_page: query.per_page,
  })) {
    if (value !== undefined && value !== '') {
      params.set(key, String(value))
    }
  }

  const suffix = params.toString()

  return apiFetch(`/tenants${suffix === '' ? '' : `?${suffix}`}`, { signal })
}

export const createTenant = (tenant: NewTenant, idempotencyKey: string) =>
  apiFetch<Tenant>('/tenants', { method: 'POST', body: JSON.stringify(tenant), idempotencyKey })

export const getTenant = (publicId: string) =>
  apiFetch<Tenant>(`/tenants/${encodeURIComponent(publicId)}`)

const path = (publicId: string, suffix = '') => `/tenants/${encodeURIComponent(publicId)}${suffix}`

export const updateTenant = (
  publicId: string,
  changes: { name?: string; suspension_message?: string | null },
) => apiFetch<Tenant>(path(publicId), { method: 'PATCH', body: JSON.stringify(changes) })

export const changeSlug = (publicId: string, slug: string, reason: string) =>
  apiFetch<Tenant>(path(publicId, '/slug'), {
    method: 'POST',
    body: JSON.stringify({ slug, reason }),
  })

/** `200` con la ficha, o `202` con la solicitud de doble autorización pendiente (`authorizationId`). */
export async function transitionTenant(
  publicId: string,
  input: TransitionInput,
): Promise<{ authorizationId: string | null }> {
  const { status, body } = await apiFetchWithStatus<{ data?: { public_id?: string } }>(
    path(publicId, '/transitions'),
    { method: 'POST', body: JSON.stringify(input) },
  )

  return { authorizationId: status === 202 ? (body.data?.public_id ?? null) : null }
}

export const cloneTenant = (publicId: string, clone: NewClone, idempotencyKey: string) =>
  apiFetch<ClonedTenant>(path(publicId, '/clone'), {
    method: 'POST',
    body: JSON.stringify(clone),
    idempotencyKey,
  })

/** Paginado por página (`api.md §3.1`). */
export function listLifecycleEvents(
  publicId: string,
  query: DataTableQuery,
  signal?: AbortSignal,
): Promise<DataTablePageResponse<LifecycleEvent>> {
  const params = new URLSearchParams({ page: String(query.page ?? 1) })

  if (query.per_page !== undefined) {
    params.set('per_page', String(query.per_page))
  }

  return apiFetch(path(publicId, `/lifecycle-events?${params}`), { signal })
}

/** Paginado por cursor (`api.md §3.2`). */
export function listTenantActions(
  publicId: string,
  query: DataTableQuery,
  signal?: AbortSignal,
): Promise<DataTableCursorResponse<AdminActionLogEntry>> {
  const params = new URLSearchParams()

  if (query.cursor !== undefined) {
    params.set('cursor', query.cursor)
  }

  if (query.per_page !== undefined) {
    params.set('limit', String(query.per_page))
  }

  const suffix = params.toString()

  return apiFetch(path(publicId, `/admin-action-logs${suffix === '' ? '' : `?${suffix}`}`), {
    signal,
  })
}

export const listModuleCodes = async (): Promise<string[]> =>
  (await apiFetch<{ data: { code: string }[] }>('/modules')).data.map((module) => module.code)
