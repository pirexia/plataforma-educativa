// REQ-BO-006: métricas de plataforma y adopción por módulo (P-42); CA-BOUI-036.
import { flushPromises } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import { fakeApi, fill, meBody, mountApp, resetApp } from '@/testing/harness'

resetApp()

const metrics = {
  tenants_by_status: { en_alta: 0, activo: 4, suspendido: 1, en_baja: 2, eliminado: 3 },
  period: { from: '2026-11-23', to: '2026-12-23' },
  created: 5,
  closed: 2,
  deleted: 3,
}

const adoption = {
  of_tenants: 7,
  data: [
    { module_code: 'core', phase: 1, essential: true, retired: false },
    { module_code: 'acad', phase: 1, essential: false, retired: false, contracted_tenants: 0 },
  ],
}

const api = () =>
  fakeApi({
    'GET /me': [200, meBody({ capabilities: ['metrica.leer'] })],
    'GET /metrics/platform': (call) =>
      call.path.includes('occurred_at_from=2026-12-23')
        ? [422, { errors: { occurred_at_from: [{ message: 'El período está invertido.' }] } }]
        : [200, metrics],
    'GET /metrics/module-adoption': [200, adoption],
  })

describe('CA-BOUI-036 · métricas (REQ-BO-006, RN-BO-92, RN-BO-93)', () => {
  it('separa bajas y eliminaciones y no pinta cero en los esenciales', async () => {
    api()

    const { body } = await mountApp('/metricas')

    expect(body.get('[data-testid="metric-closed"]').text()).toBe('2')
    expect(body.get('[data-testid="metric-deleted"]').text()).toBe('3')
    expect(body.get('[data-testid="adoption-of-tenants"]').text()).toContain('7')
    expect(body.get('[data-testid="adoption-acad"]').text()).toBe('0 de 7')
    expect(body.get('[data-testid="adoption-core"]').text()).not.toContain('0')
  })

  it('un período invertido muestra el error del servidor y ninguna cifra', async () => {
    api()

    const { body } = await mountApp('/metricas')

    await fill(body, { 'metrics-from': '2026-12-23', 'metrics-to': '2026-12-01' })
    await body.get('[data-testid="metrics-period"]').trigger('submit')
    await flushPromises()

    expect(body.text()).toContain('El período está invertido.')
    expect(body.find('[data-testid="metric-closed"]').exists()).toBe(false)
  })
})
