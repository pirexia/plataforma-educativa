/**
 * `interfaz-competencias-1.16.md §4`, `§7` (`REQ-CALIF-001`, `1.16-e1`): `CA-CALIF-141` a `-148`. Datos ficticios
 * (`REQ-SEED-005`).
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
  level,
  mountView,
  page,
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
const { default: CompetencyCatalogView } = await import('./CompetencyCatalogView.vue')

const wrappers: VueWrapper[] = []
const ADMIN = [
  'configuracion_evaluacion.leer',
  'configuracion_evaluacion.crear',
  'configuracion_evaluacion.actualizar',
  'configuracion_evaluacion.eliminar',
  'estructura_academica.leer',
  'configuracion_academica.leer',
]

function descriptor(n: number) {
  return {
    public_id: `D${n}`,
    code: `X-${n}`,
    description: `Descriptor ${n}`,
    description_locale: 'es-ES',
    description_translations: { 'es-ES': `Descriptor ${n}` },
    position: n,
    template_key: null,
    template_version: null,
  }
}

function competency(over: Record<string, unknown> = {}) {
  return {
    public_id: 'C1',
    code: 'CF1',
    name: 'Competencia ficticia',
    name_locale: 'es-ES',
    name_translations: { 'es-ES': 'Competencia ficticia' },
    position: 1,
    template_key: 'cf1',
    template_version: 1,
    descriptors: [descriptor(1), descriptor(2), descriptor(3)],
    ...over,
  }
}

function catalog(competencies = [competency()]) {
  return {
    public_id: 'K1',
    academic_year: 'Y1',
    education_level: 'L1',
    grading_scale: null,
    competencies,
    created_at: '',
    updated_at: '',
  }
}

async function open(): Promise<VueWrapper> {
  const { wrapper } = await mountView(
    'calif-competency-catalog',
    CompetencyCatalogView,
    '/evaluacion/configuracion/competencias/K1?academic_year=Y1',
  )

  wrappers.push(wrapper)

  return wrapper
}

async function fill(selector: string, value: string): Promise<void> {
  const input = document.body.querySelector<HTMLInputElement>(selector)!

  input.value = value
  input.dispatchEvent(new Event('input', { bubbles: true }))
  await flushPromises()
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
    .mockResolvedValue(page([level({ stage: 'fp' })]) as never)
  vi.mocked(acadApi.listGradingScales)
    .mockReset()
    .mockResolvedValue(page([]) as never)
  vi.mocked(api.getCompetencyCatalog)
    .mockReset()
    .mockResolvedValue(catalog() as never)
  vi.mocked(api.listCompetencyTemplates).mockReset().mockResolvedValue({ data: [] })
  vi.mocked(api.importCompetencyTemplate).mockReset()
  vi.mocked(api.putCompetencyDescriptors).mockReset()
  vi.mocked(api.deleteCompetency).mockReset()
  session.__setPermissions(ADMIN)
})

afterEach(() => {
  while (wrappers.length > 0) wrappers.pop()!.unmount()
  document.body.innerHTML = ''
})

describe('CA-CALIF-141 (REQ-CALIF-001): etapa sin plantilla', () => {
  it('dice que no hay y permite crear a mano', async () => {
    await open()
    await click(buttons('Importar plantilla')[0])

    expect(api.listCompetencyTemplates).toHaveBeenCalledWith('fp')
    expect(document.body.textContent).toContain('Todavía no hay plantilla para esta etapa')
    await click(buttons('Añadir competencia').pop())
    expect(document.body.querySelector('[data-slot="calif-competency-form"]')).not.toBeNull()
  })
})

describe('CA-CALIF-142 CA-CALIF-143 (REQ-CALIF-001): importación', () => {
  it('enseña norma y avisos, importa, relee el catálogo y lista lo que no vuelve', async () => {
    vi.mocked(api.listCompetencyTemplates).mockResolvedValue({
      data: [
        {
          stage: 'fp',
          version: 1,
          norm: 'Norma ficticia',
          annex: 'ninguno',
          url: 'https://example.com/norma',
          consulted_on: '2026-01-01',
          version_date: '2026-01-01',
          notices: ['Aviso ficticio'],
          competencies: [],
        },
      ],
    })
    vi.mocked(api.importCompetencyTemplate).mockResolvedValue({
      added: 2,
      unchanged: 1,
      skipped_deleted: ['PRB-B'],
      code_conflicts: [],
      changed_in_template: [],
    })
    await open()
    await click(buttons('Importar plantilla')[0])
    expect(document.body.textContent).toContain('Norma ficticia')
    expect(document.body.textContent).toContain('Aviso ficticio')

    await click(buttons('Importar').pop())

    expect(document.body.textContent).toContain('Elementos añadidos: 2. Sin cambios: 1.')
    expect(document.body.textContent).toContain('porque los borraste: PRB-B')
    expect(api.getCompetencyCatalog).toHaveBeenCalledTimes(2)
  })

  it('al borrar algo de la plantilla avisa de que no se recuperará', async () => {
    await open()
    await click(buttons('Borrar CF1')[0])

    expect(document.body.textContent).toContain('volver a importar no lo recuperará')
    await click(confirmButton())
    expect(api.deleteCompetency).toHaveBeenCalledWith('C1')
  })
})

describe('CA-CALIF-144 (REQ-CALIF-001): descriptores', () => {
  it('envía el conjunto completo y pone el error en el descriptor enviado en esa posición', async () => {
    vi.mocked(api.putCompetencyDescriptors).mockRejectedValue(
      new ApiError('422', 422, {
        errors: {
          'descriptors.1.code': [
            { code: 'calif.validation.code_taken', message: 'Código repetido.' },
          ],
        },
      }),
    )
    await open()
    await click(buttons('Editar los descriptores de CF1')[0])
    await fill('#calif-descriptor-code-D2', 'X-1')
    await submit('calif-descriptors-form')

    expect(api.putCompetencyDescriptors).toHaveBeenCalledWith('C1', [
      { public_id: 'D1', code: 'X-1', description_translations: {} },
      { public_id: 'D2', code: 'X-1', description_translations: {} },
      { public_id: 'D3', code: 'X-3', description_translations: {} },
    ])
    expect(document.body.querySelector('#calif-descriptor-code-error-D2')!.textContent).toContain(
      'Código repetido.',
    )
    expect(document.body.querySelector<HTMLInputElement>('#calif-descriptor-code-D2')!.value).toBe(
      'X-1',
    )
  })

  it('CA-CALIF-147: subir cambia el orden, lo anuncia y conserva el foco', async () => {
    await open()
    await click(buttons('Editar los descriptores de CF1')[0])
    await click(buttons('Subir el descriptor 3')[0])

    expect(document.body.textContent).toContain('X-3 pasa a la posición 2 de 3.')
    expect(document.activeElement?.id).toBe('calif-descriptor-up-D3')
  })
})

describe('CA-CALIF-145 CA-CALIF-146 (REQ-CALIF-001): solo lectura', () => {
  const WRITE = ['Cambiar escala', 'Importar', 'Borrar', 'Añadir', 'Editar', 'Descriptores']

  it('solo con .leer no hay acciones de escritura', async () => {
    session.__setPermissions(['configuracion_evaluacion.leer'])
    const wrapper = await open()

    expect(wrapper.text()).toContain('Competencia ficticia')
    for (const text of WRITE) expect(buttons(text), text).toHaveLength(0)
    expect(acadApi.listEducationLevels).not.toHaveBeenCalled()
  })

  it('con el curso cerrado avisa y no hay acciones', async () => {
    vi.mocked(cursoApi.listSelectableAcademicYears).mockResolvedValue({
      data: [year('Y1', '2024-2025', 'cerrado')],
    } as never)
    const wrapper = await open()

    expect(wrapper.find('[data-slot="calif-read-only"]').exists()).toBe(true)
    for (const text of WRITE) expect(buttons(text), text).toHaveLength(0)
  })
})

describe('CA-CALIF-148 (REQ-CALIF-001): texto de reserva', () => {
  it('lleva el lang del idioma del que sale', async () => {
    setLocale('de')
    const wrapper = await open()

    expect(wrapper.find('[data-slot="calif-competency"] h3 span[lang="es-ES"]').text()).toBe(
      'Competencia ficticia',
    )
  })
})
