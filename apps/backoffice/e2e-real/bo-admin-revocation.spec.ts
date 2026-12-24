/**
 * `REQ-BO-007`: revocar de verdad las sesiones de un administrador y poder actuar sobre otro superadministrador (#969, #970,
 * #972). El afectado tiene la sesión viva en su propio navegador; quien actúa usa la API real desde el suyo (cookie y CSRF),
 * porque la SPA todavía no tiene pantalla de administradores. Las cuentas `revoca*` son solo de este fichero.
 */
import type { Browser, Page } from '@playwright/test'

import {
  account,
  api,
  expect,
  fillCredentials,
  signIn,
  test,
  type Account,
} from './support/fixtures'
import { nextCode } from './support/totp'

async function newWindow(browser: Browser): Promise<Page> {
  return (await browser.newContext()).newPage()
}

/** Entra como quien actúa y deja la reautenticación reciente (`RN-BO-08`). */
async function signInAsActor(page: Page): Promise<void> {
  const who = account('revocaActor')

  await signIn(page, who)

  const reply = await api(page, 'POST', '/auth/reauthenticate', {
    password: who.password,
    code: await nextCode(who.totp_secret!),
  })

  expect(reply.status).toBe(204)
}

async function publicId(page: Page, who: Account): Promise<string> {
  const { status, body } = await api(page, 'GET', `/admins?q=${encodeURIComponent(who.email)}`)

  expect(status).toBe(200)

  return (body as { data: { public_id: string; email: string }[] }).data.find(
    (admin) => admin.email === who.email,
  )!.public_id
}

/** La sesión del afectado ya no vale: ni la API ni la pantalla que tenía abierta. */
async function expectSignedOut(page: Page): Promise<void> {
  expect((await api(page, 'GET', '/me')).status).toBe(401)
  await page.goto('/centros')
  await expect(page).toHaveURL(/\/entrar/)
  await expect(page.getByRole('navigation', { name: 'Navegación principal' })).toHaveCount(0)
}

test('REQ-BO-007 (#969): suspender a un administrador cierra la sesión que tiene abierta en su navegador', async ({
  page,
  browser,
}) => {
  const target = await newWindow(browser)
  const who = account('revocaSoporte')

  await signIn(target, who)
  await signInAsActor(page)

  const reply = await api(page, 'POST', `/admins/${await publicId(page, who)}/status`, {
    status: 'suspendido',
    reason: 'Revocación sintética de E2E',
  })

  expect(reply.status).toBe(200)
  await expectSignedOut(target)
  await target.context().close()
})

test('REQ-BO-007 (#969): restablecer el segundo factor de un administrador cierra su sesión abierta', async ({
  page,
  browser,
}) => {
  const target = await newWindow(browser)
  const who = account('revocaMfa')

  await signIn(target, who)
  await signInAsActor(page)

  const reply = await api(page, 'DELETE', `/admins/${await publicId(page, who)}/mfa`)

  expect(reply.status).toBe(204)
  await expectSignedOut(target)
  await target.context().close()
})

test('REQ-BO-007 (#970, RN-BO-11): un superadministrador suspende, degrada y elimina a otro', async ({
  page,
}) => {
  await signInAsActor(page)

  const suspended = await publicId(page, account('revocaSuper'))
  const removed = await publicId(page, account('revocaBaja'))
  const setStatus = (status: string) =>
    api(page, 'POST', `/admins/${suspended}/status`, { status, reason: 'Sintético de E2E' })

  expect((await setStatus('suspendido')).status).toBe(200)
  // Reactivado, vuelve a contar como superadministrador y la degradación pasa por la misma guarda.
  expect((await setStatus('activo')).status).toBe(200)

  const degraded = await api(page, 'PUT', `/admins/${suspended}/roles`, {
    roles: ['soporte'],
    reason: 'Sintético de E2E',
  })

  expect(degraded.status).toBe(200)
  expect((degraded.body as { roles: string[] }).roles).toEqual(['soporte'])

  const deleted = await api(page, 'DELETE', `/admins/${removed}`, { reason: 'Sintético de E2E' })

  expect(deleted.status).toBe(204)
  expect((await api(page, 'GET', `/admins/${removed}`)).status).toBe(404)
})

test('REQ-BO-007 (#972): la sesión del primer alta del segundo factor cambia de cookie y se puede revocar', async ({
  page,
  browser,
  playwright,
  baseURL,
}) => {
  const target = await newWindow(browser)
  const who = account('revocaAlta')

  await target.goto('/entrar')
  await fillCredentials(target, who)

  const secretText = target.getByTestId('totp-secret')

  await expect(secretText).toBeVisible()

  const beforeEnrolment = await target.context().cookies()

  await target.locator('#enrol-code').fill(await nextCode((await secretText.innerText()).trim()))
  await target.getByRole('button', { name: 'Confirmar' }).click()
  await target.getByRole('button', { name: 'He guardado los códigos' }).click()
  await expect(target).toHaveURL(/\/centros/)

  // La cookie anterior al alta no hereda el acceso completo. Control positivo: con las de después, la misma petición sí entra.
  const statusWith = async (cookies: typeof beforeEnrolment): Promise<number> => {
    const context = await playwright.request.newContext({
      baseURL,
      extraHTTPHeaders: {
        Accept: 'application/json',
        Cookie: cookies.map((cookie) => `${cookie.name}=${cookie.value}`).join('; '),
      },
    })
    const status = (await context.get('/api/platform/v1/me')).status()

    await context.dispose()

    return status
  }

  expect(await statusWith(await target.context().cookies())).toBe(200)
  expect(await statusWith(beforeEnrolment)).toBe(401)

  await signInAsActor(page)

  const reply = await api(page, 'DELETE', `/admins/${await publicId(page, who)}/mfa`)

  expect(reply.status).toBe(204)
  await expectSignedOut(target)
  await target.context().close()
})
