import { describe, it, expect, vi, afterEach } from 'vitest'
import { apiFetch, apiFetchWithStatus, ApiError, trackCsrfRequest } from './client'

// REQ-AUTH (1.3), funcional.md §C.4.9: la sesión restringida por el muro
// de MFA. `router` se mockea porque `client.ts` la importa dinámicamente
// solo para este caso — el resto de tests no la necesitan.
const pushMock = vi.hoisted(() => vi.fn().mockResolvedValue(undefined))
const currentRouteName = vi.hoisted(() => ({ value: 'home' as string }))
vi.mock('@/router', () => ({
  default: {
    currentRoute: {
      get value() {
        return { name: currentRouteName.value, fullPath: '/cuenta/sesiones' }
      },
    },
    push: pushMock,
  },
}))

// `docs/adr/ADR-053 §6`, `CA-CORE-092`: `client.ts` importa
// `@/session/useSession` de forma dinámica ante cualquier 403 que no sea
// el muro de un módulo (`ADR-067 §5.11`), y ante cualquier 401. Se mockea por el mismo motivo que
// `@/router` arriba — este fichero prueba `client.ts` en aislamiento, no
// la recarga real de sesión (que tiene su propia suite en
// `src/session/useSession.spec.ts`).
const reloadSessionAfterForbiddenMock = vi.hoisted(() => vi.fn().mockResolvedValue(undefined))
const clearSessionMock = vi.hoisted(() => vi.fn())
vi.mock('@/session/useSession', () => ({
  reloadSessionAfterForbidden: reloadSessionAfterForbiddenMock,
  clearSession: clearSessionMock,
}))

describe('apiFetch', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('devuelve el cuerpo JSON cuando la respuesta es correcta', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn().mockResolvedValue({
        ok: true,
        status: 200,
        json: async () => ({ status: 'ok' }),
      }),
    )

    await expect(apiFetch('/health')).resolves.toEqual({ status: 'ok' })
  })

  it('lanza ApiError con el estado cuando la API responde con error', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn().mockResolvedValue({
        ok: false,
        status: 500,
        json: async () => ({ message: 'boom' }),
      }),
    )

    await expect(apiFetch('/health')).rejects.toMatchObject({
      status: 500,
    })
  })

  it('lanza ApiError cuando falla la red', async () => {
    vi.stubGlobal('fetch', vi.fn().mockRejectedValue(new Error('network down')))

    const error = await apiFetch('/health').catch((e: unknown) => e)

    expect(error).toBeInstanceOf(ApiError)
    expect((error as InstanceType<typeof ApiError>).status).toBe(0)
  })
})

describe('apiFetchWithStatus', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    pushMock.mockClear()
    reloadSessionAfterForbiddenMock.mockClear()
    clearSessionMock.mockClear()
    currentRouteName.value = 'home'
  })

  it('conserva el código de estado de una respuesta correcta (api.md §C.2: 200 frente a 202)', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn().mockResolvedValue({
        ok: true,
        status: 202,
        json: async () => ({ public_id: '01J', method: 'totp' }),
      }),
    )

    await expect(apiFetchWithStatus('/auth/session')).resolves.toEqual({
      status: 202,
      body: { public_id: '01J', method: 'totp' },
    })
  })

  it('redirige al muro de MFA ante un 403 urn:pge:error:mfa-enrollment-required (funcional.md §C.4.9)', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn().mockResolvedValue({
        ok: false,
        status: 403,
        json: async () => ({ type: 'urn:pge:error:mfa-enrollment-required' }),
        headers: new Headers(),
      }),
    )

    await expect(apiFetch('/some-endpoint')).rejects.toMatchObject({ status: 403 })
    // La redirección se dispara de forma asíncrona (imports dinámicos de `@/navigation/registry` y `@/router`).
    await vi.waitFor(() => expect(pushMock).toHaveBeenCalledWith({ name: 'mfa-enrollment-wall' }))
    expect(reloadSessionAfterForbiddenMock).not.toHaveBeenCalled()
  })

  it('CA-067-09 ADR-067 §5.11: redirige al muro de condiciones ante un 403 urn:pge:error:terms-acceptance-required, sin recargar /me', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn().mockResolvedValue({
        ok: false,
        status: 403,
        json: async () => ({ type: 'urn:pge:error:terms-acceptance-required' }),
        headers: new Headers(),
      }),
    )

    await expect(apiFetch('/some-endpoint')).rejects.toMatchObject({ status: 403 })
    await vi.waitFor(() => expect(pushMock).toHaveBeenCalledWith({ name: 'fam-unit-terms-wall' }))
    expect(reloadSessionAfterForbiddenMock).not.toHaveBeenCalled()
  })

  it('CA-067-09: ya en la ruta del muro no vuelve a navegar a ella (sin bucle)', async () => {
    currentRouteName.value = 'fam-unit-terms-wall'
    vi.stubGlobal(
      'fetch',
      vi.fn().mockResolvedValue({
        ok: false,
        status: 403,
        json: async () => ({ type: 'urn:pge:error:terms-acceptance-required' }),
        headers: new Headers(),
      }),
    )

    await expect(apiFetch('/some-endpoint')).rejects.toMatchObject({ status: 403 })
    await new Promise((resolve) => setTimeout(resolve, 50))
    expect(pushMock).not.toHaveBeenCalled()
    expect(reloadSessionAfterForbiddenMock).not.toHaveBeenCalled()
  })

  it('no redirige ante un 403 de otro tipo, pero pide recargar la sesión (ADR-053 §6)', async () => {
    const body = { type: 'urn:pge:error:forbidden' }
    vi.stubGlobal(
      'fetch',
      vi.fn().mockResolvedValue({
        ok: false,
        status: 403,
        json: async () => body,
        headers: new Headers(),
      }),
    )

    await expect(apiFetch('/some-endpoint')).rejects.toMatchObject({ status: 403 })
    await vi.waitFor(() => expect(reloadSessionAfterForbiddenMock).toHaveBeenCalledWith(body))
    expect(pushMock).not.toHaveBeenCalled()
  })

  it('también pide recargar la sesión ante un 403 module-disabled (ADR-053 §6)', async () => {
    const body = { type: 'urn:pge:error:module-disabled', detail: 'Módulo no contratado.' }
    vi.stubGlobal(
      'fetch',
      vi.fn().mockResolvedValue({
        ok: false,
        status: 403,
        json: async () => body,
        headers: new Headers(),
      }),
    )

    await expect(apiFetch('/some-endpoint')).rejects.toMatchObject({ status: 403 })
    await vi.waitFor(() => expect(reloadSessionAfterForbiddenMock).toHaveBeenCalledWith(body))
  })

  it('CA-CORE-092: un 401 de un endpoint distinto de /me vacía la sesión y navega a /entrar con redirect', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn().mockResolvedValue({
        ok: false,
        status: 401,
        json: async () => ({ type: 'urn:pge:error:unauthenticated' }),
        headers: new Headers(),
      }),
    )

    await expect(apiFetch('/some-endpoint')).rejects.toMatchObject({ status: 401 })
    await new Promise((resolve) => setTimeout(resolve, 0))

    expect(clearSessionMock).toHaveBeenCalledTimes(1)
    expect(pushMock).toHaveBeenCalledWith({
      name: 'login',
      query: { redirect: '/cuenta/sesiones' },
    })
  })

  it('CA-CORE-092: tres 401 concurrentes navegan una sola vez', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn().mockResolvedValue({
        ok: false,
        status: 401,
        json: async () => ({ type: 'urn:pge:error:unauthenticated' }),
        headers: new Headers(),
      }),
    )

    await Promise.allSettled([apiFetch('/a'), apiFetch('/b'), apiFetch('/c')])
    await new Promise((resolve) => setTimeout(resolve, 0))

    expect(pushMock).toHaveBeenCalledTimes(1)
  })

  it('un 401 de GET /me no dispara esta navegación genérica (la resuelve el guard con el destino correcto)', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn().mockResolvedValue({
        ok: false,
        status: 401,
        json: async () => ({ type: 'urn:pge:error:unauthenticated' }),
        headers: new Headers(),
      }),
    )

    await expect(apiFetch('/me')).rejects.toMatchObject({ status: 401 })
    await new Promise((resolve) => setTimeout(resolve, 0))

    expect(pushMock).not.toHaveBeenCalled()
    expect(clearSessionMock).not.toHaveBeenCalled()
  })

  it('no navega de nuevo si ya está en /entrar', async () => {
    currentRouteName.value = 'login'
    vi.stubGlobal(
      'fetch',
      vi.fn().mockResolvedValue({
        ok: false,
        status: 401,
        json: async () => ({ type: 'urn:pge:error:unauthenticated' }),
        headers: new Headers(),
      }),
    )

    await expect(apiFetch('/some-endpoint')).rejects.toMatchObject({ status: 401 })
    await new Promise((resolve) => setTimeout(resolve, 0))

    expect(clearSessionMock).toHaveBeenCalledTimes(1)
    expect(pushMock).not.toHaveBeenCalled()
  })
})

describe('#817: una escritura espera a la cookie CSRF que está pidiéndose', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    document.cookie = 'XSRF-TOKEN=; expires=Thu, 01 Jan 1970 00:00:00 GMT'
  })

  it('no sale el POST hasta que responde la petición registrada, y sale con X-XSRF-TOKEN', async () => {
    const fetchMock = vi.fn().mockResolvedValue({ ok: true, status: 200, json: async () => ({}) })
    vi.stubGlobal('fetch', fetchMock)
    let arrive!: () => void
    void trackCsrfRequest(new Promise<void>((resolve) => (arrive = resolve)))

    const post = apiFetch('/auth/session', { method: 'POST', body: '{}' })
    await Promise.resolve()
    expect(fetchMock).not.toHaveBeenCalled()

    document.cookie = 'XSRF-TOKEN=abc'
    arrive()
    await post

    expect(fetchMock.mock.calls[0]![1].headers['X-XSRF-TOKEN']).toBe('abc')
  })

  it('si la petición de la cookie falla, la escritura sale igualmente', async () => {
    const fetchMock = vi.fn().mockResolvedValue({ ok: true, status: 200, json: async () => ({}) })
    vi.stubGlobal('fetch', fetchMock)
    void trackCsrfRequest(Promise.reject(new Error('sin red'))).catch(() => {})

    await apiFetch('/auth/session', { method: 'POST', body: '{}' })

    expect(fetchMock).toHaveBeenCalledTimes(1)
  })
})

describe('#305: un 403 de GET /me no vuelve a pedir /me', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    reloadSessionAfterForbiddenMock.mockClear()
  })

  it('no avisa a la sesión; en otra ruta, o en PATCH /me, sí', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn().mockResolvedValue({ ok: false, status: 403, json: async () => ({ status: 403 }) }),
    )

    await expect(apiFetch('/me')).rejects.toMatchObject({ status: 403 })
    await vi.dynamicImportSettled()
    expect(reloadSessionAfterForbiddenMock).not.toHaveBeenCalled()

    await expect(apiFetch('/me', { method: 'PATCH', body: '{}' })).rejects.toBeInstanceOf(ApiError)
    await vi.waitFor(() => expect(reloadSessionAfterForbiddenMock).toHaveBeenCalledTimes(1))
  })
})
