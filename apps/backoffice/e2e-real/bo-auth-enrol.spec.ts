/** `REQ-BO-007`: canje de la invitación (`CA-BOUI-004`) y alta obligatoria del segundo factor (`CA-BOUI-006`, `RN-BO-05`). */
import { account, api, expect, fillCredentials, seed, test } from './support/fixtures'
import { nextCode } from './support/totp'

const GONE = 'El enlace ya no es válido. Pida una invitación nueva.'

test('CA-BOUI-004 (REQ-BO-007): el canje fija la contraseña sin abrir sesión y el enlace no vale dos veces', async ({
  page,
}) => {
  const { path, email } = seed().invitation
  const password = 'E2e-Contraseña-nueva-2026!'
  const activate = async () => {
    await page.locator('#activate-password').fill(password)
    await page.locator('#activate-confirmation').fill(password)
    await page.getByRole('button', { name: 'Activar la cuenta' }).click()
  }

  await page.goto(path)
  await activate()
  await expect(page).toHaveURL(/\/entrar/)
  await expect(page.getByRole('status')).toContainText('Cuenta activada')
  expect((await api(page, 'GET', '/me')).status).toBe(401)

  // La contraseña elegida es la que vale: pide el alta del segundo factor, sin más.
  await fillCredentials(page, { email, password, totp_secret: null })
  await expect(page).toHaveURL(/\/segundo-factor/)

  await page.context().clearCookies()
  await page.goto(path)
  await activate()
  await expect(page.getByRole('alert')).toHaveText(GONE)

  await page.goto('/activar/' + '0'.repeat(64))
  await activate()
  await expect(page.getByRole('alert')).toHaveText(GONE)
})

test('CA-BOUI-006 (REQ-BO-007): sin factor confirmado solo existe el alta; los códigos de respaldo se ven una vez', async ({
  page,
}) => {
  const who = account('sinFactor')

  await page.goto('/entrar')
  await fillCredentials(page, who)
  await expect(page).toHaveURL(/\/segundo-factor/)

  const secretText = page.getByTestId('totp-secret')

  await expect(secretText).toBeVisible()
  await page.goto('/centros')
  await expect(page).toHaveURL(/\/segundo-factor/)
  await expect(page.getByRole('navigation', { name: 'Navegación principal' })).toHaveCount(0)

  const secret = (await secretText.innerText()).trim()

  await page.locator('#enrol-code').fill(await nextCode(secret))
  await page.getByRole('button', { name: 'Confirmar' }).click()
  await expect(page.getByTestId('recovery-code').first()).toBeVisible()
  await page.getByRole('button', { name: 'He guardado los códigos' }).click()

  await expect(page).toHaveURL(/\/centros/)
  await expect(page.getByRole('heading', { level: 1, name: 'Centros' })).toBeVisible()
  await page.goto('/segundo-factor')
  await expect(page).toHaveURL(/\/centros/)
  await expect(page.getByTestId('recovery-code')).toHaveCount(0)
})
