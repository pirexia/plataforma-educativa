/**
 * `interfaz-1.16-d.md §6`, `§8` (`REQ-CALIF-001`, `1.16-d2`): `CA-CALIF-088` a `-098`, `-101` y `-102` de la rejilla de
 * calificación. Datos ficticios (`REQ-SEED-005`).
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { defineComponent, h } from 'vue'
import { createMemoryHistory, createRouter, RouterView, type Router } from 'vue-router'
import { ApiError } from '@/api/client'
import { i18n, setLocale } from '@/i18n'
import * as cursoApi from '@/modules/curso/api'
import * as api from '../api'
import { buttons, click, confirmButton, evaluation, stubMatchMedia, year } from '../testSupport'

vi.mock('../api')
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
const { default: GradingView } = await import('./GradingView.vue')

const TEACHER = ['evaluacion.leer', 'calificacion.leer', 'calificacion.actualizar']
const wrappers: VueWrapper[] = []

const SCALE = {
  public_id: 'S1',
  scale_type: 'numerica',
  min_value: '0.0',
  max_value: '10.0',
  decimals: 1,
  values: [],
}

function subject(id: string, over: Record<string, unknown> = {}) {
  return {
    public_id: id,
    code: id,
    name: `Asignatura ${id}`,
    grading_scale: SCALE,
    readable: true,
    writable: true,
    ...over,
  }
}

function cell(over: Record<string, unknown> = {}) {
  return {
    subject: 'A',
    public_id: null,
    value: null,
    scale_value: null,
    label: null,
    is_passing: null,
    comment: null,
    status: 'provisional',
    ...over,
  }
}

function row(n: number, over: Record<string, unknown> = {}, active = true) {
  return {
    enrollment: `M${n}`,
    student_name: `Alumno Ficticio ${n}`,
    enrollment_active: active,
    grades: [cell(over)],
  }
}

function detail(subjects = [subject('A')], over: Record<string, unknown> = {}) {
  return { ...evaluation(over), subjects } as never
}

function grid(rows: ReturnType<typeof row>[]) {
  return {
    subjects: [{ public_id: 'A', name: 'Asignatura A', grading_scale: SCALE }],
    enrollments: rows,
  } as never
}

function saved(items: { enrollment: string; value?: string | null; comment: string | null }[]) {
  return {
    grades: items.map((item) => ({
      ...cell({
        public_id: `G${item.enrollment}`,
        value: item.value ?? null,
        comment: item.comment,
      }),
      enrollment: item.enrollment,
    })),
  } as never
}

async function open(
  url = '/evaluacion/grupos/E1',
): Promise<{ wrapper: VueWrapper; router: Router }> {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/evaluacion/grupos/:id', name: 'calif-grading', component: GradingView },
      { path: '/otra', name: 'otra', component: { template: '<p>otra</p>' } },
    ],
  })

  await router.push(url)
  await router.isReady()

  const wrapper = mount(defineComponent({ render: () => h(RouterView) }), {
    global: { plugins: [i18n, router] },
    attachTo: document.body,
  }) as VueWrapper

  wrappers.push(wrapper)
  await flushPromises()

  return { wrapper, router }
}

const input = (n: number): HTMLInputElement =>
  document.getElementById(`calif-g-M${n}-value`) as HTMLInputElement

async function type(element: HTMLInputElement, value: string): Promise<void> {
  element.value = value
  element.dispatchEvent(new Event('input'))
  await flushPromises()
}

async function press(element: HTMLElement, key: string, shiftKey = false): Promise<void> {
  element.dispatchEvent(new KeyboardEvent('keydown', { key, shiftKey, bubbles: true }))
  await flushPromises()
}

const saveButton = () => buttons('Guardar').find((b) => b.textContent?.trim() === 'Guardar')!
const text = () => document.body.textContent ?? ''

function invalid(errors: Record<string, string>): ApiError {
  return new ApiError('422', 422, {
    errors: Object.fromEntries(
      Object.entries(errors).map(([field, message]) => [field, [{ code: 'x', message }]]),
    ),
  })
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
  vi.mocked(api.getGroupEvaluation).mockReset().mockResolvedValue(detail())
  vi.mocked(api.getGradeGrid)
    .mockReset()
    .mockResolvedValue(
      grid([row(1), row(2, { public_id: 'G2', value: '6.0', comment: 'Previo' }), row(3)]),
    )
  vi.mocked(api.putGrades)
    .mockReset()
    .mockImplementation(async (_e, _s, items) => saved(items))
  vi.mocked(api.getComponents).mockReset()
  vi.mocked(api.putComponents).mockReset()
  vi.mocked(api.putComponentGrades).mockReset()
  session.__setPermissions(TEACHER)
})

afterEach(() => {
  while (wrappers.length > 0) wrappers.pop()!.unmount()
  document.body.innerHTML = ''
})

describe('rejilla de calificación (interfaz-1.16-d.md §6)', () => {
  it('CA-CALIF-088: solo se ofrece la asignatura legible y la rejilla se pide con ella', async () => {
    vi.mocked(api.getGroupEvaluation).mockResolvedValue(
      detail([
        subject('X', { readable: false, writable: false }),
        subject('A'),
        subject('Z', { readable: false, writable: false }),
      ]),
    )

    await open()

    expect(api.getGradeGrid).toHaveBeenCalledExactlyOnceWith('E1', 'A')
    expect(text()).toContain('Asignatura: Asignatura A')
    expect(document.querySelector('#calif-subject')).toBeNull()
    expect(api.getComponents).not.toHaveBeenCalled()
  })

  it('CA-CALIF-089: la asignatura ajena se ve en modo texto; por defecto entra la escribible', async () => {
    vi.mocked(api.getGroupEvaluation).mockResolvedValue(
      detail([subject('B', { writable: false }), subject('A')]),
    )

    const { router } = await open()

    expect(api.getGradeGrid).toHaveBeenLastCalledWith('E1', 'A')
    expect(input(1)).not.toBeNull()

    await router.push({ query: { subject: 'B' } })
    await flushPromises()

    expect(document.querySelector('input')).toBeNull()
    expect(text()).toContain('Solo puedes consultar esta asignatura.')
  })

  it('CA-CALIF-090: un solo PUT con las filas cambiadas, cada una completa', async () => {
    await open()
    await type(input(1), '7,5')
    await type(input(2), '8')
    await type(input(3), '5')
    await click(saveButton())

    expect(api.putGrades).toHaveBeenCalledExactlyOnceWith('E1', 'A', [
      { enrollment: 'M1', value: '7.5', comment: null },
      { enrollment: 'M2', value: '8', comment: 'Previo' },
      { enrollment: 'M3', value: '5', comment: null },
    ])
    expect(text()).toContain('Guardadas: 3.')
    expect(saveButton().disabled).toBe(true)
  })

  it('CA-CALIF-091: el 422 cae en el alumno de la posición enviada y nada se pierde', async () => {
    vi.mocked(api.putGrades).mockRejectedValue(invalid({ 'grades.1.value': 'Fuera de rango' }))
    await open()
    await type(input(2), '8')
    await type(input(3), '12')
    await click(saveButton())

    expect(input(3).getAttribute('aria-invalid')).toBe('true')
    expect(input(3).getAttribute('aria-describedby')).toBe('calif-g-M3-value-error')
    expect(input(2).getAttribute('aria-invalid')).toBeNull()
    expect(input(2).value).toBe('8')
    expect(input(3).value).toBe('12')
    expect(document.activeElement?.getAttribute('data-slot')).toBe('calif-error-summary')
    expect(document.activeElement?.textContent).toContain('Alumno Ficticio 3: Fuera de rango')
  })

  it('CA-CALIF-092: con cambios, navegar o cambiar de asignatura pide confirmación; sin ellos, no', async () => {
    vi.mocked(api.getGroupEvaluation).mockResolvedValue(detail([subject('A'), subject('B')]))
    const { router } = await open()
    const unload = () => {
      const event = new Event('beforeunload', { cancelable: true })
      window.dispatchEvent(event)

      return event.defaultPrevented
    }

    expect(unload()).toBe(false)
    await type(input(1), '7')
    expect(unload()).toBe(true)

    void router.push({ query: { subject: 'B' } })
    await flushPromises()
    expect(text()).toContain('Tienes 1 cambios sin guardar')
    await click(buttons('Seguir editando')[0])
    expect(router.currentRoute.value.query.subject).toBeUndefined()
    expect(input(1).value).toBe('7')

    void router.push('/otra')
    await flushPromises()
    await click(confirmButton())
    expect(router.currentRoute.value.path).toBe('/otra')
    expect(unload()).toBe(false)
  })

  it('CA-CALIF-093: al cerrarse por otra persona pasa a lectura y lo no guardado sigue marcado', async () => {
    vi.mocked(api.putGrades).mockRejectedValue(
      new ApiError('409', 409, {
        errors: {
          conflict: [{ code: 'calif.conflict.evaluation_closed', message: 'Evaluación cerrada' }],
        },
      }),
    )
    await open()
    await type(input(1), '7')
    await click(saveButton())

    expect(text()).toContain('Evaluación cerrada')
    expect(text()).toContain('La evaluación está cerrada.')
    expect(document.querySelector('input')).toBeNull()
    expect(text()).toContain('No guardado')
    expect(document.querySelector('[data-row="M1"] [data-column="value"]')?.textContent).toContain(
      '7',
    )
  })

  it('CA-CALIF-094: vaciar nota y comentario pide confirmar el borrado con su recuento', async () => {
    await open()
    await type(input(2), '')
    await click(buttons('Editar comentario de Alumno Ficticio 2')[0])

    const area = document.getElementById('calif-comment-text') as HTMLTextAreaElement

    area.value = ''
    area.dispatchEvent(new Event('input'))
    await flushPromises()
    await click(buttons('Aceptar')[0])
    await click(saveButton())

    expect(text()).toContain('Se borrarán 1 calificaciones.')
    expect(api.putGrades).not.toHaveBeenCalled()
    await click(confirmButton())
    expect(api.putGrades).toHaveBeenCalledWith('E1', 'A', [
      { enrollment: 'M2', value: null, comment: null },
    ])
  })

  it('el panel de comentario avisa de que no lleve datos de salud', async () => {
    await open()
    await click(buttons('Añadir comentario de Alumno Ficticio 1')[0])

    expect(document.querySelector('[data-slot="calif-health-warning"]')?.textContent?.trim()).toBe(
      'No incluyas datos de salud ni de necesidades educativas: el comentario lo verán las familias',
    )
  })

  const COMPONENTS = {
    components: [
      { public_id: 'C1', name: 'Examen', weight: 60, position: 1 },
      { public_id: 'C2', name: 'Trabajo', weight: 40, position: 2 },
    ],
    rows: [1, 2].map((n) => ({
      enrollment: `M${n}`,
      enrollment_active: true,
      student: `Alumno Ficticio ${n}`,
      grades: [
        { component: 'C1', value: null },
        { component: 'C2', value: null },
      ],
      calculated_value: null,
    })),
  }

  it('CA-CALIF-095 CA-CALIF-096: suma, propuesta del servidor y «Usar propuestas» solo en las vacías', async () => {
    vi.mocked(api.getComponents).mockResolvedValue(structuredClone(COMPONENTS) as never)
    vi.mocked(api.putComponents).mockRejectedValueOnce(invalid({ components: 'Deben sumar 100' }))
    vi.mocked(api.putComponentGrades).mockResolvedValue({
      rows: [1, 2].map((n) => ({
        ...COMPONENTS.rows[n - 1],
        grades: [
          { component: 'C1', value: '8.0' },
          { component: 'C2', value: '9.0' },
        ],
        calculated_value: '8.4',
      })),
    } as never)
    await open()
    await click(buttons('Elementos ponderados')[0])

    const weight = [...document.querySelectorAll<HTMLInputElement>('input')].find(
      (i) => i.value === '40',
    )!

    await type(weight, '30')
    expect(text()).toContain('Suman 90 de 100')
    await click(buttons('Guardar elementos')[0])
    expect(text()).toContain('Deben sumar 100')

    await type(weight, '40')

    for (const n of [1, 2]) {
      for (const [column, value] of [
        ['C1', '8'],
        ['C2', '9'],
      ]) {
        await type(
          document.querySelector<HTMLInputElement>(
            `input[data-grid-row="M${n}"][data-grid-column="${column}"]`,
          )!,
          value!,
        )
      }
    }

    await click(buttons('Guardar notas')[0])
    expect(vi.mocked(api.putComponentGrades).mock.calls[0]![2]).toHaveLength(4)
    expect(document.querySelector('[data-column="proposal"]')?.textContent).toContain('8,4')

    await click(buttons('Usar propuestas en las vacías')[0])
    expect(input(1).value).toBe('8,4')
    expect(input(2).value).toBe('6,0')
    expect(api.putGrades).not.toHaveBeenCalled()
  })

  it('CA-CALIF-097: la baja en el grupo se ve en texto y nunca viaja en el PUT', async () => {
    vi.mocked(api.getGradeGrid).mockResolvedValue(
      grid([row(1), row(2, { public_id: 'G2', value: '6.0' }, false)]),
    )
    await open()

    expect(input(2)).toBeNull()
    expect(text()).toContain('Baja en el grupo')
    await type(input(1), '5')
    await click(saveButton())
    expect(vi.mocked(api.putGrades).mock.calls[0]![2]).toEqual([
      { enrollment: 'M1', value: '5', comment: null },
    ])
  })

  it('CA-CALIF-098: Intro, flechas y Esc recorren y restauran sin enviar nada', async () => {
    await open()
    input(1).focus()
    await press(input(1), 'Enter')
    expect(document.activeElement).toBe(input(2))
    await press(input(2), 'ArrowDown')
    expect(document.activeElement).toBe(input(3))
    await press(input(3), 'Enter', true)
    expect(document.activeElement).toBe(input(2))
    await type(input(2), '9')
    await press(input(2), 'Escape')
    expect(input(2).value).toBe('6,0')
    await press(input(2), 'ArrowUp')
    expect(document.activeElement).toBe(input(1))
    expect(api.putGrades).not.toHaveBeenCalled()
  })

  it('CA-CALIF-101: nada en el almacenamiento, la URL ni el título', async () => {
    const { router } = await open()

    await type(input(1), '7')
    await click(saveButton())

    const stored = JSON.stringify([window.localStorage, window.sessionStorage])

    expect(`${stored}${router.currentRoute.value.fullPath}${document.title}`).not.toMatch(
      /Ficticio|Previo/,
    )
  })

  it('CA-CALIF-102: en un curso cerrado no hay ninguna acción de escritura', async () => {
    vi.mocked(cursoApi.listSelectableAcademicYears).mockResolvedValue({
      data: [year('Y1', '2025-2026', 'cerrado')],
    } as never)
    session.__setPermissions([...TEACHER, 'evaluacion.aprobar', 'evaluacion.publicar'])
    await open()

    expect(document.querySelector('input')).toBeNull()
    expect(buttons('Guardar')).toHaveLength(0)
    expect(
      buttons('').filter((b) => ['Cerrar', 'Publicar'].includes(b.textContent?.trim() ?? '')),
    ).toHaveLength(0)
    expect(text()).toContain('El curso académico es de solo lectura.')
  })

  it('más de 100 filas modificadas se envían en lotes seguidos', async () => {
    vi.mocked(api.getGradeGrid).mockResolvedValue(
      grid(Array.from({ length: 101 }, (_, i) => row(i + 1))),
    )
    await open()

    for (let n = 1; n <= 101; n++) {
      input(n).value = '5'
      input(n).dispatchEvent(new Event('input'))
    }

    await flushPromises()
    await click(saveButton())

    expect(vi.mocked(api.putGrades).mock.calls.map((call) => call[2].length)).toEqual([100, 1])
  }, 20_000)

  const conflict = (code: string) =>
    new ApiError('409', 409, { errors: { conflict: [{ code, message: 'Conflicto' }] } })

  function deferred<T>() {
    let resolve!: (value: T) => void
    let reject!: (reason: unknown) => void
    const promise = new Promise<T>((ok, ko) => {
      resolve = ok
      reject = ko
    })

    return { promise, resolve, reject }
  }

  it.each(['respuesta', '422'])(
    'CA-CALIF-092 (#1056): la %s de un guardado en vuelo no toca la rejilla de otra asignatura',
    async (outcome) => {
      const pending = deferred<never>()
      vi.mocked(api.getGroupEvaluation).mockResolvedValue(detail([subject('A'), subject('B')]))
      vi.mocked(api.putGrades).mockReturnValue(pending.promise)
      const { router } = await open()
      const select = () => document.getElementById('calif-subject') as HTMLSelectElement

      await type(input(1), '9')
      await click(saveButton())
      expect(select().disabled).toBe(true)

      // El historial del navegador cambia la asignatura aunque el selector esté deshabilitado.
      void router.push({ query: { subject: 'B' } })
      await flushPromises()
      await click(confirmButton())

      if (outcome === '422') pending.reject(invalid({ 'grades.0.value': 'Fuera de rango' }))
      else pending.resolve(saved([{ enrollment: 'M1', value: '9', comment: null }]))
      await flushPromises()

      expect(input(1).value).toBe('')
      expect(input(1).getAttribute('aria-invalid')).toBeNull()
      expect(text()).not.toContain('Guardadas: 1.')
      expect(text()).not.toContain('Fuera de rango')
      expect(select().disabled).toBe(false)
    },
  )

  it('CA-CALIF-092 (#1057): cancelar el cierre, o que falle, conserva lo no guardado', async () => {
    vi.mocked(api.closeGroupEvaluation)
      .mockReset()
      .mockRejectedValueOnce(new ApiError('500', 500, {}))
      .mockResolvedValue(evaluation({ status: 'cerrada' }) as never)
    session.__setPermissions([...TEACHER, 'evaluacion.aprobar'])
    await open()
    await type(input(1), '7')

    const close = () => buttons('Cerrar').find((b) => b.textContent?.trim() === 'Cerrar')!
    const cancel = () => click(buttons('Cancelar')[0])

    await click(close())
    await click(confirmButton()) // Descartar cambios
    await cancel()
    expect(input(1).value).toBe('7')

    await click(close())
    await click(confirmButton())
    await click(confirmButton()) // Cerrar: falla
    expect(input(1).value).toBe('7')

    await click(close())
    await click(confirmButton())
    await click(confirmButton())
    expect(document.querySelector('[data-column="value"] input')).toBeNull()
    expect(text()).not.toContain('No guardado')
    expect(
      document.querySelector('[data-row="M1"] [data-column="value"]')?.textContent,
    ).not.toContain('7')
  })

  it('CA-CALIF-093 (#1057): tras el 409, cancelar el diálogo de reapertura conserva lo no guardado', async () => {
    vi.mocked(api.putGrades).mockRejectedValue(conflict('calif.conflict.evaluation_closed'))
    session.__setPermissions([...TEACHER, 'evaluacion.aprobar'])
    await open()
    await type(input(1), '7')
    await click(saveButton())
    await click(buttons('Reabrir')[0])
    await click(confirmButton()) // Descartar cambios
    await click(buttons('Cancelar')[0])

    expect(document.querySelector('[data-row="M1"] [data-column="value"]')?.textContent).toContain(
      '7',
    )
    expect(text()).toContain('No guardado')
  })

  const note = (n: number, component: string) =>
    document.querySelector<HTMLInputElement>(
      `input[data-grid-row="M${n}"][data-grid-column="${component}"]`,
    )!

  async function openComponents(value: string | null = null): Promise<void> {
    const view = structuredClone(COMPONENTS) as unknown as {
      rows: { grades: { value: string | null }[] }[]
    }

    view.rows[0]!.grades[0]!.value = value
    vi.mocked(api.getComponents).mockResolvedValue(view as never)
    await open()
    await click(buttons('Elementos ponderados')[0])
  }

  const notesResponse = {
    rows: [
      {
        ...COMPONENTS.rows[0],
        grades: [
          { component: 'C1', value: '8.0' },
          { component: 'C2', value: null },
        ],
      },
    ],
  } as never

  it('CA-CALIF-095 (#1058): lo tecleado mientras se guardan las notas no se borra', async () => {
    const pending = deferred<never>()
    vi.mocked(api.putComponentGrades).mockReturnValue(pending.promise)
    await openComponents()
    await type(note(1, 'C1'), '8')
    await click(buttons('Guardar notas')[0])
    await type(note(1, 'C1'), '7')
    await type(note(1, 'C2'), '6')
    pending.resolve(notesResponse)
    await flushPromises()

    expect(note(1, 'C1').value).toBe('7')
    expect(note(1, 'C2').value).toBe('6')
    expect(buttons('Guardar notas')[0]!.disabled).toBe(false)
  })

  it('CA-CALIF-093 (#1058): tras el 409 las notas de elemento sin guardar siguen visibles', async () => {
    vi.mocked(api.putComponentGrades).mockRejectedValue(
      conflict('calif.conflict.evaluation_closed'),
    )
    await openComponents()
    await type(note(1, 'C1'), '8,5')
    await click(buttons('Guardar notas')[0])

    const cellText = document.querySelector('[data-row="M1"] [data-column="C1"]')?.textContent

    expect(note(1, 'C1')).toBeNull()
    expect(cellText).toContain('8,5')
    expect(cellText).toContain('No guardado')
  })

  it('CA-CALIF-094 (#1058): vaciar una nota de elemento pide confirmar con el recuento', async () => {
    vi.mocked(api.putComponentGrades).mockResolvedValue(notesResponse)
    await openComponents('8.0')
    await type(note(1, 'C1'), '')
    await click(buttons('Guardar notas')[0])

    expect(text()).toContain('Se borrarán 1 notas.')
    await click(buttons('Cancelar')[0])
    expect(api.putComponentGrades).not.toHaveBeenCalled()
    expect(note(1, 'C1').value).toBe('')

    await click(buttons('Guardar notas')[0])
    await click(confirmButton())
    expect(api.putComponentGrades).toHaveBeenCalledWith('E1', 'A', [
      { component: 'C1', enrollment: 'M1', value: null },
    ])
  })

  it('CA-CALIF-098 (#1059): Esc restaura el valor guardado en el selector cualitativo', async () => {
    const scale = {
      ...SCALE,
      scale_type: 'cualitativa',
      values: [
        { public_id: 'V1', label: 'Bien' },
        { public_id: 'V2', label: 'Notable' },
      ],
    }
    vi.mocked(api.getGroupEvaluation).mockResolvedValue(
      detail([subject('A', { grading_scale: scale })]),
    )
    vi.mocked(api.getGradeGrid).mockResolvedValue({
      subjects: [{ public_id: 'A', name: 'Asignatura A', grading_scale: scale }],
      enrollments: [row(1, { public_id: 'G1', scale_value: 'V1' })],
    } as never)
    await open()

    const select = document.getElementById('calif-g-M1-value') as HTMLSelectElement

    select.value = 'V2'
    select.dispatchEvent(new Event('change'))
    await flushPromises()
    expect(saveButton().disabled).toBe(false)

    await press(select, 'Escape')
    expect(select.value).toBe('V1')
    expect(saveButton().disabled).toBe(true)
  })
})
