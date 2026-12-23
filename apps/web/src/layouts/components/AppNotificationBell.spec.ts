/**
 * REQ-CORE-007 (1.19a-2), `REQ-COM` `funcional.md §8`, `RN-COM-18`: campana de avisos. Contador anunciado con
 * `aria-live="polite"` y sondeo de `unread-count` cada 60 s solo con la pestaña visible, al cargar y al recuperar el foco.
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createMemoryHistory, createRouter } from 'vue-router'
import { i18n, setLocale } from '@/i18n'
import AppNotificationBell from './AppNotificationBell.vue'

let count = 3
let fetchMock: ReturnType<typeof vi.fn>
let visibility: DocumentVisibilityState = 'visible'
const wrappers: VueWrapper[] = []

beforeEach(() => {
  vi.useFakeTimers()
  setLocale('es')
  count = 3
  visibility = 'visible'
  Object.defineProperty(document, 'visibilityState', {
    configurable: true,
    get: () => visibility,
  })
  fetchMock = vi.fn(async () => new Response(JSON.stringify({ data: { count } }), { status: 200 }))
  vi.stubGlobal('fetch', fetchMock)
})

afterEach(() => {
  wrappers.splice(0).forEach((wrapper) => wrapper.unmount())
  vi.useRealTimers()
  vi.unstubAllGlobals()
})

async function mountBell(): Promise<VueWrapper> {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', name: 'home', component: { template: '<div/>' } },
      { path: '/avisos', name: 'core-notifications', component: { template: '<div/>' } },
    ],
  })
  await router.push('/')

  const wrapper = mount(AppNotificationBell, {
    global: { plugins: [i18n, router] },
    attachTo: document.body,
  }) as VueWrapper
  wrappers.push(wrapper)
  await flushPromises()

  return wrapper
}

function setVisibility(state: DocumentVisibilityState): void {
  visibility = state
  document.dispatchEvent(new Event('visibilitychange'))
}

describe('REQ-CORE-007: campana de avisos', () => {
  it('pinta el contador, lo anuncia en una región polite y enlaza a /avisos', async () => {
    const wrapper = await mountBell()

    expect(fetchMock).toHaveBeenCalledTimes(1)
    expect(String(fetchMock.mock.calls[0][0])).toMatch(/\/me\/notifications\/unread-count$/)
    expect(wrapper.find('[data-slot="notification-count"]').text()).toBe('3')
    expect(wrapper.find('[aria-live="polite"]').text()).toBe('Sin leer: 3')
    expect(wrapper.find('a').attributes('href')).toBe('/avisos')
    expect(wrapper.find('a').attributes('aria-label')).toBe('Avisos. Sin leer: 3')
  })

  it('sin avisos sin leer no pinta contador; más de 99 se abrevia', async () => {
    count = 0
    const wrapper = await mountBell()
    expect(wrapper.find('[data-slot="notification-count"]').exists()).toBe(false)

    count = 150
    await vi.advanceTimersByTimeAsync(60_000)
    await flushPromises()
    expect(wrapper.find('[data-slot="notification-count"]').text()).toBe('99+')
  })

  it('RN-COM-18: sondea cada 60 s solo con la pestaña visible y consulta al volver y al recuperar el foco', async () => {
    await mountBell()

    await vi.advanceTimersByTimeAsync(60_000)
    expect(fetchMock).toHaveBeenCalledTimes(2)

    setVisibility('hidden')
    await vi.advanceTimersByTimeAsync(300_000)
    expect(fetchMock).toHaveBeenCalledTimes(2)

    setVisibility('visible')
    await flushPromises()
    expect(fetchMock).toHaveBeenCalledTimes(3)

    window.dispatchEvent(new Event('focus'))
    await flushPromises()
    expect(fetchMock).toHaveBeenCalledTimes(4)
  })

  it('con la pestaña oculta al cargar no consulta, y al desmontarse deja de sondear', async () => {
    visibility = 'hidden'
    const wrapper = await mountBell()
    expect(fetchMock).not.toHaveBeenCalled()

    wrapper.unmount()
    wrappers.splice(0)
    setVisibility('visible')
    await vi.advanceTimersByTimeAsync(120_000)
    expect(fetchMock).not.toHaveBeenCalled()
  })

  it('un fallo del sondeo conserva el último recuento', async () => {
    const wrapper = await mountBell()
    fetchMock.mockImplementationOnce(async () => new Response('{}', { status: 429 }))

    await vi.advanceTimersByTimeAsync(60_000)
    await flushPromises()

    expect(wrapper.find('[data-slot="notification-count"]').text()).toBe('3')
  })
})
