/**
 * `REQ-AUTH-003` (`CA-AUTH-176`): pantalla `/administracion/mfa`
 * (`funcional.md §D.9.1`). Cierra lo que faltaba del issue #120; las cuatro
 * áreas tienen sus propios tests.
 */
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { i18n, setLocale } from '@/i18n'

const apiFetchMock = vi.fn()
const pushMock = vi.fn()

vi.mock('@/api/client', async (importOriginal) => ({
  ...(await importOriginal<typeof import('@/api/client')>()),
  apiFetch: (...args: unknown[]) => apiFetchMock(...args),
}))

vi.mock('vue-router', async (importOriginal) => ({
  ...(await importOriginal<typeof import('vue-router')>()),
  useRouter: () => ({ push: pushMock }),
}))

import { ApiError } from '@/api/client'
import AdminMfaView from './AdminMfaView.vue'

const stubs = {
  MfaComplianceArea: true,
  MfaRoleRequirementArea: true,
  MfaResetArea: true,
  MfaExemptionsArea: true,
}

function mountView() {
  return mount(AdminMfaView, { global: { plugins: [i18n], stubs } })
}

beforeEach(() => {
  setLocale('es')
  apiFetchMock.mockReset()
  pushMock.mockReset()
})

describe('AdminMfaView', () => {
  it('carga los roles y monta las cuatro áreas', async () => {
    apiFetchMock.mockResolvedValue({ data: [] })
    const wrapper = mountView()
    await flushPromises()

    expect(String(apiFetchMock.mock.calls[0]![0])).toBe('/roles?per_page=100')
    for (const name of Object.keys(stubs)) {
      expect(wrapper.findComponent({ name }).exists()).toBe(true)
    }
  })

  it('sin sesión (401) redirige a la pantalla de acceso', async () => {
    apiFetchMock.mockRejectedValue(new ApiError('x', 401, null))
    mountView()
    await flushPromises()

    expect(pushMock).toHaveBeenCalledWith({ name: 'login' })
  })

  it('con 403 no redirige y las áreas siguen montadas', async () => {
    apiFetchMock.mockRejectedValue(new ApiError('x', 403, null))
    const wrapper = mountView()
    await flushPromises()

    expect(pushMock).not.toHaveBeenCalled()
    expect(wrapper.find('[role="alert"]').text()).toBe(i18n.global.t('auth.mfaAdmin.forbidden'))
    expect(wrapper.findComponent({ name: 'MfaExemptionsArea' }).exists()).toBe(true)
  })

  it('pasa al área de restablecimiento el usuario elegido en el listado', async () => {
    apiFetchMock.mockResolvedValue({ data: [] })
    const wrapper = mountView()
    await flushPromises()
    const user = { public_id: 'u-1' }

    wrapper.findComponent({ name: 'MfaComplianceArea' }).vm.$emit('reset-user', user)
    await flushPromises()
    const reset = wrapper.findComponent({ name: 'MfaResetArea' })
    expect(reset.props('target')).toEqual(user)

    reset.vm.$emit('done')
    await flushPromises()
    expect(reset.props('target')).toBeNull()
  })
})
