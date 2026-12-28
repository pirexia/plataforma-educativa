/** `REQ-BO-001`: inventario con filtros en la URL (`CA-BOUI-011`) y errores de `slug` en el alta (`CA-BOUI-013`, `RN-BO-49`). */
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

test('CA-BOUI-011 y CA-BOUI-013 (REQ-BO-001): filtros por estado y búsqueda; slug reservado y repetido', async ({
  page,
}) => {
  const who = account('superadmin')
  const slug = uniqueSlug()
  const name = `Centro Ficticio ${slug}`

  await signIn(page, who)
  await page.goto('/centros/nuevo')
  await fillTenantForm(page, { name, slug })
  await page.locator('#tenant-submit').click()
  await confirmIdentity(page, who)
  await expect(page.getByTestId('tenant-created')).toBeVisible()

  // La reautenticación sigue viva: los errores de slug llegan directos.
  await page.getByRole('button', { name: 'Dar de alta otro centro' }).click()
  await fillTenantForm(page, { name, slug: 'panel' })
  await page.locator('#tenant-submit').click()
  await expect(page.locator('#tenant-slug-error')).toHaveText(
    'Ese identificador está reservado por la plataforma.',
  )
  await page.locator('#tenant-slug').fill(slug)
  await page.locator('#tenant-submit').click()
  await expect(page.locator('#tenant-slug-error')).toHaveText(
    'Ya existe un centro con ese identificador.',
  )

  // El estado cambia mientras el worker aprovisiona: se lee cuando ha terminado.
  const found = async () =>
    (
      (await api(page, 'GET', `/tenants?q=${slug}`)).body as {
        data: { status: string; provisioning: { state: string } }[]
      }
    ).data[0]!

  await expect
    .poll(async () => (await found()).provisioning.state, { timeout: 60_000 })
    .toBe('completado')

  const { status } = await found()

  // #933, `api.md §3.3`: valor inválido 422, 25 por página y `provisioning` filtra de verdad.
  expect((await api(page, 'GET', '/tenants?status=borrado')).status).toBe(422)
  const tooMany = await api(page, 'GET', '/tenants?per_page=101')
  expect(tooMany.status).toBe(422)
  // #1113 (INV-009): el mensaje nombra el campo traducido, no `per page`.
  expect(JSON.stringify(tooMany.body)).toContain('filas por página')
  expect((await api(page, 'GET', '/tenants')).body).toMatchObject({ meta: { per_page: 25 } })
  expect((await api(page, 'GET', `/tenants?q=${slug}&provisioning=en_curso`)).body).toMatchObject({
    data: [],
  })

  const statusLabels: Record<string, string> = { en_alta: 'En alta', activo: 'Activo' }

  await page.goto('/centros')
  const row = page.getByRole('row', { name: new RegExp(slug) })

  await page.getByRole('searchbox', { name: 'Buscar' }).fill(slug)
  await expect(row).toBeVisible()
  // `q` no va a la URL (RN-CORE-54).
  await expect(page).not.toHaveURL(new RegExp(slug))

  const filterRequest = page.waitForRequest(
    (request) =>
      request.url().includes('/api/platform/v1/tenants?') &&
      request.url().includes('status=suspendido'),
  )

  await page.getByRole('button', { name: /^Estado( \(\d+\))?$/ }).click()
  await page.getByRole('menuitemcheckbox', { name: 'Suspendido' }).click()
  await page.keyboard.press('Escape')
  await filterRequest
  await expect(page).toHaveURL(/status=suspendido/)
  await expect(row).toHaveCount(0)

  await page.getByRole('button', { name: /^Estado( \(\d+\))?$/ }).click()
  await page.getByRole('menuitemcheckbox', { name: 'Suspendido' }).click()
  await page.getByRole('menuitemcheckbox', { name: statusLabels[status]! }).click()
  await page.keyboard.press('Escape')
  await expect(page).toHaveURL(new RegExp(`status=${status}`))

  await page.reload()
  await expect(page).toHaveURL(new RegExp(`status=${status}`))
  await expect(page.getByRole('button', { name: /^Estado \(1\)/ })).toBeVisible()
  await page.getByRole('searchbox', { name: 'Buscar' }).fill(slug)
  await expect(row).toBeVisible()
  await expect(row).toContainText(statusLabels[status]!)
})
