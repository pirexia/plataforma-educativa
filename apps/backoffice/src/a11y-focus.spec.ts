// REQ-BO-007, CA-BOUI-015 (#932): el foco no cae en `body` cuando una acción retira el control que lo tenía (WCAG 2.4.3), y un
// botón que está enviando no se deshabilita (el navegador le quitaría el foco).
import { flushPromises, type DOMWrapper } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'

import { clearSelection, setSelected } from '@/areas/modules/selection'
import { buttonVariants } from '@/components/ui/button'
import { requestReauthentication } from '@/session/reauthentication'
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

type Body = DOMWrapper<Element>

const CAPS = [
  'tenant.leer',
  'tenant.crear',
  'tenant.actualizar',
  'tenant.suspender',
  'tenant.eliminar',
  'admin.leer',
  'admin.actualizar',
  'admin.mfa.restablecer',
  'salud.leer',
  'job.reintentar',
  'ip_allowlist.leer',
  'ip_allowlist.gestionar',
  'flag.leer',
  'flag.gestionar',
  'autorizacion.leer',
  'modulo.leer',
  'modulo.contratar',
  'modulo.contratar_masivo',
]

const page = <T>(data: T[]) => ({ ...emptyPage, data })

const api = (extra: Record<string, Handler | Reply[]> = {}) =>
  fakeApi({
    'GET /me': [200, meBody({ capabilities: CAPS })],
    'GET /modules': [200, { data: [] }],
    ...extra,
  })

/** Activa un control como lo hace el teclado: con el foco puesto en él. */
async function activate(body: Body, selector: string) {
  const control = body.get(selector)

  ;(control.element as HTMLElement).focus()
  await control.trigger('click')
  await flushPromises()
}

async function send(body: Body, selector: string) {
  const form = body.get(selector)

  form.get<HTMLElement>('button[type="submit"]').element.focus()
  await form.trigger('submit')
  await flushPromises()
}

const focused = (body: Body, selector: string) =>
  expect(document.activeElement).toBe(body.get(selector).element)

const testId = (id: string) => `[data-testid="${id}"]`

const cancelOf = (form: string) => `${form} button[type="button"]`

describe('ficha del centro (REQ-BO-001, CA-BOUI-015)', () => {
  const tenant = tenantBody()
  const setup = () =>
    api({
      'GET /tenants/01TENANT': [200, tenant],
      'GET /tenants/01TENANT/lifecycle-events': [200, emptyPage],
      'GET /tenants/01TENANT/admin-action-logs': [
        200,
        { data: [], meta: { next_cursor: null, has_more: false } },
      ],
      'POST /tenants/01TENANT/transitions': [200, tenant],
    })

  it('cancelar una transición devuelve el foco a su botón y completarla lo lleva al aviso', async () => {
    setup()
    const { body } = await mountApp('/centros/01TENANT')

    await activate(body, testId('transition-suspend'))
    await activate(body, cancelOf(testId('transition-form')))
    focused(body, testId('transition-suspend'))

    await activate(body, testId('transition-suspend'))
    await fill(body, { 'transition-reason': 'Motivo' })
    await send(body, testId('transition-form'))
    focused(body, 'section[aria-labelledby="tenant-transitions-title"] [role="status"]')
  })

  it('abrir el clonado enfoca el primer campo y cancelarlo devuelve el foco', async () => {
    setup()
    const { body } = await mountApp('/centros/01TENANT')

    await activate(body, testId('clone-open'))
    focused(body, '#clone-name')
    await activate(body, cancelOf(testId('clone-form')))
    focused(body, testId('clone-open'))
  })
})

describe('ficha de administrador (REQ-BO-007, CA-BOUI-015)', () => {
  it('cancelar devuelve el foco al botón de la acción y confirmar lo lleva al aviso', async () => {
    const person = {
      public_id: '01OTHER',
      email: 'otra@example.com',
      name: 'Persona Sintética',
      status: 'activo',
      locale: 'es-ES',
      roles: ['soporte'],
      mfa_enrolled: true,
      last_login_at: null,
      created_at: '2026-12-01T09:00:00Z',
    }

    api({ 'GET /admins/01OTHER': [200, person], 'DELETE /admins/01OTHER/mfa': [204] })
    const { body } = await mountApp('/administradores/01OTHER')

    await activate(body, testId('admin-action-resetMfa'))
    await activate(body, cancelOf(testId('admin-action-form')))
    focused(body, testId('admin-action-resetMfa'))

    await activate(body, testId('admin-action-resetMfa'))
    await send(body, testId('admin-action-form'))
    focused(body, testId('admin-notice'))
  })
})

describe('trabajos fallidos y lista blanca (REQ-BO-004, REQ-BO-007, CA-BOUI-015)', () => {
  it('al reintentar un trabajo el foco va al aviso', async () => {
    const job = {
      uuid: 'uuid-1',
      job_class: 'App\\Fake\\Job',
      queue: 'default',
      connection: 'database',
      failed_at: '2026-12-01T10:00:00Z',
      exception_class: 'RuntimeException',
      exception_message: 'boom',
    }
    const jobs = { queued: 0, failed: 0, failed_recent: 0, failed_recent_hours: 24 }

    api({
      'GET /tenants/01TENANT': [200, tenantBody()],
      'GET /tenants/01TENANT/health': [
        200,
        {
          tenant: {
            status: 'activo',
            suspended_at: null,
            grace_period_ends_at: null,
            grace_period_expired_at: null,
            provisioning: { state: 'completado' },
          },
          jobs,
        },
      ],
      'GET /tenants/01TENANT/failed-jobs': [
        200,
        { data: [job], meta: { next_cursor: null, has_more: false } },
      ],
      'POST /tenants/01TENANT/failed-jobs/uuid-1/retry': [200, { data: jobs }],
    })
    const { body } = await mountApp('/centros/01TENANT/salud')

    await activate(body, testId('retry-uuid-1'))
    await fill(body, { 'retry-reason': 'Motivo' })
    await send(body, testId('retry-form'))
    focused(body, testId('retry-notice'))
  })

  it('al retirar una entrada de la lista blanca el foco va al aviso', async () => {
    api({
      'GET /ip-allowlist': [
        200,
        page([
          {
            public_id: '01IP',
            cidr: '203.0.113.0/24',
            description: 'Oficina sintética',
            enabled: true,
            created_at: '2026-12-01T10:00:00Z',
          },
        ]),
      ],
      'DELETE /ip-allowlist/01IP': [204],
    })
    const { body } = await mountApp('/lista-blanca')

    await activate(body, '[data-testid="ip-remove-203.0.113.0/24"]')
    await send(body, testId('ip-remove-form'))
    focused(body, testId('ip-notice'))
  })
})

describe('flags (REQ-BO-005, CA-BOUI-015)', () => {
  const flag = {
    key: 'e2e.bo_alfa',
    module_code: null,
    name_key: 'x.name',
    description_key: 'x.description',
    rollout_unit: 'tenant',
    status: 'activo',
    status_reason: null,
    rules_version: 1,
    retired_at: null,
    rules_count: 1,
    rules: [
      {
        public_id: '01R1',
        scope_type: 'global',
        tenant_public_id: null,
        role_code: null,
        percentage: null,
        enabled: true,
        reason: 'previo',
      },
    ],
  }

  it('interruptor: cancelar devuelve el foco y confirmar lo lleva al aviso; quitar una regla no lo pierde', async () => {
    api({
      'GET /feature-flags/e2e.bo_alfa': [200, { data: flag }],
      'PUT /feature-flags/e2e.bo_alfa/state': [200, { data: {} }],
    })
    const { body } = await mountApp('/flags/e2e.bo_alfa')

    await activate(body, testId('flag-state-toggle'))
    await activate(body, cancelOf(testId('flag-state-form')))
    focused(body, testId('flag-state-toggle'))

    await activate(body, testId('flag-state-toggle'))
    await fill(body, { 'flag-state-reason': 'Motivo' })
    await send(body, testId('flag-state-form'))
    focused(body, testId('flag-state-notice'))

    await activate(body, `${testId('rule-0')} button`)
    focused(body, testId('rule-new-scope'))
  })

  it('centro piloto: cancelar devuelve el foco y confirmar lo lleva al resultado', async () => {
    api({
      'GET /tenants/01TENANT': [200, tenantBody()],
      'GET /tenants/01TENANT/feature-flags': [200, { data: [] }],
      'PUT /tenants/01TENANT/early-adopter': [
        200,
        { data: { tenant_public_id: '01TENANT', early_adopter_since: null } },
      ],
    })
    const { body } = await mountApp('/centros/01TENANT/flags')

    await activate(body, testId('early-adopter-remove'))
    await activate(body, cancelOf(testId('early-adopter-form')))
    focused(body, testId('early-adopter-remove'))

    await activate(body, testId('early-adopter-remove'))
    await fill(body, { 'early-adopter-reason': 'Motivo' })
    await send(body, testId('early-adopter-form'))
    focused(body, testId('early-adopter-result'))
  })
})

describe('doble autorización y operación masiva (REQ-BO-007, REQ-BO-002, CA-BOUI-015)', () => {
  it('al aprobar, el formulario desaparece y el foco va al aviso', async () => {
    const item = {
      public_id: '01AUTH',
      action: 'tenant.eliminar',
      payload: {},
      reason: 'Motivo sintético',
      requested_by: '01ADMIN',
      requested_at: '2026-12-22T10:00:00Z',
      expires_at: '2026-12-23T10:00:00Z',
      status: 'pendiente',
      approved_at: null,
      resolution_reason: null,
      executed_at: null,
      execution_error: null,
    }

    api({
      'GET /dual-authorizations/01AUTH': [200, item],
      'POST /dual-authorizations/01AUTH/approval': [200, { ...item, status: 'ejecutada' }],
    })
    const { body } = await mountApp('/autorizaciones/01AUTH')

    await send(body, testId('resolution-form'))
    expect(body.find(testId('resolution-form')).exists()).toBe(false)
    focused(body, 'main [role="status"]')
  })

  it('quitar centros de la selección lleva el foco al siguiente y, sin ninguno, al texto', async () => {
    api()
    const { body, router } = await mountApp('/metricas-inexistente')

    await flushPromises()
    clearSelection()
    setSelected({ publicId: '01A', name: 'Centro A' }, true)
    await router.push('/modulos/operacion-masiva')
    setSelected({ publicId: '01A', name: 'Centro A' }, true)
    setSelected({ publicId: '01B', name: 'Centro B' }, true)
    await flushPromises()

    const buttons = () => body.findAll(`${testId('rollout-tenants')} button`)

    ;(buttons()[0]!.element as HTMLElement).focus()
    await buttons()[0]!.trigger('click')
    await flushPromises()
    expect(document.activeElement).toBe(buttons()[0]!.element)

    await buttons()[0]!.trigger('click')
    await flushPromises()
    focused(body, testId('rollout-no-selection'))
  })

  it('quitar la selección del inventario no deja el foco en body', async () => {
    api({ 'GET /tenants': [200, page([tenantBody()])] })
    const { body } = await mountApp('/centros')

    setSelected({ publicId: '01TENANT', name: 'Colegio Ficticio' }, true)
    await flushPromises()

    const clear = body.findAll('button').find((b) => b.text() === 'Quitar la selección')!

    ;(clear.element as HTMLElement).focus()
    await clear.trigger('click')
    await flushPromises()
    focused(body, testId('tenants-selected'))
  })
})

describe('CA-BOUI-015: un botón que envía no se deshabilita (REQ-BO-007)', () => {
  it('iniciar sesión: conserva el foco, marca `aria-disabled` y no envía dos veces', async () => {
    let release = () => {}
    const fake = api({ 'GET /me': [401] })
    const real = globalThis.fetch

    vi.stubGlobal('fetch', async (url: string, init?: RequestInit) => {
      if (url.endsWith('/auth/session')) {
        await real(url, init)
        await new Promise<void>((resolve) => (release = resolve))

        return new Response('{}', { status: 401 })
      }

      return real(url, init)
    })
    const { body } = await mountApp('/entrar')

    await fill(body, { 'login-email': 'admin@example.com', 'login-password': 'x' })
    await body.get('form').trigger('submit')

    const button = body.get('form button[type="submit"]')

    expect(button.attributes('disabled')).toBeUndefined()
    expect(button.attributes('aria-disabled')).toBe('true')
    await body.get('form').trigger('submit')
    release()
    await flushPromises()
    expect(fake.of('POST /auth/session')).toHaveLength(1)
  })
})

describe('CA-BOUI-015 · ningún botón se deshabilita mientras envía (REQ-BO-007)', () => {
  const sources = import.meta.glob(['./areas/**/*.vue', './session/*.vue', './layouts/*.vue'], {
    query: '?raw',
    import: 'default',
    eager: true,
  }) as Record<string, string>

  it('las vistas propias usan `aria-disabled`, nunca `disabled`', () => {
    expect(Object.keys(sources).length).toBeGreaterThan(20)
    expect(
      Object.entries(sources)
        .filter(([, source]) => /(?<!aria-):disabled="/.test(source))
        .map(([file]) => file),
    ).toEqual([])
  })
})

describe('alta de centro y segundo factor (REQ-BO-001, REQ-BO-007, CA-BOUI-015)', () => {
  it('«comprobar de nuevo» y «dar de alta otro» no dejan el foco en body', async () => {
    api({
      'GET /tenants/01TENANT': [500],
      'POST /tenants': [201, tenantBody('en_curso')],
    })
    const { body } = await mountApp('/centros/nuevo')

    vi.useFakeTimers()
    await send(body, 'main form')
    await vi.advanceTimersByTimeAsync(2000)
    await flushPromises()

    const again = body.findAll('button').find((b) => b.text() === 'Comprobar de nuevo')!

    ;(again.element as HTMLElement).focus()
    await again.trigger('click')
    await flushPromises()
    focused(body, `${testId('tenant-created')} h2`)

    const another = body.findAll('button').find((b) => b.text() === 'Dar de alta otro centro')!

    ;(another.element as HTMLElement).focus()
    await another.trigger('click')
    await flushPromises()
    focused(body, '#tenant-name')
  })

  it('reintentar el alta del factor enfoca el campo del código', async () => {
    api({
      'GET /me': [200, meBody({ mfa_enrolled: false, capabilities: CAPS })],
      'POST /mfa/factors': [
        [500],
        [201, { public_id: 'F1', otpauth_uri: 'otpauth://totp/x?secret=JBSWY3DPEHPK3PXP' }],
      ],
    })
    const { body } = await mountApp('/segundo-factor')
    const retry = body.findAll('button').find((b) => b.text() === 'Reintentar')!

    ;(retry.element as HTMLElement).focus()
    await retry.trigger('click')
    await flushPromises()
    focused(body, '#enrol-code')
  })
})

describe('vista previa de módulos (REQ-BO-002, CA-BOUI-015)', () => {
  it('reintentar la vista previa no deja el foco en body', async () => {
    const row = {
      code: 'acad',
      state: 'no_contratado',
      enabled_at: null,
      disabled_at: null,
      reason: null,
      depends_on: [],
      missing_dependencies: [],
      dependent_modules: [],
    }

    api({
      'GET /tenants/01TENANT': [200, tenantBody()],
      'GET /tenants/01TENANT/modules': [200, { data: [row] }],
      'POST /tenants/01TENANT/modules/preview': [500],
    })
    const { body } = await mountApp('/centros/01TENANT/modulos')

    await activate(body, testId('module-contract-acad'))

    const retry = body.get(`${testId('module-form')} [role="alert"] button`)

    ;(retry.element as HTMLElement).focus()
    await retry.trigger('click')
    await flushPromises()
    focused(body, '#module-form-title')
  })
})

/** Deja colgada la respuesta de una escritura; `release` la completa con un `401`. */
function hang(path: string) {
  let release = () => {}
  const real = globalThis.fetch

  vi.stubGlobal('fetch', async (url: string, init?: RequestInit) => {
    const response = await real(url, init)

    if (url.endsWith(path) && init?.method !== undefined && init.method !== 'GET') {
      await new Promise<void>((resolve) => (release = resolve))
    }

    return response
  })

  return () => release()
}

/** Envía dos veces seguidas y devuelve el botón, aún en vuelo. */
async function sendTwice(form: Omit<DOMWrapper<Element>, 'exists'>) {
  await form.trigger('submit')
  await form.trigger('submit')
  await flushPromises()

  return form.get('button[type="submit"]')
}

describe('CA-BOUI-015 · mientras envía, `aria-disabled` y sin doble envío (REQ-BO-007)', () => {
  it('el botón con `aria-disabled` tiene indicador visual', () => {
    expect(buttonVariants()).toContain('aria-disabled:opacity-50')
  })

  it('código del segundo factor', async () => {
    const fake = api({
      'GET /me': [401],
      'POST /auth/session': [200, { mfa_required: true }],
      'POST /auth/session/mfa': [401],
    })
    const release = hang('/auth/session/mfa')
    const { body } = await mountApp('/entrar')

    await fill(body, { 'login-email': 'admin@example.com', 'login-password': 'x' })
    await body.get('main form').trigger('submit')
    await flushPromises()
    await fill(body, { 'login-code': '123456' })

    const button = await sendTwice(body.get('main form'))

    expect(button.attributes('aria-disabled')).toBe('true')
    release()
    await flushPromises()
    expect(fake.of('POST /auth/session/mfa')).toHaveLength(1)
  })

  it('activación de la cuenta', async () => {
    const fake = api({ 'POST /admin-invitation-redemptions': [410] })
    const release = hang('/admin-invitation-redemptions')
    const { body } = await mountApp('/activar/x')
    const button = await sendTwice(body.get('main form'))

    expect(button.attributes('aria-disabled')).toBe('true')
    release()
    await flushPromises()
    expect(fake.of('POST /admin-invitation-redemptions')).toHaveLength(1)
  })

  it('alta del segundo factor', async () => {
    const fake = api({
      'GET /me': [200, meBody({ mfa_enrolled: false, capabilities: CAPS })],
      'POST /mfa/factors': [
        201,
        { public_id: 'F1', otpauth_uri: 'otpauth://totp/x?secret=JBSWY3DPEHPK3PXP' },
      ],
      'POST /mfa/factors/F1/confirm': [500],
    })
    const release = hang('/mfa/factors/F1/confirm')
    const { body } = await mountApp('/segundo-factor')

    await fill(body, { 'enrol-code': '123456' })

    const button = await sendTwice(body.get('main form'))

    expect(button.attributes('aria-disabled')).toBe('true')
    release()
    await flushPromises()
    expect(fake.of('POST /mfa/factors/F1/confirm')).toHaveLength(1)
  })

  it('reautenticación', async () => {
    const fake = api({ 'GET /tenants': [200, emptyPage], 'POST /auth/reauthenticate': [401] })
    const release = hang('/auth/reauthenticate')
    const { body } = await mountApp('/centros')

    void requestReauthentication()
    await flushPromises()
    await fill(body, { 'reauth-password': 'x', 'reauth-code': '123456' })

    const button = await sendTwice(body.get(`${testId('reauth-dialog')} form`))

    expect(button.attributes('aria-disabled')).toBe('true')
    release()
    await flushPromises()
    expect(fake.of('POST /auth/reauthenticate')).toHaveLength(1)
  })

  it('cierre de sesión', async () => {
    const fake = api({ 'GET /tenants': [200, emptyPage], 'DELETE /auth/session': [500] })
    const release = hang('/auth/session')
    const { body } = await mountApp('/centros')
    const signOut = body.findAll('header button').find((b) => b.text() === 'Cerrar sesión')!

    await signOut.trigger('click')
    await signOut.trigger('click')
    await flushPromises()
    expect(signOut.attributes('aria-disabled')).toBe('true')
    release()
    await flushPromises()
    expect(fake.of('DELETE /auth/session')).toHaveLength(1)
  })
})

describe('CA-BOUI-015 · el foco no cae en body tras un fallo (REQ-BO-007)', () => {
  it('si el reintento del factor vuelve a fallar, el foco queda en el botón de reintento', async () => {
    api({
      'GET /me': [200, meBody({ mfa_enrolled: false, capabilities: CAPS })],
      'POST /mfa/factors': [500],
    })
    const { body } = await mountApp('/segundo-factor')

    await activate(body, testId('enrol-retry'))
    focused(body, testId('enrol-retry'))
  })

  it('tras un 409 que retira el formulario, el foco va al mensaje de error visible', async () => {
    const item = {
      public_id: '01AUTH',
      action: 'tenant.eliminar',
      payload: {},
      reason: 'Motivo sintético',
      requested_by: '01ADMIN',
      requested_at: '2026-12-22T10:00:00Z',
      expires_at: '2026-12-23T10:00:00Z',
      status: 'pendiente',
      approved_at: null,
      resolution_reason: null,
      executed_at: null,
      execution_error: null,
    }

    api({
      'GET /dual-authorizations/01AUTH': [
        [200, item],
        [200, { ...item, status: 'caducada' }],
      ],
      'POST /dual-authorizations/01AUTH/approval': [409, { detail: 'La solicitud ha caducado.' }],
    })
    const { body } = await mountApp('/autorizaciones/01AUTH')

    await send(body, testId('resolution-form'))
    expect(body.find(testId('resolution-form')).exists()).toBe(false)
    expect(document.activeElement!.textContent!.trim()).toBe('La solicitud ha caducado.')
  })
})
