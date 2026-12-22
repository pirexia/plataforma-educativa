/** `REQ-BO-007`: `CA-BOUI-010`, la interfaz oculta lo que `soporte` no puede y el servidor lo deniega igualmente. */
import { account, api, expect, signIn, test, uniqueSlug } from './support/fixtures'

test('CA-BOUI-010 (REQ-BO-007): soporte no ve el alta, la URL lleva a «sin acceso» y la API responde 403', async ({
  page,
}) => {
  await signIn(page, account('soporte'))

  const nav = page.getByRole('navigation', { name: 'Navegación principal' })

  await expect(nav.getByRole('link', { name: 'Centros' })).toBeVisible()
  await expect(nav.getByRole('link', { name: 'Alta de centro' })).toHaveCount(0)
  await expect(page.getByRole('button', { name: 'Alta de centro' })).toHaveCount(0)

  await page.goto('/centros/nuevo')
  await expect(page).toHaveURL(/\/sin-acceso/)
  await expect(page.locator('#tenant-submit')).toHaveCount(0)

  const slug = uniqueSlug()
  const reply = await api(
    page,
    'POST',
    '/tenants',
    { name: `Centro Ficticio ${slug}`, slug, reason: 'E2E' },
    { 'Idempotency-Key': '01J' + 'A'.repeat(23) },
  )

  expect(reply.status).toBe(403)
  expect(reply.body?.type).not.toBe('urn:pge:error:reauthentication-required')
})
