// REQ-BO-007: bandeja y detalle de doble autorización (P-20; CA-BOUI-022, 023 y 024).
import { flushPromises } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import type { DualAuthorization } from '@/api/types'
import { emptyPage, fakeApi, fill, meBody, mountApp, resetApp, type Reply } from '@/testing/harness'

resetApp()

const CAPS = ['autorizacion.leer', 'tenant.eliminar', 'admin.leer']

const item = (extra: Partial<DualAuthorization> = {}): DualAuthorization => ({
  public_id: '01AUTH',
  action: 'tenant.eliminar',
  payload: { tenant_public_id: '01TENANT', extra: { nested: ['uno', 'dos'] } },
  reason: 'Motivo sintético',
  requested_by: '01ADMIN',
  requested_at: '2026-12-22T10:00:00Z',
  expires_at: '2026-12-23T10:00:00Z',
  status: 'pendiente',
  approved_at: null,
  resolution_reason: null,
  executed_at: null,
  execution_error: null,
  ...extra,
})

const problem = (status: number, detail: string): Reply => [status, { detail }]

const setup = (capabilities = CAPS, extra: Record<string, Reply | Reply[]> = {}) =>
  fakeApi({
    'GET /me': [200, meBody({ capabilities })],
    'GET /admins/01ARZ3NDEKTSV4RRFFQ69G5FAV': [200, { name: 'Persona', email: 'p@example.com' }],
    'GET /dual-authorizations': [200, { data: [item()], meta: { ...emptyPage.meta, total: 1 } }],
    'GET /dual-authorizations/01AUTH': [200, item()],
    ...extra,
  })

describe('P-20 · bandeja (REQ-BO-007)', () => {
  it('pinta la solicitud, enlaza el detalle y envía los filtros de la URL', async () => {
    const api = setup()
    const { body } = await mountApp(
      '/autorizaciones?status=pendiente&action=tenant.eliminar&requested_by=01ARZ3NDEKTSV4RRFFQ69G5FAV',
    )

    await flushPromises()

    expect(body.text()).toContain('Eliminar centro')
    expect(body.find('a[href="/autorizaciones/01AUTH"]').exists()).toBe(true)
    const url = api.of('GET /dual-authorizations')[0]!.path

    expect(url).toContain('status=pendiente')
    expect(url).toContain('action=tenant.eliminar')
    expect(url).toContain('requested_by=01ARZ3NDEKTSV4RRFFQ69G5FAV')
  })

  it('la navegación y la pantalla exigen `autorizacion.leer`', async () => {
    setup(['tenant.leer'])
    const { router, body } = await mountApp('/autorizaciones')

    expect(router.currentRoute.value.name).toBe('no-access')
    expect(body.find('a[href="/autorizaciones"]').exists()).toBe(false)
  })
})

describe('CA-BOUI-024 · payload congelado completo antes de aprobar (REQ-BO-007)', () => {
  it('muestra todo el payload y va delante del botón', async () => {
    setup()
    const { body } = await mountApp('/autorizaciones/01AUTH')
    const payload = body.get('[data-testid="authorization-payload"]')

    expect(JSON.parse(payload.text())).toEqual(item().payload)
    const button = body.get('[data-testid="resolution-form"] button[type="submit"]')

    expect(
      payload.element.compareDocumentPosition(button.element) & Node.DOCUMENT_POSITION_FOLLOWING,
    ).toBeTruthy()
  })

  it('#974: muestra el nombre y el identificador web del centro que se va a eliminar', async () => {
    setup(CAPS, {
      'GET /tenants/01TENANT': [
        200,
        { public_id: '01TENANT', name: 'Centro Ficticio', slug: 'ficticio' },
      ],
    })
    const { body } = await mountApp('/autorizaciones/01AUTH')

    await flushPromises()

    expect(body.get('[data-testid="authorization-tenant"]').text()).toBe(
      'Centro Ficticio (ficticio)',
    )
  })

  it('sin la capacidad de la acción no hay botones', async () => {
    setup(['autorizacion.leer'])
    const { body } = await mountApp('/autorizaciones/01AUTH')

    expect(body.find('[data-testid="authorization-payload"]').exists()).toBe(true)
    expect(body.find('[data-testid="resolution-form"]').exists()).toBe(false)
  })

  it('una solicitud resuelta no tiene botones', async () => {
    setup(CAPS, { 'GET /dual-authorizations/01AUTH': [200, item({ status: 'ejecutada' })] })
    const { body } = await mountApp('/autorizaciones/01AUTH')

    expect(body.find('[data-testid="resolution-form"]').exists()).toBe(false)
  })
})

describe('CA-BOUI-023 · aprobar y rechazar (REQ-BO-007, RN-BO-19)', () => {
  it.each([
    'Quien aprueba una solicitud no puede ser quien la solicitó.',
    'Esta solicitud de doble autorización ya está resuelta.',
    'Esta solicitud de doble autorización ha caducado.',
    'La operación ya no se puede ejecutar: sus condiciones han cambiado desde que se solicitó.',
  ])('muestra el `409` del servidor: %s', async (detail) => {
    const api = setup(CAPS, { 'POST /dual-authorizations/01AUTH/approval': problem(409, detail) })
    const { body } = await mountApp('/autorizaciones/01AUTH')

    await body.get('[data-testid="resolution-form"]').trigger('submit')
    await flushPromises()

    expect(body.get('[role="alert"]').text()).toBe(detail)
    expect(api.of('GET /dual-authorizations/01AUTH')).toHaveLength(2)
  })

  it('el `403` se muestra', async () => {
    setup(CAPS, { 'POST /dual-authorizations/01AUTH/approval': [403, {}] })
    const { body } = await mountApp('/autorizaciones/01AUTH')

    await body.get('[data-testid="resolution-form"]').trigger('submit')
    await flushPromises()

    expect(body.get('[role="alert"]').text()).toBe('No tiene permiso para realizar esta operación.')
  })

  it('aprobar sin motivo envía un cuerpo vacío y pinta el nuevo estado', async () => {
    const api = setup(CAPS, {
      'POST /dual-authorizations/01AUTH/approval': [200, item({ status: 'ejecutada' })],
    })
    const { body } = await mountApp('/autorizaciones/01AUTH')

    await body.get('[data-testid="resolution-form"]').trigger('submit')
    await flushPromises()

    expect(api.of('POST /dual-authorizations/01AUTH/approval')[0]!.body).toEqual({})
    expect(body.get('[data-testid="authorization-status"]').text()).toBe('Ejecutada')
    expect(body.find('[data-testid="resolution-form"]').exists()).toBe(false)
  })

  it('rechazar exige motivo y lo envía', async () => {
    const api = setup(CAPS, {
      'POST /dual-authorizations/01AUTH/rejection': [200, item({ status: 'rechazada' })],
    })
    const { body } = await mountApp('/autorizaciones/01AUTH')

    await body.get('[data-testid="reject"]').trigger('click')
    await flushPromises()

    expect(api.of('POST /dual-authorizations/01AUTH/rejection')).toHaveLength(0)
    expect(body.get('#resolution-reason-error').text()).toBe('El motivo es obligatorio.')

    await fill(body, { 'resolution-reason': 'No procede' })
    await body.get('[data-testid="reject"]').trigger('click')
    await flushPromises()

    expect(api.of('POST /dual-authorizations/01AUTH/rejection')[0]!.body).toEqual({
      resolution_reason: 'No procede',
    })
    expect(body.get('[data-testid="authorization-status"]').text()).toBe('Rechazada')
  })
})
