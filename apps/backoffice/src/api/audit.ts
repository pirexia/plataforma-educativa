/** `REQ-BO-007`, `api.md §2.9`, `§3.2`, `§3.3`: registro de acciones de plataforma (cursor). Sin exportación. */
import type { DataTableCursorResponse, DataTableQuery } from '@/data-table'
import { apiFetch } from './client'
import type { AdminActionLogEntry } from './types'

export function listAdminActionLogs(
  query: DataTableQuery,
  signal?: AbortSignal,
): Promise<DataTableCursorResponse<AdminActionLogEntry>> {
  const params = new URLSearchParams()
  const values: Record<string, string | undefined> = { ...query.filters }

  // La API compara con un instante: una fecha sola como final dejaría fuera ese mismo día.
  if (values.occurred_at_to !== undefined) {
    values.occurred_at_to = `${values.occurred_at_to}T23:59:59`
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

  return apiFetch(`/admin-action-logs${suffix === '' ? '' : `?${suffix}`}`, { signal })
}
