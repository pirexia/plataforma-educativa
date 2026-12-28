/**
 * `REQ-AUTH-003` (`CA-AUTH-176`): área de restablecimiento de MFA
 * (`funcional.md §D.9.1`, `POST /mfa-resets`). Parte del issue #120.
 */
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { i18n, setLocale } from '@/i18n'

const apiFetchMock = vi.fn()

vi.mock('@/api/client', async (importOriginal) => ({
  ...(await importOriginal<typeof import('@/api/client')>()),
  apiFetch: (...args: unknown[]) => apiFetchMock(...args),
}))

import { ApiError } from '@/api/client'
import MfaResetArea from './MfaResetArea.vue'

const target = {
  public_id: '01J-LUIS',
  given_name: 'Luis',
  family_name_1: 'Ortiz',
  family_name_2: null,
  email: 'luis.ortiz@example.com',
}

function mountArea(initial: typeof target | null = target) {
  return mount(MfaResetArea, {
    props: { target: initial },
    global: { plugins: [i18n], stubs: { MfaUserPicker: true } },
  })
}

async function submit(wrapper: ReturnType<typeof mountArea>, reason: string) {
  await wrapper.find('textarea').setValue(reason)
  await wrapper.find('form').trigger('submit')
  await flushPromises()
}

beforeEach(() => {
  setLocale('es')
  apiFetchMock.mockReset().mockResolvedValue(undefined)
})

describe('MfaResetArea', () => {
  it('sin usuario no hay formulario y con un destino nuevo aparece', async () => {
    const wrapper = mountArea(null)
    expect(wrapper.find('form').exists()).toBe(false)

    await wrapper.setProps({ target })
    expect(wrapper.find('form').exists()).toBe(true)
    expect(wrapper.text()).toContain(i18n.global.t('auth.mfaAdmin.reset.effectWarning'))
    expect(wrapper.text()).toContain(i18n.global.t('auth.mfaAdmin.reset.reasonWarning'))
  })

  it('envía usuario y motivo, confirma y avisa al padre', async () => {
    const wrapper = mountArea()
    await submit(wrapper, 'Ha perdido el teléfono')

    expect(apiFetchMock).toHaveBeenCalledWith('/mfa-resets', {
      method: 'POST',
      body: JSON.stringify({ user: '01J-LUIS', reason: 'Ha perdido el teléfono' }),
    })
    expect(wrapper.find('[role="status"]').text()).toBe(
      i18n.global.t('auth.mfaAdmin.reset.success', { name: 'Luis Ortiz' }),
    )
    expect(wrapper.find('form').exists()).toBe(false)
    expect(wrapper.emitted('done')).toHaveLength(1)
  })

  it.each([
    [
      403,
      { detail: 'No puedes restablecer tu propio MFA.' },
      'No puedes restablecer tu propio MFA.',
    ],
    [403, null, 'auth.mfaAdmin.forbidden'],
    [404, null, 'auth.mfaAdmin.reset.userNotFound'],
    [500, null, 'auth.common.unexpectedError'],
  ])('un %i muestra su mensaje y no da por hecho el cambio', async (status, body, expected) => {
    apiFetchMock.mockRejectedValue(new ApiError('x', status, body))
    const wrapper = mountArea()
    await submit(wrapper, 'Motivo suficiente')

    const text = expected.startsWith('auth.') ? i18n.global.t(expected) : expected
    expect(wrapper.find('[role="alert"]').text()).toBe(text)
    expect(wrapper.emitted('done')).toBeUndefined()
    expect(wrapper.emitted('forbidden') !== undefined).toBe(status === 403)
  })

  it.each([
    [
      { errors: { reason: [{ message: 'El motivo es demasiado corto.' }] } },
      'El motivo es demasiado corto.',
    ],
    [null, 'auth.mfaAdmin.reset.reasonTooShort'],
  ])('un 422 se pinta junto al motivo', async (body, expected) => {
    apiFetchMock.mockRejectedValue(new ApiError('x', 422, body))
    const wrapper = mountArea()
    await submit(wrapper, 'corto')

    const text = expected.startsWith('auth.') ? i18n.global.t(expected) : expected
    expect(wrapper.find('[role="alert"]').text()).toBe(text)
  })
})
