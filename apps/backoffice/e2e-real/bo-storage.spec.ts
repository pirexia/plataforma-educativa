/** `REQ-BO-007`, `CA-BOUI-009`: nada secreto queda en el almacenamiento del navegador ni al alcance de un guion. */
import {
  account,
  confirmIdentity,
  expect,
  fillCredentials,
  fillTenantForm,
  test,
  uniqueSlug,
} from './support/fixtures'
import { nextCode } from './support/totp'

test('CA-BOUI-009 (REQ-BO-007): tras alta de factor, reautenticación y alta de centro no quedan secretos en el navegador', async ({
  page,
  context,
}) => {
  const who = { ...account('sinFactorStorage') }

  await page.goto('/entrar')
  await fillCredentials(page, who)

  who.totp_secret = (await page.getByTestId('totp-secret').innerText()).trim()
  await page.locator('#enrol-code').fill(await nextCode(who.totp_secret))
  await page.getByRole('button', { name: 'Confirmar' }).click()
  await expect(page.getByTestId('recovery-code').first()).toBeVisible()

  const recoveryCodes = (await page.getByTestId('recovery-code').allInnerTexts()).map((code) =>
    code.trim(),
  )

  await page.getByRole('button', { name: 'He guardado los códigos' }).click()
  await expect(page).toHaveURL(/\/centros/)

  // `sinFactorStorage` es superadministrador: puede dar de alta y por tanto reautenticar.
  await page.goto('/centros/nuevo')
  const slug = uniqueSlug()

  await fillTenantForm(page, { name: `Centro Ficticio ${slug}`, slug })
  await page.locator('#tenant-submit').click()
  await confirmIdentity(page, who)
  await expect(page.getByTestId('tenant-created')).toBeVisible()

  const stored = await page.evaluate(async () => ({
    local: JSON.stringify({ ...localStorage }),
    session: JSON.stringify({ ...sessionStorage }),
    databases: (await indexedDB.databases()).map((database) => database.name),
    cookie: document.cookie,
    url: location.href,
    title: document.title,
  }))

  const everything = `${stored.local}\n${stored.session}`
  const secrets = [who.password, who.totp_secret, who.email, ...recoveryCodes]

  for (const secret of secrets) {
    expect(everything).not.toContain(secret)
    expect(stored.cookie).not.toContain(secret)
  }

  expect(everything).not.toMatch(/XSRF|backoffice-session|recovery|totp|password/i)
  expect(stored.databases).toEqual([])

  const session = (await context.cookies()).find(
    (cookie) => cookie.name === 'pge-backoffice-session',
  )!

  expect(session.httpOnly).toBe(true)
  expect(session.sameSite).not.toBe('None')
  expect(stored.cookie).not.toContain(session.name)
  expect(stored.cookie).not.toContain(session.value)
})
