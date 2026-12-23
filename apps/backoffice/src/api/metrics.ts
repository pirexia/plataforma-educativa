/** `REQ-BO-006`, `api.md §2.10.4` y `§2.10.5`: métricas agregadas de plataforma y adopción por módulo. */
import { apiFetch } from './client'
import type { ModuleAdoption, PlatformMetrics } from './types'

/** Fechas `AAAA-MM-DD`, inclusivas; sin ellas, la API usa los últimos 30 días. */
export function getPlatformMetrics(from: string, to: string): Promise<PlatformMetrics> {
  const params = new URLSearchParams()

  if (from !== '') {
    params.set('occurred_at_from', from)
  }

  if (to !== '') {
    params.set('occurred_at_to', `${to}T23:59:59`)
  }

  const suffix = params.toString()

  return apiFetch(`/metrics/platform${suffix === '' ? '' : `?${suffix}`}`)
}

export const getModuleAdoption = (signal?: AbortSignal) =>
  apiFetch<ModuleAdoption>('/metrics/module-adoption', { signal })
