/** `REQ-BO-004`, `api.md §2.10.1` a `§2.10.3`: ficha de salud, trabajos fallidos del centro (cursor) y reintento uno a uno. */
import type { DataTableCursorResponse, DataTableQuery } from '@/data-table'
import { apiFetch } from './client'
import type { FailedJob, TenantHealth, TenantJobs } from './types'

const tenantPath = (publicId: string, suffix: string) =>
  `/tenants/${encodeURIComponent(publicId)}${suffix}`

export const getTenantHealth = (publicId: string) =>
  apiFetch<TenantHealth>(tenantPath(publicId, '/health'))

export interface FailedJobFilters {
  queue?: string
  job_class?: string
}

/** Sin `q`: la API no tiene búsqueda de texto libre a propósito (`RN-BO-84`). */
export function listFailedJobs(
  publicId: string,
  query: DataTableQuery,
  filters: FailedJobFilters,
  signal?: AbortSignal,
): Promise<DataTableCursorResponse<FailedJob>> {
  const params = new URLSearchParams()
  const values: Record<string, string | undefined> = { ...filters, ...query.filters }

  // La API compara `failed_at` con un instante: una fecha sola como final dejaría fuera ese mismo día.
  if (values.failed_at_to !== undefined) {
    values.failed_at_to = `${values.failed_at_to}T23:59:59`
  }

  for (const [key, value] of Object.entries({
    ...values,
    cursor: query.cursor,
    limit: query.per_page?.toString(),
  })) {
    if (value !== undefined && value !== '') {
      params.set(key, value)
    }
  }

  const suffix = params.toString()

  return apiFetch(tenantPath(publicId, `/failed-jobs${suffix === '' ? '' : `?${suffix}`}`), {
    signal,
  })
}

/** Siempre reautenticado: el `403` lo resuelve el cliente HTTP. Devuelve el bloque `jobs` actualizado. */
export const retryFailedJob = async (
  publicId: string,
  uuid: string,
  reason: string,
): Promise<TenantJobs> =>
  (
    await apiFetch<{ data: { jobs: TenantJobs } }>(
      tenantPath(publicId, `/failed-jobs/${encodeURIComponent(uuid)}/retry`),
      { method: 'POST', body: JSON.stringify({ reason }) },
    )
  ).data.jobs
