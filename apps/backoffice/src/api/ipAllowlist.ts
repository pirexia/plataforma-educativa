/** `REQ-BO-007`, `api.md §2.3`: lista blanca de IP de la plataforma (P-61). Alta y baja reautenticadas. */
import type { DataTablePageResponse, DataTableQuery } from '@/data-table'
import { apiFetch } from './client'
import type { IpAllowlistEntry } from './types'

export function listIpAllowlist(
  query: DataTableQuery,
  signal?: AbortSignal,
): Promise<DataTablePageResponse<IpAllowlistEntry>> {
  const params = new URLSearchParams()

  for (const [key, value] of Object.entries({ page: query.page, per_page: query.per_page })) {
    if (value !== undefined) {
      params.set(key, String(value))
    }
  }

  const suffix = params.toString()

  return apiFetch(`/ip-allowlist${suffix === '' ? '' : `?${suffix}`}`, { signal })
}

export const addIpEntry = (cidr: string, description: string) =>
  apiFetch<IpAllowlistEntry>('/ip-allowlist', {
    method: 'POST',
    body: JSON.stringify({ cidr, description }),
  })

/** La API **no** comprueba si quien borra se deja fuera (`api.md §2.3`): la pantalla avisa antes. */
export const removeIpEntry = (publicId: string) =>
  apiFetch<null>(`/ip-allowlist/${encodeURIComponent(publicId)}`, { method: 'DELETE' })
