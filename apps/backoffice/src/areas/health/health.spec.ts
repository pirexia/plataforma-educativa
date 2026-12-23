// REQ-BO-004: ficha de salud (P-40) y trabajos fallidos con reintento (P-41); CA-BOUI-034 y -035.
import { flushPromises } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import type { FailedJob, TenantHealth } from '@/api/types'
import {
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

const jobs = { queued: 0, failed: 0, failed_recent: 0, failed_recent_hours: 24 }

const health = (extra: Partial<TenantHealth> = {}): TenantHealth => ({
  tenant: {
    status: 'activo',
    suspended_at: null,
    grace_period_ends_at: null,
    grace_period_expired_at: null,
    provisioning: { state: 'completado' },
  },
  jobs,
  ...extra,
})

const failed: FailedJob = {
  uuid: 'uuid-1',
  job_class: 'App\\Fake\\Job',
  queue: 'default',
  connection: 'database',
  failed_at: '2026-12-01T10:00:00Z',
  exception_class: 'RuntimeException',
  exception_message: 'boom',
}

const page = (data: FailedJob[]) => ({ data, meta: { next_cursor: null, has_more: false } })

const ALL = ['tenant.leer', 'salud.leer', 'job.reintentar']

const api = (capabilities = ALL, extra: Record<string, Handler | Reply[]> = {}) =>
  fakeApi({
    'GET /me': [200, meBody({ capabilities })],
    'GET /tenants/01TENANT': [200, tenantBody()],
    'GET /tenants/01TENANT/health': [200, health()],
    'GET /tenants/01TENANT/failed-jobs': [200, page([failed])],
    ...extra,
  })

describe('CA-BOUI-034 · ficha de salud (REQ-BO-004, RN-BO-83)', () => {
  it('no pinta los bloques ausentes y sí el cero medido', async () => {
    api()

    const { body } = await mountApp('/centros/01TENANT/salud')

    expect(body.get('[data-testid="health-jobs-failed"]').text()).toBe('0')
    expect(body.find('[data-testid="health-platform_incident"]').exists()).toBe(false)
    expect(body.find('[data-testid="health-modules"]').exists()).toBe(false)
    expect(body.find('[data-testid="health-platform"]').exists()).toBe(false)
    expect(body.find('[data-testid="health-jobs-last-failed"]').exists()).toBe(false)
    expect(body.find('[data-testid="health-tenant-suspended-at"]').exists()).toBe(false)
  })

  it.each([
    ['tenant.aprovisionamiento_fallido', 'Aprovisionamiento fallido'],
    ['tenant.gracia_vencida', 'Plazo de gracia vencido'],
  ])('traduce la incidencia %s', async (action, label) => {
    api(ALL, {
      'GET /tenants/01TENANT/health': [
        200,
        health({ platform_incident: { action, occurred_at: '2026-12-01T10:00:00Z' } }),
      ],
    })

    const { body } = await mountApp('/centros/01TENANT/salud')

    expect(body.get('[data-testid="health-platform_incident-action"]').text()).toBe(label)
  })
})

describe('CA-BOUI-035 · trabajos fallidos (REQ-BO-004)', () => {
  it('reintenta con motivo, actualiza el bloque y la lista', async () => {
    const calls = api(ALL, {
      'GET /tenants/01TENANT/failed-jobs': [
        [200, page([failed])],
        [200, page([])],
      ],
      'POST /tenants/01TENANT/failed-jobs/uuid-1/retry': [
        200,
        { data: { jobs: { ...jobs, queued: 1 } } },
      ],
    })

    const { body } = await mountApp('/centros/01TENANT/salud')

    await body.get('[data-testid="retry-uuid-1"]').trigger('click')
    await body.get('[data-testid="retry-form"]').trigger('submit')
    await flushPromises()
    expect(calls.of('POST /tenants/01TENANT/failed-jobs/uuid-1/retry')).toHaveLength(0)

    await fill(body, { 'retry-reason': 'Motivo de prueba' })
    await body.get('[data-testid="retry-form"]').trigger('submit')
    await flushPromises()

    expect(calls.of('POST /tenants/01TENANT/failed-jobs/uuid-1/retry')[0]!.body).toEqual({
      reason: 'Motivo de prueba',
    })
    expect(body.get('[data-testid="health-jobs-queued"]').text()).toBe('1')
    expect(body.find('[data-testid="retry-uuid-1"]').exists()).toBe(false)
  })

  it('un 404 avisa y recarga la lista', async () => {
    api(ALL, {
      'GET /tenants/01TENANT/failed-jobs': [
        [200, page([failed])],
        [200, page([])],
      ],
      'POST /tenants/01TENANT/failed-jobs/uuid-1/retry': [404, {}],
    })

    const { body } = await mountApp('/centros/01TENANT/salud')

    await body.get('[data-testid="retry-uuid-1"]').trigger('click')
    await fill(body, { 'retry-reason': 'Motivo de prueba' })
    await body.get('[data-testid="retry-form"]').trigger('submit')
    await flushPromises()

    expect(body.get('[data-testid="retry-notice"]').text()).toContain('ya no está')
    expect(body.find('[data-testid="retry-uuid-1"]').exists()).toBe(false)
  })

  it('soporte no ve el botón', async () => {
    api(['tenant.leer', 'salud.leer'])

    const { body } = await mountApp('/centros/01TENANT/salud')

    expect(body.text()).toContain('App\\Fake\\Job')
    expect(body.find('[data-testid="retry-uuid-1"]').exists()).toBe(false)
  })

  it('envía los filtros sin búsqueda libre', async () => {
    const calls = api()
    const { body } = await mountApp('/centros/01TENANT/salud')

    await fill(body, { 'failed-queue': 'default', 'failed-class': 'App\\Fake\\Job' })
    await body.get('[data-testid="failed-jobs-filters"]').trigger('submit')
    await flushPromises()

    const last = calls.of('GET /tenants/01TENANT/failed-jobs').at(-1)!.path
    const params = new URLSearchParams(last.split('?')[1])

    expect(params.get('queue')).toBe('default')
    expect(params.get('job_class')).toBe('App\\Fake\\Job')
    expect(params.has('q')).toBe(false)
  })
})
