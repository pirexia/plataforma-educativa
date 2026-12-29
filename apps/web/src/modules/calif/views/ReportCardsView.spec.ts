/** `boletines-1.17-b.md §7` y `§8` (`REQ-CALIF-002`, `1.17-b1`): `CA-CALIF-189` a `-192`. Datos ficticios. */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, type VueWrapper } from '@vue/test-utils'
import { ApiError } from '@/api/client'
import { setLocale } from '@/i18n'
import * as cursoApi from '@/modules/curso/api'
import * as api from '../api'
import {
  buttons,
  click,
  confirmButton,
  evaluation,
  mountView,
  page,
  stubMatchMedia,
  year,
} from '../testSupport'

vi.mock('../api', async (original) => ({
  ...(await original<typeof import('../api')>()),
  getGroupEvaluation: vi.fn(),
  listReportCards: vi.fn(),
  listReportCardRuns: vi.fn(),
  createReportCardRun: vi.fn(),
  getReportCardDownload: vi.fn(),
  validateReportCard: vi.fn(),
  validateReportCards: vi.fn(),
}))
vi.mock('@/modules/curso/api')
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
const { resetSelectableYears } = await import('@/academic-year')
const { default: ReportCardsView } = await import('./ReportCardsView.vue')

const wrappers: VueWrapper[] = []
const STAFF = ['evaluacion.leer', 'boletin.leer']

function card(over: Record<string, unknown> = {}) {
  return {
    public_id: 'C1',
    group_evaluation: 'E1',
    academic_year: 'Y1',
    enrollment: 'M1',
    student_name: 'Alumna Ficticia',
    locale: 'es-ES',
    status: 'generado',
    failure_code: null,
    page_count: 1,
    size_bytes: 10,
    generated_at: '2026-01-02T10:00:00Z',
    current: true,
    validation_required: true,
    validated_at: null,
    validated_by_name: null,
    ...over,
  }
}

function run(status: string, over: Record<string, unknown> = {}) {
  return {
    public_id: 'R1',
    group_evaluation: 'E1',
    academic_year: 'Y1',
    status,
    total: 1,
    generated: status === 'completada' ? 1 : 0,
    failed: 0,
    created_at: '2026-01-02T10:00:00Z',
    finished_at: null,
    ...over,
  }
}

const closed = (over: Record<string, unknown> = {}) =>
  evaluation({
    status: 'cerrada',
    closed_at: '2026-01-01T10:00:00Z',
    can_issue_report_cards: true,
    can_validate_report_cards: true,
    ...over,
  })

async function open(url = '/evaluacion/boletines?evaluation=E1'): Promise<VueWrapper> {
  const { wrapper } = await mountView('calif-report-cards', ReportCardsView, url)

  wrappers.push(wrapper)

  return wrapper
}

beforeEach(() => {
  setLocale('es')
  stubMatchMedia()
  resetSelectableYears()
  vi.mocked(cursoApi.listSelectableAcademicYears)
    .mockReset()
    .mockResolvedValue({ data: [year('Y1', '2025-2026', 'activo')] } as never)
  vi.mocked(api.getGroupEvaluation)
    .mockReset()
    .mockResolvedValue(closed() as never)
  vi.mocked(api.listReportCards)
    .mockReset()
    .mockResolvedValue(page([card()]) as never)
  vi.mocked(api.listReportCardRuns)
    .mockReset()
    .mockResolvedValue(page([run('completada')]) as never)
  vi.mocked(api.createReportCardRun).mockReset()
  vi.mocked(api.validateReportCard).mockReset().mockResolvedValue({})
  vi.mocked(api.validateReportCards).mockReset()
  session.__setPermissions(STAFF)
})

afterEach(() => {
  while (wrappers.length > 0) wrappers.pop()!.unmount()
  document.body.innerHTML = ''
  vi.useRealTimers()
  Object.defineProperty(document, 'visibilityState', { configurable: true, value: 'visible' })
})

describe('CA-CALIF-189 (REQ-CALIF-002): sin boletin.leer', () => {
  it('muestra el estado sin permiso y no pide nada', async () => {
    session.__setPermissions(['evaluacion.leer'])
    const wrapper = await open()

    expect(wrapper.text()).toContain('No tienes permiso para ver los boletines')
    expect(api.getGroupEvaluation).not.toHaveBeenCalled()
    expect(api.listReportCards).not.toHaveBeenCalled()
    expect(api.listReportCardRuns).not.toHaveBeenCalled()
  })
})

describe('CA-CALIF-190 (REQ-CALIF-002): acciones según el recurso y el estado', () => {
  it('con las dos marcas ofrece emitir y validar', async () => {
    await open()

    expect(buttons('Emitir boletines')).toHaveLength(1)
    expect(buttons('Validar el boletín de Alumna Ficticia')).toHaveLength(1)
  })

  it('sin las marcas no ofrece ninguna y explica quién valida', async () => {
    vi.mocked(api.getGroupEvaluation).mockResolvedValue(
      closed({ can_issue_report_cards: false, can_validate_report_cards: false }) as never,
    )
    const wrapper = await open()

    expect(buttons('Emitir boletines')).toHaveLength(0)
    expect(buttons('Validar')).toHaveLength(0)
    expect(wrapper.find('[data-slot="calif-who-validates"]').exists()).toBe(true)
  })

  it('en una evaluación abierta tampoco', async () => {
    vi.mocked(api.getGroupEvaluation).mockResolvedValue(closed({ status: 'abierta' }) as never)
    await open()

    expect(buttons('Emitir boletines')).toHaveLength(0)
    expect(buttons('Validar')).toHaveLength(0)
  })

  it('emitir con boletines vigentes avisa de que se sustituyen', async () => {
    await open()
    await click(buttons('Emitir boletines')[0])

    expect(document.body.textContent).toContain('pierden su validación')
    expect(api.createReportCardRun).not.toHaveBeenCalled()
  })

  it('validar muestra el texto de la acción y el número, y llama con confirmación', async () => {
    await open()
    await click(buttons('Validar el boletín de Alumna Ficticia')[0])

    expect(document.body.textContent).toContain(
      'He revisado este boletín y confirmo que puede entregarse a la familia.',
    )
    expect(document.body.textContent).toContain('Validar 1 boletín')
    expect(api.validateReportCard).not.toHaveBeenCalled()

    await click(confirmButton())

    expect(api.validateReportCard).toHaveBeenCalledWith('C1')
  })

  it('varios seleccionados van en un lote y un 409 muestra el mensaje del servidor', async () => {
    vi.mocked(api.listReportCards).mockResolvedValue(
      page([card(), card({ public_id: 'C2', student_name: 'Alumno Ficticio' })]) as never,
    )
    vi.mocked(api.validateReportCards).mockRejectedValue(
      new ApiError(
        '409',
        409,
        {
          errors: {
            conflict: [
              {
                code: 'calif.conflict.reauthentication_required',
                message: 'Vuelve a iniciar sesión para validar el boletín.',
              },
            ],
          },
        },
        new Headers(),
      ),
    )
    const wrapper = await open()

    await click(buttons('Seleccionar los pendientes')[0])
    await click(buttons('Validar seleccionados (2)')[0])
    await click(confirmButton())

    expect(api.validateReportCards).toHaveBeenCalledWith('E1', ['C1', 'C2'])
    expect(wrapper.text()).toContain('Vuelve a iniciar sesión')
  })
})

describe('CA-CALIF-191 (REQ-CALIF-002): progreso de una emisión abierta', () => {
  it('actualiza la lista al terminar y cesan las consultas', async () => {
    vi.mocked(api.listReportCardRuns)
      .mockResolvedValueOnce(page([run('en_curso')]) as never)
      .mockResolvedValue(page([run('completada')]) as never)
    vi.useFakeTimers()
    await open()
    await vi.advanceTimersByTimeAsync(0)
    const listed = vi.mocked(api.listReportCards).mock.calls.length

    await vi.advanceTimersByTimeAsync(2000)
    await flushPromises()

    expect(vi.mocked(api.listReportCards).mock.calls.length).toBeGreaterThan(listed)

    const consulted = vi.mocked(api.listReportCardRuns).mock.calls.length

    await vi.advanceTimersByTimeAsync(20000)

    expect(vi.mocked(api.listReportCardRuns).mock.calls.length).toBe(consulted)
  })

  it('con la pestaña oculta no se consulta y al volver sí', async () => {
    vi.mocked(api.listReportCardRuns).mockResolvedValue(page([run('en_curso')]) as never)
    vi.useFakeTimers()
    await open()
    await vi.advanceTimersByTimeAsync(0)
    Object.defineProperty(document, 'visibilityState', { configurable: true, value: 'hidden' })
    document.dispatchEvent(new Event('visibilitychange'))
    const consulted = vi.mocked(api.listReportCardRuns).mock.calls.length

    await vi.advanceTimersByTimeAsync(20000)

    expect(vi.mocked(api.listReportCardRuns).mock.calls.length).toBe(consulted)

    Object.defineProperty(document, 'visibilityState', { configurable: true, value: 'visible' })
    document.dispatchEvent(new Event('visibilitychange'))
    await vi.advanceTimersByTimeAsync(0)

    expect(vi.mocked(api.listReportCardRuns).mock.calls.length).toBeGreaterThan(consulted)
  })
})

describe('CA-CALIF-192 (REQ-CALIF-002): boletín fallido', () => {
  it('muestra un texto traducido y no el código', async () => {
    vi.mocked(api.listReportCards).mockResolvedValue(
      page([card({ status: 'fallido', failure_code: 'render_failed', current: false })]) as never,
    )
    const wrapper = await open()

    expect(wrapper.text()).toContain('No se pudo maquetar el documento.')
    expect(wrapper.text()).not.toContain('render_failed')
  })

  it('un código desconocido cae en un texto genérico', async () => {
    vi.mocked(api.listReportCards).mockResolvedValue(
      page([card({ status: 'fallido', failure_code: 'algo_nuevo', current: false })]) as never,
    )
    const wrapper = await open()

    expect(wrapper.text()).toContain('No se pudo generar el boletín.')
    expect(wrapper.text()).not.toContain('algo_nuevo')
  })
})
