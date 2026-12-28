// REQ-BO-005: catálogo, editor de reglas, interruptor y flags de un centro (P-50 a P-53; CA-BOUI-040 a 042).
import { flushPromises, type DOMWrapper } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import type { FeatureFlagDetail, FlagImpact, FlagRule } from '@/api/types'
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

resetApp()

const ALL = ['tenant.leer', 'tenant.actualizar', 'flag.leer', 'flag.gestionar', 'modulo.leer']

const rule = (extra: Partial<FlagRule>): FlagRule => ({
  public_id: '01RULE',
  scope_type: 'global',
  tenant_public_id: null,
  role_code: null,
  percentage: null,
  enabled: true,
  reason: 'previo',
  ...extra,
})

const flag = (extra: Partial<FeatureFlagDetail> = {}): FeatureFlagDetail => ({
  key: 'e2e.bo_alfa',
  module_code: null,
  name_key: 'x.name',
  description_key: 'x.description',
  rollout_unit: 'tenant',
  status: 'activo',
  status_reason: null,
  rules_version: 3,
  retired_at: null,
  rules_count: 2,
  rules: [
    rule({ public_id: '01R1', scope_type: 'percentage', percentage: 30 }),
    rule({ public_id: '01R2', scope_type: 'role', role_code: 'docente' }),
  ],
  ...extra,
})

const impact: FlagImpact = {
  rollout_unit: 'tenant',
  exposed_tenants: 2,
  total_tenants: 5,
  newly_exposed_total: 1,
  newly_hidden_total: 0,
  newly_exposed: ['01TENANT'],
  newly_hidden: [],
  by_rule: { global: 0, tenant: 0, early_adopters: 2, percentage: 0 },
  role_filter: ['docente'],
}

const reauthRequired: Reply = [403, { type: 'urn:pge:error:reauthentication-required' }]

const api = (capabilities = ALL, extra: Record<string, Handler | Reply[]> = {}) =>
  fakeApi({
    'GET /me': [200, meBody({ capabilities })],
    'GET /modules': [200, { data: [] }],
    'GET /feature-flags': [200, { ...emptyPage, data: [flag()] }],
    'GET /feature-flags/e2e.bo_alfa': [200, { data: flag() }],
    'POST /feature-flags/e2e.bo_alfa/rules/preview': [200, impact],
    'PUT /feature-flags/e2e.bo_alfa/rules': [
      200,
      { data: { key: 'e2e.bo_alfa', rules_version: 4, rules: flag().rules, impact } },
    ],
    'PUT /feature-flags/e2e.bo_alfa/state': [200, { data: {} }],
    'GET /tenants/01TENANT': [200, tenantBody()],
    'GET /tenants/01TENANT/feature-flags': [
      200,
      {
        data: [
          { key: 'a.uno', enabled: true, matched_by: 'early_adopters' },
          { key: 'b.dos', enabled: false, matched_by: 'module_disabled' },
          { key: 'c.tres', enabled: false, matched_by: 'futuro_desconocido' },
        ],
      },
    ],
    'PUT /tenants/01TENANT/early-adopter': [
      200,
      { data: { tenant_public_id: '01TENANT', early_adopter_since: '2026-12-23T10:00:00Z' } },
    ],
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

describe('P-50 · catálogo (REQ-BO-005)', () => {
  it('pide la página al servidor y enlaza cada flag por su clave', async () => {
    const server = api()
    const { body } = await mountApp('/flags?status=activo&retired=false')

    expect(server.of('GET /feature-flags')[0]!.path).toContain('status=activo')
    expect(server.of('GET /feature-flags')[0]!.path).toContain('retired=false')
    expect(body.find('a[href="/flags/e2e.bo_alfa"]').exists()).toBe(true)
  })

  it('sin flag.leer no hay acceso ni enlace de navegación', async () => {
    api(['tenant.leer'])
    const { body, router } = await mountApp('/flags')

    expect(router.currentRoute.value.name).toBe('no-access')
    expect(body.find('nav a[href="/flags"]').exists()).toBe(false)
  })
})

describe('CA-BOUI-040 · editor de reglas (REQ-BO-005)', () => {
  it('envía el conjunto completo con el motivo recortado y muestra impact', async () => {
    const server = api()
    const { body } = await mountApp('/flags/e2e.bo_alfa')

    await body.get('[data-testid="rule-0"] input[inputmode="numeric"]').setValue('40')
    await fill(body, { 'flag-rules-reason': '  Sube el piloto  ' })
    await submit(body, '[data-testid="flag-rules-form"]')

    expect(server.of('PUT /feature-flags/e2e.bo_alfa/rules')[0]!.body).toEqual({
      reason: 'Sube el piloto',
      rules: [
        { scope_type: 'percentage', enabled: true, percentage: 40 },
        { scope_type: 'role', enabled: true, role_code: 'docente' },
      ],
    })
    expect(body.find('[data-testid="rules-saved"]').exists()).toBe(true)
    expect(body.get('[data-testid="impact-exposed"]').text()).toBe('2 de 5')
  })

  it('con el 403 de reautenticación abre el diálogo y no reintenta si se cancela', async () => {
    const server = api(ALL, { 'PUT /feature-flags/e2e.bo_alfa/rules': reauthRequired })
    const { body } = await mountApp('/flags/e2e.bo_alfa')

    await fill(body, { 'flag-rules-reason': 'Motivo' })
    await submit(body, '[data-testid="flag-rules-form"]')

    expect(body.find('[data-testid="reauth-dialog"]').exists()).toBe(true)
    expect(server.of('PUT /feature-flags/e2e.bo_alfa/rules')).toHaveLength(1)
  })

  it('la vista previa envía el mismo conjunto sin motivo', async () => {
    const server = api()
    const { body } = await mountApp('/flags/e2e.bo_alfa')

    await click(body, '[data-testid="rules-preview"]')

    expect(server.of('POST /feature-flags/e2e.bo_alfa/rules/preview')[0]!.body).toEqual({
      rules: [
        { scope_type: 'percentage', enabled: true, percentage: 30 },
        { scope_type: 'role', enabled: true, role_code: 'docente' },
      ],
    })
    expect(body.get('[data-testid="impact-roles"]').text()).toBe('docente')
  })

  it('no envía sin motivo ni con un eje vacío', async () => {
    const server = api()
    const { body } = await mountApp('/flags/e2e.bo_alfa')

    await submit(body, '[data-testid="flag-rules-form"]')
    await click(body, '[data-testid="rule-add"]')
    await body.get('[data-testid="rule-new-scope"]').setValue('tenant')
    await click(body, '[data-testid="rule-add"]')
    await fill(body, { 'flag-rules-reason': 'Motivo' })
    await submit(body, '[data-testid="flag-rules-form"]')

    expect(server.of('PUT /feature-flags/e2e.bo_alfa/rules')).toHaveLength(0)
    expect(body.text()).toContain('Indique el centro.')
  })

  it('pinta el 422 del servidor sobre las reglas', async () => {
    api(ALL, {
      'PUT /feature-flags/e2e.bo_alfa/rules': [
        422,
        { errors: { rules: [{ code: 'bo.flag.duplicate_rule', message: 'Regla duplicada' }] } },
      ],
    })
    const { body } = await mountApp('/flags/e2e.bo_alfa')

    await fill(body, { 'flag-rules-reason': 'Motivo' })
    await submit(body, '[data-testid="flag-rules-form"]')

    expect(body.text()).toContain('Regla duplicada')
  })

  it('con solo flag.leer ofrece la vista previa y no guardar ni el interruptor', async () => {
    api(['tenant.leer', 'flag.leer'])
    const { body } = await mountApp('/flags/e2e.bo_alfa')

    expect(body.find('[data-testid="rules-preview"]').exists()).toBe(true)
    expect(body.find('[data-testid="rules-save"]').exists()).toBe(false)
    expect(body.find('[data-testid="flag-state-toggle"]').exists()).toBe(false)
  })

  it('un flag retirado no se edita', async () => {
    api(ALL, {
      'GET /feature-flags/e2e.bo_alfa': [
        200,
        { data: flag({ retired_at: '2026-12-01T00:00:00Z' }) },
      ],
    })
    const { body } = await mountApp('/flags/e2e.bo_alfa')

    expect(body.find('[data-testid="flag-retired"]').exists()).toBe(true)
    expect(body.find('[data-testid="flag-rules-form"]').exists()).toBe(false)
    expect(body.find('[data-testid="flag-state-toggle"]').exists()).toBe(false)
  })
})

describe('CA-BOUI-041 · interruptor (REQ-BO-005)', () => {
  it('apaga con motivo, sin diálogo de reautenticación', async () => {
    const server = api()
    const { body } = await mountApp('/flags/e2e.bo_alfa')

    await click(body, '[data-testid="flag-state-toggle"]')
    await fill(body, { 'flag-state-reason': ' Incidencia ' })
    await submit(body, '[data-testid="flag-state-form"]')

    expect(server.of('PUT /feature-flags/e2e.bo_alfa/state')[0]!.body).toEqual({
      status: 'forced_off',
      reason: 'Incidencia',
    })
    expect(body.find('[data-testid="reauth-dialog"]').exists()).toBe(false)
    expect(body.get('[data-testid="flag-state-notice"]').text()).toBe('Flag apagado.')
  })

  it('encender abre el diálogo cuando el servidor lo exige', async () => {
    const server = api(ALL, {
      'GET /feature-flags/e2e.bo_alfa': [200, { data: flag({ status: 'forced_off' }) }],
      'PUT /feature-flags/e2e.bo_alfa/state': reauthRequired,
    })
    const { body } = await mountApp('/flags/e2e.bo_alfa')

    await click(body, '[data-testid="flag-state-toggle"]')
    await fill(body, { 'flag-state-reason': 'Corregido' })
    await submit(body, '[data-testid="flag-state-form"]')

    expect(server.of('PUT /feature-flags/e2e.bo_alfa/state')[0]!.body!.status).toBe('activo')
    expect(body.find('[data-testid="reauth-dialog"]').exists()).toBe(true)
  })
})

describe('CA-BOUI-042 · flags de un centro (REQ-BO-005)', () => {
  it('traduce matched_by y deja en crudo un valor desconocido', async () => {
    api()
    const { body } = await mountApp('/centros/01TENANT/flags')

    expect(body.get('[data-testid="matched-by-a.uno"]').text()).toBe('Centro piloto')
    expect(body.get('[data-testid="matched-by-b.dos"]').text()).toBe('Módulo no contratado')
    expect(body.get('[data-testid="matched-by-c.tres"]').text()).toBe('futuro_desconocido')
  })

  it('designa el centro piloto con el motivo recortado y recarga los flags', async () => {
    const server = api()
    const { body } = await mountApp('/centros/01TENANT/flags')

    await click(body, '[data-testid="early-adopter-designate"]')
    await fill(body, { 'early-adopter-reason': ' Acuerdo ' })
    await submit(body, '[data-testid="early-adopter-form"]')

    expect(server.of('PUT /tenants/01TENANT/early-adopter')[0]!.body).toEqual({
      early_adopter: true,
      reason: 'Acuerdo',
    })
    expect(body.get('[data-testid="early-adopter-result"]').text()).toContain('Centro piloto desde')
    expect(server.of('GET /tenants/01TENANT/feature-flags')).toHaveLength(2)
  })

  it('retira con early_adopter=false y muestra el 409', async () => {
    const server = api(ALL, {
      'PUT /tenants/01TENANT/early-adopter': [
        409,
        { detail: 'El estado del centro no lo admite.' },
      ],
    })
    const { body } = await mountApp('/centros/01TENANT/flags')

    await click(body, '[data-testid="early-adopter-remove"]')
    await fill(body, { 'early-adopter-reason': 'Fin' })
    await submit(body, '[data-testid="early-adopter-form"]')

    expect(server.of('PUT /tenants/01TENANT/early-adopter')[0]!.body!.early_adopter).toBe(false)
    expect(body.text()).toContain('El estado del centro no lo admite.')
  })

  it('sin tenant.actualizar no ofrece la designación', async () => {
    api(['tenant.leer', 'flag.leer'])
    const { body } = await mountApp('/centros/01TENANT/flags')

    expect(body.find('[data-testid="early-adopter-designate"]').exists()).toBe(false)
  })
})
