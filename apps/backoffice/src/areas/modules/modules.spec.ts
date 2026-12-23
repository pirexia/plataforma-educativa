// REQ-BO-002: matriz de módulos, contratación y operación masiva (P-30 a P-32; CA-BOUI-030 a 033).
import { flushPromises, type DOMWrapper } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import type { ModuleDefinition, ModulePreview, TenantModule } from '@/api/types'
import {
  emptyPage,
  fakeApi,
  fill,
  meBody,
  mountApp,
  resetApp,
  tenantBody,
  type Handler,
  type Reply,
} from '@/testing/harness'
import { loadSession } from '@/session/session'
import { clearSelection, selectedTenants, setSelected } from './selection'

resetApp()

const ALL = [
  'tenant.leer',
  'modulo.leer',
  'modulo.contratar',
  'modulo.contratar_masivo',
  'autorizacion.leer',
]

const definition = (code: string, essential = false): ModuleDefinition => ({
  code,
  name_key: `modules.${code}`,
  phase: 1,
  essential,
  depends_on: [],
  retired_at: null,
})

const row = (code: string, extra: Partial<TenantModule> = {}): TenantModule => ({
  code,
  state: 'no_contratado',
  enabled_at: null,
  disabled_at: null,
  reason: null,
  depends_on: [],
  missing_dependencies: [],
  dependent_modules: [],
  ...extra,
})

const preview = (extra: Partial<ModulePreview> = {}): ModulePreview => ({
  affected_tenants: 1,
  modules_to_contract: ['acad', 'curso'],
  modules_to_decontract: [],
  cascaded_dependencies: ['curso'],
  blocked: [],
  impact: { users_affected: 3, screens_removed: [], integrations_disabled: [] },
  ...extra,
})

const catalog = [definition('core', true), definition('curso'), definition('acad')]

const matrix = [
  row('core', { state: 'esencial' }),
  row('curso'),
  row('acad', { state: 'contratado', missing_dependencies: ['curso'], reason: 'Alta' }),
]

const api = (capabilities = ALL, extra: Record<string, Handler | Reply[]> = {}) =>
  fakeApi({
    'GET /me': [200, meBody({ capabilities })],
    'GET /modules': [200, { data: catalog }],
    'GET /tenants/01TENANT': [200, tenantBody()],
    'GET /tenants/01TENANT/modules': [200, { data: matrix }],
    'POST /tenants/01TENANT/modules/preview': [200, preview()],
    'POST /module-rollouts/preview': [200, preview({ affected_tenants: 1 })],
    ...extra,
  })

const click = async (body: DOMWrapper<Element>, selector: string) => {
  await body.get(selector).trigger('click')
  await flushPromises()
}

const submit = async (body: DOMWrapper<Element>, selector: string) => {
  await body.get(selector).trigger('submit')
  await flushPromises()
}

describe('CA-BOUI-030 · matriz del centro (REQ-BO-002)', () => {
  it('bloquea los esenciales y señala las incoherencias', async () => {
    api()
    const { body } = await mountApp('/centros/01TENANT/modulos')

    expect(body.find('[data-testid="module-locked-core"]').exists()).toBe(true)
    expect(body.find('[data-testid="module-contract-core"]').exists()).toBe(false)
    expect(body.find('[data-testid="module-decontract-core"]').exists()).toBe(false)
    expect(body.get('[data-testid="module-dependencies-acad"]').text()).toContain('Incoherencia')
    expect(body.find('[data-testid="module-contract-curso"]').exists()).toBe(true)
  })

  it('sin modulo.contratar no ofrece acciones', async () => {
    api(['tenant.leer', 'modulo.leer'])
    const { body } = await mountApp('/centros/01TENANT/modulos')

    expect(body.find('[data-testid="module-contract-curso"]').exists()).toBe(false)
    expect(body.find('[data-testid="module-decontract-acad"]').exists()).toBe(false)
  })

  it('en un centro que no admite escritura no ofrece acciones', async () => {
    api(ALL, { 'GET /tenants/01TENANT': [200, tenantBody('en_curso')] })
    const { body } = await mountApp('/centros/01TENANT/modulos')

    expect(body.find('[data-testid="module-contract-curso"]').exists()).toBe(false)
    expect(body.text()).toContain('no admite cambios de módulos')
  })
})

describe('CA-BOUI-031 y -032 · contratar y descontratar (RN-BO-67)', () => {
  it('pide la vista previa, deja cascade desmarcado y muestra el 409', async () => {
    const fake = api(ALL, {
      'PUT /tenants/01TENANT/modules/curso': [
        409,
        { type: 'urn:pge:error:conflict', detail: 'Faltan dependencias: curso.' },
      ],
    })
    const { body } = await mountApp('/centros/01TENANT/modulos')

    await click(body, '[data-testid="module-contract-curso"]')
    expect(fake.of('POST /tenants/01TENANT/modules/preview')[0]!.body).toEqual({
      module_code: 'curso',
      enabled: true,
      cascade: false,
    })
    expect(body.get('[data-testid="preview-cascaded"]').text()).toContain('Curso académico')
    expect(body.get('[data-testid="preview-users"]').text()).toBe('3')
    expect((body.get('[data-testid="module-cascade"]').element as HTMLInputElement).checked).toBe(
      false,
    )

    await fill(body, { 'module-reason': 'Motivo' })
    await submit(body, '[data-testid="module-form"]')

    expect(fake.of('PUT /tenants/01TENANT/modules/curso')[0]!.body).toEqual({
      enabled: true,
      reason: 'Motivo',
      cascade: false,
    })
    expect(body.get('[data-testid="module-form"]').text()).toContain('Faltan dependencias: curso.')
  })

  it('no envía sin motivo y muestra applied, unchanged y la caché sin invalidar', async () => {
    const fake = api(ALL, {
      'PUT /tenants/01TENANT/modules/curso': [
        200,
        {
          data: {
            tenant_public_id: '01TENANT',
            applied: [{ code: 'curso', enabled: true, cascaded: false }],
            unchanged: ['acad'],
            cache_invalidated: false,
          },
        },
      ],
    })
    const { body } = await mountApp('/centros/01TENANT/modulos')

    await click(body, '[data-testid="module-contract-curso"]')
    await submit(body, '[data-testid="module-form"]')
    expect(fake.of('PUT /tenants/01TENANT/modules/curso')).toHaveLength(0)

    await fill(body, { 'module-reason': 'Motivo' })
    await submit(body, '[data-testid="module-form"]')

    expect(body.get('[data-testid="module-applied"]').text()).toContain('Curso académico')
    expect(body.get('[data-testid="module-unchanged"]').text()).toContain('Gestión académica')
    expect(body.find('[data-testid="module-cache"]').exists()).toBe(true)
  })
})

describe('CA-BOUI-033 · operación masiva (RN-BO-79 a -81)', () => {
  const select = () => {
    clearSelection()
    setSelected({ publicId: '01A', name: 'Centro Ficticio A' }, true)
    setSelected({ publicId: '01B', name: 'Centro Ficticio B' }, true)
  }

  async function prepare(body: DOMWrapper<Element>, direction: 'contract' | 'decontract') {
    await body.get('#rollout-module').setValue('curso')
    await body.get(`input[value="${direction}"]`).setValue()
    await fill(body, { 'rollout-reason': 'Motivo' })
    await click(body, '[data-testid="rollout-preview"]')
  }

  it('sin selección no hay formulario', async () => {
    clearSelection()
    api()
    const { body } = await mountApp('/modulos/operacion-masiva')

    expect(body.find('[data-testid="rollout-no-selection"]').exists()).toBe(true)
  })

  it('exige vista previa, avisa de omitidos y un 202 de doble autorización no es un éxito aplicado', async () => {
    const fake = api(ALL, {
      'POST /module-rollouts': [
        202,
        { data: { type: 'dual_authorization', public_id: '01DUAL', status: 'pendiente' } },
      ],
    })
    const { body } = await mountApp('/modulos/operacion-masiva')

    select()
    await flushPromises()
    await submit(body, 'form')
    expect(fake.of('POST /module-rollouts')).toHaveLength(0)

    await prepare(body, 'decontract')
    expect(body.find('[data-testid="rollout-skipped"]').exists()).toBe(true)

    await submit(body, 'form')

    const call = fake.of('POST /module-rollouts')[0]!

    expect(call.body).toEqual({
      module_code: 'curso',
      enabled: false,
      cascade: false,
      reason: 'Motivo',
      tenant_public_ids: ['01A', '01B'],
    })
    expect(call.headers.get('Idempotency-Key')).toBeTruthy()
    expect(body.get('[data-testid="rollout-result"]').attributes('data-type')).toBe(
      'dual_authorization',
    )
    expect(body.text()).toContain('ningún centro cambia')
    expect(body.text()).not.toContain('Operación encolada')
    expect(body.find('[data-testid="rollout-pending-link"]').exists()).toBe(true)
  })

  it('cambiar un dato invalida la vista previa y el reintento tras un corte conserva la clave', async () => {
    let attempts = 0
    const fake = api(ALL, {
      'POST /module-rollouts': () =>
        ++attempts === 1
          ? 'network'
          : [202, { data: { type: 'module_rollout', state: 'en_cola', tenants: 2 } }],
    })
    const { body } = await mountApp('/modulos/operacion-masiva')

    select()
    await flushPromises()
    await prepare(body, 'contract')
    await body.get('#rollout-module').setValue('acad')
    await submit(body, 'form')
    expect(fake.of('POST /module-rollouts')).toHaveLength(0)

    await click(body, '[data-testid="rollout-preview"]')
    await submit(body, 'form')
    await submit(body, 'form')

    const [first, second] = fake.of('POST /module-rollouts')

    expect(second!.headers.get('Idempotency-Key')).toBe(first!.headers.get('Idempotency-Key'))
    expect(body.text()).toContain('Operación encolada en 2 centros')
  })

  it('el inventario selecciona centros y solo con modulo.contratar_masivo', async () => {
    clearSelection()
    const page = {
      data: [tenantBody()],
      meta: { current_page: 1, per_page: 20, total: 1, last_page: 1 },
    }

    api(ALL, { 'GET /tenants': [200, page] })
    const first = await mountApp('/centros')

    await first.body.get('input[type="checkbox"]').setValue(true)
    expect(first.body.find('[data-testid="tenants-bulk"]').exists()).toBe(true)

    first.wrapper.unmount()
    clearSelection()
    api(['tenant.leer'], { 'GET /tenants': [200, emptyPage] })
    const second = await mountApp('/centros')

    expect(second.body.find('[data-testid="tenants-selected"]').exists()).toBe(false)
  })

  it('otro administrador en la misma pestaña no hereda la selección', async () => {
    fakeApi({ 'GET /me': [200, meBody({ public_id: '01ADMINA' })] })
    await loadSession()
    setSelected({ publicId: '01A', name: 'Centro Ficticio A' }, true)
    await flushPromises()

    fakeApi({ 'GET /me': [200, meBody({ public_id: '01ADMINB' })] })
    await loadSession()
    await flushPromises()

    expect(selectedTenants.value).toEqual([])
  })
})
