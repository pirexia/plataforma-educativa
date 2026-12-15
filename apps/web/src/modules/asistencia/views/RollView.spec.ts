/**
 * `CA-ACAD-177` (`REQ-ACAD-003`, `asistencia.md §9.2`, `1.13-a2` T3): pase de lista en móvil. Lista de una columna con un
 * grupo de opciones por alumno (nombre accesible, 44 px, texto e icono), contador `aria-live`, un pase sin ausencias con dos
 * activaciones, «Guardar» solo con permiso y curso escribible y `409 roll_exists` abre el pase existente. Datos ficticios.
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, type VueWrapper } from '@vue/test-utils'
import { ApiError } from '@/api/client'
import { setLocale } from '@/i18n'
import { resetSelectableYears } from '@/academic-year'
import * as api from '../api'
import { buttonByText, entry, mountView, roll, ROSTER, YEAR as YEAR_FIXTURE } from '../testSupport'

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
const { default: RollView } = await import('./RollView.vue')

const URL = '/asistencia/pase?group=G1&date=2026-10-05&session=S1'
const wrappers: VueWrapper[] = []

function sheet(rollOrNull: unknown = null) {
  return { date: '2026-10-05', entries: [entry({ roll: rollOrNull })] }
}

async function open(url = URL) {
  const mounted = await mountView('attendance-roll', RollView, url)

  wrappers.push(mounted.wrapper)
  await flushPromises()

  return mounted
}

beforeEach(() => {
  setLocale('es')
  yearBox.status = 'activo'
  resetSelectableYears()
  session.__setPermissions(['asistencia.leer', 'asistencia.crear', 'asistencia.actualizar'])
  vi.mocked(api.getDaySheet)
    .mockReset()
    .mockResolvedValue(sheet() as never)
  vi.mocked(api.getAttendanceRoll).mockReset()
  vi.mocked(api.createAttendanceRoll)
    .mockReset()
    .mockResolvedValue(roll({ marks: [] }) as never)
  vi.mocked(api.updateAttendanceRoll).mockReset()
})

afterEach(() => {
  while (wrappers.length > 0) wrappers.pop()!.unmount()
  document.body.innerHTML = ''
})

describe('CA-ACAD-177 (REQ-ACAD-003): lista y control de tres estados', () => {
  it('una columna, un grupo de opciones por alumno con nombre accesible, 44 px y estado en texto', async () => {
    await open()

    const groups = [...document.body.querySelectorAll('[role="radiogroup"]')]

    expect(groups.map((g) => g.getAttribute('aria-label'))).toEqual(
      ROSTER.map((r) => `Asistencia de ${r.name}`),
    )
    expect(document.body.querySelectorAll('ul > li')).toHaveLength(3)
    expect(document.body.innerHTML).not.toContain('overflow-x')
    expect(document.body.innerHTML).not.toMatch(/\bsm:grid-cols|md:grid-cols/)

    const options = [...document.body.querySelectorAll('[role="radiogroup"] label')]

    expect(options).toHaveLength(9)
    expect(
      options.every(
        (label) => label.className.includes('min-h-11') && label.className.includes('min-w-11'),
      ),
    ).toBe(true)
    expect(options.map((label) => label.textContent?.trim()).slice(0, 3)).toEqual([
      'Presente',
      'Falta',
      'Retraso',
    ])
    expect(options.every((label) => label.querySelector('svg[aria-hidden="true"]') !== null)).toBe(
      true,
    )
  })

  it('todo el grupo presente por defecto y el contador es una región aria-live', async () => {
    await open()

    const counter = document.body.querySelector('[data-testid="attendance-counter"]')!

    expect(counter.getAttribute('aria-live')).toBe('polite')
    expect(counter.textContent?.trim()).toBe('Faltas: 0. Retrasos: 0.')
    expect(
      document.body.querySelector('[data-testid="attendance-state"]')?.textContent?.trim(),
    ).toBe('Sin guardar')
  })

  it('un pase sin ausencias se guarda con dos activaciones (abrir y Guardar), con Idempotency-Key ULID', async () => {
    await open()
    buttonByText('Guardar')!.click()
    await flushPromises()

    expect(api.createAttendanceRoll).toHaveBeenCalledTimes(1)

    const [payload, key] = vi.mocked(api.createAttendanceRoll).mock.calls[0]!

    expect(payload).toEqual({ group: 'G1', date: '2026-10-05', timetable_session: 'S1', marks: [] })
    expect(key).toMatch(/^[0-9A-HJKMNP-TV-Z]{26}$/)
    expect(
      document.body.querySelector('[data-testid="attendance-state"]')?.textContent?.trim(),
    ).toBe('Guardado')
  })

  it('al marcar falta y retraso el contador cambia y solo se envían las excepciones', async () => {
    await open()
    ;(document.body.querySelector('#mark-0-falta') as HTMLButtonElement).click()
    ;(document.body.querySelector('#mark-2-retraso') as HTMLButtonElement).click()
    await flushPromises()

    expect(
      document.body.querySelector('[data-testid="attendance-counter"]')?.textContent?.trim(),
    ).toBe('Faltas: 1. Retrasos: 1.')

    buttonByText('Guardar')!.click()
    await flushPromises()

    expect(vi.mocked(api.createAttendanceRoll).mock.calls[0]![0].marks).toEqual([
      { enrollment: 'E1', type: 'falta' },
      { enrollment: 'E3', type: 'retraso' },
    ])
  })
})

describe('CA-ACAD-177 (REQ-ACAD-003): permisos, curso y conflicto', () => {
  it('sin asistencia.crear no aparece «Guardar» y los controles quedan deshabilitados', async () => {
    session.__setPermissions(['asistencia.leer'])
    await open()

    expect(buttonByText('Guardar')).toBeUndefined()
    expect(document.body.querySelector('[role="radiogroup"][data-disabled]')).not.toBeNull()
  })

  it('con el curso de solo lectura no aparece «Guardar»', async () => {
    yearBox.status = 'cerrado'
    resetSelectableYears()
    await open()

    expect(buttonByText('Guardar')).toBeUndefined()
  })

  it('409 roll_exists abre el pase existente y avisa', async () => {
    vi.mocked(api.createAttendanceRoll).mockRejectedValue(
      new ApiError('conflict', 409, {
        errors: {
          roll: [{ code: 'asistencia.conflict.roll_exists', params: { roll: 'R1', version: 1 } }],
        },
      }),
    )
    vi.mocked(api.getAttendanceRoll).mockResolvedValue(roll() as never)

    await open()
    buttonByText('Guardar')!.click()
    await flushPromises()

    expect(api.getAttendanceRoll).toHaveBeenCalledWith('R1')
    expect(document.body.textContent).toContain('Ya existía un pase para esta clase')
    expect(
      document.body.querySelector('[data-testid="attendance-counter"]')?.textContent?.trim(),
    ).toBe('Faltas: 1. Retrasos: 0.')
  })

  it('un pase existente se corrige con PUT y la versión leída', async () => {
    vi.mocked(api.getDaySheet).mockResolvedValue(sheet(roll()) as never)
    vi.mocked(api.getAttendanceRoll).mockResolvedValue(roll({ version: 3 }) as never)
    vi.mocked(api.updateAttendanceRoll).mockResolvedValue(roll({ version: 4 }) as never)

    await open()
    ;(document.body.querySelector('#mark-0-retraso') as HTMLButtonElement).click()
    await flushPromises()
    buttonByText('Guardar')!.click()
    await flushPromises()

    expect(api.updateAttendanceRoll).toHaveBeenCalledWith('R1', {
      version: 3,
      marks: [
        { enrollment: 'E1', type: 'retraso' },
        { enrollment: 'E2', type: 'falta' },
      ],
    })
  })

  it('un grupo fuera de ámbito (404) pinta el estado de no encontrado, sin datos', async () => {
    vi.mocked(api.getDaySheet).mockRejectedValue(new ApiError('nf', 404, { status: 404 }))
    await open()

    expect(document.body.textContent).not.toContain('Ana Ejemplo')
    expect(document.body.querySelector('[role="alert"]')).not.toBeNull()
  })
})
