// REQ-BO-001 y REQ-BO-007: ficha del centro (P-12 a P-16; CA-BOUI-020, 021, 025 y 026).
import { flushPromises, type DOMWrapper } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import type { Tenant, TenantStatus } from '@/api/types'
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

const ALL = [
  'tenant.leer',
  'tenant.crear',
  'tenant.actualizar',
  'tenant.suspender',
  'tenant.baja',
  'tenant.eliminar',
]

const tenant = (status: TenantStatus, extra: Partial<Tenant> = {}): Tenant => ({
  ...tenantBody(),
  status,
  ...extra,
})

const base = (
  current: () => Tenant,
  capabilities = ALL,
  extra: Record<string, Handler | Reply[]> = {},
) =>
  fakeApi({
    'GET /me': [200, meBody({ capabilities })],
    'GET /tenants/01TENANT': () => [200, current()],
    'GET /tenants/01TENANT/lifecycle-events': [200, emptyPage],
    'GET /tenants/01TENANT/admin-action-logs': [
      200,
      { data: [], meta: { next_cursor: null, has_more: false } },
    ],
    ...extra,
  })

async function open(body: DOMWrapper<Element>, testId: string) {
  await body.get(`[data-testid="${testId}"]`).trigger('click')
  await flushPromises()
}

async function send(body: DOMWrapper<Element>, selector: string) {
  await body.get(selector).trigger('submit')
  await flushPromises()
}

const offered = (body: DOMWrapper<Element>) =>
  body.findAll('[data-testid^="transition-"]').map((b) => b.attributes('data-testid'))

describe('CA-BOUI-020 · transiciones ofrecidas (REQ-BO-001, api.md §2.4.2)', () => {
  it.each<[TenantStatus, string[]]>([
    ['en_alta', []],
    ['activo', ['transition-suspend', 'transition-close']],
    ['suspendido', ['transition-reactivate']],
    ['en_baja', ['transition-rescue', 'transition-delete']],
    ['eliminado', []],
  ])('%s', async (status, expected) => {
    base(() => tenant(status))
    const { body } = await mountApp('/centros/01TENANT')

    expect(offered(body)).toEqual(expected)
  })

  it('#1098: un centro eliminado no ofrece editarlo ni cambiar su identificador', async () => {
    base(() => tenant('eliminado'))
    const { body } = await mountApp('/centros/01TENANT')

    expect(body.find('#edit-name').exists()).toBe(false)
    expect(body.find('#slug-new').exists()).toBe(false)
  })

  it('sin la capacidad de la arista no se ofrece', async () => {
    base(() => tenant('activo'), ['tenant.leer', 'tenant.suspender'])
    const { body } = await mountApp('/centros/01TENANT')

    expect(offered(body)).toEqual(['transition-suspend'])
    expect(body.find('#edit-name').exists()).toBe(false)
    expect(body.find('#slug-new').exists()).toBe(false)
    expect(body.find('[data-testid="clone-open"]').exists()).toBe(false)
  })

  it('suspender envía motivo y mensaje y pasa a ofrecer «Reactivar»', async () => {
    let status: TenantStatus = 'activo'
    const api = base(() => tenant(status), ALL, {
      'POST /tenants/01TENANT/transitions': () => {
        status = 'suspendido'

        return [200, tenant(status)]
      },
    })
    const { body } = await mountApp('/centros/01TENANT')

    await open(body, 'transition-suspend')
    await fill(body, { 'transition-reason': 'Impago', 'transition-message': 'Volvemos pronto' })
    await send(body, '[data-testid="transition-form"]')

    expect(api.of('POST /tenants/01TENANT/transitions')[0]!.body).toEqual({
      to_status: 'suspendido',
      reason: 'Impago',
      suspension_message: 'Volvemos pronto',
    })
    expect(offered(body)).toEqual(['transition-reactivate'])
    expect(api.of('GET /tenants/01TENANT/lifecycle-events').length).toBeGreaterThan(1)
  })
})

describe('CA-BOUI-021 · motivo obligatorio (REQ-BO-001, RN-BO-13)', () => {
  it('vacío no se envía', async () => {
    const api = base(() => tenant('activo'))
    const { body } = await mountApp('/centros/01TENANT')

    await open(body, 'transition-suspend')
    await fill(body, { 'transition-reason': '   ' })
    await send(body, '[data-testid="transition-form"]')

    expect(api.of('POST /tenants/01TENANT/transitions')).toHaveLength(0)
    expect(body.get('#transition-reason-error').text()).toBe('El motivo es obligatorio.')
  })

  it('el 422 del servidor se muestra en el campo', async () => {
    base(() => tenant('activo'), ALL, {
      'POST /tenants/01TENANT/transitions': [
        422,
        { errors: { reason: [{ message: 'Motivo requerido por el servidor' }] } },
      ],
    })
    const { body } = await mountApp('/centros/01TENANT')

    await open(body, 'transition-suspend')
    await fill(body, { 'transition-reason': 'x' })
    await send(body, '[data-testid="transition-form"]')

    expect(body.get('#transition-reason-error').text()).toBe('Motivo requerido por el servidor')
  })
})

describe('P-15 · respuestas (REQ-BO-001)', () => {
  it('202 avisa de «pendiente de un segundo administrador» y el centro sigue en baja', async () => {
    const api = base(() => tenant('en_baja'), [...ALL, 'autorizacion.leer'], {
      'POST /tenants/01TENANT/transitions': [202, { data: { public_id: '01AUTH' } }],
    })
    const { body } = await mountApp('/centros/01TENANT')

    await open(body, 'transition-delete')
    await fill(body, {
      'transition-reason': 'Cierre',
      'transition-confirmation': 'Colegio Ficticio',
    })
    await send(body, '[data-testid="transition-form"]')

    expect(api.of('POST /tenants/01TENANT/transitions')[0]!.body).toMatchObject({
      to_status: 'eliminado',
      confirmation_name: 'Colegio Ficticio',
    })
    expect(body.text()).toContain('Pendiente de un segundo administrador')
    expect(body.get('[data-testid="transition-pending-link"]').attributes('href')).toBe(
      '/autorizaciones/01AUTH',
    )
    expect(body.get('[data-testid="tenant-status"]').text()).toBe('En baja')
  })

  it('409 muestra el detalle traducido del servidor y relee la ficha', async () => {
    const api = base(() => tenant('activo'), ALL, {
      'POST /tenants/01TENANT/transitions': [409, { detail: 'Transición no permitida' }],
    })
    const { body } = await mountApp('/centros/01TENANT')

    await open(body, 'transition-suspend')
    await fill(body, { 'transition-reason': 'x' })
    await send(body, '[data-testid="transition-form"]')

    expect(body.text()).toContain('Transición no permitida')
    expect(api.of('GET /tenants/01TENANT').length).toBeGreaterThan(1)
  })
})

describe('P-13 y P-14 (REQ-BO-001)', () => {
  it('editar envía solo lo que cambia y sin motivo', async () => {
    const api = base(() => tenant('activo'), ALL, {
      'PATCH /tenants/01TENANT': [200, tenant('activo', { name: 'Nuevo' })],
    })
    const { body } = await mountApp('/centros/01TENANT')

    await fill(body, { 'edit-name': 'Nuevo' })
    await send(body, 'section[aria-labelledby="tenant-edit-title"] form')

    expect(api.of('PATCH /tenants/01TENANT')[0]!.body).toEqual({ name: 'Nuevo' })
    expect(body.get('main h1').text()).toBe('Nuevo')
  })

  it('CA-BOUI-026: el aviso de efectos está antes de confirmar; el motivo y el 422 del identificador', async () => {
    const api = base(() => tenant('activo'), ALL, {
      'POST /tenants/01TENANT/slug': [
        422,
        { errors: { slug: [{ message: 'Identificador ocupado' }] } },
      ],
    })
    const { body } = await mountApp('/centros/01TENANT')
    const form = 'section[aria-labelledby="tenant-slug-title"] form'

    expect(body.get('[data-testid="slug-warning"]').text()).toContain('colegio-ficticio')
    await fill(body, { 'slug-new': 'otro' })
    await send(body, form)
    expect(api.of('POST /tenants/01TENANT/slug')).toHaveLength(0)

    await fill(body, { 'slug-reason': 'Cambio de nombre' })
    await send(body, form)
    expect(api.of('POST /tenants/01TENANT/slug')[0]!.body).toEqual({
      slug: 'otro',
      reason: 'Cambio de nombre',
    })
    expect(body.get('#slug-new-error').text()).toBe('Identificador ocupado')
  })
})

describe('CA-BOUI-025 · clonar (REQ-BO-001, CA-BO-123)', () => {
  it('muestra lo copiado y lo no copiado, con la misma clave en el reintento tras un corte', async () => {
    let sent = 0
    const api = base(() => tenant('activo'), ALL, {
      'POST /tenants/01TENANT/clone': () => {
        if (++sent === 1) {
          return 'network'
        }

        return [
          201,
          {
            ...tenantBody('en_curso'),
            public_id: '01CLONE',
            name: 'Clon',
            cloned_from: {
              tenant_public_id: '01TENANT',
              copied: ['settings.operativos', 'roles'],
              not_copied: ['settings.fiscales', 'personas', 'codigo_desconocido'],
            },
          },
        ]
      },
    })
    const { body } = await mountApp('/centros/01TENANT')

    await open(body, 'clone-open')
    await fill(body, {
      'clone-name': 'Clon',
      'clone-slug': 'clon',
      'clone-reason': 'Copia',
      'clone-email': 'direccion@example.com',
      'clone-given-name': 'Ana',
      'clone-family-name': 'Prueba',
    })
    await send(body, '[data-testid="clone-form"]')
    await send(body, '[data-testid="clone-form"]')

    const posts = api.of('POST /tenants/01TENANT/clone')

    expect(posts).toHaveLength(2)
    expect(posts[1]!.headers.get('Idempotency-Key')).toBe(posts[0]!.headers.get('Idempotency-Key'))
    expect(body.get('[data-testid="clone-copied"]').text()).toContain('Configuración operativa')
    const notCopied = body.get('[data-testid="clone-not-copied"]').text()

    expect(notCopied).toContain('Datos fiscales')
    expect(notCopied).toContain('Personas')
    expect(notCopied).toContain('codigo_desconocido')
  })
})

describe('P-12 · ficha (REQ-BO-001)', () => {
  it('pinta historial y acciones, y el inventario enlaza a la ficha', async () => {
    base(() => tenant('activo'), ALL, {
      'GET /tenants/01TENANT/lifecycle-events': [
        200,
        {
          data: [
            {
              public_id: 'E1',
              from_status: 'en_alta',
              to_status: 'activo',
              reason: 'bo.tenant_lifecycle.reason.provisioned',
              occurred_at: '2026-12-01T10:00:00Z',
              performed_by: null,
            },
          ],
          meta: { current_page: 1, per_page: 20, total: 1, last_page: 1 },
        },
      ],
      'GET /tenants/01TENANT/admin-action-logs': [
        200,
        {
          data: [
            {
              public_id: 'L1',
              occurred_at: '2026-12-01T10:00:00Z',
              actor_type: 'system',
              actor_platform_admin_public_id: null,
              action: 'tenant.creado',
              reason: null,
            },
          ],
          meta: { next_cursor: null, has_more: false },
        },
      ],
      'GET /tenants': [
        200,
        { data: [tenantBody()], meta: { current_page: 1, per_page: 20, total: 1, last_page: 1 } },
      ],
      'GET /modules': [200, { data: [] }],
    })
    const { router, body } = await mountApp('/centros/01TENANT')

    expect(body.get('[data-testid="lifecycle-history"]').text()).toContain(
      'Aprovisionamiento completado',
    )
    expect(body.get('[data-testid="action-history"]').text()).toContain('Centro creado')

    await router.push('/centros')
    await flushPromises()

    expect(body.get('a[href="/centros/01TENANT"]').text()).toBe('Colegio Ficticio')
  })
})
