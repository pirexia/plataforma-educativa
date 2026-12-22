// REQ-BO-007, interfaz.md §2.4: CSRF, 401, reautenticación (CA-BOUI-008), Idempotency-Key (CA-BOUI-012) y 429.
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import {
  apiFetch,
  apiFetchWithStatus,
  ApiError,
  newIdempotencyKey,
  REAUTHENTICATION_REQUIRED_TYPE,
  retryAfterSeconds,
  setReauthenticationHandler,
  setUnauthorizedHandler,
} from './client'

const fetchMock = vi.fn<typeof fetch>()

function response(status: number, body: unknown = null, headers: Record<string, string> = {}) {
  return new Response(body === null ? null : JSON.stringify(body), { status, headers })
}

function headersOf(call: number): Headers {
  return new Headers(fetchMock.mock.calls[call]![1]!.headers)
}

const reauthRequired = () => response(403, { type: REAUTHENTICATION_REQUIRED_TYPE })

beforeEach(() => {
  vi.stubGlobal('fetch', fetchMock)
  document.cookie = 'XSRF-TOKEN=abc%3D'
})

afterEach(() => {
  fetchMock.mockReset()
  vi.unstubAllGlobals()
  setReauthenticationHandler(null)
  setUnauthorizedHandler(null)
  document.cookie = 'XSRF-TOKEN=; expires=Thu, 01 Jan 1970 00:00:00 GMT'
})

describe('CSRF', () => {
  it('envía X-XSRF-TOKEN en las escrituras y no en las lecturas', async () => {
    fetchMock.mockImplementation(async () => response(200, {}))

    await apiFetch('/tenants')
    await apiFetch('/tenants', { method: 'POST', body: '{}' })

    expect(headersOf(0).has('X-XSRF-TOKEN')).toBe(false)
    expect(headersOf(1).get('X-XSRF-TOKEN')).toBe('abc=')
    expect(fetchMock.mock.calls[1]![1]!.credentials).toBe('include')
  })

  it('pide /csrf-cookie antes del primer método no seguro sin cookie', async () => {
    document.cookie = 'XSRF-TOKEN=; expires=Thu, 01 Jan 1970 00:00:00 GMT'
    fetchMock.mockImplementation(async (url) => {
      if (String(url).endsWith('/csrf-cookie')) {
        document.cookie = 'XSRF-TOKEN=nuevo'
        return response(204)
      }
      return response(200, {})
    })

    await apiFetch('/auth/session', { method: 'POST', body: '{}' })

    expect(String(fetchMock.mock.calls[0]![0])).toMatch(/\/csrf-cookie$/)
    expect(headersOf(1).get('X-XSRF-TOKEN')).toBe('nuevo')
  })
})

describe('401', () => {
  it('avisa de sesión caducada', async () => {
    const handler = vi.fn()
    setUnauthorizedHandler(handler)
    fetchMock.mockImplementation(async () => response(401, {}))

    await expect(apiFetch('/tenants')).rejects.toBeInstanceOf(ApiError)
    expect(handler).toHaveBeenCalledOnce()
  })

  it.each(['/me', '/auth/session', '/auth/session/mfa', '/auth/reauthenticate'])(
    'no la da por caducada en %s',
    async (path) => {
      const handler = vi.fn()
      setUnauthorizedHandler(handler)
      fetchMock.mockImplementation(async () => response(401, {}))

      await expect(apiFetch(path, { method: 'POST' })).rejects.toBeInstanceOf(ApiError)
      expect(handler).not.toHaveBeenCalled()
    },
  )
})

describe('403 reauthentication-required (CA-BOUI-008)', () => {
  it('reintenta una sola vez con la misma Idempotency-Key tras reautenticar', async () => {
    const key = newIdempotencyKey()
    setReauthenticationHandler(async () => true)
    fetchMock.mockResolvedValueOnce(reauthRequired()).mockResolvedValueOnce(response(201, {}))

    const result = await apiFetchWithStatus('/tenants', {
      method: 'POST',
      body: '{"a":1}',
      idempotencyKey: key,
    })

    expect(result.status).toBe(201)
    expect(fetchMock).toHaveBeenCalledTimes(2)
    expect(key).toMatch(/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/)
    expect(headersOf(0).get('Idempotency-Key')).toBe(key)
    expect(headersOf(1).get('Idempotency-Key')).toBe(key)
    expect(fetchMock.mock.calls[1]![1]!.body).toBe('{"a":1}')
  })

  it('no reintenta una segunda vez', async () => {
    const handler = vi.fn(async () => true)
    setReauthenticationHandler(handler)
    fetchMock.mockImplementation(async () => reauthRequired())

    await expect(apiFetch('/tenants', { method: 'POST' })).rejects.toMatchObject({ status: 403 })
    expect(fetchMock).toHaveBeenCalledTimes(2)
    expect(handler).toHaveBeenCalledOnce()
  })

  it('no reintenta si se cancela', async () => {
    setReauthenticationHandler(async () => false)
    fetchMock.mockImplementation(async () => reauthRequired())

    await expect(apiFetch('/tenants', { method: 'POST' })).rejects.toMatchObject({ status: 403 })
    expect(fetchMock).toHaveBeenCalledOnce()
  })

  it('abre un solo diálogo para peticiones simultáneas', async () => {
    const handler = vi.fn(async () => true)
    setReauthenticationHandler(handler)
    fetchMock
      .mockResolvedValueOnce(reauthRequired())
      .mockResolvedValueOnce(reauthRequired())
      .mockImplementation(async () => response(200, {}))

    await Promise.all([apiFetch('/a', { method: 'POST' }), apiFetch('/b', { method: 'POST' })])

    expect(handler).toHaveBeenCalledOnce()
  })

  it('no trata como reautenticación otro 403', async () => {
    const handler = vi.fn(async () => true)
    setReauthenticationHandler(handler)
    fetchMock.mockImplementation(async () =>
      response(403, { type: 'urn:pge:error:ip-not-allowed' }),
    )

    await expect(apiFetch('/tenants')).rejects.toMatchObject({ status: 403 })
    expect(handler).not.toHaveBeenCalled()
  })
})

describe('429 y red', () => {
  it('expone Retry-After y no reintenta', async () => {
    fetchMock.mockImplementation(async () => response(429, {}, { 'Retry-After': '30' }))

    const error = (await apiFetch('/tenants').catch((e: unknown) => e)) as ApiError

    expect(retryAfterSeconds(error)).toBe(30)
    expect(fetchMock).toHaveBeenCalledOnce()
  })

  it('un corte de red es ApiError con estado 0', async () => {
    fetchMock.mockRejectedValue(new TypeError('offline'))

    await expect(apiFetch('/tenants')).rejects.toMatchObject({ status: 0 })
  })
})
