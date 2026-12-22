/** `REQ-BO-001`, `api.md §2.4` y `§3.3`: inventario y alta de centros. */
import type { DataTablePageResponse, DataTableQuery } from '@/data-table'
import { apiFetch } from './client'
import type { NewTenant, Tenant } from './types'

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

export const listModuleCodes = async (): Promise<string[]> =>
  (await apiFetch<{ data: { code: string }[] }>('/modules')).data.map((module) => module.code)
