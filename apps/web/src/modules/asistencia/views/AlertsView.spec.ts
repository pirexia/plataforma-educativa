/**
 * `CA-ACAD-190` (`REQ-ACAD-003`, `RN-ACAD-190`, `-192`; `1.13-b` T3): bandeja de alertas. Estado «Abierta»/«Atendida» con texto e
 * icono, «Atender» solo con `asistencia.actualizar` y curso escribible, curso de solo lectura y error del servidor. Datos ficticios.
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, type VueWrapper } from '@vue/test-utils'
import { ApiError } from '@/api/client'
import { setLocale } from '@/i18n'
import { resetSelectableYears } from '@/academic-year'
import * as api from '../api'
import { alertEntry, mountView, page, stubMatchMedia, YEAR as YEAR_FIXTURE } from '../testSupport'

vi.mock('../api')
const yearBox = vi.hoisted(() => ({ status: 'activo' }))

vi.mock('@/modules/curso/api', () => ({
  listSelectableAcademicYears: () =>
    Promise.resolve({ data: [{ ...YEAR_FIXTURE, status: yearBox.status }] }),
}))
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
const { default: AlertsView } = await import('./AlertsView.vue')

const wrappers: VueWrapper[] = []

async function open() {
  const mounted = await mountView('attendance-alerts', AlertsView, '/asistencia/alertas')

  wrappers.push(mounted.wrapper)
  await flushPromises()

  return mounted
}

const text = () => document.body.textContent ?? ''
const attendButtons = () =>
  [...document.body.querySelectorAll('button')].filter((b) => b.textContent?.includes('Atender'))

beforeEach(() => {
  setLocale('es')
  stubMatchMedia()
  yearBox.status = 'activo'
  resetSelectableYears()
  session.__setPermissions(['asistencia.leer', 'asistencia.actualizar'])
  vi.mocked(api.listAlerts)
    .mockReset()
    .mockResolvedValue(
      page([
        alertEntry(),
        alertEntry({
          public_id: 'AL2',
          name: 'Luis Ficticio Mora',
          status: 'atendida',
          attended_at: '2026-10-07T09:00:00Z',
          attended_by: { public_id: 'U1', display_name: 'Tutora Ficticia' },
        }),
      ]) as never,
    )
  vi.mocked(api.attendAlert)
    .mockReset()
    .mockResolvedValue(alertEntry({ status: 'atendida' }) as never)
})

afterEach(() => {
  while (wrappers.length > 0) wrappers.pop()!.unmount()
  document.body.innerHTML = ''
})

describe('CA-ACAD-190 (RN-ACAD-190, -192): bandeja de alertas', () => {
  it('pide las alertas abiertas del curso seleccionado y muestra estado con texto e icono', async () => {
    await open()

    expect(api.listAlerts).toHaveBeenCalledWith(
      expect.objectContaining({ academic_year: 'Y1', status: 'abierta' }),
    )
    expect(text()).toContain('Ana Ejemplo Ruiz')
    expect(text()).toContain('3 (umbral 3)')

    const badges = [...document.body.querySelectorAll('[data-slot="badge"]')]

    expect(badges.map((b) => b.textContent?.trim())).toEqual(
      expect.arrayContaining(['Abierta', 'Atendida']),
    )
    expect(badges.every((b) => b.querySelector('svg[aria-hidden="true"]') !== null)).toBe(true)
    expect(document.body.querySelector('a[href="/asistencia/alumno/E1"]')).not.toBeNull()
  })

  it('«Atender» solo en las abiertas y llama al PATCH de la alerta, con aviso en región viva', async () => {
    await open()

    expect(attendButtons()).toHaveLength(1)
    attendButtons()[0]!.click()
    await flushPromises()

    expect(api.attendAlert).toHaveBeenCalledWith('AL1')
    expect(
      document.body.querySelector('[data-testid="attendance-alerts-message"]')?.textContent?.trim(),
    ).toBe('Alerta atendida.')
  })

  it('sin asistencia.actualizar no hay «Atender»', async () => {
    session.__setPermissions(['asistencia.leer'])
    await open()

    expect(attendButtons()).toHaveLength(0)
    expect(text()).toContain('Ana Ejemplo Ruiz')
  })

  it('con el curso de solo lectura no hay «Atender»', async () => {
    yearBox.status = 'cerrado'
    resetSelectableYears()
    await open()

    expect(attendButtons()).toHaveLength(0)
  })

  it('un 409 de curso cerrado se explica como alerta', async () => {
    vi.mocked(api.attendAlert).mockRejectedValue(
      new ApiError('c', 409, { type: 'urn:pge:error:academic-year-closed' }),
    )
    await open()
    attendButtons()[0]!.click()
    await flushPromises()

    const message = document.body.querySelector('[data-testid="attendance-alerts-message"]')!

    expect(message.getAttribute('role')).toBe('alert')
    expect(message.textContent).toContain('solo lectura')
  })
})
