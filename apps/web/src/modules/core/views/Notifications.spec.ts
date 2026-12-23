/**
 * REQ-CORE-007 (1.19a-2), `REQ-COM` `funcional.md §3.2` y `§8`: pantallas de avisos, preferencias, ajustes del centro y
 * traza de entregas.
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createMemoryHistory, createRouter } from 'vue-router'
import { shallowRef } from 'vue'
import { i18n, setLocale } from '@/i18n'
import { ApiError } from '@/api/client'

const api = {
  listMyNotifications: vi.fn(),
  markNotificationRead: vi.fn(),
  markAllNotificationsRead: vi.fn(),
  refreshUnreadNotificationCount: vi.fn(),
  unreadNotificationCount: shallowRef(0),
  getNotificationPreferences: vi.fn(),
  putNotificationPreferences: vi.fn(),
  getNotificationSettings: vi.fn(),
  putNotificationSettings: vi.fn(),
  listNotificationDeliveries: vi.fn(),
  listUsers: vi.fn(),
  getUser: vi.fn(),
}

vi.mock('../api', () => api)

const permissions = shallowRef<string[]>([])

vi.mock('@/session/useSession', () => ({
  useSession: () => ({
    user: shallowRef({
      public_id: 'U1',
      get permissions() {
        return permissions.value
      },
    }),
  }),
}))

const { default: NotificationsView } = await import('./NotificationsView.vue')
const { default: PreferencesView } = await import('./NotificationPreferencesView.vue')
const { default: SettingsView } = await import('./NotificationSettingsView.vue')
const { default: DeliveriesView } = await import('./NotificationDeliveriesView.vue')

const wrappers: VueWrapper[] = []
let router = createRouter({ history: createMemoryHistory(), routes: [] })

async function mountView(component: object): Promise<VueWrapper> {
  const blank = { template: '<div/>' }
  router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', name: 'home', component: blank },
      { path: '/x', name: 'x', component: blank },
      { path: '/cuenta/avisos', name: 'core-notification-preferences', component: blank },
      { path: '/destino', name: 'destino', component: blank },
    ],
  })
  await router.push('/x')
  await router.isReady()

  const wrapper = mount(component, {
    global: { plugins: [i18n, router] },
    attachTo: document.body,
  }) as VueWrapper
  wrappers.push(wrapper)
  await flushPromises()

  return wrapper
}

function notification(id: string, overrides: Record<string, unknown> = {}) {
  return {
    public_id: id,
    type: 'prueba.aviso',
    category: 'servicio_educativo',
    title: `Título ${id}`,
    body: `Cuerpo ${id}`,
    link: '/destino',
    read_at: null,
    created_at: '2026-12-23T10:00:00Z',
    ...overrides,
  }
}

function preferences(overrides: Record<string, Partial<Record<string, unknown>>> = {}) {
  const categories = [
    ['seguridad_cuenta', false, true],
    ['urgente', false, true],
    ['obligacion_contractual_legal', false, true],
    ['servicio_educativo', true, true],
    ['administracion_plataforma', true, true],
    ['informativa_comercial', false, false],
  ] as const

  return categories.flatMap(([category, optional, enabled]) =>
    ['email', 'push'].map((channel) => ({
      category,
      channel,
      enabled,
      optional,
      source: 'producto',
      ...overrides[`${category}|${channel}`],
    })),
  )
}

const checkbox = (wrapper: VueWrapper, id: string) => wrapper.find(`#${id}`)

beforeEach(() => {
  setLocale('es')
  permissions.value = []
  api.unreadNotificationCount.value = 0
  Object.values(api).forEach((mock) => {
    if ('mockReset' in mock) {
      mock.mockReset()
    }
  })
  api.refreshUnreadNotificationCount.mockResolvedValue(undefined)
  window.localStorage.clear()
  Object.defineProperty(window, 'matchMedia', {
    configurable: true,
    writable: true,
    value: (query: string) => ({
      matches: false,
      media: query,
      addEventListener: () => undefined,
      removeEventListener: () => undefined,
    }),
  })
})

afterEach(() => {
  wrappers.splice(0).forEach((wrapper) => wrapper.unmount())
  document.body.innerHTML = ''
})

describe('REQ-CORE-007: /avisos', () => {
  beforeEach(() => {
    api.listMyNotifications.mockResolvedValue({
      data: [notification('N1'), notification('N2', { read_at: '2026-12-23T11:00:00Z' })],
      meta: { next_cursor: 'c1', has_more: true },
    })
  })

  it('lista por cursor, distingue los no leídos con texto y carga más', async () => {
    const wrapper = await mountView(NotificationsView)

    expect(wrapper.find('[data-notification="N1"]').text()).toContain('Sin leer')
    expect(wrapper.find('[data-notification="N2"]').text()).not.toContain('Sin leer')

    api.listMyNotifications.mockResolvedValue({
      data: [notification('N3')],
      meta: { next_cursor: null, has_more: false },
    })
    await wrapper.find('[data-action="load-more"]').trigger('click')
    await flushPromises()

    expect(api.listMyNotifications).toHaveBeenLastCalledWith({ cursor: 'c1' })
    expect(wrapper.findAll('[data-notification]')).toHaveLength(3)
    expect(wrapper.find('[data-action="load-more"]').exists()).toBe(false)
  })

  it('marca uno como leído y actualiza el contador', async () => {
    api.markNotificationRead.mockResolvedValue(
      notification('N1', { read_at: '2026-12-23T12:00:00Z' }),
    )
    const wrapper = await mountView(NotificationsView)
    api.refreshUnreadNotificationCount.mockClear()

    await wrapper.find('[data-notification="N1"] [data-action="mark-read"]').trigger('click')
    await flushPromises()

    expect(api.markNotificationRead).toHaveBeenCalledWith('N1')
    expect(api.refreshUnreadNotificationCount).toHaveBeenCalled()
    expect(wrapper.find('[data-notification="N1"]').text()).not.toContain('Sin leer')
  })

  it('abrir el enlace lo marca leído y navega', async () => {
    api.markNotificationRead.mockResolvedValue(
      notification('N1', { read_at: '2026-12-23T12:00:00Z' }),
    )
    const wrapper = await mountView(NotificationsView)

    await wrapper.find('[data-notification="N1"] [data-action="open"]').trigger('click')
    await flushPromises()

    expect(api.markNotificationRead).toHaveBeenCalledWith('N1')
    expect(router.currentRoute.value.path).toBe('/destino')
  })

  it('no sigue un enlace que no sea una ruta interna', async () => {
    api.listMyNotifications.mockResolvedValue({
      data: [
        notification('N1', { link: 'https://example.com/x' }),
        notification('N2', { link: '//example.com' }),
      ],
      meta: { next_cursor: null, has_more: false },
    })
    const wrapper = await mountView(NotificationsView)

    expect(wrapper.find('[data-action="open"]').exists()).toBe(false)
  })

  it('marca todos, anuncia cuántos y vuelve a pedir al cambiar de idioma', async () => {
    api.markAllNotificationsRead.mockResolvedValue(1)
    const wrapper = await mountView(NotificationsView)

    await wrapper.find('[data-action="mark-all"]').trigger('click')
    await flushPromises()

    expect(api.markAllNotificationsRead).toHaveBeenCalled()
    expect(wrapper.find('[role="status"]').text()).toBe('Avisos marcados como leídos: 1')

    const calls = api.listMyNotifications.mock.calls.length
    setLocale('de')
    await flushPromises()
    expect(api.listMyNotifications.mock.calls.length).toBe(calls + 1)
  })

  it('estado vacío', async () => {
    api.listMyNotifications.mockResolvedValue({
      data: [],
      meta: { next_cursor: null, has_more: false },
    })
    const wrapper = await mountView(NotificationsView)

    expect(wrapper.text()).toContain('No tiene avisos')
    expect(wrapper.find('[data-action="mark-all"]').exists()).toBe(false)
  })
})

describe('REQ-CORE-007: /cuenta/avisos', () => {
  it('las categorías fijas se ven como no modificables', async () => {
    api.getNotificationPreferences.mockResolvedValue(preferences())
    const wrapper = await mountView(PreferencesView)

    for (const category of ['seguridad_cuenta', 'urgente', 'obligacion_contractual_legal']) {
      const box = checkbox(wrapper, `preference-${category}-email`)
      expect(box.attributes('disabled'), category).toBeDefined()
      expect(box.attributes('aria-checked')).toBe('true')
    }
    expect(
      checkbox(wrapper, 'preference-informativa_comercial-email').attributes('aria-checked'),
    ).toBe('false')
    expect(wrapper.find('[data-category="urgente"]').text()).toContain('Siempre activado')
    expect(
      checkbox(wrapper, 'preference-servicio_educativo-email').attributes('disabled'),
    ).toBeUndefined()
  })

  it('el PUT envía las celdas propias más los cambios, nunca las heredadas sin cambio', async () => {
    api.getNotificationPreferences.mockResolvedValue(
      preferences({ 'administracion_plataforma|push': { enabled: false, source: 'usuario' } }),
    )
    api.putNotificationPreferences.mockResolvedValue(preferences())
    const wrapper = await mountView(PreferencesView)

    await checkbox(wrapper, 'preference-servicio_educativo-email').trigger('click')
    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(api.putNotificationPreferences).toHaveBeenCalledWith([
      { category: 'servicio_educativo', channel: 'email', enabled: false },
      { category: 'administracion_plataforma', channel: 'push', enabled: false },
    ])
    expect(wrapper.find('[role="status"]').text()).toBe('Preferencias guardadas.')
  })

  it('restablecer envía el conjunto vacío', async () => {
    api.getNotificationPreferences.mockResolvedValue(
      preferences({ 'servicio_educativo|email': { enabled: false, source: 'usuario' } }),
    )
    api.putNotificationPreferences.mockResolvedValue(preferences())
    const wrapper = await mountView(PreferencesView)

    await wrapper.find('[data-action="reset"]').trigger('click')
    await flushPromises()

    expect(api.putNotificationPreferences).toHaveBeenCalledWith([])
  })
})

describe('REQ-CORE-007: /administracion/avisos', () => {
  const settings = {
    sender_name: null,
    reply_to: null,
    default_sender_name: 'Colegio Ficticio',
    defaults: ['servicio_educativo', 'administracion_plataforma'].flatMap((category) =>
      ['email', 'push'].map((channel) => ({
        category,
        channel,
        enabled: true,
        source: 'producto',
      })),
    ),
  }

  it('envía solo lo cambiado; defaults como conjunto de propios más cambios', async () => {
    api.getNotificationSettings.mockResolvedValue(settings)
    api.putNotificationSettings.mockResolvedValue(settings)
    const wrapper = await mountView(SettingsView)

    await wrapper.find('#notification-sender-name').setValue('Secretaría')
    await checkbox(wrapper, 'default-servicio_educativo-email').trigger('click')
    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(api.putNotificationSettings).toHaveBeenCalledWith({
      sender_name: 'Secretaría',
      defaults: [{ category: 'servicio_educativo', channel: 'email', enabled: false }],
    })
  })

  it('pinta el error del servidor bajo el campo', async () => {
    api.getNotificationSettings.mockResolvedValue(settings)
    api.putNotificationSettings.mockRejectedValue(
      new ApiError('x', 422, {
        errors: { reply_to: [{ code: 'x', message: 'Dirección no válida.' }] },
      }),
    )
    const wrapper = await mountView(SettingsView)

    await wrapper.find('#notification-reply-to').setValue('mal')
    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(wrapper.find('#notification-reply-to-error').text()).toContain('Dirección no válida.')
    expect(wrapper.find('#notification-reply-to').attributes('aria-invalid')).toBe('true')
  })
})

describe('REQ-CORE-007: /administracion/avisos/entregas', () => {
  it('pinta el destino enmascarado y el motivo traducido; sin usuario.leer no hay filtro de destinatario', async () => {
    api.listNotificationDeliveries.mockResolvedValue({
      data: [
        {
          public_id: 'D1',
          type: 'prueba.aviso',
          channel: 'email',
          status: 'omitido',
          skip_reason: 'preferencia',
          failure_reason: null,
          attempts: 0,
          recipient: { public_id: 'U2', display_name: 'Persona Ficticia' },
          destination_hint: 'a***@e***.com',
          created_at: '2026-12-23T10:00:00Z',
          queued_at: null,
          sent_at: null,
          delivered_at: null,
          failed_at: null,
        },
      ],
      meta: { current_page: 1, per_page: 25, total: 1, last_page: 1 },
    })
    const wrapper = await mountView(DeliveriesView)

    expect(wrapper.text()).toContain('a***@e***.com')
    expect(wrapper.text()).toContain('Omitido')
    expect(wrapper.text()).toContain('preferencia')
    expect(wrapper.text()).not.toContain('Destinatario:')
    expect(api.listUsers).not.toHaveBeenCalled()
  })
})
