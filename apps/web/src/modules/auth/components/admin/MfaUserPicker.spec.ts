/**
 * `REQ-AUTH-003` (`CA-AUTH-176`): "buscar usuario" compartido por las áreas
 * de restablecimiento y de excepciones de `/administracion/mfa`. Parte del
 * issue #120. Se mockea solo `apiFetch`: la búsqueda real es la de
 * `useMfaUserSearch`.
 */
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { i18n, setLocale } from '@/i18n'

const apiFetchMock = vi.fn()

vi.mock('@/api/client', async (importOriginal) => ({
  ...(await importOriginal<typeof import('@/api/client')>()),
  apiFetch: (...args: unknown[]) => apiFetchMock(...args),
}))

import MfaUserPicker from './MfaUserPicker.vue'

const marta = {
  public_id: '01J-MARTA',
  given_name: 'Marta',
  family_name_1: 'Ruiz',
  family_name_2: 'Soto',
  email: 'marta.ruiz@example.com',
}

function mountPicker(selected: typeof marta | null = null) {
  return mount(MfaUserPicker, {
    props: { id: 'picker', selected },
    global: { plugins: [i18n] },
  })
}

beforeEach(() => {
  setLocale('es')
  apiFetchMock.mockReset().mockResolvedValue({
    data: [{ user: marta }],
    meta: { current_page: 1, per_page: 100, total: 1, last_page: 1 },
  })
})

describe('MfaUserPicker', () => {
  it('no pide nada hasta que el campo recibe el foco y filtra en cliente', async () => {
    const wrapper = mountPicker()
    expect(apiFetchMock).not.toHaveBeenCalled()

    await wrapper.find('input').trigger('focus')
    await flushPromises()
    expect(String(apiFetchMock.mock.calls[0]![0])).toBe('/mfa-compliance/users?per_page=100')
    expect(wrapper.find('ul').exists()).toBe(false)

    await wrapper.find('input').setValue('soto')
    const option = wrapper.find('li button')
    expect(option.text()).toBe('Marta Ruiz Soto · marta.ruiz@example.com')

    await option.trigger('click')
    expect(wrapper.emitted('select')).toEqual([[marta]])
    expect(apiFetchMock).toHaveBeenCalledTimes(1)
  })

  it('avisa cuando nada coincide', async () => {
    const wrapper = mountPicker()
    await wrapper.find('input').trigger('focus')
    await flushPromises()
    await wrapper.find('input').setValue('zzz')

    expect(wrapper.text()).toContain(i18n.global.t('auth.mfaAdmin.userPicker.noMatches'))
  })

  it('muestra el error inesperado si la carga falla', async () => {
    apiFetchMock.mockReset().mockRejectedValue(new Error('red'))
    const wrapper = mountPicker()
    await wrapper.find('input').trigger('focus')
    await flushPromises()

    expect(wrapper.find('[role="alert"]').text()).toBe(i18n.global.t('auth.common.unexpectedError'))
  })

  it('con usuario elegido muestra sus datos y permite cambiarlo', async () => {
    const wrapper = mountPicker(marta)
    expect(wrapper.find('input').exists()).toBe(false)
    expect(wrapper.text()).toContain('Marta Ruiz Soto · marta.ruiz@example.com')

    await wrapper.find('button').trigger('click')
    expect(wrapper.emitted('clear')).toHaveLength(1)
  })
})
