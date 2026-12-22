/**
 * `REQ-BO-007`, `interfaz.md §2.4`: cliente HTTP del backoffice. Propio, no copiado de `apps/web` (`ADR-096` punto 3), pero
 * exporta la misma forma de `ApiError` que usan `data-table` y `errorState`.
 *
 * - Sesión por cookie `httpOnly` (`credentials: 'include'`); solo se lee `XSRF-TOKEN` para `X-XSRF-TOKEN`. Nada se guarda en el
 *   navegador.
 * - `GET /csrf-cookie` antes del primer método no seguro.
 * - `401`: sesión caducada (`RN-BO-09`), salvo en las rutas de acceso, donde significa credenciales incorrectas.
 * - `403` `reauthentication-required` (por `type`, nunca por texto): pide reautenticar y reintenta **una sola vez** la petición
 *   original, con la misma `Idempotency-Key`. Cancelar no reintenta.
 * - `429`: se entrega a la pantalla con `Retry-After`; nunca se reintenta solo.
 *
 * El cliente no conoce el *router* ni la sesión: quien los tiene registra los manejadores.
 */

export class ApiError extends Error {
  readonly status: number
  readonly body: unknown
  readonly headers: Headers

  constructor(message: string, status: number, body: unknown, headers: Headers = new Headers()) {
    super(message)
    this.name = 'ApiError'
    this.status = status
    this.body = body
    this.headers = headers
  }
}

export const REAUTHENTICATION_REQUIRED_TYPE = 'urn:pge:error:reauthentication-required'

/** En producción la SPA y la API comparten host; en desarrollo la API va en otro puerto del mismo host. */
const baseUrl =
  import.meta.env.VITE_API_URL ??
  (import.meta.env.DEV
    ? 'http://panel.plataforma-bo.test:8000/api/platform/v1'
    : '/api/platform/v1')

const SAFE_METHODS = new Set(['GET', 'HEAD', 'OPTIONS'])

/** Rutas donde un `401` no es «sesión caducada»: comprobación de sesión (la guarda decide) y credenciales incorrectas. */
const NO_SESSION_REDIRECT = new Set([
  '/me',
  '/auth/session',
  '/auth/session/mfa',
  '/auth/reauthenticate',
  '/admin-invitation-redemptions',
])

export interface ApiRequestInit extends RequestInit {
  /**
   * `ADR-038 §8`: la genera quien inicia la operación (`newIdempotencyKey()`) y la conserva mientras sea la misma operación,
   * incluidos el reintento tras reautenticar y el de un corte de red.
   */
  idempotencyKey?: string
}

export interface ApiResponseEnvelope<T> {
  status: number
  body: T
}

type UnauthorizedHandler = () => void
/** Devuelve `true` si el usuario se reautenticó y `false` si canceló. */
type ReauthenticationHandler = () => Promise<boolean>

let unauthorizedHandler: UnauthorizedHandler | null = null
let reauthenticationHandler: ReauthenticationHandler | null = null
let reauthenticationInFlight: Promise<boolean> | null = null

export function setUnauthorizedHandler(handler: UnauthorizedHandler | null): void {
  unauthorizedHandler = handler
}

export function setReauthenticationHandler(handler: ReauthenticationHandler | null): void {
  reauthenticationHandler = handler
  reauthenticationInFlight = null
}

export { ulid as newIdempotencyKey } from './ulid'

export function errorType(body: unknown): string | null {
  if (typeof body === 'object' && body !== null && 'type' in body) {
    const type = (body as { type?: unknown }).type

    return typeof type === 'string' ? type : null
  }

  return null
}

export function retryAfterSeconds(error: ApiError): number | null {
  const value = error.headers.get('Retry-After')

  if (value === null || value.trim() === '' || Number.isNaN(Number(value))) {
    return null
  }

  return Number(value)
}

function readXsrfCookie(): string | null {
  const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]*)/)

  return match ? decodeURIComponent(match[1]!) : null
}

async function send(path: string, init: RequestInit): Promise<Response> {
  try {
    return await fetch(`${baseUrl}${path}`, { ...init, credentials: 'include' })
  } catch (cause) {
    throw new ApiError('network', 0, cause)
  }
}

export async function fetchCsrfCookie(): Promise<void> {
  const response = await send('/csrf-cookie', { headers: { Accept: 'application/json' } })

  if (!response.ok) {
    const body = await response.json().catch(() => null)

    throw new ApiError(`HTTP ${response.status}`, response.status, body, response.headers)
  }
}

async function performRequest<T>(
  path: string,
  init: ApiRequestInit,
): Promise<ApiResponseEnvelope<T>> {
  const { idempotencyKey, ...requestInit } = init
  const method = (requestInit.method ?? 'GET').toUpperCase()
  const headers = new Headers(requestInit.headers)

  headers.set('Accept', 'application/problem+json, application/json')

  if (requestInit.body !== undefined && !(requestInit.body instanceof FormData)) {
    headers.set('Content-Type', 'application/json')
  }

  if (idempotencyKey !== undefined) {
    headers.set('Idempotency-Key', idempotencyKey)
  }

  if (!SAFE_METHODS.has(method)) {
    if (readXsrfCookie() === null) {
      await fetchCsrfCookie()
    }

    const token = readXsrfCookie()

    if (token !== null) {
      headers.set('X-XSRF-TOKEN', token)
    }
  }

  const response = await send(path, { ...requestInit, method, headers })
  const body = await response.json().catch(() => null)

  if (!response.ok) {
    throw new ApiError(`HTTP ${response.status}`, response.status, body, response.headers)
  }

  return { status: response.status, body: body as T }
}

/** Un solo diálogo aunque fallen varias peticiones a la vez. */
function requestReauthentication(handler: ReauthenticationHandler): Promise<boolean> {
  reauthenticationInFlight ??= handler().finally(() => {
    reauthenticationInFlight = null
  })

  return reauthenticationInFlight
}

/** Conserva el estado de la respuesta: distingue `201`, `202`, `204`. */
export async function apiFetchWithStatus<T>(
  path: string,
  init: ApiRequestInit = {},
): Promise<ApiResponseEnvelope<T>> {
  try {
    return await performRequest<T>(path, init)
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error
    }

    if (
      error.status === 403 &&
      errorType(error.body) === REAUTHENTICATION_REQUIRED_TYPE &&
      reauthenticationHandler !== null &&
      (await requestReauthentication(reauthenticationHandler))
    ) {
      try {
        return await performRequest<T>(path, init)
      } catch (retryError) {
        notifyUnauthorized(path, retryError)
        throw retryError
      }
    }

    notifyUnauthorized(path, error)
    throw error
  }
}

function notifyUnauthorized(path: string, error: unknown): void {
  if (error instanceof ApiError && error.status === 401 && !NO_SESSION_REDIRECT.has(path)) {
    unauthorizedHandler?.()
  }
}

export async function apiFetch<T>(path: string, init: ApiRequestInit = {}): Promise<T> {
  const { body } = await apiFetchWithStatus<T>(path, init)

  return body
}
