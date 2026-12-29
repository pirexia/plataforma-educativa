/** `boletines-1.17-b.md §7` (`REQ-CALIF-002`, `1.17-b1`): ajustes del boletín. Datos ficticios. */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { type VueWrapper } from '@vue/test-utils'
import { setLocale } from '@/i18n'
import * as api from '../api'
import { click, mountView, stubMatchMedia } from '../testSupport'

vi.mock('../api')
vi.mock('@/session/useSession', async () => {
  const { shallowRef } = await import('vue')
  const user = shallowRef<{ public_id: string; permissions: string[] } | null>(null)

  return {
    useSession: () => ({ user }),
    __setPermissions: (permissions: string[]) => {
      user.value = { public_id: 'ME', permissions }
    },
  }
})

const session = (await import('@/session/useSession')) as unknown as {
  __setPermissions: (permissions: string[]) => void
}
const { default: ReportSettingsView } = await import('./ReportSettingsView.vue')

const wrappers: VueWrapper[] = []
const settings = {
  footer: null,
  footer_translations: {},
  tutor_validation_required: false,
  updated_at: null,
}

async function open(): Promise<VueWrapper> {
  const { wrapper } = await mountView(
    'calif-report-settings',
    ReportSettingsView,
    '/evaluacion/boletines/ajustes',
  )

  wrappers.push(wrapper)

  return wrapper
}

beforeEach(() => {
  setLocale('es')
  stubMatchMedia()
  vi.mocked(api.getReportCardSettings).mockReset().mockResolvedValue(settings)
  vi.mocked(api.updateReportCardSettings)
    .mockReset()
    .mockResolvedValue({ ...settings, tutor_validation_required: true })
  session.__setPermissions(['configuracion_evaluacion.leer', 'configuracion_evaluacion.actualizar'])
})

afterEach(() => {
  while (wrappers.length > 0) wrappers.pop()!.unmount()
  document.body.innerHTML = ''
})

describe('REQ-CALIF-002: ajustes del boletín', () => {
  it('explica que se aplica a lo que se emita a partir de ahora y guarda solo lo cambiado', async () => {
    const wrapper = await open()

    expect(wrapper.text()).toContain('Se aplica a los boletines que se emitan a partir de ahora.')

    await click(wrapper.find('[role="checkbox"]').element as HTMLElement)
    await wrapper.find('form').trigger('submit')

    expect(api.updateReportCardSettings).toHaveBeenCalledWith({
      tutor_validation_required: true,
    })
  })

  it('sin configuracion_evaluacion.actualizar es de solo lectura', async () => {
    session.__setPermissions(['configuracion_evaluacion.leer'])
    const wrapper = await open()

    expect(wrapper.text()).toContain('Solo puedes consultar estos ajustes.')
    expect(wrapper.find('button[type="submit"]').exists()).toBe(false)
    expect(wrapper.find('[role="checkbox"]').attributes('disabled')).toBeDefined()
  })
})
