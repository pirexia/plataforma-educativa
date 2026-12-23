// REQ-BO-001 y REQ-BO-007: inventario y alta de centros (CA-BOUI-008, 010, 011, 012 y 013).
import { flushPromises, type DOMWrapper } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'

import { emptyPage, fakeApi, fill, meBody, mountApp, resetApp, tenantBody } from '@/testing/harness'

resetApp()

const reauthRequired = { type: 'urn:pge:error:reauthentication-required' }

async function fillTenant(body: DOMWrapper<Element>) {
  await fill(body, {
    'tenant-name': 'Colegio Ficticio',
    'tenant-slug': 'colegio-ficticio',
    'tenant-reason': 'Alta de prueba',
    'tenant-community': 'MD',
    'tenant-admin-email': 'direccion@example.com',
    'tenant-admin-given-name': 'Ana',
    'tenant-admin-family-name': 'Prueba',
  })
}

async function send(body: DOMWrapper<Element>) {
  await body.get('main form').trigger('submit')
  await flushPromises()
}

describe('CA-BOUI-010 · capacidades (REQ-BO-007)', () => {
  const support = meBody({ roles: ['soporte'], capabilities: ['tenant.leer'] })

  it('soporte no ve navegación ni botones de alta', async () => {
    fakeApi({ 'GET /me': [200, support], 'GET /tenants': [200, emptyPage] })
    const { body } = await mountApp('/centros')

    expect(body.get('nav').text()).toBe('Centros')
    expect(body.text()).not.toContain('Alta de centro')
  })

  it('al forzar la URL del alta ve «sin acceso»', async () => {
    fakeApi({ 'GET /me': [200, support] })
    const { router, body } = await mountApp('/centros/nuevo')

    expect(router.currentRoute.value.name).toBe('no-access')
    expect(body.find('#tenant-name').exists()).toBe(false)
  })

  it('si el servidor deniega el alta con 403, se muestra', async () => {
    fakeApi({ 'GET /me': [200, meBody()], 'POST /tenants': [403, {}] })
    const { body } = await mountApp('/centros/nuevo')

    await fillTenant(body)
    await send(body)

    expect(body.get('main [role="alert"]').text()).toBe(
      'No tiene permiso para realizar esta operación.',
    )
  })
})

describe('CA-BOUI-011 · inventario (REQ-BO-001, RN-CORE-54)', () => {
  it('envía filtros y búsqueda a la API; el estado va a la URL y `q` no', async () => {
    const api = fakeApi({
      'GET /me': [200, meBody()],
      'GET /modules': [200, { data: [{ code: 'comedor' }] }],
      'GET /tenants': [
        200,
        { data: [tenantBody()], meta: { current_page: 1, per_page: 20, total: 1, last_page: 1 } },
      ],
    })
    const { router, body } = await mountApp('/centros?status=activo,suspendido&sort=name')

    expect(body.text()).toContain('Colegio Ficticio')
    expect(api.of('GET /tenants')[0]!.path).toContain('status=activo%2Csuspendido')
    expect(api.of('GET /tenants')[0]!.path).toContain('sort=name')

    vi.useFakeTimers()
    await body.get('input[type="search"]').setValue('ficticio')
    await vi.advanceTimersByTimeAsync(1000)
    await flushPromises()

    expect(api.of('GET /tenants').at(-1)!.path).toContain('q=ficticio')
    expect(router.currentRoute.value.fullPath).not.toContain('ficticio')
    expect(router.currentRoute.value.query.status).toBe('activo,suspendido')
  })
})

describe('CA-BOUI-008 · reautenticación (REQ-BO-007, RN-BO-08)', () => {
  function api(replies: [number, unknown?][]) {
    return fakeApi({
      'GET /me': [200, meBody()],
      'POST /tenants': replies,
      'POST /auth/reauthenticate': [204],
    })
  }

  it('abre el diálogo y reintenta una sola vez con la misma clave', async () => {
    const fake = api([
      [403, reauthRequired],
      [201, tenantBody()],
    ])
    const { body } = await mountApp('/centros/nuevo')

    await fillTenant(body)
    await send(body)

    expect(body.find('[data-testid="reauth-dialog"]').exists()).toBe(true)
    await fill(body, { 'reauth-password': 'x', 'reauth-code': '123456' })
    await body.get('[data-testid="reauth-dialog"] form').trigger('submit')
    await flushPromises()

    const posts = fake.of('POST /tenants')

    expect(posts).toHaveLength(2)
    expect(posts[1]!.headers.get('Idempotency-Key')).toBe(posts[0]!.headers.get('Idempotency-Key'))
    expect(body.find('[data-testid="tenant-created"]').exists()).toBe(true)
  })

  it('admite un código de respaldo en lugar del TOTP (#931)', async () => {
    const fake = api([
      [403, reauthRequired],
      [201, tenantBody()],
    ])
    const { body } = await mountApp('/centros/nuevo')

    await fillTenant(body)
    await send(body)
    await body.get('[data-testid="second-factor-toggle"]').trigger('click')
    await fill(body, { 'reauth-password': 'x', 'reauth-code': 'ABCDE12345' })
    await body.get('[data-testid="reauth-dialog"] form').trigger('submit')
    await flushPromises()

    expect(fake.of('POST /auth/reauthenticate')[0]!.body).toEqual({
      password: 'x',
      recovery_code: 'ABCDE12345',
    })
    expect(body.find('[data-testid="tenant-created"]').exists()).toBe(true)
  })

  it('cancelar no ejecuta la operación', async () => {
    const fake = api([[403, reauthRequired]])
    const { body } = await mountApp('/centros/nuevo')

    await fillTenant(body)
    await send(body)
    await body.get('[data-testid="reauth-cancel"]').trigger('click')
    await flushPromises()

    expect(fake.of('POST /tenants')).toHaveLength(1)
    expect(body.get('main [role="alert"]').text()).toContain('No se ha creado el centro')
  })
})

describe('CA-BOUI-012 · alta de centro (REQ-BO-001)', () => {
  it('un doble envío no duplica y el reintento tras un corte conserva la clave', async () => {
    const api = fakeApi({
      'GET /me': [200, meBody()],
      'POST /tenants': ['network', [201, tenantBody()]],
    })
    const { body } = await mountApp('/centros/nuevo')

    await fillTenant(body)
    await body.get('main form').trigger('submit')
    await body.get('main form').trigger('submit')
    await flushPromises()
    expect(api.of('POST /tenants')).toHaveLength(1)

    await send(body)

    const keys = api.of('POST /tenants').map((call) => call.headers.get('Idempotency-Key'))

    expect(keys).toHaveLength(2)
    expect(keys[1]).toBe(keys[0])
  })

  it('tras un 422 el siguiente envío es otro intento', async () => {
    const api = fakeApi({ 'GET /me': [200, meBody()], 'POST /tenants': [422, { errors: {} }] })
    const { body } = await mountApp('/centros/nuevo')

    await fillTenant(body)
    await send(body)
    await send(body)

    const keys = api.of('POST /tenants').map((call) => call.headers.get('Idempotency-Key'))

    expect(keys[1]).not.toBe(keys[0])
  })

  it('sigue el aprovisionamiento hasta completado', async () => {
    fakeApi({
      'GET /me': [200, meBody()],
      'POST /tenants': [201, tenantBody('en_curso')],
      'GET /tenants/01TENANT': [200, tenantBody('completado')],
    })
    const { body } = await mountApp('/centros/nuevo')

    await fillTenant(body)
    vi.useFakeTimers()
    await send(body)

    const state = () => body.get('[data-testid="provisioning-state"]').attributes('data-state')

    expect(state()).toBe('en_curso')
    await vi.advanceTimersByTimeAsync(2000)
    await flushPromises()
    expect(state()).toBe('completado')
  })
})

describe('CA-BOUI-013 · errores del alta (REQ-BO-001, RN-BO-49)', () => {
  it('muestra en el campo el mensaje traducido del servidor y lo enfoca', async () => {
    fakeApi({
      'GET /me': [200, meBody()],
      'POST /tenants': [
        422,
        { errors: { slug: [{ code: 'bo.tenant.slug_taken', message: 'Ya existe.' }] } },
      ],
    })
    const { body } = await mountApp('/centros/nuevo')

    await fillTenant(body)
    await send(body)

    const input = body.get('#tenant-slug')

    expect(input.attributes('aria-invalid')).toBe('true')
    expect(body.get('#tenant-slug-error').text()).toBe('Ya existe.')
    expect(document.activeElement).toBe(input.element)
  })
})
