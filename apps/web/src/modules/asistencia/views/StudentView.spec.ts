/**
 * `CA-ACAD-190` (`REQ-ACAD-003`, `asistencia.md §9.1`, `RN-ACAD-184`, `-185`, `-188`; `1.13-b` T3): ficha de asistencia del alumno.
 * Marcas paginadas con estado en texto e icono; justificar un intervalo y retirar una justificación solo con `asistencia.aprobar`;
 * intervalo máximo de 31 días; nombre solo con `matricula.leer`. Datos ficticios (`REQ-SEED-005`).
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, type VueWrapper } from '@vue/test-utils'
import { ApiError } from '@/api/client'
import { setLocale } from '@/i18n'
import * as api from '../api'
import { buttonByText, markEntry, mountView, page, stubMatchMedia } from '../testSupport'

vi.mock('../api')
vi.mock('@/modules/alum/api', () => ({
  getEnrollment: () =>
    Promise.resolve({ student: { public_id: 'S', display_name: 'Ana Ejemplo Ruiz' } }),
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
const { default: StudentView } = await import('./StudentView.vue')

const URL = '/asistencia/alumno/E1?from=2026-10-01&to=2026-10-02'
const wrappers: VueWrapper[] = []

async function open(url = URL) {
  const mounted = await mountView('attendance-student', StudentView, url)

  wrappers.push(mounted.wrapper)
  await flushPromises()

  return mounted
}

const text = () => document.body.textContent ?? ''

beforeEach(() => {
  setLocale('es')
  stubMatchMedia()
  session.__setPermissions(['asistencia.leer', 'asistencia.aprobar', 'matricula.leer'])
  vi.mocked(api.listMarks)
    .mockReset()
    .mockResolvedValue(
      page([
        markEntry(),
        markEntry({
          public_id: 'K2',
          kind: 'diaria',
          type: 'retraso',
          justified: true,
          subject: null,
          timetable_session: null,
        }),
      ]) as never,
    )
  vi.mocked(api.createJustification).mockReset().mockResolvedValue({ justified: 2 })
  vi.mocked(api.retractJustification).mockReset().mockResolvedValue(null)
})

afterEach(() => {
  while (wrappers.length > 0) wrappers.pop()!.unmount()
  document.body.innerHTML = ''
})

describe('CA-ACAD-190 (RN-ACAD-188): marcas del alumno', () => {
  it('pide las marcas de la matrícula de la ruta con el intervalo y las pinta con texto e icono', async () => {
    await open()

    expect(api.listMarks).toHaveBeenCalledWith(
      expect.objectContaining({ enrollment: 'E1', from: '2026-10-01', to: '2026-10-02' }),
    )
    expect(text()).toContain('Falta')
    expect(text()).toContain('Retraso')
    expect(text()).toContain('MAT')
    expect(text()).toContain('Pase diario')
    expect(text()).toContain('Sin justificar')
    expect(text()).toContain('Justificada')
    expect(document.body.querySelector('h1')?.textContent).toContain(
      'Asistencia de Ana Ejemplo Ruiz',
    )
  })

  it('«Volver al informe» conserva grupo e intervalo (ids y fechas, nunca nombres)', async () => {
    await open('/asistencia/alumno/E1?group=G1&from=2026-10-01&to=2026-10-02')

    const link = [...document.body.querySelectorAll('a')].find((a) =>
      a.textContent?.includes('Volver al informe'),
    )

    expect(link?.getAttribute('href')).toBe(
      '/asistencia/informes?group=G1&from=2026-10-01&to=2026-10-02',
    )
  })

  it('sin matricula.leer no pide el nombre ni lo muestra', async () => {
    session.__setPermissions(['asistencia.leer'])
    await open()

    expect(document.body.querySelector('h1')?.textContent?.trim()).toBe('Asistencia del alumno')
  })
})

describe('CA-ACAD-190 (RN-ACAD-184, -185): justificar y retirar', () => {
  it('justificar envía matrícula e intervalo con Idempotency-Key ULID y avisa del número', async () => {
    await open()
    buttonByText('Justificar intervalo')!.click()
    await flushPromises()

    expect(api.createJustification).toHaveBeenCalledTimes(1)

    const [payload, key] = vi.mocked(api.createJustification).mock.calls[0]!

    expect(payload).toEqual({ enrollment: 'E1', from: '2026-10-01', to: '2026-10-02' })
    expect(key).toMatch(/^[0-9A-HJKMNP-TV-Z]{26}$/)
    expect(
      document.body
        .querySelector('[data-testid="attendance-student-message"]')
        ?.textContent?.trim(),
    ).toBe('2 marcas justificadas')
  })

  it('el reintento del mismo cuerpo tras un fallo reutiliza la Idempotency-Key; tras el éxito se renueva', async () => {
    vi.mocked(api.createJustification)
      .mockRejectedValueOnce(new ApiError('x', 500, { status: 500 }))
      .mockResolvedValue({ justified: 2 })
    await open()
    buttonByText('Justificar intervalo')!.click()
    await flushPromises()
    buttonByText('Justificar intervalo')!.click()
    await flushPromises()
    buttonByText('Justificar intervalo')!.click()
    await flushPromises()

    const keys = vi.mocked(api.createJustification).mock.calls.map((call) => call[1])

    expect(keys).toHaveLength(3)
    expect(keys[1]).toBe(keys[0])
    expect(keys[2]).not.toBe(keys[0])
  })

  it('un intervalo de más de 31 días o desordenado deshabilita el botón y lo explica', async () => {
    await open('/asistencia/alumno/E1?from=2026-10-01&to=2026-12-01')

    expect(buttonByText('Justificar intervalo')!.disabled).toBe(true)
    expect(text()).toContain('máximo de 31 días')
    expect(
      document.body.querySelector('#asistencia-student-to')?.getAttribute('aria-invalid'),
    ).toBe('true')
  })

  it('el error del servidor se muestra como alerta y no se pierde', async () => {
    vi.mocked(api.createJustification).mockRejectedValue(
      new ApiError('x', 422, { detail: 'Intervalo no válido.' }),
    )
    await open()
    buttonByText('Justificar intervalo')!.click()
    await flushPromises()

    const message = document.body.querySelector('[data-testid="attendance-student-message"]')!

    expect(message.getAttribute('role')).toBe('alert')
    expect(message.textContent?.trim()).toBe('Intervalo no válido.')
  })

  it('retirar la justificación llama al DELETE de la marca justificada, solo en filas justificadas', async () => {
    await open()

    const retract = [...document.body.querySelectorAll('button')].filter((b) =>
      b.textContent?.includes('Retirar justificación'),
    )

    expect(retract).toHaveLength(1)
    retract[0]!.click()
    await flushPromises()

    expect(api.retractJustification).toHaveBeenCalledWith('K2')
  })

  it('sin asistencia.aprobar no hay justificar ni retirar (el servidor decide igualmente)', async () => {
    session.__setPermissions(['asistencia.leer'])
    await open()

    expect(buttonByText('Justificar intervalo')).toBeUndefined()
    expect(text()).not.toContain('Retirar justificación')
    expect(text()).toContain('Falta')
  })

  it('una matrícula fuera de ámbito (404) pinta el estado de error, sin datos', async () => {
    vi.mocked(api.listMarks).mockRejectedValue(new ApiError('nf', 404, { status: 404 }))
    await open()

    expect(document.body.querySelector('[role="alert"]')).not.toBeNull()
    expect(text()).not.toContain('MAT')
  })
})
