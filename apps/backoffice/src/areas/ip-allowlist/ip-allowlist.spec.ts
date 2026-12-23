// REQ-BO-007: lista blanca de IP (P-61; CA-BOUI-045).
import { flushPromises } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import {
  emptyPage,
  fakeApi,
  fill,
  meBody,
  mountApp,
  resetApp,
  type Handler,
  type Reply,
} from '@/testing/harness'

resetApp()

const ALL = ['ip_allowlist.leer', 'ip_allowlist.gestionar']

const entry = {
  public_id: '01IP',
  cidr: '203.0.113.0/24',
  description: 'Oficina sintética',
  enabled: true,
  created_at: '2026-12-01T10:00:00Z',
}

const api = (capabilities = ALL, extra: Record<string, Handler | Reply[]> = {}) =>
  fakeApi({
    'GET /me': [200, meBody({ capabilities })],
    'GET /ip-allowlist': [200, { ...emptyPage, data: [entry] }],
    'POST /ip-allowlist': [201, entry],
    'DELETE /ip-allowlist/01IP': [204],
    ...extra,
  })

describe('lista blanca de IP (REQ-BO-007)', () => {
  it('CA-BOUI-045: borrar muestra antes el aviso de autobloqueo y no llama hasta confirmar', async () => {
    const fake = api()
    const { body } = await mountApp('/lista-blanca')

    await body.get('[data-testid="ip-remove-203.0.113.0/24"]').trigger('click')
    await flushPromises()

    expect(body.get('[data-testid="ip-remove-warning"]').text()).toContain('No se comprueba')
    expect(fake.of('DELETE /ip-allowlist/01IP')).toHaveLength(0)

    await body.get('[data-testid="ip-remove-form"]').trigger('submit')
    await flushPromises()

    expect(fake.of('DELETE /ip-allowlist/01IP')).toHaveLength(1)
    expect(body.get('[data-testid="ip-notice"]').text()).toBe('Entrada retirada.')
  })

  it('el alta envía rango y descripción, y un 422 se pinta en su campo', async () => {
    const fake = api(ALL, {
      'POST /ip-allowlist': [422, { errors: { cidr: [{ message: 'Rango no válido.' }] } }],
    })
    const { body } = await mountApp('/lista-blanca')

    await fill(body, { 'ip-cidr': ' 192.0.2.1/24 ', 'ip-description': 'Prueba' })
    await body.get('[data-testid="ip-add-form"]').trigger('submit')
    await flushPromises()

    expect(fake.of('POST /ip-allowlist')[0]!.body).toEqual({
      cidr: '192.0.2.1/24',
      description: 'Prueba',
    })
    expect(body.get('#ip-cidr').attributes('aria-invalid')).toBe('true')
    expect(body.text()).toContain('Rango no válido.')
  })

  it('con solo lectura no hay alta ni baja', async () => {
    api(['ip_allowlist.leer'])
    const { body } = await mountApp('/lista-blanca')

    expect(body.find('[data-testid="ip-add-form"]').exists()).toBe(false)
    expect(body.find('[data-testid="ip-remove-203.0.113.0/24"]').exists()).toBe(false)
  })
})
