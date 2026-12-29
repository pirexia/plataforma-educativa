/**
 * `CA-INF-151` a `-155` (`REQ-INF-002`, `1.18-e2a` y `-e2b`): lecturas auditadas solo por acción, solo viaja lo cambiado, acciones según
 * estado y permiso, aviso a quien valida y nada del informe anterior. Datos ficticios (`REQ-SEED-005`).
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createMemoryHistory, createRouter } from 'vue-router'
import { ApiError } from '@/api/client'
import { i18n, setLocale } from '@/i18n'
import * as api from '../api'
import * as year from '@/academic-year'
import type { Report } from '../types'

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
const { default: ReportsView } = await import('./ReportsView.vue')
const { default: ReportView } = await import('./ReportView.vue')

const DOCENTE = [
  'informe_desarrollo.leer',
  'informe_desarrollo.crear',
  'informe_desarrollo.actualizar',
  'estructura_academica.leer',
  'configuracion_academica.leer',
  'matricula.leer',
]

const reportOf = (id: string, name: string, extra: Partial<Report> = {}): Report => ({
  public_id: id,
  academic_year: 'Y1',
  kind: 'final_ciclo',
  period: null,
  version: 1,
  status: 'borrador',
  group: { public_id: 'G1', name: 'Grupo ficticio' },
  student: { public_id: 'S1', display_name: name },
  published_at: null,
  enrollment: { public_id: 'E1' },
  age_band: '1-2',
  scale: { public_id: 'SC1', values: [{ public_id: 'V1', label: 'Iniciado' }] },
  areas: [
    {
      area: 'armonia',
      label: 'Crecimiento en armonía',
      observation: 'Observación previa',
      ratings: [{ indicator: { public_id: 'I1', text: 'Indicador ficticio' }, scale_value: null }],
    },
  ],
  global_comment: null,
  authored_by: null,
  submitted_at: null,
  validated_by: null,
  validated_at: null,
  published_by: null,
  return_reason: null,
  ...extra,
})

let wrapper: VueWrapper | undefined

async function open(component: object, name: 'infant-reports' | 'infant-report') {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/r', name: 'infant-reports', component },
      { path: '/r/:id', name: 'infant-report', component },
    ],
  })

  await router.push(name === 'infant-reports' ? '/r' : '/r/A')
  wrapper = mount(component, { global: { plugins: [i18n, router] }, attachTo: document.body })
  await flushPromises()

  return router
}

const text = () => document.body.textContent ?? ''
const button = (label: string) =>
  [...document.body.querySelectorAll('button')].find((b) => b.textContent?.trim().startsWith(label))
const press = async (label: string) => {
  button(label)!.click()
  await flushPromises()
}
const write = async (selector: string, value: string) => {
  const field = document.body.querySelector<HTMLTextAreaElement>(selector)!

  field.value = value
  field.dispatchEvent(new Event('input'))
  await flushPromises()
}

async function consultReport() {
  await press('Consultar informe')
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
  vi.mocked(api.listInfantGroups).mockResolvedValue({ data: [] })
  vi.mocked(api.getReport).mockResolvedValue(reportOf('A', 'Alumno Ficticio Uno'))
})

afterEach(() => {
  wrapper?.unmount()
  document.body.innerHTML = ''
  vi.resetAllMocks()
})

describe('informes de Infantil 0-3 (REQ-INF-002)', () => {
  it('CA-INF-151: la lista no se pide al montar ni al cambiar un filtro', async () => {
    session.__setPermissions([...DOCENTE, 'ciclo_infantil.leer'])
    await open(ReportsView, 'infant-reports')
    wrapper!.findAllComponents({ name: 'SelectRoot' })[1]!.vm.$emit('update:modelValue', 'borrador')
    await flushPromises()
    window.dispatchEvent(new Event('focus'))

    expect(api.listReports).not.toHaveBeenCalled()
  })

  it('CA-INF-153: sin forma de elegir grupo, solo el aviso y ninguna petición', async () => {
    session.__setPermissions(['informe_desarrollo.leer'])
    await open(ReportsView, 'infant-reports')

    expect(text()).toContain('No puede elegir un grupo')
    expect(api.listReports).not.toHaveBeenCalled()
    expect(api.listInfantGroups).not.toHaveBeenCalled()
  })

  it('CA-INF-151: el informe no se pide al montar, y tras guardar no se relee', async () => {
    vi.mocked(api.updateReport).mockResolvedValue(reportOf('A', 'Alumno Ficticio Uno'))
    await open(ReportView, 'infant-report')

    expect(api.getReport).not.toHaveBeenCalled()

    await consultReport()
    await write('#inf-report-comment', 'Comentario')
    document.body.querySelector('form')!.dispatchEvent(new Event('submit'))
    await flushPromises()

    expect(api.getReport).toHaveBeenCalledTimes(1)
  })

  it('CA-INF-152: solo viaja lo cambiado, y quitar una observación la envía vacía', async () => {
    vi.mocked(api.updateReport).mockResolvedValue(reportOf('A', 'Alumno Ficticio Uno'))
    await open(ReportView, 'infant-report')
    await consultReport()
    await write('#inf-note-armonia', '')
    document.body.querySelector('form')!.dispatchEvent(new Event('submit'))
    await flushPromises()

    expect(api.updateReport).toHaveBeenCalledWith('A', {
      area_notes: [{ area: 'armonia', observation: '' }],
    })
  })

  it('CA-INF-152: con un 409 se ve el motivo y no se pierde lo escrito', async () => {
    vi.mocked(api.updateReport).mockRejectedValue(
      new ApiError('409', 409, { detail: 'El informe ya no se puede editar.' }, new Headers()),
    )
    await open(ReportView, 'infant-report')
    await consultReport()
    await write('#inf-report-comment', 'Texto escrito')
    document.body.querySelector('form')!.dispatchEvent(new Event('submit'))
    await flushPromises()

    expect(text()).toContain('El informe ya no se puede editar.')
    expect(document.body.querySelector<HTMLTextAreaElement>('#inf-report-comment')!.value).toBe(
      'Texto escrito',
    )
    expect(button('Enviar a validación')!.disabled).toBe(true)
  })

  it('CA-INF-153: estado, permiso y curso cerrado deciden las acciones', async () => {
    await open(ReportView, 'infant-report')
    await consultReport()

    expect(button('Guardar')).toBeDefined()
    expect(button('Eliminar borrador')).toBeUndefined()

    setWritable(false)
    await flushPromises()

    expect(button('Guardar')).toBeUndefined()
    expect(button('Enviar a validación')).toBeUndefined()

    setWritable(true)
    vi.mocked(api.getReport).mockResolvedValue(
      reportOf('A', 'Alumno Ficticio Uno', { status: 'pendiente_validacion' }),
    )
    wrapper!.unmount()
    document.body.innerHTML = ''
    await open(ReportView, 'infant-report')
    await consultReport()

    expect(button('Guardar')).toBeUndefined()
    expect(button('Enviar a validación')).toBeUndefined()
  })

  it('CA-INF-154: quien valida es avisado antes de editar o enviar; si cancela, no se envía nada', async () => {
    session.__setPermissions([...DOCENTE, 'informe_desarrollo.aprobar'])
    await open(ReportView, 'infant-report')
    await consultReport()

    expect(document.body.querySelector('#inf-report-comment')).toBeNull()

    await press('Enviar a validación')

    expect(text()).toContain('no puede validarlo después')

    await press('Cancelar')

    expect(api.submitReport).not.toHaveBeenCalled()

    await press('Editar el borrador')

    expect(text()).toContain('no puede validarlo después')

    await press('Cancelar')

    expect(document.body.querySelector('#inf-report-comment')).toBeNull()

    await press('Editar el borrador')
    await press('Entiendo, continuar')

    expect(document.body.querySelector('#inf-report-comment')).not.toBeNull()
  })

  it('CA-INF-155: al cambiar de informe no queda nada del anterior, aunque llegue tarde', async () => {
    let resolve: (value: Report) => void = () => undefined

    vi.mocked(api.getReport).mockReturnValue(new Promise((r) => (resolve = r)))

    const router = await open(ReportView, 'infant-report')

    await consultReport()
    await router.push('/r/B')
    resolve(reportOf('A', 'Alumno Ficticio Uno'))
    await flushPromises()

    expect(text()).not.toContain('Alumno Ficticio Uno')
  })

  const DIRECCION = [
    'informe_desarrollo.leer',
    'informe_desarrollo.actualizar',
    'informe_desarrollo.aprobar',
    'informe_desarrollo.publicar',
    'informe_desarrollo.eliminar',
    'ciclo_infantil.leer',
  ]
  const version = (public_id: string, number: number, status: Report['status']) => ({
    public_id,
    version: number,
    status,
    published_at: null,
  })
  const openReport = async (extra: Partial<Report>, permissions = DIRECCION) => {
    session.__setPermissions(permissions)
    vi.mocked(api.getReport).mockResolvedValue(reportOf('A', 'Alumno Ficticio Uno', extra))
    await open(ReportView, 'infant-report')
    await consultReport()
  }

  it('CA-INF-151: la bandeja sale de un botón, sobre todos los grupos y sin petición al montar', async () => {
    session.__setPermissions(DIRECCION)
    vi.mocked(api.listReports).mockResolvedValue({
      data: [],
      meta: { current_page: 1, per_page: 25, total: 0, last_page: 1 },
    } as never)
    await open(ReportsView, 'infant-reports')

    expect(api.listReports).not.toHaveBeenCalled()

    await press('Por publicar')

    expect(api.listReports).toHaveBeenCalledWith(
      expect.objectContaining({ status: 'validado', academic_year: 'Y1' }),
    )
    expect(vi.mocked(api.listReports).mock.calls[0]![0]).not.toHaveProperty('group')
  })

  it('CA-INF-156: la lista marca el informe devuelto', async () => {
    session.__setPermissions(DIRECCION)
    vi.mocked(api.listReports).mockResolvedValue({
      data: [{ ...reportOf('A', 'Alumno Ficticio Uno'), returned: true }],
      meta: { current_page: 1, per_page: 25, total: 1, last_page: 1 },
    } as never)
    await open(ReportsView, 'infant-reports')
    await press('Consultar')

    expect(document.body.querySelector('[data-slot="inf-returned"]')?.textContent).toContain(
      'Devuelto',
    )
  })

  it('CA-INF-153: quien está excluido ve el motivo en lugar de «Validar»', async () => {
    await openReport({ status: 'pendiente_validacion', validation_excluded: true })

    expect(button('Validar')).toBeUndefined()
    expect(button('Devolver')).toBeDefined()
    expect(text()).toContain('No puede validar este informe')
  })

  it('CA-INF-151: validar pinta la respuesta sin otra lectura y ofrece publicar', async () => {
    vi.mocked(api.validateReport).mockResolvedValue(
      reportOf('A', 'Alumno Ficticio Uno', { status: 'validado' }),
    )
    await openReport({ status: 'pendiente_validacion', validation_excluded: false })
    await press('Validar')

    expect(button('Publicar')).toBeDefined()
    expect(api.getReport).toHaveBeenCalledTimes(1)
  })

  it('CA-INF-152: devolver exige motivo y lo envía; con un 422 no se pierde', async () => {
    vi.mocked(api.returnReport).mockRejectedValueOnce(
      new ApiError('422', 422, { detail: 'No se ha podido devolver.' }, new Headers()),
    )
    await openReport({ status: 'validado' })
    await press('Devolver')

    expect(button('Devolver al docente')!.disabled).toBe(true)

    await write('#inf-return-reason', 'Motivo ficticio')
    await press('Devolver al docente')

    expect(api.returnReport).toHaveBeenCalledWith('A', 'Motivo ficticio')
    expect(text()).toContain('No se ha podido devolver.')
    expect(document.body.querySelector<HTMLTextAreaElement>('#inf-return-reason')!.value).toBe(
      'Motivo ficticio',
    )
  })

  it('CA-INF-153: publicar pide confirmación, y sin permiso no se ofrece', async () => {
    await openReport({ status: 'validado' })
    await press('Publicar')

    expect(text()).toContain('La familia lo verá')

    await press('Cancelar')

    expect(api.publishReport).not.toHaveBeenCalled()

    wrapper!.unmount()
    document.body.innerHTML = ''
    await openReport({ status: 'validado' }, DOCENTE)

    for (const label of ['Validar', 'Devolver', 'Publicar', 'Eliminar']) {
      expect(button(label)).toBeUndefined()
    }
  })

  it('CA-INF-153: rectificar solo el publicado vigente sin otra versión por encima', async () => {
    const published = { status: 'publicado' as const, versions: [version('A', 1, 'publicado')] }

    await openReport(published, DOCENTE)
    expect(button('Rectificar')).toBeDefined()

    wrapper!.unmount()
    document.body.innerHTML = ''
    await openReport(
      { ...published, versions: [...published.versions, version('B', 2, 'borrador')] },
      DOCENTE,
    )
    expect(button('Rectificar')).toBeUndefined()

    wrapper!.unmount()
    document.body.innerHTML = ''
    setWritable(false)
    await openReport(published, DOCENTE)
    expect(button('Rectificar')).toBeUndefined()
  })

  it('CA-INF-155: un sustituido lo dice y enlaza a la versión vigente', async () => {
    await openReport(
      {
        status: 'sustituido',
        versions: [version('A', 1, 'sustituido'), version('B', 2, 'publicado')],
      },
      DOCENTE,
    )

    const link = document.body.querySelector('[data-slot="inf-superseded"] a')

    expect(link?.getAttribute('href')).toBe('/r/B')
  })
})
