/**
 * `interfaz-1.16-d.md §5`, `§8` (`REQ-CALIF-001`, `1.16-d1`): `CA-CALIF-084` (nombres sin pedir períodos sin permiso),
 * `-085` (`can_approve`), `-086` (cierre con ausencias en dos pasos), `-087` (reapertura con motivo), `-171` (nada en el
 * almacenamiento ni en el título) y `-172` (curso cerrado sin escritura).
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, type VueWrapper } from '@vue/test-utils'
import { ApiError } from '@/api/client'
import { setLocale } from '@/i18n'
import * as acadApi from '@/modules/acad/api'
import * as cursoApi from '@/modules/curso/api'
import * as api from '../api'
import {
  buttons,
  click,
  confirmButton,
  evaluation,
  mountView,
  page,
  period,
  stubMatchMedia,
  year,
} from '../testSupport'

vi.mock('../api')
vi.mock('@/modules/acad/api')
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
const { default: GroupEvaluationsView } = await import('./GroupEvaluationsView.vue')

const wrappers: VueWrapper[] = []
const TUTOR = ['evaluacion.leer', 'evaluacion.aprobar', 'calificacion.leer']
const ADMIN = [
  ...TUTOR,
  'evaluacion.crear',
  'evaluacion.publicar',
  'configuracion_evaluacion.leer',
  'estructura_academica.leer',
]

async function open(url = '/evaluacion/grupos?academic_year=Y1'): Promise<VueWrapper> {
  const { wrapper } = await mountView('calif-group-evaluations', GroupEvaluationsView, url)

  wrappers.push(wrapper)

  return wrapper
}

beforeEach(() => {
  setLocale('es')
  stubMatchMedia()
  window.localStorage.clear()
  window.sessionStorage.clear()
  resetSelectableYears()
  vi.mocked(cursoApi.listSelectableAcademicYears)
    .mockReset()
    .mockResolvedValue({ data: [year('Y1', '2025-2026', 'activo')] } as never)
  vi.mocked(acadApi.listGroups)
    .mockReset()
    .mockResolvedValue(page([]) as never)
  vi.mocked(api.listEvaluationPeriods)
    .mockReset()
    .mockResolvedValue(page([period()]) as never)
  vi.mocked(api.listGroupEvaluations)
    .mockReset()
    .mockResolvedValue(page([evaluation()]) as never)
  vi.mocked(api.closeGroupEvaluation).mockReset()
  vi.mocked(api.reopenGroupEvaluation).mockReset()
  vi.mocked(api.publishGroupEvaluation).mockReset()
  session.__setPermissions(TUTOR)
})

afterEach(() => {
  while (wrappers.length > 0) wrappers.pop()!.unmount()
  document.body.innerHTML = ''
})

describe('CA-CALIF-084 (REQ-CALIF-001): el tutor ve los nombres sin pedir períodos', () => {
  it('pinta evaluación y grupo y no llama a /evaluation-periods ni a /groups', async () => {
    const wrapper = await open()

    expect(wrapper.text()).toContain('Final ficticia')
    expect(wrapper.text()).toContain('Grupo A')
    expect(api.listEvaluationPeriods).not.toHaveBeenCalled()
    expect(acadApi.listGroups).not.toHaveBeenCalled()
  })

  it('con los permisos sí pide los catálogos de los filtros', async () => {
    session.__setPermissions(ADMIN)
    await open()

    expect(api.listEvaluationPeriods).toHaveBeenCalled()
    expect(acadApi.listGroups).toHaveBeenCalled()
  })
})

describe('CA-CALIF-085 (REQ-CALIF-001): «Cerrar» solo con can_approve', () => {
  it('aparece en el grupo tutorizado y no en el que solo se imparte', async () => {
    vi.mocked(api.listGroupEvaluations).mockResolvedValue(
      page([
        evaluation(),
        evaluation({ public_id: 'E2', group_name: 'Grupo B', can_approve: false }),
      ]) as never,
    )
    await open()

    const names = buttons('Cerrar Final ficticia').map((b) => b.getAttribute('aria-label'))

    expect(names).toEqual(['Cerrar Final ficticia de Grupo A'])
  })
})

describe('CA-CALIF-086 (REQ-CALIF-001): cierre con ausencias en dos confirmaciones', () => {
  const missing = new ApiError('409', 409, {
    errors: {
      conflict: [
        { code: 'calif.conflict.missing_grades', message: 'Faltan 2', params: { missing: 2 } },
      ],
    },
  })

  it('la primera petición no lleva confirm_missing y solo la segunda confirmación cierra', async () => {
    vi.mocked(api.closeGroupEvaluation)
      .mockRejectedValueOnce(missing)
      .mockResolvedValueOnce(evaluation({ status: 'cerrada' }) as never)
    const wrapper = await open()

    await click(buttons('Cerrar Final ficticia de Grupo A')[0])
    await click(confirmButton())

    expect(api.closeGroupEvaluation).toHaveBeenCalledTimes(1)
    expect(vi.mocked(api.closeGroupEvaluation).mock.calls[0]).toEqual(['E1'])
    expect(document.body.textContent).toContain('Faltan 2 calificaciones')

    await click(confirmButton())

    expect(vi.mocked(api.closeGroupEvaluation).mock.calls[1]).toEqual(['E1', true])
    expect(wrapper.text()).toContain('Cerrada')
    expect(api.listGroupEvaluations).toHaveBeenCalledTimes(1)
  })

  it('cancelar la segunda confirmación la deja abierta', async () => {
    vi.mocked(api.closeGroupEvaluation).mockRejectedValueOnce(missing)
    const wrapper = await open()

    await click(buttons('Cerrar Final ficticia de Grupo A')[0])
    await click(confirmButton())
    await click(
      document.body.querySelector<HTMLButtonElement>('[data-slot="confirm-dialog"] button')!,
    )

    expect(api.closeGroupEvaluation).toHaveBeenCalledTimes(1)
    expect(wrapper.text()).toContain('Abierta')
  })
})

describe('CA-CALIF-125 (REQ-CALIF-001): competencias sin valorar al cerrar', () => {
  it.each([
    ['missing_competencies', { missing_competencies: 3 }, 'Faltan 3 valoraciones de competencias'],
    [
      'missing_grades',
      { missing: 2, missing_competencies: 3 },
      'Faltan 2 calificaciones y 3 valoraciones de competencias',
    ],
  ])('%s abre la segunda confirmación con los recuentos', async (code, params, text) => {
    vi.mocked(api.closeGroupEvaluation)
      .mockRejectedValueOnce(
        new ApiError('409', 409, {
          errors: { conflict: [{ code: `calif.conflict.${code}`, message: text, params }] },
        }),
      )
      .mockResolvedValueOnce(evaluation({ status: 'cerrada' }) as never)
    await open()

    await click(buttons('Cerrar Final ficticia de Grupo A')[0])
    await click(confirmButton())
    expect(document.body.textContent).toContain(text)

    await click(confirmButton())
    expect(vi.mocked(api.closeGroupEvaluation).mock.calls[1]).toEqual(['E1', true])
  })
})

describe('CA-CALIF-087 (REQ-CALIF-001): reapertura con motivo', () => {
  beforeEach(() => {
    vi.mocked(api.listGroupEvaluations).mockResolvedValue(
      page([evaluation({ status: 'cerrada', published_at: '2025-12-20T10:00:00Z' })]) as never,
    )
    vi.mocked(api.reopenGroupEvaluation).mockResolvedValue(evaluation() as never)
  })

  it('exige motivo, avisa de la retirada y queda abierta y sin publicar', async () => {
    const wrapper = await open()

    await click(buttons('Reabrir Final ficticia de Grupo A')[0])
    expect(document.body.textContent).toContain('Se retirará la publicación')

    const form = () =>
      document.body.querySelector<HTMLFormElement>('[data-slot="calif-reopen-form"] form')!

    form().dispatchEvent(new Event('submit', { cancelable: true, bubbles: true }))
    await flushPromises()
    expect(api.reopenGroupEvaluation).not.toHaveBeenCalled()
    expect(document.body.textContent).toContain('El motivo es obligatorio')

    const area = document.body.querySelector<HTMLTextAreaElement>('#calif-reopen-reason')!

    area.value = 'Error ficticio en una nota'
    area.dispatchEvent(new Event('input', { bubbles: true }))
    form().dispatchEvent(new Event('submit', { cancelable: true, bubbles: true }))
    await flushPromises()

    expect(api.reopenGroupEvaluation).toHaveBeenCalledWith('E1', 'Error ficticio en una nota')
    expect(wrapper.text()).toContain('Abierta')
    expect(wrapper.text()).toContain('Sin publicar')
  })
})

describe('CA-CALIF-171 y -172 (REQ-CALIF-001)', () => {
  it('no guarda nombres en el navegador ni en la URL ni en el título', async () => {
    await open()

    expect(JSON.stringify({ ...window.sessionStorage })).not.toContain('Grupo A')
    expect(window.location.href).not.toContain('Grupo')
    expect(JSON.stringify({ ...window.localStorage })).not.toContain('Grupo A')
    expect(document.title).not.toContain('Grupo A')
  })

  it('en un curso cerrado no hay ninguna acción de escritura', async () => {
    session.__setPermissions(ADMIN)
    vi.mocked(cursoApi.listSelectableAcademicYears).mockResolvedValue({
      data: [year('Y1', '2024-2025', 'cerrado')],
    } as never)
    vi.mocked(api.listGroupEvaluations).mockResolvedValue(
      page([evaluation(), evaluation({ public_id: 'E2', status: 'cerrada' })]) as never,
    )
    const wrapper = await open()

    expect(wrapper.find('[data-slot="calif-read-only"]').exists()).toBe(true)
    expect(buttons('Cerrar Final')).toHaveLength(0)
    expect(buttons('Reabrir Final')).toHaveLength(0)
    expect(buttons('Publicar Final')).toHaveLength(0)
    expect(buttons('Ver el registro')).toHaveLength(2)
  })
})

describe('CA-CALIF-154 CA-CALIF-155 (REQ-CALIF-001): enlace «Competencias»', () => {
  const link = () => document.querySelector('a[href="/evaluacion/grupos/E1/competencias"]')

  it.each([
    [true, true, true],
    [true, false, false],
    [false, true, false],
  ])('disponibles %s y con permiso %s: enlace %s', async (available, permitted, shown) => {
    vi.mocked(api.listGroupEvaluations).mockResolvedValue(
      page([evaluation({ competencies_available: available })]) as never,
    )
    session.__setPermissions(permitted ? [...TUTOR, 'evaluacion_competencias.leer'] : TUTOR)
    await open()

    expect(link() !== null).toBe(shown)
  })
})

describe('CA-CALIF-189 (REQ-CALIF-002): enlace «Boletines»', () => {
  it('solo aparece con boletin.leer', async () => {
    const without = await open()

    expect(without.find('a[aria-label^="Boletines de"]').exists()).toBe(false)

    session.__setPermissions([...TUTOR, 'boletin.leer'])
    const wrapper = await open()

    expect(wrapper.find('a[aria-label^="Boletines de"]').attributes('href')).toBe(
      '/evaluacion/boletines?evaluation=E1',
    )
  })

  it('publicar con boletines sin validar muestra cuántos faltan y enlaza a la pantalla', async () => {
    session.__setPermissions([...ADMIN, 'boletin.leer'])
    vi.mocked(api.listGroupEvaluations).mockResolvedValue(
      page([evaluation({ status: 'cerrada' })]) as never,
    )
    vi.mocked(api.publishGroupEvaluation).mockRejectedValue(
      new ApiError(
        '409',
        409,
        {
          errors: {
            conflict: [
              {
                code: 'calif.conflict.report_cards_not_validated',
                message: 'Faltan boletines por validar antes de publicar: 2.',
                params: { count: 2 },
              },
            ],
          },
        },
        new Headers(),
      ),
    )
    const wrapper = await open()

    await click(buttons('Publicar Final ficticia de Grupo A')[0])
    await click(confirmButton())

    const alert = wrapper.find('[role="alert"]')

    expect(alert.text()).toContain('antes de publicar: 2.')
    expect(alert.find('a').attributes('href')).toBe('/evaluacion/boletines?evaluation=E1')
  })
})
