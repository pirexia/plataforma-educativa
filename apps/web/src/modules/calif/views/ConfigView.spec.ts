/**
 * `interfaz-1.16-d.md §4`, `§8` (`REQ-CALIF-001`, `1.16-d1`): `CA-CALIF-081` (abrir todos y repetir), `-082` (etapa sin
 * escala), `-083` (selectores degradados) y `-102` (curso cerrado).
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
  level,
  mountView,
  page,
  period,
  scale,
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
const { default: ConfigView } = await import('./ConfigView.vue')

const wrappers: VueWrapper[] = []
const CONFIG = [
  'configuracion_evaluacion.leer',
  'configuracion_evaluacion.crear',
  'configuracion_evaluacion.actualizar',
  'configuracion_evaluacion.eliminar',
]
const ADMIN = [
  ...CONFIG,
  'evaluacion.crear',
  'evaluacion.publicar',
  'estructura_academica.leer',
  'configuracion_academica.leer',
]

async function open(): Promise<VueWrapper> {
  const { wrapper } = await mountView(
    'calif-config',
    ConfigView,
    '/evaluacion/configuracion?academic_year=Y1',
  )

  wrappers.push(wrapper)

  return wrapper
}

async function submit(slot: string): Promise<void> {
  document.body
    .querySelector<HTMLFormElement>(`[data-slot="${slot}"] form`)!
    .dispatchEvent(new Event('submit', { cancelable: true, bubbles: true }))
  await flushPromises()
}

beforeEach(() => {
  setLocale('es')
  stubMatchMedia()
  window.localStorage.clear()
  resetSelectableYears()
  vi.mocked(cursoApi.listSelectableAcademicYears)
    .mockReset()
    .mockResolvedValue({ data: [year('Y1', '2025-2026', 'activo')] } as never)
  vi.mocked(acadApi.listEducationLevels)
    .mockReset()
    .mockResolvedValue(page([level()]) as never)
  vi.mocked(acadApi.listSubjects)
    .mockReset()
    .mockResolvedValue(page([]) as never)
  vi.mocked(acadApi.listAcademicPeriods)
    .mockReset()
    .mockResolvedValue(page([]) as never)
  vi.mocked(acadApi.listGradingScales)
    .mockReset()
    .mockResolvedValue(page([scale()]) as never)
  vi.mocked(acadApi.listGroups)
    .mockReset()
    .mockResolvedValue(page([]) as never)
  vi.mocked(api.listScaleAssignments)
    .mockReset()
    .mockResolvedValue(page([]) as never)
  vi.mocked(api.listEvaluationPeriods)
    .mockReset()
    .mockResolvedValue(page([period()]) as never)
  vi.mocked(api.openGroupEvaluations).mockReset()
  vi.mocked(api.listCompetencyCatalogs)
    .mockReset()
    .mockResolvedValue(page([]) as never)
  vi.mocked(api.createCompetencyCatalog).mockReset()
  session.__setPermissions(ADMIN)
})

afterEach(() => {
  while (wrappers.length > 0) wrappers.pop()!.unmount()
  document.body.innerHTML = ''
})

describe('CA-CALIF-081 (REQ-CALIF-001): abrir las evaluaciones de todos los grupos', () => {
  it('envía all: true y dice cuántas son nuevas, también al repetir', async () => {
    vi.mocked(api.openGroupEvaluations)
      .mockResolvedValueOnce({ data: [], meta: { created: 2 } })
      .mockResolvedValueOnce({ data: [], meta: { created: 0 } })
    const wrapper = await open()

    await click(buttons('Abrir evaluaciones de Final ficticia')[0])
    expect(document.body.textContent).toContain('no se puede borrar')
    await submit('calif-open-form')

    expect(api.openGroupEvaluations).toHaveBeenCalledWith('P1', { all: true })
    expect(wrapper.text()).toContain('Evaluaciones abiertas: 2 nuevas.')

    await click(buttons('Abrir evaluaciones de Final ficticia')[0])
    await submit('calif-open-form')

    expect(wrapper.text()).toContain('Evaluaciones abiertas: 0 nuevas.')
  })
})

describe('CA-CALIF-082 (REQ-CALIF-001): etapa sin escala', () => {
  it('avisa en el bloque de escalas y, al abrir, muestra el mensaje y el enlace para asignarla', async () => {
    vi.mocked(api.openGroupEvaluations).mockRejectedValue(
      new ApiError('409', 409, {
        errors: {
          conflict: [
            {
              code: 'calif.conflict.scale_not_assigned',
              message: 'La etapa no tiene una escala de calificación asignada.',
              params: {},
            },
          ],
        },
      }),
    )
    const wrapper = await open()

    expect(wrapper.text()).toContain('Sin escala no se pueden abrir evaluaciones')

    await click(buttons('Abrir evaluaciones de Final ficticia')[0])
    await submit('calif-open-form')

    expect(document.body.textContent).toContain('La etapa no tiene una escala')
    expect(buttons('Asignar una escala')).toHaveLength(1)
  })
})

describe('CA-CALIF-083 (REQ-CALIF-001): sin configuracion_academica.leer', () => {
  it('no pide escalas ni períodos lectivos y el alta explica el permiso que falta', async () => {
    session.__setPermissions([...CONFIG, 'estructura_academica.leer'])
    const wrapper = await open()

    expect(acadApi.listGradingScales).not.toHaveBeenCalled()
    expect(acadApi.listAcademicPeriods).not.toHaveBeenCalled()
    expect(wrapper.text()).toContain('configuracion_academica.leer')
    expect(buttons('Nuevo período')[0]!.disabled).toBe(true)
    expect(buttons('Asignar escala a')[0]!.disabled).toBe(true)
  })
})

describe('CA-CALIF-102 (REQ-CALIF-001): curso cerrado', () => {
  it('solo consulta: ningún botón de escritura', async () => {
    vi.mocked(cursoApi.listSelectableAcademicYears).mockResolvedValue({
      data: [year('Y1', '2024-2025', 'cerrado')],
    } as never)
    const wrapper = await open()

    expect(wrapper.find('[data-slot="calif-read-only"]').exists()).toBe(true)
    expect(wrapper.text()).toContain('Final ficticia')
    for (const text of ['Nuevo período', 'Editar', 'Borrar', 'Abrir evaluaciones', 'Asignar']) {
      expect(buttons(text), text).toHaveLength(0)
    }
  })
})

describe('CA-CALIF-140 (REQ-CALIF-001): catálogo de competencias por etapa', () => {
  it('solo ofrece escalas cualitativas o ninguna y llega al catálogo creado', async () => {
    vi.mocked(api.createCompetencyCatalog).mockResolvedValue({ public_id: 'K1' } as never)
    const wrapper = await open()

    expect(wrapper.text()).toContain('Sin catálogo de competencias. Es opcional')
    await click(buttons('Crear catálogo de')[0])
    expect(document.body.textContent).toContain('No hay escalas cualitativas')
    await submit('calif-catalog-form')

    expect(api.createCompetencyCatalog).toHaveBeenCalledWith({
      education_level: 'L1',
      grading_scale: null,
    })
    expect(wrapper.vm.$router.currentRoute.value.path).toBe(
      '/evaluacion/configuracion/competencias/K1',
    )
  })

  it('catalog_exists: enseña el mensaje y recarga el bloque', async () => {
    vi.mocked(api.createCompetencyCatalog).mockRejectedValue(
      new ApiError('422', 422, {
        errors: {
          education_level: [
            { code: 'calif.validation.catalog_exists', message: 'La etapa ya tiene catálogo.' },
          ],
        },
      }),
    )
    const wrapper = await open()

    await click(buttons('Crear catálogo de')[0])
    await submit('calif-catalog-form')

    expect(wrapper.text()).toContain('La etapa ya tiene catálogo.')
    expect(api.listCompetencyCatalogs).toHaveBeenCalledTimes(2)
  })
})
