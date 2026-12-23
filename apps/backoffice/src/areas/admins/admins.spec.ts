// REQ-BO-007: administradores de plataforma (P-60; CA-BOUI-043 y 044).
import { flushPromises } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import type { PlatformAdmin } from '@/api/types'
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

const ALL = [
  'admin.leer',
  'admin.crear',
  'admin.actualizar',
  'admin.eliminar',
  'admin.rol.gestionar',
  'admin.mfa.restablecer',
]

const person = (extra: Partial<PlatformAdmin> = {}): PlatformAdmin => ({
  public_id: '01OTHER',
  email: 'otra@example.com',
  name: 'Persona Sintética',
  status: 'activo',
  locale: 'es-ES',
  roles: ['soporte'],
  mfa_enrolled: true,
  last_login_at: '2026-12-01T10:00:00Z',
  created_at: '2026-12-01T09:00:00Z',
  ...extra,
})

const conflict = (detail: string): Reply => [409, { type: 'urn:pge:error:conflict', detail }]

const api = (capabilities = ALL, extra: Record<string, Handler | Reply[]> = {}) =>
  fakeApi({
    'GET /me': [200, meBody({ capabilities })],
    'GET /admins': [200, { ...emptyPage, data: [person()] }],
    'GET /admins/01OTHER': [200, person()],
    'POST /admins': [201, person({ last_login_at: null, mfa_enrolled: false })],
    'PATCH /admins/01OTHER': [200, person({ name: 'Otro Nombre' })],
    'PUT /admins/01OTHER/roles': conflict(
      'No puedes realizar esta operación sobre tu propia cuenta.',
    ),
    'POST /admins/01OTHER/status': [200, person({ status: 'suspendido' })],
    'DELETE /admins/01OTHER': [204],
    'DELETE /admins/01OTHER/mfa': [204],
    ...extra,
  })

describe('administradores de plataforma (REQ-BO-007)', () => {
  it('sin admin.leer la pantalla no es accesible', async () => {
    api(['tenant.leer'])
    const { router } = await mountApp('/administradores')

    expect(router.currentRoute.value.name).toBe('no-access')
  })

  it('el listado no filtra por rol y el alta solo se ofrece con admin.crear', async () => {
    const fake = api(['admin.leer'])
    const { body } = await mountApp('/administradores?role=soporte&status=activo')

    expect(body.text()).toContain('Persona Sintética')
    expect(body.find('[data-testid="admin-new-link"]').exists()).toBe(false)
    expect(fake.of('GET /admins')[0]!.path).toContain('status=activo')
    expect(fake.of('GET /admins')[0]!.path).not.toContain('role=')
  })

  it('CA-BOUI-044: el alta no pide contraseña y la cuenta queda pendiente de activación', async () => {
    const fake = api()
    const { body } = await mountApp('/administradores/nuevo')

    expect(body.find('input[type="password"]').exists()).toBe(false)
    await fill(body, { 'admin-email': 'nueva@example.com', 'admin-name': 'Nueva Sintética' })
    await body.get('#admin-role').setValue('operaciones')
    await body.get('form').trigger('submit')
    await flushPromises()

    expect(fake.of('POST /admins')[0]!.body).toEqual({
      email: 'nueva@example.com',
      name: 'Nueva Sintética',
      locale: 'es-ES',
      role: 'operaciones',
    })
    expect(body.get('[data-testid="admin-created"]').text()).toContain(
      'no tiene contraseña utilizable',
    )
  })

  it('el 422 de correo repetido se muestra en su campo', async () => {
    api(ALL, {
      'POST /admins': [422, { errors: { email: [{ message: 'Ya existe un administrador.' }] } }],
    })
    const { body } = await mountApp('/administradores/nuevo')

    await body.get('form').trigger('submit')
    await flushPromises()

    expect(body.get('#admin-email').attributes('aria-invalid')).toBe('true')
    expect(body.text()).toContain('Ya existe un administrador.')
  })

  it.each([
    ['No puedes realizar esta operación sobre tu propia cuenta.'],
    ['Debe quedar siempre al menos un superadministrador vivo y activo.'],
  ])('CA-BOUI-043: el 409 «%s» se muestra tal cual', async (detail) => {
    const fake = api(ALL, { 'PUT /admins/01OTHER/roles': conflict(detail) })
    const { body } = await mountApp('/administradores/01OTHER')

    await fill(body, { 'admin-roles-reason': 'Cambio sintético' })
    await body.get('[data-testid="admin-roles-form"]').trigger('submit')
    await flushPromises()

    expect(fake.of('PUT /admins/01OTHER/roles')[0]!.body).toEqual({
      roles: ['soporte'],
      reason: 'Cambio sintético',
    })
    expect(body.get('[data-testid="admin-roles-form"] [role="alert"]').text()).toBe(detail)
  })

  it('suspender exige motivo y la baja lo envía en el cuerpo del DELETE', async () => {
    const fake = api()
    const { body } = await mountApp('/administradores/01OTHER')

    await body.get('[data-testid="admin-action-suspend"]').trigger('click')
    await body.get('[data-testid="admin-action-form"]').trigger('submit')
    await flushPromises()
    expect(fake.of('POST /admins/01OTHER/status')).toHaveLength(0)

    await fill(body, { 'admin-action-reason': 'Motivo sintético' })
    await body.get('[data-testid="admin-action-form"]').trigger('submit')
    await flushPromises()
    expect(body.get('[data-testid="admin-status"]').attributes('data-status')).toBe('suspendido')

    await body.get('[data-testid="admin-action-delete"]').trigger('click')
    await fill(body, { 'admin-action-reason': '  Baja sintética  ' })
    await body.get('[data-testid="admin-action-form"]').trigger('submit')
    await flushPromises()
    expect(fake.of('DELETE /admins/01OTHER')[0]!.body).toEqual({ reason: 'Baja sintética' })
    expect(body.find('[data-testid="admin-data"]').exists()).toBe(false)
  })

  it('restablecer el segundo factor pide confirmación antes de llamar', async () => {
    const fake = api()
    const { body } = await mountApp('/administradores/01OTHER')

    await body.get('[data-testid="admin-action-resetMfa"]').trigger('click')
    expect(fake.of('DELETE /admins/01OTHER/mfa')).toHaveLength(0)

    await body.get('[data-testid="admin-action-form"]').trigger('submit')
    await flushPromises()
    expect(fake.of('DELETE /admins/01OTHER/mfa')).toHaveLength(1)
  })

  it('solo se ofrecen las acciones con capacidad', async () => {
    api(['admin.leer'])
    const { body } = await mountApp('/administradores/01OTHER')

    expect(body.find('[data-testid="admin-edit-form"]').exists()).toBe(false)
    expect(body.find('[data-testid="admin-roles-form"]').exists()).toBe(false)
    expect(body.find('[data-testid="admin-action-delete"]').exists()).toBe(false)
  })
})
