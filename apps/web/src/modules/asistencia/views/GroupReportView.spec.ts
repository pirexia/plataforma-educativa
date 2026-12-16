/**
 * `CA-ACAD-190` (`REQ-ACAD-003`, `RN-ACAD-187`, `-189`; `1.13-b` T3): informe por grupo e intervalo. Contadores diarios y de sesión
 * por separado, totales de pases sin sumarlos, enlace a la ficha del alumno, atajo de períodos lectivos solo con permisos de
 * estructura y configuración académica, y estado de error sin datos. Datos ficticios (`REQ-SEED-005`).
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, type VueWrapper } from '@vue/test-utils'
import { ApiError } from '@/api/client'
import { setLocale } from '@/i18n'
import { resetSelectableYears } from '@/academic-year'
import * as api from '../api'
import {
  buttonByText,
  entry,
  mountView,
  stubMatchMedia,
  summaryFixture,
  YEAR as YEAR_FIXTURE,
} from '../testSupport'

vi.mock('../api')
vi.mock('@/modules/curso/api', () => ({
  listSelectableAcademicYears: () => Promise.resolve({ data: [YEAR_FIXTURE] }),
}))
vi.mock('@/modules/acad/api', () => ({
  listGroups: () =>
    Promise.resolve({
      data: [
        { public_id: 'G1', name: '2A' },
        { public_id: 'G2', name: '2B' },
      ],
    }),
  getGroup: () => Promise.resolve({ public_id: 'G1', course: 'C1' }),
  getCourse: () => Promise.resolve({ public_id: 'C1', education_level: 'L1' }),
  listAcademicPeriods: () =>
    Promise.resolve({
      data: [
        {
          public_id: 'P1',
          name: 'Primer trimestre',
          starts_on: '2026-09-01',
          ends_on: '2026-12-22',
        },
      ],
    }),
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
const { default: GroupReportView } = await import('./GroupReportView.vue')

const wrappers: VueWrapper[] = []

async function open(url = '/asistencia/informes') {
  const mounted = await mountView('attendance-group-report', GroupReportView, url)

  wrappers.push(mounted.wrapper)
  await flushPromises()

  return mounted
}

const text = () => document.body.textContent ?? ''

beforeEach(() => {
  setLocale('es')
  stubMatchMedia()
  resetSelectableYears()
  session.__setPermissions([
    'asistencia.leer',
    'estructura_academica.leer',
    'configuracion_academica.leer',
  ])
  vi.mocked(api.getDaySheet)
    .mockReset()
    .mockResolvedValue({ date: '2026-10-05', entries: [entry()] } as never)
  vi.mocked(api.getSummary)
    .mockReset()
    .mockResolvedValue(summaryFixture() as never)
})

afterEach(() => {
  while (wrappers.length > 0) wrappers.pop()!.unmount()
  document.body.innerHTML = ''
})

describe('CA-ACAD-190 (RN-ACAD-187): informe por grupo', () => {
  it('sin parámetros no lee nada y pide elegir grupo y fechas', async () => {
    await open()

    expect(api.getSummary).not.toHaveBeenCalled()
    expect(text()).toContain('Elija un grupo y un intervalo de fechas')
  })

  it('con grupo y fechas en la URL pide el resumen y pinta los contadores diarios y de sesión por separado', async () => {
    await open('/asistencia/informes?group=G1&from=2026-10-01&to=2026-10-31')

    expect(api.getSummary).toHaveBeenCalledWith({
      group: 'G1',
      from: '2026-10-01',
      to: '2026-10-31',
    })
    expect(text()).toContain('4 pases diarios y 6 pases de sesión')
    expect(text()).toContain('no se suman')

    const headers = [...document.body.querySelectorAll('th')].map((th) => th.textContent?.trim())

    expect(headers).toEqual(
      expect.arrayContaining([
        'Diario: faltas sin justificar',
        'Sesión: faltas sin justificar',
        'Sesión: pases',
      ]),
    )

    const row = [...document.body.querySelectorAll('tr')].find((tr) =>
      tr.textContent?.includes('Ana Ejemplo Ruiz'),
    )!
    const cells = [...row.querySelectorAll('td')].map((td) => td.textContent?.trim())

    expect(cells).toEqual(expect.arrayContaining(['2', '1', '3', '4', '6']))
  })

  it('el alumno enlaza a su ficha con la matrícula y el intervalo', async () => {
    await open('/asistencia/informes?group=G1&from=2026-10-01&to=2026-10-31')

    const link = document.body.querySelector(
      'a[href^="/asistencia/alumno/E1"]',
    ) as HTMLAnchorElement

    expect(link.getAttribute('href')).toBe(
      '/asistencia/alumno/E1?group=G1&from=2026-10-01&to=2026-10-31',
    )
  })

  it('«Ver informe» lee con el grupo y las fechas elegidos y los guarda en la URL', async () => {
    const { router } = await open('/asistencia/informes?group=G2')

    const from = document.body.querySelector<HTMLInputElement>('#asistencia-report-from')!
    const to = document.body.querySelector<HTMLInputElement>('#asistencia-report-to')!

    from.value = '2026-10-01'
    from.dispatchEvent(new Event('input', { bubbles: true }))
    to.value = '2026-10-15'
    to.dispatchEvent(new Event('input', { bubbles: true }))
    await flushPromises()
    buttonByText('Ver informe')!.click()
    await flushPromises()

    expect(api.getSummary).toHaveBeenCalledWith({
      group: 'G2',
      from: '2026-10-01',
      to: '2026-10-15',
    })
    expect(router.currentRoute.value.query).toMatchObject({
      group: 'G2',
      from: '2026-10-01',
      to: '2026-10-15',
    })
  })

  it('el atajo de períodos rellena las fechas y solo existe con permisos de estructura y configuración', async () => {
    await open('/asistencia/informes?group=G1')

    const select = document.body.querySelector<HTMLSelectElement>('#asistencia-report-period')!

    select.value = 'P1'
    select.dispatchEvent(new Event('change', { bubbles: true }))
    await flushPromises()

    expect(document.body.querySelector<HTMLInputElement>('#asistencia-report-from')!.value).toBe(
      '2026-09-01',
    )
    expect(document.body.querySelector<HTMLInputElement>('#asistencia-report-to')!.value).toBe(
      '2026-12-22',
    )

    document.body.innerHTML = ''
    session.__setPermissions(['asistencia.leer'])
    await open('/asistencia/informes?group=G1')

    expect(document.body.querySelector('#asistencia-report-period')).toBeNull()
  })

  it('un grupo fuera de ámbito (404) pinta el estado de error, sin nombres', async () => {
    vi.mocked(api.getSummary).mockRejectedValue(new ApiError('nf', 404, { status: 404 }))
    await open('/asistencia/informes?group=G9&from=2026-10-01&to=2026-10-31')

    expect(document.body.querySelector('[role="alert"]')).not.toBeNull()
    expect(text()).not.toContain('Ana Ejemplo')
  })
})
