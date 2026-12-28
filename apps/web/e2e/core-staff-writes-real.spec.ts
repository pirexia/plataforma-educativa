/* eslint-disable @typescript-eslint/no-explicit-any -- cuerpos JSON de la API real, sin tipar a propósito (mismo criterio que fixtures/realSession.ts). */
import { test, expect } from '@playwright/test'
import { RealSession } from './fixtures/realSession'
import { mailLogMark, waitForMailLink } from './fixtures/mailLog'
import { browserState, pageAs, closeAll } from './fixtures/alumReal'

/**
 * `docs/proceso/e2e-real-ci.md §9.4`, bloque `-d4` (E2E-CI-d4, tramo 1; matriz `§4.2`): `CA-E2ECI-37`, escrituras de cuenta, de
 * usuarios y de ajustes del centro, cada una completada por la interfaz con al menos un error de validación del servidor mostrado en
 * el formulario y el resultado confirmado con una lectura HTTP real.
 *
 * - A-08 (`REQ-AUTH-005`): sesiones propias en `/cuenta/sesiones`. Sin formulario: no hay validación que mostrar (`CA-E2ECI-37` no
 *   aplica, `§9.10`); se cierra una sesión y luego «las demás» desde la pantalla y `GET /auth/sessions` lo confirma.
 * - C-13 (`REQ-CORE`, `RN-CORE-88`): perfil propio `/cuenta/perfil` (`PATCH /me`): un correo de contacto mal formado muestra el error
 *   del servidor y, corregido, se guarda (`GET /me`).
 * - A-07 (`REQ-AUTH`): cambio de contraseña propia `/cuenta/contrasena` (`POST /auth/password-changes`): contraseña actual errónea y
 *   confirmación distinta se rechazan; con la correcta, se entra con la nueva y la antigua da `401`.
 * - C-03a (`REQ-CORE`): edición de un usuario por el administrador `/administracion/usuarios/:id/editar` (`PATCH /users/{id}`): un
 *   correo de acceso mal formado muestra el error y, corregido, los datos se guardan (`GET /users/{id}`).
 * - C-10 (`REQ-CORE`, `RN-CORE-79`): ajustes del centro `/administracion/centro` (`PATCH /tenant/settings`): un código de país
 *   inválido muestra el error del servidor y, corregido, se guarda (`GET /tenant/settings`); el valor original se restaura siempre.
 *
 * Datos: un único usuario desechable (alta con invitación por API y canje por HTTP, como `CA-E2ECI-35`) que se borra al terminar:
 * ni el administrador del centro, ni Daniel, ni Marta, ni `e2e-mfa` se modifican. Presupuesto de accesos (10 por minuto y centro desde
 * una IP): solo 5 en todo el fichero (administrador, sesión del usuario, contraseña antigua, contraseña nueva y la tercera sesión de A-08, #333).
 *
 * Solo con `E2E_REAL_API=1`: `npm run test:e2e:real` (suite `core`, apps/web/scripts/e2e-real-api.sh).
 */
const BASE_URL = process.env.E2E_BASE_URL ?? 'http://demo.plataforma.test:5173'
const SLUG = process.env.E2E_TENANT_SLUG ?? 'demo'
const ADMIN_EMAIL = process.env.E2E_ADMIN_EMAIL ?? ''
const ADMIN_PASSWORD = process.env.E2E_ADMIN_PASSWORD ?? ''
const STRONG_PASSWORD = (label: string): string => `Cl@ve-E2E-${label}-${Date.now()}-Segura9!`

test.describe('CA-E2ECI-37 (REQ-AUTH, REQ-CORE): cuenta propia, usuarios y ajustes del centro contra la API real', () => {
  test.skip(
    process.env.E2E_REAL_API !== '1',
    'Necesita la API real y un centro de pruebas: ejecútalo con `npm run test:e2e:real` (apps/web/scripts/e2e-real-api.sh).',
  )

  test.use({ baseURL: BASE_URL })

  let admin: RealSession
  let adminState: Awaited<ReturnType<typeof browserState>>
  let userId = ''
  let userEmail = ''
  let userPassword = ''
  let ownSession: RealSession | null = null
  let otherSession: RealSession | null = null

  // Presupuesto de accesos: el siguiente fichero de `core` (`curso-academic-years`) no reintenta un `429` (10 por minuto y centro desde
  // una IP), así que el fichero entero hace solo 5 accesos: el del administrador, una sesión del usuario compartida por los tests de
  // pantalla, el intento con la contraseña antigua, una segunda sesión (la de la contraseña nueva, que A-08 reutiliza) y la tercera de A-08.
  async function userSession(): Promise<RealSession> {
    ownSession ??= await RealSession.login(SLUG, userEmail, userPassword)

    return ownSession
  }

  async function secondSession(): Promise<RealSession> {
    otherSession ??= await RealSession.login(SLUG, userEmail, userPassword)

    return otherSession
  }

  test.beforeAll(async () => {
    admin = await RealSession.login(SLUG, ADMIN_EMAIL, ADMIN_PASSWORD)
    adminState = await browserState(admin)

    // Usuario desechable: alta con invitación, el enlace del correo (mailer `log`) y el canje por HTTP.
    userEmail = `e2e-cuenta-${Date.now()}@example.com`
    userPassword = STRONG_PASSWORD('cuenta')
    const mark = await mailLogMark()
    const user = await admin.json('POST', 'users', 201, {
      email: userEmail,
      person: { given_name: 'FicticioCuenta', family_name_1: 'Escrituras' },
      send_invitation: true,
    })

    userId = user.public_id as string

    const link = await waitForMailLink(mark, userEmail, 'activar')
    await RealSession.redeemInvitation(SLUG, link.split('/').pop() as string, userPassword)
  })

  test.afterAll(async () => {
    try {
      if (userId !== '') {
        await admin.send('DELETE', `users/${userId}`)
      }
    } finally {
      await closeAll()
      await ownSession?.dispose()
      await otherSession?.dispose()
      await admin.dispose()
    }
  })

  test('CA-E2ECI-37 (C-13): perfil propio: un correo de contacto mal formado muestra el error del servidor y, corregido, se guarda (GET /me)', async ({
    browser,
  }) => {
    const session = await userSession()
    const page = await pageAs(browser, await browserState(session))

    await page.goto('/cuenta/perfil')
    await expect(page.getByRole('heading', { name: 'Mi perfil' })).toBeVisible()

    await page.getByLabel('Correo de contacto').fill('esto-no-es-un-correo')
    await page.getByRole('button', { name: 'Guardar perfil' }).click()
    await expect(page.locator('#profile-contact_email-error')).not.toBeEmpty()
    await expect(page.getByLabel('Correo de contacto')).toHaveAttribute('aria-invalid', 'true')
    expect((await session.json('GET', 'me', 200)).person.contact_email).toBeNull()

    await page.getByLabel('Correo de contacto').fill('contacto-cuenta@example.com')
    await page.getByLabel('Teléfono de contacto').fill('+34 600 000 111')
    await page.getByRole('button', { name: 'Guardar perfil' }).click()
    await expect(page.getByRole('status')).toContainText('Perfil guardado.')

    const me = await session.json('GET', 'me', 200)

    expect(me.person.contact_email).toBe('contacto-cuenta@example.com')
    expect(me.person.contact_phone).toBe('+34 600 000 111')
  })

  test('CA-E2ECI-37 (A-07): cambio de contraseña propia: actual errónea y confirmación distinta se rechazan; con la nueva se entra y la antigua da 401', async ({
    browser,
  }) => {
    const session = await userSession()
    const newPassword = STRONG_PASSWORD('nueva')
    const page = await pageAs(browser, await browserState(session))
    const submit = page.getByRole('button', { name: 'Guardar contraseña nueva' })

    await page.goto('/cuenta/contrasena')
    await expect(page.getByRole('heading', { name: 'Cambiar contraseña' })).toBeVisible()

    // 1. Contraseña actual errónea: el servidor la rechaza (422) y la pantalla lo muestra bajo el campo.
    await page.getByLabel('Contraseña actual').fill('Clave-actual-equivocada-1!')
    await page.getByLabel('Contraseña nueva', { exact: true }).fill(newPassword)
    await page.getByLabel('Confirma la contraseña nueva').fill(newPassword)
    await submit.click()
    await expect(page.getByRole('alert').filter({ hasText: /\S/ })).toHaveCount(1)
    await expect(page.getByRole('status')).toHaveCount(0)

    // 2. Confirmación distinta: el servidor la rechaza.
    await page.getByLabel('Contraseña actual').fill(userPassword)
    await page.getByLabel('Confirma la contraseña nueva').fill(`${newPassword}-distinta`)
    await submit.click()
    await expect(page.getByRole('alert').filter({ hasText: /\S/ })).toHaveCount(1)
    await expect(page.getByRole('status')).toHaveCount(0)

    // 3. Datos correctos: se guarda.
    await page.getByLabel('Contraseña actual').fill(userPassword)
    await page.getByLabel('Confirma la contraseña nueva').fill(newPassword)
    await submit.click()
    await expect(page.getByRole('status')).toContainText('Tu contraseña se ha actualizado.')

    // Lectura HTTP real: la contraseña antigua ya no entra y la nueva sí (esa segunda sesión la reutiliza A-08).
    expect(await RealSession.loginStatus(SLUG, userEmail, userPassword)).toBe(401)

    userPassword = newPassword
    expect((await (await secondSession()).json('GET', 'me', 200)).email).toBe(userEmail)
  })

  test('CA-E2ECI-37 (A-08, #333, REQ-AUTH-005): sesiones propias: dos cierres solapados, luego las demás y la propia desde la pantalla', async ({
    browser,
  }) => {
    // Dos sesiones del usuario: la del navegador (s1) y otra por HTTP (s2).
    const s1 = await userSession()
    const s2 = await secondSession()
    const s3 = await RealSession.login(SLUG, userEmail, userPassword)
    const page = await pageAs(browser, await browserState(s1))
    const sessions = async (): Promise<Array<Record<string, any>>> =>
      (await s1.json('GET', 'auth/sessions', 200)).data

    expect(await sessions()).toHaveLength(3)

    await page.goto('/cuenta/sesiones')
    await expect(page.getByRole('heading', { name: 'Mis sesiones activas' })).toBeVisible()
    await expect(page.getByText('Esta sesión')).toHaveCount(1)

    // #333: se retienen las peticiones de cierre (sin tocar la respuesta) para que dos revocaciones estén en curso a la vez.
    const held: Array<() => Promise<void>> = []

    await page.route('**/api/v1/auth/sessions/*', async (route) => {
      if (route.request().method() !== 'DELETE') {
        return route.fallback()
      }

      await new Promise<void>((resolve) => held.push(async () => resolve()))
      await route.continue()
    })

    const others = page
      .getByRole('row')
      .filter({ has: page.getByRole('button', { name: /^Cerrar sesión de / }) })
      .filter({ hasNotText: 'Esta sesión' })
    const revokeButton = (index: number) =>
      others.nth(index).getByRole('button', { name: /^Cerrar sesión de / })

    await expect(others).toHaveCount(2)

    for (const index of [0, 1]) {
      await revokeButton(index).click()
      await page
        .getByRole('alertdialog')
        .getByRole('button', { name: /^Cerrar sesión de / })
        .click()
      await expect.poll(() => held.length).toBe(index + 1)
    }

    // Empezar la segunda no reactiva la primera...
    await expect(revokeButton(0)).toBeDisabled()
    await expect(revokeButton(1)).toBeDisabled()

    // ...y terminar la segunda (204 real) tampoco.
    await held[1]!()
    await expect(others).toHaveCount(1)
    await expect(revokeButton(0)).toBeDisabled()
    // #330 (WCAG 2.4.3): la fila con el foco ha desaparecido; el foco vuelve a la tabla, no a `body`.
    await expect
      .poll(() => page.evaluate(() => document.activeElement?.getAttribute('data-slot') ?? null))
      .toBe('data-table')

    // La primera no llega a enviarse: se recarga y esa sesión sigue abierta para «cerrar las demás».
    await page.reload()
    await page.unroute('**/api/v1/auth/sessions/*')
    await expect(page.getByRole('heading', { name: 'Mis sesiones activas' })).toBeVisible()
    expect(await sessions()).toHaveLength(2)

    // Cierra todas las demás: queda solo la del navegador y la otra ya no autentica.
    await page.getByRole('button', { name: 'Cerrar todas las demás sesiones' }).click()
    await page
      .getByRole('alertdialog')
      .getByRole('button', { name: 'Cerrar todas las demás sesiones' })
      .click()
    await expect(page.getByRole('status')).toContainText('Se han cerrado las demás sesiones.')

    const afterOthers = await sessions()

    expect(afterOthers).toHaveLength(1)
    expect(afterOthers[0].current).toBe(true)
    expect((await s2.send('GET', 'me')).status()).toBe(401)
    expect((await s3.send('GET', 'me')).status()).toBe(401)
    await s3.dispose()

    // Cierra la propia: la pantalla vuelve al acceso y la cookie del navegador ya no autentica.
    await page.getByRole('button', { name: /^Cerrar sesión de / }).click()
    await page
      .getByRole('alertdialog')
      .getByRole('button', { name: /^Cerrar sesión de / })
      .click()
    await expect(page).toHaveURL(/\/entrar/)
    expect((await s1.send('GET', 'me')).status()).toBe(401)
  })

  test('CA-E2ECI-37 (C-03a): el administrador edita a un usuario: un correo de acceso mal formado muestra el error y, corregido, se guarda (GET /users/{id})', async ({
    browser,
  }) => {
    const page = await pageAs(browser, adminState)
    const before = await admin.json('GET', `users/${userId}`, 200)

    await page.goto(`/administracion/usuarios/${userId}/editar`)
    await expect(page.getByRole('heading', { name: 'Editar usuario' })).toBeVisible()

    await page.getByLabel(/Correo de acceso/).fill('correo-mal-formado')
    await page.getByRole('button', { name: 'Guardar' }).click()
    await expect(
      page.getByRole('alert').filter({ hasText: 'Revisa los campos indicados:' }),
    ).toBeVisible()
    await expect(page.locator('#user-form-email-error')).not.toBeEmpty()
    expect((await admin.json('GET', `users/${userId}`, 200)).email).toBe(before.email)

    await page.getByLabel(/Correo de acceso/).fill(before.email as string)
    await page.getByLabel(/^Nombre/).fill('FicticioEditado')
    await page.getByLabel('Teléfono de contacto').fill('+34 600 222 333')
    await page.getByRole('button', { name: 'Guardar' }).click()
    await expect(page).toHaveURL(new RegExp(`/administracion/usuarios/${userId}$`))
    await expect(page.getByText('Cambios guardados.')).toBeVisible()
    await expect(page.getByText(/FicticioEditado/).first()).toBeVisible()

    const after = await admin.json('GET', `users/${userId}`, 200)

    expect(after.email).toBe(before.email)
    expect(after.person.given_name).toBe('FicticioEditado')
    expect(after.person.contact_phone).toBe('+34 600 222 333')
  })

  test('CA-E2ECI-37 (C-10): ajustes del centro: un código de país inválido muestra el error del servidor y, corregido, se guarda (GET /tenant/settings); se restaura', async ({
    browser,
  }) => {
    const original = (await admin.json('GET', 'tenant/settings', 200)).fiscal as Record<string, any>

    try {
      const page = await pageAs(browser, adminState)

      await page.goto('/administracion/centro')
      await expect(page.getByRole('heading', { name: 'Configuración del centro' })).toBeVisible()

      // «e1» cabe en el campo (2 caracteres) pero no es un código de país: el servidor lo rechaza.
      await page.locator('#settings-fiscal-city').fill('Municipio Ficticio E2E')
      await page.locator('#settings-fiscal-country_code').fill('e1')
      await page.getByRole('button', { name: 'Guardar datos fiscales' }).click()
      await expect(page.locator('#settings-fiscal-country_code-error')).not.toBeEmpty()
      expect((await admin.json('GET', 'tenant/settings', 200)).fiscal.city).toBe(original.city)

      await page.locator('#settings-fiscal-country_code').fill('ES')
      await page.getByRole('button', { name: 'Guardar datos fiscales' }).click()
      await expect(
        page.getByRole('status').filter({ hasText: 'Datos fiscales guardados.' }),
      ).toBeVisible()

      const saved = (await admin.json('GET', 'tenant/settings', 200)).fiscal

      expect(saved.city).toBe('Municipio Ficticio E2E')
      expect(saved.country_code).toBe('ES')
    } finally {
      await admin.json('PATCH', 'tenant/settings', 200, {
        fiscal: { city: original.city ?? null, country_code: original.country_code ?? null },
      })
    }

    const restored = (await admin.json('GET', 'tenant/settings', 200)).fiscal

    expect(restored.city).toBe(original.city)
    expect(restored.country_code).toBe(original.country_code)
  })
})
