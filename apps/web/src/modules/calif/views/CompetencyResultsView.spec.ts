/**
 * `interfaz-competencias-1.16.md §6`, `§7` (`REQ-CALIF-001`, `1.16-e2`): rejilla de competencias. Datos ficticios
 * (`REQ-SEED-005`).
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
const { default: View } = await import('./CompetencyResultsView.vue')

const TUTOR = [
  'evaluacion.leer',
  'evaluacion_competencias.leer',
  'evaluacion_competencias.actualizar',
]
const wrappers: VueWrapper[] = []

function row(
  n: number,
  results: Record<string, string> = {},
  active = true,
): Record<string, unknown> {
  return {
    enrollment: `M${n}`,
    student_name: `Alumno Ficticio ${n}`,
    enrollment_active: active,
    results: Object.entries(results).map(([competency, value]) => ({
      competency,
      scale_value: value,
      label: value === 'V1' ? 'Adquirida' : 'En proceso',
    })),
  }
}

function grid(rows = [row(1), row(2, { C1: 'V2' }), row(3)], writable = true) {
  return {
    writable,
    grading_scale: {
      public_id: 'S1',
      scale_type: 'cualitativa',
      values: [
        { public_id: 'V1', label: 'Adquirida' },
        { public_id: 'V2', label: 'En proceso' },
      ],
    },
    competencies: ['C1', 'C2'].map((id) => ({
      public_id: id,
      code: `PRB-${id}`,
      name: `Competencia ${id}`,
      name_locale: 'es-ES',
      descriptors: [{ code: 'D1', description: 'Descriptor', description_locale: 'es-ES' }],
    })),
    enrollments: rows,
  } as never
}

async function open(): Promise<{ router: Router }> {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      {
        path: '/evaluacion/grupos/:id/competencias',
        name: 'calif-competency-results',
        component: View,
      },
      { path: '/evaluacion/configuracion', name: 'calif-config', component: { template: '<p/>' } },
      { path: '/otra', name: 'otra', component: { template: '<p>otra</p>' } },
    ],
  })

  await router.push('/evaluacion/grupos/E1/competencias')
  await router.isReady()

  wrappers.push(
    mount(defineComponent({ render: () => h(RouterView) }), {
      global: { plugins: [i18n, router] },
      attachTo: document.body,
    }) as VueWrapper,
  )
  await flushPromises()

  return { router }
}

const cell = (n: number, c = 'C1') =>
  document.getElementById(`calif-c-M${n}-${c}`) as HTMLSelectElement

async function choose(select: HTMLSelectElement, value: string): Promise<void> {
  select.value = value
  select.dispatchEvent(new Event('change'))
  await flushPromises()
}

const saveButton = () => buttons('Guardar').find((b) => b.textContent?.trim() === 'Guardar')!
const text = () => document.body.textContent ?? ''

beforeEach(() => {
  setLocale('es')
  stubMatchMedia()
  window.localStorage.clear()
  window.sessionStorage.clear()
  resetSelectableYears()
  vi.mocked(cursoApi.listSelectableAcademicYears)
    .mockReset()
    .mockResolvedValue({ data: [year('Y1', '2025-2026', 'activo')] } as never)
  vi.mocked(api.getGroupEvaluation)
    .mockReset()
    .mockResolvedValue({ ...evaluation({ competencies_available: true }), subjects: [] } as never)
  vi.mocked(api.getCompetencyResults).mockReset().mockResolvedValue(grid())
  vi.mocked(api.putCompetencyResults)
    .mockReset()
    .mockImplementation(
      async (_e, items) =>
        ({
          results: items.map((item) => ({ ...item, label: item.scale_value && 'Adquirida' })),
        }) as never,
    )
  session.__setPermissions(TUTOR)
})

afterEach(() => {
  while (wrappers.length > 0) wrappers.pop()!.unmount()
  document.body.innerHTML = ''
})

describe('rejilla de competencias (interfaz-competencias-1.16.md §6)', () => {
  it('CA-CALIF-150: un solo PUT con las tres celdas cambiadas', async () => {
    await open()
    await choose(cell(1), 'V1')
    await choose(cell(1, 'C2'), 'V2')
    await choose(cell(3), 'V1')

    expect(api.putCompetencyResults).not.toHaveBeenCalled()
    await click(saveButton())

    expect(api.putCompetencyResults).toHaveBeenCalledExactlyOnceWith('E1', [
      { enrollment: 'M1', competency: 'C1', scale_value: 'V1' },
      { enrollment: 'M1', competency: 'C2', scale_value: 'V2' },
      { enrollment: 'M3', competency: 'C1', scale_value: 'V1' },
    ])
    expect(text()).toContain('Guardadas: 3.')
    expect(saveButton().disabled).toBe(true)
  })

  it('borrar una valoración pide confirmación con su recuento', async () => {
    await open()
    await choose(cell(2), '')
    await click(saveButton())

    expect(text()).toContain('Se borrarán 1 valoraciones.')
    expect(api.putCompetencyResults).not.toHaveBeenCalled()
    await click(confirmButton())

    expect(api.putCompetencyResults).toHaveBeenCalledExactlyOnceWith('E1', [
      { enrollment: 'M2', competency: 'C1', scale_value: null },
    ])
  })

  it('el 422 cae en la celda de la posición enviada y nada se pierde', async () => {
    vi.mocked(api.putCompetencyResults).mockRejectedValue(
      new ApiError('422', 422, {
        errors: { 'results.1.scale_value': [{ code: 'x', message: 'Valor ajeno' }] },
      }),
    )
    await open()
    await choose(cell(1), 'V1')
    await choose(cell(3), 'V1')
    await click(saveButton())

    expect(cell(3).getAttribute('aria-invalid')).toBe('true')
    expect(cell(1).getAttribute('aria-invalid')).toBeNull()
    expect(cell(1).value).toBe('V1')
    expect(text()).toContain('Alumno Ficticio 3, PRB-C1: Valor ajeno')
  })

  it('CA-CALIF-151: sin `writable` solo hay texto con el motivo', async () => {
    vi.mocked(api.getCompetencyResults).mockResolvedValue(grid(undefined, false))
    await open()

    expect(document.querySelector('[data-grid-row]')).toBeNull()
    expect(document.querySelector('[data-slot="calif-fill"]')).toBeNull()
    expect(text()).toContain('Solo puedes consultar las competencias de este grupo.')
    expect(text()).toContain('En proceso')
  })

  it('CA-CALIF-153: tras `409 evaluation_closed` pasa a lectura y lo no guardado sigue visible', async () => {
    vi.mocked(api.putCompetencyResults).mockRejectedValue(
      new ApiError('409', 409, {
        errors: { conflict: [{ code: 'calif.conflict.evaluation_closed', message: 'Cerrada' }] },
      }),
    )
    await open()
    await choose(cell(1), 'V1')
    await click(saveButton())

    expect(document.querySelector('[data-grid-row]')).toBeNull()
    expect(document.querySelector('[data-row="M1"]')!.textContent).toContain('Adquirida')
    expect(document.querySelector('[data-row="M1"]')!.textContent).toContain('No guardado')
  })

  it('CA-CALIF-154: sin `evaluacion_competencias.leer` no se pide la rejilla', async () => {
    session.__setPermissions(['evaluacion.leer'])
    await open()

    expect(api.getCompetencyResults).not.toHaveBeenCalled()
    expect(text()).toContain('evaluacion_competencias.leer')
  })

  it('CA-CALIF-155: sin catálogo o sin escala explica qué falta, con enlace según permiso', async () => {
    vi.mocked(api.getCompetencyResults).mockRejectedValue(
      new ApiError('409', 409, {
        errors: {
          conflict: [{ code: 'calif.conflict.competencies_not_configured', message: 'x' }],
        },
      }),
    )
    await open()

    expect(text()).toContain('Esta etapa no tiene competencias con escala.')
    expect(document.querySelector('a[href="/evaluacion/configuracion"]')).toBeNull()

    session.__setPermissions([...TUTOR, 'configuracion_evaluacion.leer'])
    await flushPromises()

    expect(document.querySelector('a[href="/evaluacion/configuracion"]')).not.toBeNull()
  })

  it('CA-CALIF-156: la baja se ve en texto y nunca viaja en el PUT', async () => {
    vi.mocked(api.getCompetencyResults).mockResolvedValue(
      grid([row(1), row(2, { C1: 'V2' }, false)]),
    )
    await open()

    expect(cell(2)).toBeNull()
    expect(document.querySelector('[data-row="M2"]')!.textContent).toContain('Baja en el grupo')

    await choose(document.querySelector<HTMLSelectElement>('[data-fill="C1"]')!, 'V1')
    await click(buttons('Poner un valor a quien falta en PRB-C1')[0])
    await click(saveButton())

    expect(api.putCompetencyResults).toHaveBeenCalledExactlyOnceWith('E1', [
      { enrollment: 'M1', competency: 'C1', scale_value: 'V1' },
    ])
  })

  it('CA-CALIF-157: salir con cambios pide confirmación y nada queda en el navegador', async () => {
    const { router } = await open()
    await choose(cell(1), 'V1')

    const unload = new Event('beforeunload', { cancelable: true })
    window.dispatchEvent(unload)
    expect(unload.defaultPrevented).toBe(true)

    const leaving = router.push('/otra')
    await flushPromises()
    await click(buttons('Seguir editando')[0])
    await leaving
    expect(router.currentRoute.value.name).toBe('calif-competency-results')

    const stored = JSON.stringify([{ ...window.localStorage }, { ...window.sessionStorage }])
    expect(`${stored}${router.currentRoute.value.fullPath}${document.title}`).not.toMatch(
      /Ficticio|Adquirida|V1/,
    )
  })

  it('CA-CALIF-159: rellenar la clase solo cambia las vacías, sin enviar, y anuncia cuántas', async () => {
    await open()
    await choose(document.querySelector<HTMLSelectElement>('[data-fill="C1"]')!, 'V1')
    await click(buttons('Poner un valor a quien falta en PRB-C1')[0])

    expect([cell(1).value, cell(2).value, cell(3).value]).toEqual(['V1', 'V2', 'V1'])
    expect(cell(1, 'C2').value).toBe('')
    expect(text()).toContain('Casillas vacías rellenadas: 2.')
    expect(api.putCompetencyResults).not.toHaveBeenCalled()
  })

  it('CA-CALIF-158: selector de competencia, una columna cada vez en móvil, y Esc restaura', async () => {
    await open()

    const column = (c: string) => document.querySelector(`[data-row="M1"] [data-column="${c}"]`)!
    expect(column('C1').classList).not.toContain('max-md:hidden')
    expect(column('C2').classList).toContain('max-md:hidden')

    await choose(document.querySelector<HTMLSelectElement>('#calif-competency')!, 'C2')
    expect(column('C2').classList).not.toContain('max-md:hidden')
    expect(cell(1, 'C2').getAttribute('aria-label')).toBe(
      'Alumno Ficticio 1, PRB-C2 Competencia C2',
    )

    await choose(cell(1, 'C2'), 'V1')
    cell(1, 'C2').dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }))
    await flushPromises()
    expect(cell(1, 'C2').value).toBe('')
    expect(saveButton().disabled).toBe(true)
  })
})
