/**
 * `CA-INF-136` a `-139` (parte de ciclo), `CA-INF-084` (`REQ-INF-001`, `1.18-e1a`): permisos de cada acción y curso cerrado, el motivo
 * de un rechazo sin perder lo escrito, la `Idempotency-Key` de la excepción y los cuatro idiomas. Datos ficticios (`REQ-SEED-005`).
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createMemoryHistory, createRouter } from 'vue-router'
import { ApiError } from '@/api/client'
import { i18n, setLocale } from '@/i18n'
import * as acadApi from '@/modules/acad/api'
import * as api from '../api'
import * as year from '@/academic-year'

vi.mock('../api')
vi.mock('@/modules/acad/api')
vi.mock('@/academic-year', async () => {
  const { computed, ref } = await import('vue')
  const writable = ref(true)

  return {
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
const { default: CycleView } = await import('./CycleView.vue')

const ALL = [
  'ciclo_infantil.leer',
  'ciclo_infantil.actualizar',
  'ciclo_infantil.aprobar',
  'estructura_academica.leer',
  'configuracion_academica.leer',
]
const page = { data: [], meta: { current_page: 1, per_page: 25, total: 0, last_page: 1 } }
let wrapper: VueWrapper

async function open() {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [{ path: '/infantil/ciclo', name: 'infant-cycle', component: CycleView }],
  })

  await router.push('/infantil/ciclo')
  wrapper = mount(CycleView, { global: { plugins: [i18n, router] }, attachTo: document.body })
  await flushPromises()
}

const buttons = () =>
  [...document.body.querySelectorAll('button')].map((b) => b.textContent?.trim() ?? '')

beforeEach(() => {
  setLocale('es')
  setWritable(true)
  session.__setPermissions(ALL)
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
  vi.mocked(api.listCycleLevels).mockReset().mockResolvedValue({ data: [] })
  vi.mocked(api.listInfantGroups).mockReset().mockResolvedValue({ data: [] })
  vi.mocked(api.listRatioRules).mockReset().mockResolvedValue({ data: [] })
  vi.mocked(api.getRatioStatus).mockReset().mockResolvedValue({ data: [] })
  vi.mocked(api.listRatioExceptions).mockReset().mockResolvedValue(page)
  vi.mocked(api.listRatioRecords).mockReset().mockResolvedValue(page)
  vi.mocked(api.listAuthorizations).mockReset().mockResolvedValue({ data: [] })
  vi.mocked(api.createRatioRule).mockReset()
  vi.mocked(acadApi.listEducationLevels).mockReset().mockResolvedValue(page)
  vi.mocked(acadApi.listCourses).mockReset().mockResolvedValue(page)
  vi.mocked(acadApi.listGroups).mockReset().mockResolvedValue(page)
  vi.mocked(acadApi.listGradingScales).mockReset().mockResolvedValue(page)
})

afterEach(() => {
  wrapper.unmount()
  document.body.innerHTML = ''
})

const WRITE_BUTTONS = [
  'Marcar como primer ciclo',
  'Guardar',
  'Conceder excepción',
  'Registrar autorización',
]

describe('CA-INF-137 (REQ-INF-001): acciones según permiso y curso', () => {
  it('con todos los permisos aparecen', async () => {
    await open()

    for (const label of WRITE_BUTTONS) {
      expect(buttons().some((text) => text.startsWith(label))).toBe(true)
    }
  })

  it('solo lectura: ninguna acción y ni estructura ni escalas se piden', async () => {
    session.__setPermissions(['ciclo_infantil.leer'])
    await open()

    for (const label of WRITE_BUTTONS) {
      expect(buttons().some((text) => text.startsWith(label))).toBe(false)
    }
    expect(acadApi.listEducationLevels).not.toHaveBeenCalled()
    expect(acadApi.listGradingScales).not.toHaveBeenCalled()
  })

  it('curso cerrado: sin escrituras del curso y con aviso', async () => {
    setWritable(false)
    await open()

    expect(buttons().some((text) => text.startsWith('Conceder excepción'))).toBe(false)
    expect(buttons().some((text) => text.startsWith('Guardar'))).toBe(false)
    expect(document.body.textContent).toContain('solo lectura')
  })
})

describe('CA-INF-138 (REQ-INF-001): el motivo junto a la acción, sin perder lo escrito', () => {
  it('un 422 muestra el mensaje del campo y conserva el texto', async () => {
    vi.mocked(api.createRatioRule).mockRejectedValue(
      new ApiError('x', 422, {
        detail: 'Datos no válidos.',
        errors: { max_students_per_group: [{ message: 'Máximo ficticio no válido.' }] },
      }),
    )
    await open()

    const input = document.body.querySelector<HTMLInputElement>('#inf-max-0-1')!

    input.value = '0'
    input.dispatchEvent(new Event('input', { bubbles: true }))
    await flushPromises()
    input.form!.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }))
    await flushPromises()

    expect(document.body.textContent).toContain('Máximo ficticio no válido.')
    expect(input.value).toBe('0')
  })
})

describe('CA-INF-075 (INV-009): los cuatro idiomas pintan el título', () => {
  it.each(['en', 'de', 'fr'] as const)('%s', async (locale) => {
    setLocale(locale)
    await open()

    expect(document.body.textContent).not.toContain('inf.')
  })
})

describe('CA-INF-136 (REQ-INF-001): la clave de idempotencia de la excepción', () => {
  it('se conserva al reintentar lo mismo y cambia con otro contenido', async () => {
    vi.mocked(api.getRatioStatus).mockResolvedValue({
      data: [
        {
          group: { public_id: 'G1', code: 'A', name: 'Grupo ficticio' },
          age_band: '1-2',
          active_enrollments: 1,
          total_active_enrollments: 1,
          max_students_per_group: 1,
          open_exceptions: 0,
          capacity: 1,
          state: 'completo',
          authorization_state: null,
        },
      ],
    })
    vi.mocked(api.grantRatioException).mockReset().mockRejectedValue(new TypeError('red caída'))
    await open()

    const section = wrapper.findComponent({ name: 'ExceptionsSection' })

    section.findComponent({ name: 'Select' }).vm.$emit('update:modelValue', 'G1')

    const text = section.find('textarea')
    const submit = async () => {
      await section.find('form').trigger('submit')
      await flushPromises()
    }

    await text.setValue('Motivo ficticio')
    await submit()
    await submit()
    await text.setValue('Otro motivo ficticio')
    await submit()

    const keys = vi.mocked(api.grantRatioException).mock.calls.map((call) => call[1])

    expect(keys).toHaveLength(3)
    expect(keys[1]).toBe(keys[0])
    expect(keys[2]).not.toBe(keys[0])
  })
})

describe('REQ-INF-001 RN-INF-04 (#1156): quitar el máximo o el tramo pide confirmación', () => {
  const confirmIn = (label: string) =>
    [...document.body.querySelectorAll<HTMLButtonElement>('[role="alertdialog"] button')].find(
      (b) => b.textContent?.trim().startsWith(label),
    )!

  it('eliminar un máximo: cancelar no borra y confirmar sí', async () => {
    vi.mocked(api.listRatioRules).mockResolvedValue({
      data: [
        {
          public_id: 'R1',
          age_band: '0-1',
          max_students_per_group: 8,
          legal_reference: 'Ficticia',
        },
      ],
    } as never)
    vi.mocked(api.deleteRatioRule)
      .mockReset()
      .mockResolvedValue(undefined as never)
    await open()

    const remove = async () => {
      ;[...document.body.querySelectorAll('button')]
        .find((b) => b.textContent?.trim().startsWith('Eliminar'))!
        .click()
      await flushPromises()
    }

    await remove()
    expect(document.body.textContent).toContain('sin control de ratio')
    confirmIn('Cancelar').click()
    await flushPromises()
    expect(api.deleteRatioRule).not.toHaveBeenCalled()

    await remove()
    confirmIn('Eliminar el máximo:').click()
    await flushPromises()
    expect(api.deleteRatioRule).toHaveBeenCalledWith('R1')
  })

  it('guardar un grupo sin tramo: cancelar no borra y confirmar sí', async () => {
    session.__setPermissions(['ciclo_infantil.leer', 'ciclo_infantil.actualizar'])
    vi.mocked(api.listInfantGroups).mockResolvedValue({
      data: [{ public_id: 'IG1', age_band: '1-2', group: { public_id: 'G1', name: 'Grupo A' } }],
    } as never)
    vi.mocked(api.deleteInfantGroup)
      .mockReset()
      .mockResolvedValue(undefined as never)
    await open()

    const section = wrapper.findComponent({ name: 'GroupsSection' })

    section.findComponent({ name: 'Select' }).vm.$emit('update:modelValue', '__none__')
    await flushPromises()

    const save = async () => {
      await section.find('button[type="button"]:not([role="combobox"])').trigger('click')
      await flushPromises()
    }

    await save()
    expect(document.body.textContent).toContain('sin control de ratio')
    confirmIn('Cancelar').click()
    await flushPromises()
    expect(api.deleteInfantGroup).not.toHaveBeenCalled()

    await save()
    confirmIn('Dejar Grupo A sin tramo').click()
    await flushPromises()
    expect(api.deleteInfantGroup).toHaveBeenCalledWith('IG1')
  })
})
