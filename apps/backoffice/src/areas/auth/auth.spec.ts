// REQ-BO-007: acceso a la plataforma (CA-BOUI-004, 005, 006, 007 y 009).
import { flushPromises } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import { emptyPage, fakeApi, fill, meBody, mountApp, resetApp } from '@/testing/harness'

resetApp()

const password = 'Contraseña-de-prueba-1'

describe('CA-BOUI-004 · canje de invitación (REQ-BO-007)', () => {
  it('fija la contraseña, no abre sesión y lleva al inicio de sesión sin el token', async () => {
    const api = fakeApi({ 'POST /admin-invitation-redemptions': [204] })
    const { router, body } = await mountApp('/activar/token-secreto')

    await fill(body, { 'activate-password': password, 'activate-confirmation': password })
    await body.get('form').trigger('submit')
    await flushPromises()

    expect(api.calls.at(-1)!.body).toEqual({
      token: 'token-secreto',
      password,
      password_confirmation: password,
    })
    expect(router.currentRoute.value.name).toBe('login')
    expect(router.currentRoute.value.fullPath).not.toContain('token-secreto')
    expect(api.of('GET /me')).toHaveLength(0)
  })

  it('un 410 no revela nada más', async () => {
    fakeApi({ 'POST /admin-invitation-redemptions': [410, { detail: 'usado el 1 de enero' }] })
    const { body } = await mountApp('/activar/x')

    await body.get('form').trigger('submit')
    await flushPromises()

    expect(body.get('[role="alert"]').text()).toContain('ya no es válido')
    expect(body.text()).not.toContain('usado el')
    expect(body.find('form').exists()).toBe(false)
  })

  it('pinta los errores de la política junto al campo', async () => {
    fakeApi({
      'POST /admin-invitation-redemptions': [
        422,
        { errors: { password: [{ code: 'x', message: 'Demasiado corta.' }] } },
      ],
    })
    const { body } = await mountApp('/activar/x')

    await body.get('form').trigger('submit')
    await flushPromises()

    const input = body.get('#activate-password')

    expect(input.attributes('aria-invalid')).toBe('true')
    expect(body.get(`#${input.attributes('aria-describedby')}`).text()).toBe('Demasiado corta.')
  })
})

describe('CA-BOUI-005 · credenciales y segundo factor (REQ-BO-007)', () => {
  it('pide el código y no alcanza el panel hasta superarlo', async () => {
    let verified = false

    fakeApi({
      'GET /me': () => (verified ? [200, meBody()] : [401]),
      'POST /auth/session': [200, { mfa_required: true }],
      'POST /auth/session/mfa': () => {
        verified = true

        return [200, { mfa_required: false }]
      },
      'GET /tenants': [200, emptyPage],
      'GET /modules': [200, { data: [] }],
    })
    const { router, body } = await mountApp('/centros')

    expect(router.currentRoute.value.name).toBe('login')
    await fill(body, { 'login-email': 'admin@example.com', 'login-password': password })
    await body.get('form').trigger('submit')
    await flushPromises()

    expect(body.find('#login-code').exists()).toBe(true)
    await router.push('/centros')
    expect(router.currentRoute.value.name).toBe('login')

    await fill(body, { 'login-code': '123456' })
    await body.get('form').trigger('submit')
    await flushPromises()

    expect(router.currentRoute.value.name).toBe('tenants')
  })

  it('muestra el mismo mensaje sea cual sea la causa del 401', async () => {
    fakeApi({ 'POST /auth/session': [401, { detail: 'no existe' }] })
    const { body } = await mountApp('/entrar')

    await body.get('form').trigger('submit')
    await flushPromises()

    expect(body.get('[role="alert"]').text()).toBe('El correo o la contraseña no son correctos.')
  })
})

describe('REQ-BO-007 · código de respaldo (#931)', () => {
  const toCodeStep = async (body: Awaited<ReturnType<typeof mountApp>>['body']) => {
    await fill(body, { 'login-email': 'admin@example.com', 'login-password': password })
    await body.get('form').trigger('submit')
    await flushPromises()
  }

  it('envía recovery_code en vez de code y entra', async () => {
    let verified = false
    const api = fakeApi({
      'GET /me': () => (verified ? [200, meBody()] : [401]),
      'POST /auth/session': [200, { mfa_required: true }],
      'POST /auth/session/mfa': () => {
        verified = true

        return [200, { mfa_required: false }]
      },
      'GET /tenants': [200, emptyPage],
      'GET /modules': [200, { data: [] }],
    })
    const { router, body } = await mountApp('/entrar')

    await toCodeStep(body)
    await body.get('[data-testid="second-factor-toggle"]').trigger('click')
    await fill(body, { 'login-code': ' ABCDE12345 ' })
    await body.get('form').trigger('submit')
    await flushPromises()

    expect(api.of('POST /auth/session/mfa')[0]!.body).toEqual({ recovery_code: 'ABCDE12345' })
    expect(router.currentRoute.value.name).toBe('tenants')
  })

  it('un 401 dice que el código de respaldo no vale o ya se usó', async () => {
    fakeApi({
      'GET /me': [401],
      'POST /auth/session': [200, { mfa_required: true }],
      'POST /auth/session/mfa': [401],
    })
    const { body } = await mountApp('/entrar')

    await toCodeStep(body)
    await body.get('[data-testid="second-factor-toggle"]').trigger('click')
    await fill(body, { 'login-code': 'ABCDE12345' })
    await body.get('form').trigger('submit')
    await flushPromises()

    expect(body.get('[role="alert"]').text()).toContain('ya se ha utilizado')
  })
})

describe('CA-BOUI-006 y CA-BOUI-009 · alta del segundo factor (REQ-BO-007, RN-BO-05)', () => {
  it('solo deja ver P-04, muestra los códigos una vez, no guarda nada y entra', async () => {
    let enrolled = false

    fakeApi({
      'GET /me': () => [200, meBody({ mfa_enrolled: enrolled })],
      'POST /mfa/factors': [
        201,
        { public_id: '01F', otpauth_uri: 'otpauth://totp/x?secret=ABCDEFGH&issuer=y' },
      ],
      'POST /mfa/factors/01F/confirm': () => {
        enrolled = true

        return [200, { recovery_codes: ['CODIGO0001', 'CODIGO0002'] }]
      },
      'GET /tenants': [200, emptyPage],
      'GET /modules': [200, { data: [] }],
    })
    const { router, body } = await mountApp('/centros')

    expect(router.currentRoute.value.name).toBe('enrol')
    expect(body.find('nav').exists()).toBe(false)
    expect(body.get('[data-testid="totp-secret"]').text()).toBe('ABCDEFGH')
    expect(body.get('svg[role="img"] path').attributes('d')).toContain('M')

    await fill(body, { 'enrol-code': '123456' })
    await body.get('form').trigger('submit')
    await flushPromises()

    expect(body.findAll('[data-testid="recovery-code"]').map((li) => li.text())).toEqual([
      'CODIGO0001',
      'CODIGO0002',
    ])
    // vue-router guarda `vue-router:scroll` en sessionStorage; nada de secretos ni códigos.
    expect(JSON.stringify([localStorage, sessionStorage])).not.toMatch(/CODIGO|ABCDEFGH|token/i)

    await body.get('section button').trigger('click')
    await flushPromises()

    expect(router.currentRoute.value.name).toBe('tenants')
    expect(body.text()).not.toContain('CODIGO0001')
  })
})

describe('CA-BOUI-007 · cierre y caducidad de la sesión (REQ-BO-007, RN-BO-09)', () => {
  it('cerrar sesión lleva a P-02', async () => {
    const api = fakeApi({
      'GET /me': [200, meBody()],
      'GET /tenants': [200, emptyPage],
      'GET /modules': [200, { data: [] }],
      'DELETE /auth/session': [204],
    })
    const { router, body } = await mountApp('/centros')

    await body.get('header button').trigger('click')
    await flushPromises()

    expect(api.of('DELETE /auth/session')).toHaveLength(1)
    expect(router.currentRoute.value.name).toBe('login')
    expect(body.find('header').exists()).toBe(false)
  })

  it('con la sesión caducada, la siguiente navegación lleva a P-02', async () => {
    let alive = true

    fakeApi({
      'GET /me': () => (alive ? [200, meBody()] : [401]),
      'GET /tenants': [200, emptyPage],
      'GET /modules': [200, { data: [] }],
    })
    const { router } = await mountApp('/centros')

    alive = false
    await router.push('/centros/nuevo')

    expect(router.currentRoute.value.name).toBe('login')
    expect(router.currentRoute.value.query.redirect).toBe('/centros/nuevo')
  })

  it('un 401 de una petición lleva a P-02 con aviso', async () => {
    fakeApi({
      'GET /me': [200, meBody()],
      'GET /tenants': [401],
      'GET /modules': [200, { data: [] }],
    })
    const { router, body } = await mountApp('/centros')

    expect(router.currentRoute.value.name).toBe('login')
    expect(body.get('[role="status"]').text()).toContain('caducado')
  })
})
