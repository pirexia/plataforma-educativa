/** `REQ-BO-007`: acceso con segundo factor y cierre de sesión (`CA-BOUI-005`, `CA-BOUI-007`). */
import { account, api, expect, fillCredentials, signIn, test, uniqueSlug } from './support/fixtures'
import { nextCode } from './support/totp'

test('CA-BOUI-005 (REQ-BO-007): sin el segundo factor no se alcanza ninguna pantalla y el error no delata la cuenta', async ({
  page,
}) => {
  const who = account('superadmin')

  await page.goto('/centros')
  await expect(page).toHaveURL(/\/entrar/)

  const alert = page.getByRole('alert')

  await fillCredentials(page, { ...who, password: 'contraseña-equivocada' })
  await expect(alert).toBeVisible()
  const wrongPassword = await alert.innerText()

  await page.goto('/entrar')
  await fillCredentials(page, {
    ...who,
    email: `${uniqueSlug('nadie')}@example.com`,
    password: 'contraseña-equivocada',
  })
  await expect(alert).toBeVisible()
  expect(await alert.innerText()).toBe(wrongPassword)

  await page.goto('/entrar')
  await fillCredentials(page, who)
  await expect(page.locator('#login-code')).toBeVisible()
  // Contraseña correcta y segundo factor pendiente: ni navegación ni inventario, tampoco forzando la URL.
  await expect(page.getByRole('navigation', { name: 'Navegación principal' })).toHaveCount(0)
  await page.goto('/centros')
  await expect(page).toHaveURL(/\/entrar/)
  expect((await api(page, 'GET', '/tenants')).status).not.toBe(200)

  await fillCredentials(page, who)
  await page.locator('#login-code').fill(await nextCode(who.totp_secret!))
  await page.getByRole('button', { name: 'Verificar' }).click()
  await expect(page).toHaveURL(/\/centros/)
  await expect(page.getByRole('navigation', { name: 'Navegación principal' })).toBeVisible()
})

test('CA-BOUI-007 (REQ-BO-007): al cerrar sesión o perderla se vuelve al acceso y la cookie deja de valer', async ({
  page,
  context,
  playwright,
  baseURL,
}) => {
  const who = account('operaciones')

  await signIn(page, who)

  const oldCookies = await context.cookies()

  await page.getByRole('button', { name: 'Cerrar sesión' }).click()
  await expect(page).toHaveURL(/\/entrar/)
  await page.goto('/centros')
  await expect(page).toHaveURL(/\/entrar/)

  const stale = await playwright.request.newContext({
    baseURL,
    extraHTTPHeaders: {
      Accept: 'application/json',
      Cookie: oldCookies.map((cookie) => `${cookie.name}=${cookie.value}`).join('; '),
    },
  })

  expect((await stale.get('/api/platform/v1/me')).status()).toBe(401)
  await stale.dispose()

  // Sesión perdida (caducada) sin cerrar: la siguiente navegación lleva al acceso.
  await signIn(page, who)
  // Se sale de la SPA antes de borrar la cookie: una respuesta que llegue tarde (p. ej. la del inventario) la volvería a
  // fijar. `waitForLoadState('networkidle')` no sirve: si el estado ya se alcanzó en este documento, no espera (#950, #960).
  await page.goto('about:blank')
  await context.clearCookies()
  await page.goto('/centros')
  await expect(page).toHaveURL(/\/entrar/)
})
