/**
 * `ADR-038 §6`, `CA-INF-138`: lectura de un `ApiError` en las pantallas de `inf`. El texto del motivo lo traduce el servidor; la SPA
 * solo añade la espera de un `429` (`Retry-After`), sin reintentar. Módulo propio (`INV-007`).
 */
import { ApiError } from '@/api/client'

interface ProblemEntry {
  code?: string
  message?: string
}

function body(err: unknown): { detail?: string; errors?: Record<string, ProblemEntry[]> } | null {
  return err instanceof ApiError && typeof err.body === 'object' && err.body !== null
    ? (err.body as { detail?: string; errors?: Record<string, ProblemEntry[]> })
    : null
}

/** `errors.<campo>[].message` de un `422`, ya traducidos (sin `conflict`, que va en el texto de la acción). */
export function fieldErrors(err: unknown): Record<string, string[]> {
  const errors = body(err)?.errors
  const result: Record<string, string[]> = {}

  for (const [field, entries] of Object.entries(errors ?? {})) {
    if (field === 'conflict') continue

    const messages = (Array.isArray(entries) ? entries : [])
      .map((entry) => entry?.message)
      .filter((message): message is string => typeof message === 'string' && message !== '')

    if (messages.length > 0) result[field] = messages
  }

  return result
}

export function actionErrorText(
  err: unknown,
  t: (key: string, params?: Record<string, unknown>) => string,
): string {
  const data = body(err)
  const text = data?.errors?.conflict?.[0]?.message ?? data?.detail ?? t('inf.errors.unexpected')

  if (!(err instanceof ApiError) || err.status !== 429) return text

  const seconds = Number(err.headers.get('Retry-After') ?? NaN)

  return Number.isFinite(seconds) ? `${text} ${t('inf.errors.retryAfter', { seconds })}` : text
}
