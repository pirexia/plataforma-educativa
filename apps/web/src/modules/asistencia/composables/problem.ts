/**
 * `ADR-038 §6`, `asistencia.md §6.3`. Lectura de un `ApiError` en las pantallas de `REQ-ACAD-003`: `detail` ya traducido
 * por el servidor (la SPA no mantiene catálogo propio de mensajes) y las entradas `errors.<campo>[]` con `code` y
 * `params` de los `409` (`roll_exists`: `errors.roll`; versión caducada: `errors.version`). Módulo propio (`INV-007`).
 */
import { ApiError } from '@/api/client'

interface ProblemEntry {
  code?: string
  message?: string
  params?: Record<string, unknown>
}

function body(err: unknown): { detail?: unknown; type?: unknown; errors?: unknown } | null {
  if (!(err instanceof ApiError) || typeof err.body !== 'object' || err.body === null) {
    return null
  }

  return err.body as { detail?: unknown; type?: unknown; errors?: unknown }
}

export function problemStatus(err: unknown): number | null {
  return err instanceof ApiError ? err.status : null
}

/** `detail` del servidor, ya traducido; `null` si no hay. */
export function problemDetail(err: unknown): string | null {
  const detail = body(err)?.detail

  return typeof detail === 'string' && detail !== '' ? detail : null
}

/** `urn:pge:error:academic-year-closed`: el curso es de solo lectura (`409`). */
export function isYearClosed(err: unknown): boolean {
  return problemStatus(err) === 409 && body(err)?.type === 'urn:pge:error:academic-year-closed'
}

/** Primera entrada de `errors.<field>` con ese `code` (`409` de conflicto), o `null`. */
export function problemEntry(err: unknown, field: string, code: string): ProblemEntry | null {
  const errors = body(err)?.errors

  if (!errors || typeof errors !== 'object') return null

  const entries = (errors as Record<string, unknown>)[field]

  if (!Array.isArray(entries)) return null

  const found = (entries as ProblemEntry[]).find((entry) => entry?.code?.endsWith(code))

  return found ?? null
}
