/* eslint-disable @typescript-eslint/no-explicit-any -- cuerpos JSON de la API real, sin tipar a propósito. */
import {
  expect,
  test,
  request as playwrightRequest,
  type APIRequestContext,
} from '@playwright/test'

/**
 * Cliente HTTP con cookie de sesión y CSRF reales contra la API real (mismo patrón que `prl-door-api.spec.ts`), para preparar
 * datos de un E2E de navegador. El centro se alcanza por `127.0.0.1:8000` con la cabecera `Host` de su subdominio (ADR-014).
 */
const API = process.env.E2E_API_URL ?? 'http://127.0.0.1:8000/api/v1'
const BASE_DOMAIN = process.env.E2E_BASE_DOMAIN ?? 'plataforma.test'

/**
 * Guarda de entorno de los specs de `E2E-CI-d5`: crean y borran datos y cambian ajustes del centro, así que solo corren contra una pila
 * local (`localhost`, `127.0.0.1` o `*.<E2E_BASE_DOMAIN>`, `plataforma.test` por defecto, que es lo que usan `e2e-real-api.sh` y el CI).
 * Se llama dentro del `test.describe`, junto al `test.skip` de `E2E_REAL_API`.
 */
export function skipUnlessLocalTarget(): void {
  const hostOk = (raw: string): boolean => {
    try {
      const host = new URL(raw).hostname

      return (
        host === 'localhost' ||
        host === '127.0.0.1' ||
        host === BASE_DOMAIN ||
        host.endsWith(`.${BASE_DOMAIN}`)
      )
    } catch {
      return false
    }
  }
  const base = process.env.E2E_BASE_URL ?? 'http://demo.plataforma.test:5173'

  test.skip(
    !hostOk(base) || !hostOk(API),
    'E2E_BASE_URL y E2E_API_URL deben apuntar a localhost o a *.plataforma.test: este spec crea y borra datos.',
  )
}

export class RealSession {
  private constructor(readonly ctx: APIRequestContext) {}

  static async login(slug: string, email: string, password: string): Promise<RealSession> {
    const ctx = await playwrightRequest.newContext({
      baseURL: `${API}/`,
      extraHTTPHeaders: { Host: `${slug}.${BASE_DOMAIN}:8000`, Accept: 'application/json' },
    })
    const session = new RealSession(ctx)

    // La API limita los intentos de acceso (429 con `Retry-After`: 10 por minuto y centro desde una IP): se espera lo que pide el servidor.
    for (let attempt = 0; ; attempt++) {
      await ctx.get('auth/csrf-cookie')

      const response = await ctx.fetch('auth/session', {
        method: 'POST',
        headers: { 'X-XSRF-TOKEN': await session.xsrf() },
        data: { email, password },
      })

      if (response.status() === 429 && attempt < 2) {
        const wait = Number(response.headers()['retry-after'] ?? '60')

        const pause = (Number.isFinite(wait) ? wait : 60) * 1000 + 500
        // La espera que pide el servidor no puede contar contra el tiempo del test o del `hook`: con el tiempo por defecto (30 s)
        // un `Retry-After` de 30 s lo caducaba. `timeout` 0 significa sin límite.
        const info = test.info()

        if (info.timeout > 0) {
          info.setTimeout(info.timeout + pause)
        }

        await new Promise((resolve) => setTimeout(resolve, pause))

        continue
      }

      expect(response.status(), `login de ${email}: ${await response.text()}`).toBeLessThan(300)

      break
    }

    return session
  }

  /**
   * Un intento de acceso sin exigir éxito: devuelve el estado HTTP (p. ej. `401` con una contraseña ya cambiada) y cierra el contexto.
   * Cuenta igual contra el límite de accesos (10 por minuto y centro desde una IP).
   */
  static async loginStatus(slug: string, email: string, password: string): Promise<number> {
    const ctx = await playwrightRequest.newContext({
      baseURL: `${API}/`,
      extraHTTPHeaders: { Host: `${slug}.${BASE_DOMAIN}:8000`, Accept: 'application/json' },
    })
    const session = new RealSession(ctx)

    try {
      await ctx.get('auth/csrf-cookie')

      const response = await ctx.fetch('auth/session', {
        method: 'POST',
        headers: { 'X-XSRF-TOKEN': await session.xsrf() },
        data: { email, password },
      })

      return response.status()
    } finally {
      await ctx.dispose()
    }
  }

  /** Canje de una invitación (`POST /auth/invitation-redemptions`, sin sesión): deja la cuenta activa con esa contraseña. */
  static async redeemInvitation(slug: string, token: string, password: string): Promise<void> {
    const ctx = await playwrightRequest.newContext({
      baseURL: `${API}/`,
      extraHTTPHeaders: { Host: `${slug}.${BASE_DOMAIN}:8000`, Accept: 'application/json' },
    })
    const session = new RealSession(ctx)

    try {
      await ctx.get('auth/csrf-cookie')

      const response = await ctx.fetch('auth/invitation-redemptions', {
        method: 'POST',
        headers: { 'X-XSRF-TOKEN': await session.xsrf() },
        data: { token, password, password_confirmation: password },
      })

      expect(response.status(), await response.text()).toBeLessThan(300)
    } finally {
      await ctx.dispose()
    }
  }

  private async xsrf(): Promise<string> {
    const cookies = (await this.ctx.storageState()).cookies

    return decodeURIComponent(cookies.find((c) => c.name === 'XSRF-TOKEN')?.value ?? '')
  }

  async json<T = Record<string, any>>(
    method: string,
    path: string,
    expected: number,
    data?: unknown,
    headers: Record<string, string> = {},
  ): Promise<T> {
    const response = await this.ctx.fetch(path, {
      method,
      headers: method === 'GET' ? headers : { ...headers, 'X-XSRF-TOKEN': await this.xsrf() },
      data: data as never,
    })
    const text = await response.text()

    expect(response.status(), `${method} ${path} → ${response.status()}: ${text}`).toBe(expected)

    return (text === '' ? {} : JSON.parse(text)) as T
  }

  /** Subida multipart (p. ej. `PUT …/photo`); devuelve el cuerpo JSON. */
  async upload<T = Record<string, any>>(
    method: string,
    path: string,
    expected: number,
    multipart: Record<string, unknown>,
  ): Promise<T> {
    const response = await this.ctx.fetch(path, {
      method,
      headers: { 'X-XSRF-TOKEN': await this.xsrf() },
      multipart: multipart as never,
    })
    const text = await response.text()

    expect(response.status(), `${method} ${path} → ${response.status()}: ${text}`).toBe(expected)

    return (text === '' ? {} : JSON.parse(text)) as T
  }

  /** Petición sin comprobar el estado (para los casos de rechazo del servidor). */
  async send(method: string, path: string, data?: unknown, headers: Record<string, string> = {}) {
    return this.ctx.fetch(path, {
      method,
      headers: method === 'GET' ? headers : { ...headers, 'X-XSRF-TOKEN': await this.xsrf() },
      data: data as never,
    })
  }

  async dispose(): Promise<void> {
    await this.ctx.dispose()
  }
}
