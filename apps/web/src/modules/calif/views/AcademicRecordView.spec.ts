/**
 * `interfaz-1.16-d.md §7`, `§8` (`REQ-CALIF-001`, `1.16-d2`): `CA-CALIF-100` a `-102` del historial académico. Datos
 * ficticios (`REQ-SEED-005`).
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createMemoryHistory, createRouter } from 'vue-router'
import { ApiError } from '@/api/client'
import { i18n, setLocale } from '@/i18n'
import * as alumApi from '@/modules/alum/api'
import * as cursoApi from '@/modules/curso/api'
import * as api from '../api'
import { stubMatchMedia, year } from '../testSupport'

vi.mock('../api')
vi.mock('@/modules/alum/api')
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
const { default: AcademicRecordView } = await import('./AcademicRecordView.vue')

const STAFF = ['evaluacion.leer', 'calificacion.leer', 'alumno.leer', 'curso_historico.leer']
const URL = '/evaluacion/alumnos/01STUDENTFICTICIO'
const wrappers: VueWrapper[] = []

function grade(over: Record<string, unknown> = {}) {
  return {
    subject: '01SUBJECT',
    subject_code: 'MAT',
    subject_name: 'Matemáticas ficticias',
    public_id: '01GRADE',
    value: '7.50',
    scale_value: null,
    label: 'Notable',
    is_passing: true,
    comment: 'Comentario ficticio',
    status: 'definitiva',
    ...over,
  }
}

function record(codes = ['2026-2027', '2025-2026']) {
  return {
    student: '01STUDENTFICTICIO',
    academic_years: codes.map((code, i) => ({
      academic_year: `01YEAR${i}`,
      academic_year_code: code,
      enrollments: [
        {
          enrollment: `01ENROLLMENT${i}`,
          evaluations: [
            {
              group_evaluation: `01EVALUATION${i}`,
              evaluation_period: `01PERIOD${i}`,
              evaluation_period_name: `Final ficticia ${i}`,
              evaluation_period_kind: 'final',
              group: `01GROUP${i}`,
              group_name: `Grupo ficticio ${i}`,
              published_at: null,
              grades: [grade()],
            },
          ],
        },
      ],
    })),
  }
}

async function open(permissions = STAFF) {
  session.__setPermissions(permissions)

  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      {
        path: '/evaluacion/alumnos/:id',
        name: 'calif-academic-record',
        component: AcademicRecordView,
      },
    ],
  })

  await router.push(URL)
  await router.isReady()

  const wrapper = mount(AcademicRecordView, {
    global: { plugins: [i18n, router] },
    attachTo: document.body,
  }) as VueWrapper

  wrappers.push(wrapper)
  await flushPromises()

  return { wrapper, router }
}

beforeEach(() => {
  vi.resetAllMocks()
  setLocale('es')
  stubMatchMedia()
  window.localStorage.clear()
  window.sessionStorage.clear()
  resetSelectableYears()
  vi.mocked(cursoApi.listSelectableAcademicYears).mockResolvedValue({
    data: [year('Y2', '2026-2027', 'activo'), year('Y1', '2025-2026', 'cerrado')],
  } as never)
  vi.mocked(alumApi.getStudent).mockResolvedValue({ display_name: 'Ana Ficticia' } as never)
  vi.mocked(api.getAcademicRecord).mockResolvedValue(record() as never)
})

afterEach(() => {
  wrappers.splice(0).forEach((wrapper) => wrapper.unmount())
  document.body.innerHTML = ''
})

describe('historial académico (interfaz-1.16-d.md §7)', () => {
  it('CA-CALIF-100: dos cursos con nombres legibles, ningún identificador y una sola petición', async () => {
    const { wrapper } = await open()
    const text = wrapper.text()

    expect(wrapper.find('h1').text()).toBe('Historial académico de Ana Ficticia')
    expect(wrapper.findAll('h2').map((h) => h.text())).toEqual([
      'Curso 2026-2027',
      'Curso 2025-2026',
    ])

    for (const expected of [
      'Final ficticia 0 · Grupo ficticio 0',
      'Sin publicar',
      'Matemáticas ficticias',
      '7,50',
      'Notable · Superada',
      'Comentario ficticio',
      'Definitiva',
    ]) {
      expect(text).toContain(expected)
    }

    expect(text).not.toMatch(/01[A-Z]+/)
    expect(api.getAcademicRecord).toHaveBeenCalledTimes(1)
    expect(api.getAcademicRecord).toHaveBeenCalledWith('01STUDENTFICTICIO', undefined)
  })

  it('CA-CALIF-101: ni el almacenamiento, ni la URL, ni el título contienen nombres, notas o comentarios', async () => {
    const { router } = await open()
    const stored = JSON.stringify([window.localStorage, window.sessionStorage, document.title])

    for (const secret of ['Ana', 'Matemáticas', '7,5', 'Comentario ficticio']) {
      expect(stored).not.toContain(secret)
    }

    expect(router.currentRoute.value.fullPath).toBe(URL)
  })

  it('CA-CALIF-102: es de solo lectura, sin ningún control de escritura', async () => {
    const { wrapper } = await open()

    expect(wrapper.findAll('input, textarea, select')).toHaveLength(0)
    expect(wrapper.text()).not.toContain('Guardar')
  })

  it('sin `alumno.leer` el título es genérico y no se pide la ficha; sin `curso_historico.leer` se avisa', async () => {
    const { wrapper } = await open(['evaluacion.leer', 'calificacion.leer'])

    expect(wrapper.find('h1').text()).toBe('Historial académico')
    expect(alumApi.getStudent).not.toHaveBeenCalled()
    expect(wrapper.text()).toContain('Pueden faltar cursos cerrados')
  })

  it('CA-CALIF-103: sin `calificacion.leer` no se pide nada y se muestra «sin permiso»', async () => {
    const { wrapper } = await open(['evaluacion.leer'])

    expect(api.getAcademicRecord).not.toHaveBeenCalled()
    expect(wrapper.findAll('h2').map((h) => h.text())).not.toContain('Curso 2026-2027')
  })

  it('vacío con su texto y `404` como «no encontrado»', async () => {
    vi.mocked(api.getAcademicRecord).mockResolvedValue(record([]) as never)

    expect((await open()).wrapper.text()).toContain('No hay calificaciones que puedas consultar')

    vi.mocked(api.getAcademicRecord).mockRejectedValue(new ApiError('x', 404, {}))

    const { wrapper } = await open()

    expect(wrapper.text()).toContain(i18n.global.t('shell.states.error.notFound.title'))
  })

  it('con `422 view_too_large` pide elegir un curso y reenvía con `academic_year`', async () => {
    vi.mocked(api.getAcademicRecord)
      .mockRejectedValueOnce(
        new ApiError('x', 422, {
          errors: { academic_year: [{ code: 'x', message: 'Elige un curso académico.' }] },
        }),
      )
      .mockResolvedValue(record(['2025-2026']) as never)

    const { wrapper } = await open()

    expect(wrapper.find('[role="alert"]').text()).toBe('Elige un curso académico.')

    await wrapper.find('select').setValue('Y1')
    await flushPromises()

    expect(api.getAcademicRecord).toHaveBeenLastCalledWith('01STUDENTFICTICIO', 'Y1')
    expect(wrapper.text()).toContain('Matemáticas ficticias')
  })
})
