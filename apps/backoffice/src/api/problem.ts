/**
 * `ADR-038 §6`: lectura de un `ApiError`. Los `message` de la API llegan ya traducidos según `platform_admins.locale` (o el
 * idioma del navegador sin sesión): se pintan tal cual; la lógica distingue por `status`, `type` y `code`, nunca por texto.
 */
import { ApiError, retryAfterSeconds } from './client'

export function problemStatus(error: unknown): number | null {
  return error instanceof ApiError ? error.status : null
}

/** `errors.<campo>[].message` de un `422`. */
export function fieldErrors(error: unknown): Record<string, string[]> {
  if (!(error instanceof ApiError) || error.status !== 422) {
    return {}
  }

  const errors = (error.body as { errors?: Record<string, { message: string }[]> } | null)?.errors

  return Object.fromEntries(
    Object.entries(errors ?? {}).map(([field, entries]) => [
      field,
      entries.map((entry) => entry.message),
    ]),
  )
}

/** `detail` ya traducido por el servidor (p. ej. el `409` de una transición). */
export function problemDetail(error: unknown): string | null {
  const detail =
    error instanceof ApiError ? (error.body as { detail?: unknown } | null)?.detail : null

  return typeof detail === 'string' && detail !== '' ? detail : null
}

/** Clave genérica para lo que la pantalla no trata de forma específica. */
export function genericErrorMessage(
  error: unknown,
  t: (key: string, named?: Record<string, unknown>) => string,
): string {
  if (error instanceof ApiError) {
    if (error.status === 0) {
      return t('errors.network')
    }

    if (error.status === 429) {
      const seconds = retryAfterSeconds(error)

      return seconds === null
        ? t('errors.tooManyRequests')
        : t('errors.tooManyRequestsWithSeconds', { seconds })
    }

    if (error.status === 403) {
      return t('errors.forbidden')
    }
  }

  return t('errors.unexpected')
}
