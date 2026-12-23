/** Banco de pruebas de las pantallas: `fetch` simulado por «MÉTODO ruta» y la aplicación entera montada con su *router*. */
import { DOMWrapper, enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, vi } from 'vitest'
import { createMemoryHistory } from 'vue-router'

import App from '@/App.vue'
import type { Me, Tenant } from '@/api/types'
import { applyLocale, i18n } from '@/i18n'
import { createBackofficeRouter } from '@/router'
import { installSessionHandlers } from '@/session/handlers'
import { finishReauthentication } from '@/session/reauthentication'
import { clearSession } from '@/session/session'

export interface Call {
  method: string
  path: string
  headers: Headers
  body: Record<string, unknown> | undefined
}

/** `[estado, cuerpo, cabeceras]`, o `'network'` para un corte de red. */
export type Reply = [number, unknown?, Record<string, string>?] | 'network'
export type Handler = Reply | ((call: Call) => Reply)

export function fakeApi(handlers: Record<string, Handler | Reply[]>) {
  const calls: Call[] = []
  const queues = new Map<string, Reply[]>()

  document.cookie = 'XSRF-TOKEN=token'
  vi.stubGlobal('fetch', async (url: string, init: RequestInit = {}) => {
    const call: Call = {
      method: init.method ?? 'GET',
      path: url.split('/api/platform/v1')[1]!,
      headers: new Headers(init.headers),
      body: typeof init.body === 'string' ? JSON.parse(init.body) : undefined,
    }

    calls.push(call)

    const key = `${call.method} ${call.path.split('?')[0]}`
    const handler = handlers[key]

    if (handler === undefined) {
      throw new Error(`sin respuesta simulada para ${key}`)
    }

    let reply: Reply

    if (typeof handler === 'function') {
      reply = handler(call)
    } else if (Array.isArray(handler) && Array.isArray(handler[0])) {
      // Cola de respuestas: la última se repite.
      const queue = queues.get(key) ?? [...(handler as Reply[])]

      queues.set(key, queue)
      reply = queue.length > 1 ? queue.shift()! : queue[0]!
    } else {
      reply = handler as Reply
    }

    if (reply === 'network') {
      throw new TypeError('network')
    }

    const [status, body, headers] = reply

    return new Response(status === 204 ? null : JSON.stringify(body ?? {}), { status, headers })
  })

  return {
    calls,
    of: (key: string) => calls.filter((c) => `${c.method} ${c.path.split('?')[0]}` === key),
  }
}

export function meBody(overrides: Partial<Me> = {}): Me {
  return {
    public_id: '01ADMIN',
    email: 'admin@example.com',
    name: 'Admin de Prueba',
    status: 'activo',
    locale: 'es-ES',
    roles: ['superadministrador'],
    mfa_enrolled: true,
    capabilities: ['tenant.leer', 'tenant.crear', 'modulo.leer'],
    ...overrides,
  }
}

export function tenantBody(state: Tenant['provisioning']['state'] = 'completado'): Tenant {
  return {
    public_id: '01TENANT',
    slug: 'colegio-ficticio',
    name: 'Colegio Ficticio',
    status: state === 'completado' ? 'activo' : 'en_alta',
    provisioning: { state, started_at: null },
    suspended_at: null,
    suspension_message: null,
    grace_period_ends_at: null,
    grace_period_expired_at: null,
    created_at: '2026-12-01T10:00:00Z',
  }
}

export const emptyPage = {
  data: [],
  meta: { current_page: 1, per_page: 20, total: 0, last_page: 1 },
}

export async function mountApp(path: string) {
  const router = createBackofficeRouter(createMemoryHistory())

  installSessionHandlers(router)
  await router.push(path)

  const wrapper = mount(App, { attachTo: document.body, global: { plugins: [router, i18n] } })

  await flushPromises()

  return { router, wrapper, body: new DOMWrapper(document.body) }
}

export async function fill(body: DOMWrapper<Element>, fields: Record<string, string>) {
  for (const [id, value] of Object.entries(fields)) {
    await body.get(`#${id}`).setValue(value)
  }
}

export function resetApp(): void {
  enableAutoUnmount(afterEach)
  afterEach(() => {
    finishReauthentication(false)
    clearSession()
    applyLocale('es')
    vi.unstubAllGlobals()
    vi.useRealTimers()
    localStorage.clear()
    sessionStorage.clear()
  })
}
