/**
 * `REQ-BO-004`: ficha de salud sin bloques ausentes y con ceros medidos (`CA-BOUI-034`, `RN-BO-83`); trabajos fallidos del centro
 * y reintento con motivo y reautenticación por `operaciones`, sin botón para `soporte` (`CA-BOUI-035`).
 */
import {
  account,
  api,
  confirmIdentity,
  createActiveTenant,
  expect,
  insertFailedJob,
  signIn,
  signOut,
  test,
  uniqueSlug,
} from './support/fixtures'

test('CA-BOUI-034 y CA-BOUI-035 (REQ-BO-004): salud del centro y reintento de un trabajo fallido', async ({
  page,
}) => {
  test.setTimeout(300_000)

  const creator = account('superadmin')
  const support = account('soporte')
  const operator = account('operaciones')
  const slug = uniqueSlug()

  await signIn(page, creator)
  const id = await createActiveTenant(page, creator, { name: `Centro Ficticio ${slug}`, slug })

  await page.goto(`/centros/${id}`)
  await page.getByTestId('tenant-health-link').click()
  await expect(page).toHaveURL(new RegExp(`/centros/${id}/salud$`))

  // CA-BOUI-034: el cero medido se ve; lo ausente no existe.
  await expect(page.getByTestId('health-jobs-failed')).toHaveText('0')
  await expect(page.getByTestId('health-platform')).toBeVisible()
  await expect(page.getByTestId('health-platform_incident')).toHaveCount(0)
  await expect(page.getByTestId('health-jobs-last-failed')).toHaveCount(0)
  await expect(page.getByTestId('health-tenant-suspended-at')).toHaveCount(0)

  const uuid = insertFailedJob(slug)

  // `soporte` ve el trabajo, pero no puede reintentarlo.
  await signOut(page)
  await signIn(page, support)
  await page.goto(`/centros/${id}/salud`)
  await expect(page.getByTestId('health-jobs-failed')).toHaveText('1')
  await expect(page.getByTestId('health-jobs-last-failed')).toBeVisible()
  await expect(page.getByText('Fallo sintético de E2E')).toBeVisible()
  await expect(page.getByTestId(`retry-${uuid}`)).toHaveCount(0)

  await signOut(page)
  await signIn(page, operator)
  await page.goto(`/centros/${id}/salud`)

  // Filtros de la API (sin búsqueda libre).
  await page.locator('#failed-queue').fill('cola-inexistente')
  await page.getByRole('button', { name: 'Filtrar' }).click()
  await expect(page.getByTestId(`retry-${uuid}`)).toHaveCount(0)
  await page.locator('#failed-queue').fill('e2e-bo-sin-worker')
  await page.getByRole('button', { name: 'Filtrar' }).click()
  await expect(page.getByTestId(`retry-${uuid}`)).toBeVisible()

  // CA-BOUI-035: motivo, reautenticación, desaparece del listado y el bloque se actualiza.
  await page.getByTestId(`retry-${uuid}`).click()
  await page.locator('#retry-reason').fill('Reintento sintético de E2E')
  await page.getByTestId('retry-form').getByRole('button', { name: 'Reintentar' }).click()
  await confirmIdentity(page, operator)
  await expect(page.getByTestId('retry-notice')).toHaveText('Trabajo reencolado.')
  await expect(page.getByTestId(`retry-${uuid}`)).toHaveCount(0)
  await expect(page.getByTestId('health-jobs-failed')).toHaveText('0')
  await expect(page.getByTestId('health-jobs-queued')).toHaveText('1')

  const { body } = await api(page, 'GET', `/tenants/${id}/health`)

  expect((body as { jobs: { failed: number; queued: number } }).jobs).toMatchObject({
    failed: 0,
    queued: 1,
  })
})
