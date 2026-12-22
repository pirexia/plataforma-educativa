/**
 * `REQ-BO-007` (`RN-BO-08`) y `REQ-BO-001`: reautenticación (`CA-BOUI-008`) y alta de centro con la misma `Idempotency-Key` en el
 * reintento, también tras un corte de red (`CA-BOUI-012`). El alta llega a `completado` con el worker en marcha.
 */
import {
  account,
  api,
  confirmIdentity,
  expect,
  fillTenantForm,
  signIn,
  test,
  uniqueSlug,
} from './support/fixtures'

interface TenantRow {
  public_id: string
  slug: string
}

const rowsFor = async (page: Parameters<typeof api>[0], slug: string): Promise<TenantRow[]> =>
  ((await api(page, 'GET', `/tenants?q=${slug}`)).body as { data: TenantRow[] }).data.filter(
    (tenant) => tenant.slug === slug,
  )

test('CA-BOUI-008 (REQ-BO-007): la operación sensible pide reautenticar, cancelar no la ejecuta y se ejecuta una sola vez', async ({
  page,
}) => {
  const who = account('superadmin')
  const slug = uniqueSlug()

  await signIn(page, who)
  await page.goto('/centros/nuevo')
  await fillTenantForm(page, { name: `Centro Ficticio ${slug}`, slug })

  await page.locator('#tenant-submit').click()
  await expect(page.getByTestId('reauth-dialog')).toBeVisible()
  await page.getByTestId('reauth-dialog').getByRole('button', { name: 'Cancelar' }).click()
  await expect(page.getByRole('alert')).toContainText('No se ha creado el centro')
  expect(await rowsFor(page, slug)).toHaveLength(0)

  await page.locator('#tenant-submit').click()
  await confirmIdentity(page, who)
  await expect(page.getByTestId('tenant-created')).toBeVisible()

  const rows = await rowsFor(page, slug)

  expect(rows).toHaveLength(1)

  const log = (await api(page, 'GET', `/tenants/${rows[0]!.public_id}/admin-action-logs`)).body as {
    data: { action: string }[]
  }
  const creations = log.data.filter((entry) => entry.action === 'tenant.creado')

  expect(creations, JSON.stringify(log.data.map((entry) => entry.action))).toHaveLength(1)
})

test('CA-BOUI-012 (REQ-BO-001): reintento tras reautenticar y tras un corte de red sin crear dos centros', async ({
  page,
}) => {
  const who = account('superadmin2')
  const slug = uniqueSlug()
  const name = `Centro Ficticio ${slug}`
  const keys: string[] = []

  await signIn(page, who)
  await page.goto('/centros/nuevo')
  await fillTenantForm(page, { name, slug })

  await page.route('**/api/platform/v1/tenants', async (route) => {
    if (route.request().method() !== 'POST') {
      return route.continue()
    }

    keys.push(route.request().headers()['idempotency-key'] ?? '')

    // Segundo envío (el reintento tras reautenticar): el servidor crea el centro y la respuesta se pierde.
    if (keys.length === 2) {
      await route.fetch()

      return route.abort('connectionreset')
    }

    return route.continue()
  })

  await page.locator('#tenant-submit').click()
  await confirmIdentity(page, who)
  await expect(page.getByRole('alert')).toContainText('No se ha podido contactar con el servidor')

  await page.locator('#tenant-submit').dblclick()
  await expect(page.getByTestId('tenant-created')).toBeVisible()
  await expect(page.getByTestId('provisioning-state')).toHaveAttribute('data-state', 'completado', {
    timeout: 60_000,
  })

  expect(keys.length).toBeGreaterThanOrEqual(3)
  expect(new Set(keys).size).toBe(1)
  expect(await rowsFor(page, slug)).toHaveLength(1)

  await page
    .getByRole('link', { name: 'Volver al inventario' })
    .or(page.getByTestId('tenant-created').getByRole('link'))
    .first()
    .click()
  await expect(page).toHaveURL(/\/centros$/)
  await expect(page.getByRole('row', { name: new RegExp(slug) })).toBeVisible()
})
