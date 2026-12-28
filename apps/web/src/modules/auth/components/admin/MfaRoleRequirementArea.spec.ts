/**
 * `REQ-AUTH-003` (`CA-AUTH-136`, `CA-AUTH-176`): conmutador de
 * `mfa_required` con vista previa antes de guardar (`funcional.md §D.9.1`).
 * Parte del issue #120.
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
import MfaRoleRequirementArea from './MfaRoleRequirementArea.vue'

const role = { public_id: '01J-ROL', code: 'docente', name: 'Docente', mfa_required: false }

function mountArea(current: typeof role | null = role) {
  return mount(MfaRoleRequirementArea, {
    props: { role: current },
    global: { plugins: [i18n] },
  })
}

function button(wrapper: ReturnType<typeof mountArea>, key: string) {
  return wrapper.findAll('button').find((b) => b.text() === i18n.global.t(key))!
}

function patchCalls() {
  return apiFetchMock.mock.calls.filter((call) => call[1]?.method === 'PATCH')
}

async function preview(wrapper: ReturnType<typeof mountArea>) {
  await button(wrapper, 'auth.mfaAdmin.roleRequirement.previewEnable').trigger('click')
  await flushPromises()
}

beforeEach(() => {
  setLocale('es')
  apiFetchMock.mockReset().mockResolvedValue({ users_obligated: 7, preview: true })
})

describe('MfaRoleRequirementArea', () => {
  it('sin rol pide elegir uno', () => {
    const wrapper = mountArea(null)
    expect(wrapper.text()).toContain(i18n.global.t('auth.mfaAdmin.compliance.chooseRoleHint'))
    expect(wrapper.find('button').exists()).toBe(false)
  })

  it('la vista previa consulta la hipótesis contraria y no escribe nada', async () => {
    const wrapper = mountArea()
    await preview(wrapper)

    expect(String(apiFetchMock.mock.calls[0]![0])).toBe(
      '/mfa-compliance?role=01J-ROL&mfa_required=true',
    )
    expect(wrapper.text()).toContain(
      i18n.global.t('auth.mfaAdmin.roleRequirement.impactEnable', { count: 7 }),
    )
    expect(patchCalls()).toHaveLength(0)

    await button(wrapper, 'auth.mfaAdmin.roleRequirement.cancel').trigger('click')
    expect(patchCalls()).toHaveLength(0)
    expect(wrapper.text()).not.toContain(
      i18n.global.t('auth.mfaAdmin.roleRequirement.previewNotice'),
    )
  })

  it('confirmar hace el PATCH y devuelve el rol actualizado', async () => {
    const wrapper = mountArea()
    await preview(wrapper)
    const updated = { ...role, mfa_required: true }
    apiFetchMock.mockResolvedValue(updated)
    await button(wrapper, 'auth.mfaAdmin.roleRequirement.confirm').trigger('click')
    await flushPromises()

    expect(patchCalls()).toEqual([
      ['/roles/01J-ROL', { method: 'PATCH', body: JSON.stringify({ mfa_required: true }) }],
    ])
    expect(wrapper.emitted('updated')).toEqual([[updated]])
    expect(wrapper.find('[role="status"]').text()).toBe(
      i18n.global.t('auth.mfaAdmin.roleRequirement.applied'),
    )
  })

  it('desactivar la exigencia simula y envía mfa_required=false', async () => {
    const wrapper = mountArea({ ...role, mfa_required: true })
    await button(wrapper, 'auth.mfaAdmin.roleRequirement.previewDisable').trigger('click')
    await flushPromises()
    expect(String(apiFetchMock.mock.calls[0]![0])).toBe(
      '/mfa-compliance?role=01J-ROL&mfa_required=false',
    )
    expect(wrapper.text()).toContain(
      i18n.global.t('auth.mfaAdmin.roleRequirement.impactDisable', { count: 7 }),
    )

    await button(wrapper, 'auth.mfaAdmin.roleRequirement.confirm').trigger('click')
    await flushPromises()
    expect(patchCalls()).toEqual([
      ['/roles/01J-ROL', { method: 'PATCH', body: JSON.stringify({ mfa_required: false }) }],
    ])
  })

  it('un 403 al confirmar se muestra y no emite updated', async () => {
    const wrapper = mountArea()
    await preview(wrapper)
    apiFetchMock.mockRejectedValue(new ApiError('x', 403, null))
    await button(wrapper, 'auth.mfaAdmin.roleRequirement.confirm').trigger('click')
    await flushPromises()

    expect(wrapper.find('[role="alert"]').text()).toBe(i18n.global.t('auth.mfaAdmin.forbidden'))
    expect(wrapper.emitted('updated')).toBeUndefined()
    expect(wrapper.emitted('forbidden')).toHaveLength(1)
  })

  it('cambiar de rol descarta la vista previa pendiente', async () => {
    const wrapper = mountArea()
    await preview(wrapper)
    await wrapper.setProps({ role: { ...role, public_id: '01J-OTRO' } })

    expect(wrapper.text()).not.toContain(
      i18n.global.t('auth.mfaAdmin.roleRequirement.previewNotice'),
    )
  })
})
