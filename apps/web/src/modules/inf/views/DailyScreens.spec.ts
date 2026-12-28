/**
 * `CA-INF-135` a `-139` (`REQ-INF-003`, `REQ-INF-004`, `1.18-e1b`): lecturas auditadas solo por acción, claves de reintento,
 * permisos y curso cerrado, motivo de un rechazo sin perder lo escrito y nada del grupo anterior. Datos ficticios
 * (`REQ-SEED-005`).
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createMemoryHistory, createRouter } from 'vue-router'
import { ApiError } from '@/api/client'
import { i18n, setLocale } from '@/i18n'
import * as acadApi from '@/modules/acad/api'
import * as alumApi from '@/modules/alum/api'
import * as api from '../api'
import * as year from '@/academic-year'
import type { DailyLog, DayRow } from '../types'

vi.mock('../api')
vi.mock('@/modules/acad/api')
vi.mock('@/modules/alum/api')
vi.mock('@/academic-year', async () => {
  const { computed, ref } = await import('vue')
  const writable = ref(true)

  return {
    usePinAcademicYear: () => undefined,
    useAcademicYear: () => ({
      selectedId: ref('Y1'),
      noActive: ref(false),
      writable,
      readOnly: computed(() => !writable.value),
    }),
    __setWritable: (value: boolean) => (writable.value = value),
  }
})
vi.mock('@/session/useSession', async () => {
  const { shallowRef } = await import('vue')
  const user = shallowRef<{ permissions: string[] } | null>(null)

  return {
    useSession: () => ({ user }),
    __setPermissions: (permissions: string[]) => (user.value = { permissions }),
  }
})

const session = (await import('@/session/useSession')) as unknown as {
  __setPermissions: (p: string[]) => void
}
const setWritable = (year as unknown as { __setWritable: (v: boolean) => void }).__setWritable
const { default: DailyView } = await import('./DailyView.vue')
const { default: DailyLogView } = await import('./DailyLogView.vue')
const { default: AdaptationView } = await import('./AdaptationView.vue')
const { default: BulkPanel } = await import('../components/BulkPanel.vue')
const { default: PlanDetail } = await import('../components/PlanDetail.vue')

const DOCENTE = [
  'agenda_infantil.leer',
  'agenda_infantil.crear',
  'agenda_infantil.actualizar',
  'agenda_infantil.publicar',
  'adaptacion_infantil.leer',
  'adaptacion_infantil.crear',
  'adaptacion_infantil.actualizar',
  'adaptacion_infantil.publicar',
  'estructura_academica.leer',
  'matricula.leer',
]

const logOf = (id: string, name: string): DailyLog => ({
  public_id: id,
  academic_year: 'Y1',
  log_date: '2026-10-05',
  group: { public_id: 'G1', name: 'Grupo ficticio' },
  enrollment: { public_id: 'E1' },
  student: { public_id: 'S1', display_name: name },
  mood: null,
  day_notes: null,
  status: 'borrador',
  published_at: null,
  entries: [],
})
const day = (name: string): DayRow[] => [
  {
    enrollment: { public_id: 'E1' },
    student: { public_id: 'S1', display_name: name },
    daily_log: null,
  },
]
const emptyPage = { data: [], meta: { current_page: 1, per_page: 25, total: 0, last_page: 1 } }
let wrapper: VueWrapper | undefined

async function open(component: object, path: string, name: string) {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path, name, component },
      { path: '/x', name: 'infant-daily-log-link', component: { template: '<div />' } },
      ...(name === 'infant-daily-log'
        ? [{ path: '/d', name: 'infant-daily', component: { template: '<div />' } }]
        : [{ path: '/p/:id', name: 'infant-daily-log', component: { template: '<div />' } }]),
    ],
  })

  await router.push(path.replace(':id', 'L1'))
  wrapper = mount(component, { global: { plugins: [i18n, router] }, attachTo: document.body })
  await flushPromises()

  return router
}

const text = () => document.body.textContent ?? ''
const button = (label: string) =>
  [...document.body.querySelectorAll('button')].find((b) => b.textContent?.trim().startsWith(label))

/** `Select` de Reka UI: se elige por el modelo del componente, no por el portal. */
async function choose(value: string, index = 0) {
  const select = wrapper!.findAllComponents({ name: 'SelectRoot' })[index]!

  select.vm.$emit('update:modelValue', value)
  await flushPromises()
}

async function consultDay() {
  await choose('G1')
  button('Consultar el día')!.closest('form')!.dispatchEvent(new Event('submit'))
  await flushPromises()
}

beforeEach(() => {
  setLocale('es')
  setWritable(true)
  session.__setPermissions(DOCENTE)
  Object.defineProperty(window, 'matchMedia', {
    configurable: true,
    writable: true,
    value: (query: string) => ({
      matches: false,
      media: query,
      addEventListener: () => undefined,
      removeEventListener: () => undefined,
    }),
  })
  vi.mocked(acadApi.listEducationLevels)
    .mockReset()
    .mockResolvedValue({ data: [{ public_id: 'ET' }], meta: emptyPage.meta } as never)
  vi.mocked(acadApi.listCourses)
    .mockReset()
    .mockResolvedValue({
      data: [{ public_id: 'C1', education_level: 'ET' }],
      meta: emptyPage.meta,
    } as never)
  vi.mocked(acadApi.listGroups)
    .mockReset()
    .mockResolvedValue({
      data: [
        { public_id: 'G1', course: 'C1', name: 'Grupo ficticio' },
        { public_id: 'G2', course: 'C1', name: 'Otro grupo' },
      ],
      meta: emptyPage.meta,
    } as never)
  vi.mocked(alumApi.listEnrollments).mockReset().mockResolvedValue(emptyPage)
  vi.mocked(api.getDailyDay)
    .mockReset()
    .mockResolvedValue({ data: day('Alumno Uno') })
  vi.mocked(api.getDailyLog).mockReset().mockResolvedValue(logOf('L1', 'Alumno Uno'))
  vi.mocked(api.getDailyHistory)
    .mockReset()
    .mockResolvedValue({ data: [], meta: { next_cursor: null, has_more: false } })
  vi.mocked(api.listAdaptationPlans).mockReset().mockResolvedValue(emptyPage)
  vi.mocked(api.bulkEntries).mockReset().mockResolvedValue({ affected: 1, excluded: 0 })
  vi.mocked(api.createEntry).mockReset()
  vi.mocked(api.publishDailyGroup).mockReset()
  vi.mocked(api.publishDailyLog).mockReset()
  vi.mocked(api.deleteDailyLog).mockReset()
})

afterEach(() => {
  wrapper?.unmount()
  wrapper = undefined
  document.body.innerHTML = ''
})

describe('CA-INF-135: nada auditado sin pulsar', () => {
  it('el día no se pide al montar, al cambiar de grupo ni al recuperar el foco', async () => {
    await open(DailyView, '/infantil/agenda', 'infant-daily')
    await choose('G1')
    window.dispatchEvent(new Event('focus'))
    await flushPromises()

    expect(api.getDailyDay).not.toHaveBeenCalled()

    await consultDay()

    expect(api.getDailyDay).toHaveBeenCalledTimes(1)
  })

  it('el parte abierto por su dirección y el histórico esperan a su botón', async () => {
    await open(DailyLogView, '/infantil/agenda/:id', 'infant-daily-log')

    expect(api.getDailyLog).not.toHaveBeenCalled()

    button('Consultar parte')!.click()
    await flushPromises()

    expect(api.getDailyLog).toHaveBeenCalledTimes(1)
    expect(api.getDailyHistory).not.toHaveBeenCalled()

    button('Ver histórico')!.click()
    await flushPromises()

    expect(api.getDailyHistory).toHaveBeenCalledTimes(1)
  })

  it('la adaptación no lista planes hasta consultar', async () => {
    await open(AdaptationView, '/infantil/adaptacion', 'infant-adaptation')
    await choose('G2')

    expect(api.listAdaptationPlans).not.toHaveBeenCalled()

    button('Consultar planes')!.closest('form')!.dispatchEvent(new Event('submit'))
    await flushPromises()

    expect(api.listAdaptationPlans).toHaveBeenCalledTimes(1)
  })

  it('tras un masivo, una sola relectura', async () => {
    await open(DailyView, '/infantil/agenda', 'infant-daily')
    await consultDay()
    vi.mocked(api.getDailyDay).mockClear()

    wrapper!.findComponent(BulkPanel).find('form').trigger('submit')
    await flushPromises()

    expect(api.bulkEntries).toHaveBeenCalledTimes(1)
    expect(api.getDailyDay).toHaveBeenCalledTimes(1)
  })
})

describe('CA-INF-136: claves de reintento', () => {
  it('la misma clave al repetir el mismo contenido y otra si cambia', async () => {
    vi.mocked(api.bulkEntries).mockRejectedValue(new TypeError('red'))
    await open(DailyView, '/infantil/agenda', 'infant-daily')
    await consultDay()

    const panel = wrapper!.findComponent(BulkPanel)
    const submit = async () => {
      await panel.find('form').trigger('submit')
      await flushPromises()
    }

    await submit()
    await submit()
    panel.findComponent({ name: 'Checkbox' }).vm.$emit('update:modelValue', false)
    await flushPromises()
    panel.findComponent({ name: 'Checkbox' }).vm.$emit('update:modelValue', true)
    panel.findAllComponents({ name: 'RadioGroupRoot' })[1]!.vm.$emit('update:modelValue', 'comida')
    await flushPromises()
    await submit()

    const keys = vi.mocked(api.bulkEntries).mock.calls.map((call) => call[1])

    expect(keys[1]).toBe(keys[0])
    expect(keys[2]).not.toBe(keys[0])
  })
})

describe('CA-INF-137: permisos, curso cerrado y sin forma de elegir grupo', () => {
  it('sin permisos de escritura no hay acciones', async () => {
    session.__setPermissions(['agenda_infantil.leer', 'estructura_academica.leer'])
    await open(DailyView, '/infantil/agenda', 'infant-daily')
    await consultDay()

    expect(text()).toContain('Alumno Uno')
    expect(wrapper!.findComponent(BulkPanel).exists()).toBe(false)
    expect(button('Publicar el grupo')).toBeUndefined()
    expect(button('Anotar')).toBeUndefined()
  })

  it('en un curso cerrado no hay acciones de escritura', async () => {
    setWritable(false)
    await open(DailyView, '/infantil/agenda', 'infant-daily')
    await consultDay()

    expect(wrapper!.findComponent(BulkPanel).exists()).toBe(false)
    expect(button('Publicar el grupo')).toBeUndefined()
    expect(button('Anotar')).toBeUndefined()
  })

  it.each([
    [DailyView, '/infantil/agenda', 'infant-daily'],
    [DailyLogView, '/infantil/agenda/:id', 'infant-daily-log'],
    [AdaptationView, '/infantil/adaptacion', 'infant-adaptation'],
  ])(
    'sin forma de elegir grupo, solo el aviso y ninguna petición (%#)',
    async (view, path, name) => {
      session.__setPermissions(['agenda_infantil.leer', 'adaptacion_infantil.leer'])
      await open(view, path, name)

      expect(text()).toContain('No puede elegir un grupo')
      expect(button('Consultar')).toBeUndefined()
      expect(acadApi.listGroups).not.toHaveBeenCalled()
      expect(api.listInfantGroups).not.toHaveBeenCalled()
      expect(api.getDailyLog).not.toHaveBeenCalled()
    },
  )
})

describe('CA-INF-138: el motivo se ve y no se pierde lo escrito', () => {
  it.each([
    [409, 'Motivo del conflicto', 'Motivo del conflicto'],
    [422, 'Motivo de validación', 'Motivo de validación'],
    [429, 'Demasiadas peticiones', 'Espere 30 s'],
  ])('%s junto a la acción', async (status, detail, shown) => {
    vi.mocked(api.bulkEntries).mockRejectedValue(
      new ApiError('x', status, { detail }, new Headers({ 'Retry-After': '30' })),
    )
    await open(DailyView, '/infantil/agenda', 'infant-daily')
    await consultDay()

    const panel = wrapper!.findComponent(BulkPanel)

    await panel.find('textarea').setValue('Texto ficticio')
    await panel.find('form').trigger('submit')
    await flushPromises()

    expect(panel.find('[data-testid="inf-bulk-message"]').text()).toContain(shown)
    expect(panel.find('textarea').element.value).toBe('Texto ficticio')
  })

  it('el 404 del día usa un texto que no distingue causas', async () => {
    vi.mocked(api.getDailyDay).mockRejectedValue(new ApiError('x', 404, {}))
    await open(DailyView, '/infantil/agenda', 'infant-daily')
    await consultDay()

    expect(text()).toContain('no es un grupo de Infantil 0-3 con tramo o no está a su cargo')
  })
})

describe('CA-INF-139: nada del anterior', () => {
  it('al cambiar de grupo se descarta, también la respuesta tardía', async () => {
    let late: (value: { data: DayRow[] }) => void = () => undefined

    vi.mocked(api.getDailyDay).mockReturnValueOnce(new Promise((resolve) => (late = resolve)))
    await open(DailyView, '/infantil/agenda', 'infant-daily')
    await consultDay()
    await choose('G2')
    late({ data: day('Alumno Antiguo') })
    await flushPromises()

    expect(text()).not.toContain('Alumno Antiguo')
  })

  it('al cambiar de parte no queda el anterior', async () => {
    const router = await open(DailyLogView, '/infantil/agenda/:id', 'infant-daily-log')

    button('Consultar parte')!.click()
    await flushPromises()

    expect(text()).toContain('Alumno Uno')

    await router.push('/infantil/agenda/L2')
    await flushPromises()

    expect(text()).not.toContain('Alumno Uno')
    expect(api.getDailyLog).toHaveBeenCalledTimes(1)
  })
})

describe('#1159: la confirmación y los cambios sin guardar', () => {
  const confirmButton = (label: string) =>
    [...document.body.querySelectorAll('[role="alertdialog"] button')].find(
      (b) => b.textContent?.trim() === label,
    ) as HTMLButtonElement | undefined

  it.each([
    ['Publicar parte', 'Publicar'],
    ['Eliminar parte', 'Eliminar parte'],
  ])('%s: si la ruta cambia con el diálogo abierto, no se actúa', async (action, confirm) => {
    session.__setPermissions([...DOCENTE, 'agenda_infantil.eliminar'])

    const router = await open(DailyLogView, '/infantil/agenda/:id', 'infant-daily-log')

    button('Consultar parte')!.click()
    await flushPromises()
    button(action)!.click()
    await flushPromises()
    await router.push('/infantil/agenda/L2')
    await flushPromises()
    confirmButton(confirm)!.click()
    await flushPromises()

    expect(api.publishDailyLog).not.toHaveBeenCalled()
    expect(api.deleteDailyLog).not.toHaveBeenCalled()
  })

  it('tras cambiar de grupo, salir ya no avisa por el masivo descartado', async () => {
    const router = await open(DailyView, '/infantil/agenda', 'infant-daily')
    const added = vi.spyOn(window, 'addEventListener')
    const removed = vi.spyOn(window, 'removeEventListener')

    await consultDay()
    await wrapper!.findComponent(BulkPanel).find('textarea').setValue('Texto ficticio')
    await flushPromises()

    expect(added.mock.calls.some(([type]) => type === 'beforeunload')).toBe(true)

    await choose('G2')

    expect(removed.mock.calls.some(([type]) => type === 'beforeunload')).toBe(true)

    await router.push('/x')

    expect(router.currentRoute.value.path).toBe('/x')
    added.mockRestore()
    removed.mockRestore()
  })

  it.each(['grupo', 'consultar', 'plan nuevo'])(
    'la adaptación pregunta antes de descartar lo editado (%s)',
    async (how) => {
      vi.mocked(api.listAdaptationPlans).mockResolvedValue({
        data: [
          {
            public_id: 'P1',
            academic_year: 'Y1',
            group: null,
            student: { public_id: 'S1', display_name: 'Alumno Uno' },
            status: 'borrador',
            published_at: null,
          },
        ],
        meta: { ...emptyPage.meta, total: 1 },
      })
      vi.mocked(api.getAdaptationPlan).mockResolvedValue({
        public_id: 'P1',
        academic_year: 'Y1',
        group: null,
        student: { public_id: 'S1', display_name: 'Alumno Uno' },
        status: 'borrador',
        published_at: null,
        enrollment: { public_id: 'E1' },
        notes: null,
        days: [],
      })
      await open(AdaptationView, '/infantil/adaptacion', 'infant-adaptation')

      const consultPlans = async () => {
        button('Consultar planes')!
          .closest('form')!
          .dispatchEvent(new Event('submit', { cancelable: true }))
        await flushPromises()
      }

      await consultPlans()
      button('Abrir')!.click()
      await flushPromises()
      await wrapper!.findComponent(PlanDetail).find('textarea').setValue('Nota sin guardar')
      await flushPromises()

      if (how === 'grupo') await choose('G2')
      else if (how === 'consultar') await consultPlans()
      else {
        // #1166
        button('Nuevo plan')!.click()
        await flushPromises()
      }

      expect(text()).toContain('Hay cambios sin guardar')

      confirmButton('Seguir editando')!.click()
      await flushPromises()

      expect(wrapper!.findComponent(PlanDetail).find('textarea').element.value).toBe(
        'Nota sin guardar',
      )
    },
  )
})
