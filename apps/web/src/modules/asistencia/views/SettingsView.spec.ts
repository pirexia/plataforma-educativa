/**
 * `CA-ACAD-190`, `CA-ACAD-187` (`REQ-ACAD-003`, `RN-ACAD-190`, `-193`; `1.13-b` T3): ajustes del umbral. Entero de 1 a 999 o vacío
 * (sin alertas); «Guardar» solo con `configuracion_asistencia.actualizar`; el error del servidor se muestra. Datos ficticios.
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, type VueWrapper } from '@vue/test-utils'
import { ApiError } from '@/api/client'
import { setLocale } from '@/i18n'
import * as api from '../api'
import { buttonByText, mountView } from '../testSupport'

vi.mock('../api')
vi.mock('@/session/useSession', async () => {
  const { shallowRef: ref } = await import('vue')
  const user = ref<{ public_id: string; permissions: string[] } | null>(null)

  return {
    useSession: () => ({ user }),
    __setPermissions: (permissions: string[]) => {
      user.value = { public_id: 'ME', permissions }
    },
  }
})

const session = (await import('@/session/useSession')) as unknown as {
  __setPermissions: (p: string[]) => void
}
const { default: SettingsView } = await import('./SettingsView.vue')

const wrappers: VueWrapper[] = []

async function open() {
  const mounted = await mountView('attendance-settings', SettingsView, '/asistencia/ajustes')

  wrappers.push(mounted.wrapper)
  await flushPromises()
}

const input = () => document.body.querySelector<HTMLInputElement>('#asistencia-threshold')!

async function type(value: string) {
  input().value = value
  input().dispatchEvent(new Event('input', { bubbles: true }))
  await flushPromises()
}

beforeEach(() => {
  setLocale('es')
  session.__setPermissions(['configuracion_asistencia.leer', 'configuracion_asistencia.actualizar'])
  vi.mocked(api.getSettings)
    .mockReset()
    .mockResolvedValue({ unjustified_absence_threshold: 3, updated_at: null })
  vi.mocked(api.putSettings)
    .mockReset()
    .mockImplementation((threshold) =>
      Promise.resolve({ unjustified_absence_threshold: threshold, updated_at: null }),
    )
})

afterEach(() => {
  while (wrappers.length > 0) wrappers.pop()!.unmount()
  document.body.innerHTML = ''
})

describe('CA-ACAD-187, -190 (RN-ACAD-190, -193): umbral del centro', () => {
  it('muestra el umbral vigente y guarda un valor nuevo', async () => {
    await open()
    expect(input().value).toBe('3')

    await type('5')
    buttonByText('Guardar')!.click()
    await flushPromises()

    expect(api.putSettings).toHaveBeenCalledWith(5)
    expect(
      document.body
        .querySelector('[data-testid="attendance-settings-message"]')
        ?.textContent?.trim(),
    ).toBe('Ajustes guardados.')
  })

  it('vacío guarda null (sin alertas)', async () => {
    await open()
    await type('')
    buttonByText('Guardar')!.click()
    await flushPromises()

    expect(api.putSettings).toHaveBeenCalledWith(null)
  })

  it.each(['0', '1000', 'abc', '2.5', '-1'])(
    'el valor %s no es válido: se explica y no se envía',
    async (value) => {
      await open()
      await type(value)

      expect(buttonByText('Guardar')!.disabled).toBe(true)
      expect(input().getAttribute('aria-invalid')).toBe('true')
      expect(document.body.textContent).toContain('número entero de 1 a 999')
      expect(api.putSettings).not.toHaveBeenCalled()
    },
  )

  it('sin configuracion_asistencia.actualizar el campo es de solo lectura y no hay «Guardar»', async () => {
    session.__setPermissions(['configuracion_asistencia.leer'])
    await open()

    expect(input().readOnly).toBe(true)
    expect(buttonByText('Guardar')).toBeUndefined()
  })

  it('el error del servidor se muestra como alerta', async () => {
    vi.mocked(api.putSettings).mockRejectedValue(
      new ApiError('x', 422, { detail: 'Umbral no válido.' }),
    )
    await open()
    buttonByText('Guardar')!.click()
    await flushPromises()

    const message = document.body.querySelector('[data-testid="attendance-settings-message"]')!

    expect(message.getAttribute('role')).toBe('alert')
    expect(message.textContent?.trim()).toBe('Umbral no válido.')
  })
})
