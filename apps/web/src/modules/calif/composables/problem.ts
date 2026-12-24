/**
 * `ADR-038 §6`, `IU-6`: lectura de un `ApiError` en las pantallas de `calif`. Los mensajes los traduce el servidor; la
 * SPA solo añade la espera de un `429` (`Retry-After`), sin reintentar.
 */
import { ApiError } from '@/api/client'

interface ProblemEntry {
  code: string
  message: string
  params?: Record<string, unknown>
}

interface ProblemBody {
  detail?: string
  errors?: Record<string, ProblemEntry[]>
}

function body(err: unknown): ProblemBody | null {
  return err instanceof ApiError && typeof err.body === 'object' && err.body !== null
    ? (err.body as ProblemBody)
    : null
}

export function problemStatus(err: unknown): number | null {
  return err instanceof ApiError ? err.status : null
}

/** Primera entrada de `errors.conflict` (o `errors.dependents`): el `409` de `calif`. */
export function conflictEntry(err: unknown): ProblemEntry | null {
  const errors = body(err)?.errors
  const first = errors?.conflict?.[0] ?? errors?.dependents?.[0]

  return first && typeof first === 'object' ? first : null
}

export function conflictCode(err: unknown): string | null {
  return conflictEntry(err)?.code ?? null
}

export function missingGrades(err: unknown): number | null {
  const missing = conflictEntry(err)?.params?.missing

  return typeof missing === 'number' ? missing : null
}

/** `RN-CALIF-96`: valoraciones de competencias que faltan al cerrar. */
export function missingCompetencies(err: unknown): number | null {
  const missing = conflictEntry(err)?.params?.missing_competencies

  return typeof missing === 'number' ? missing : null
}

/** `errors.<campo>[].message` de un `422`, ya traducidos. */
export function fieldErrors(err: unknown): Record<string, string[]> {
  const errors = body(err)?.errors

  if (!errors || typeof errors !== 'object') return {}

  const result: Record<string, string[]> = {}

  for (const [field, entries] of Object.entries(errors)) {
    const messages = (Array.isArray(entries) ? entries : [])
      .map((entry) => entry?.message)
      .filter((message): message is string => typeof message === 'string' && message !== '')

    if (messages.length > 0) result[field] = messages
  }

  return result
}

/** Código de la primera entrada de `errors.<campo>`. */
export function fieldErrorCode(err: unknown, field: string): string | null {
  return body(err)?.errors?.[field]?.[0]?.code ?? null
}

export function retryAfterSeconds(err: unknown): number | null {
  if (!(err instanceof ApiError)) return null

  const seconds = Number(err.headers.get('Retry-After') ?? NaN)

  return Number.isFinite(seconds) ? seconds : null
}

/** Texto de un fallo de una acción: el del servidor, con la espera si es un `429`. */
export function actionErrorText(
  err: unknown,
  t: (key: string, params?: Record<string, unknown>) => string,
): string {
  const text = conflictEntry(err)?.message ?? body(err)?.detail ?? t('calif.errors.unexpected')
  const seconds = problemStatus(err) === 429 ? retryAfterSeconds(err) : null

  return seconds === null ? text : `${text} ${t('calif.errors.retryAfter', { seconds })}`
}
