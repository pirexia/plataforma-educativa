/**
 * `REQ-BO-001`: ficha del centro, suspender y reactivar (`CA-BOUI-020`), motivo obligatorio (`CA-BOUI-021`, `RN-BO-13`) y cambio
 * de identificador con aviso, motivo y reautenticación (`CA-BOUI-026`).
 */
import {
  account,
  api,
  confirmIdentity,
  createActiveTenant,
  expect,
  signIn,
  signOut,
  test,
  uniqueSlug,
} from './support/fixtures'

const offered = (page: Parameters<typeof api>[0]) =>
  page
    .locator('[data-testid^="transition-"]:not([data-testid="transition-form"])')
    .evaluateAll((buttons) => buttons.map((button) => button.getAttribute('data-testid')))

test('CA-BOUI-020 y CA-BOUI-021 (REQ-BO-001): operaciones suspende y reactiva; solo se ofrece lo permitido y el motivo es obligatorio', async ({
  page,
}) => {
  const creator = account('superadmin')
  const who = account('operaciones')
  const slug = uniqueSlug()
  const name = `Centro Ficticio ${slug}`

  await signIn(page, creator)
  const id = await createActiveTenant(page, creator, { name, slug })

  await page.goto(`/centros/${id}`)
  await expect.poll(() => offered(page)).toEqual(['transition-suspend', 'transition-close'])
  await signOut(page)

  await signIn(page, who)
  await page.getByRole('searchbox', { name: 'Buscar' }).fill(slug)
  await page.getByRole('link', { name }).click()
  await expect(page).toHaveURL(new RegExp(`/centros/${id}$`))
  await expect(page.getByTestId('tenant-status')).toHaveText('Activo')
  // `operaciones` puede parar un centro y no cerrarlo.
  await expect.poll(() => offered(page)).toEqual(['transition-suspend'])

  const writes: string[] = []

  page.on('request', (request) => {
    if (request.url().endsWith('/transitions')) {
      writes.push(request.postData() ?? '')
    }
  })

  await page.getByTestId('transition-suspend').click()
  await page.getByTestId('transition-form').getByRole('button', { name: 'Suspender' }).click()
  await expect(page.locator('#transition-reason-error')).toHaveText('El motivo es obligatorio.')
  expect(writes).toHaveLength(0)

  // Forzado: sin motivo en el cuerpo, la API responde `422` y se muestra en el campo.
  await page.route('**/transitions', async (route) => {
    const body = route.request().postDataJSON() as Record<string, unknown>

    delete body.reason
    await route.continue({ postData: JSON.stringify(body) })
  })
  await page.locator('#transition-reason').fill('Suspensión sintética de E2E')
  await page.getByTestId('transition-form').getByRole('button', { name: 'Suspender' }).click()
  await expect(page.locator('#transition-reason-error')).toBeVisible()
  await expect(page.getByTestId('tenant-status')).toHaveText('Activo')
  await page.unroute('**/transitions')

  await page.locator('#transition-message').fill('Mensaje sintético de suspensión')
  await page.getByTestId('transition-form').getByRole('button', { name: 'Suspender' }).click()
  await expect(page.getByTestId('tenant-status')).toHaveText('Suspendido')
  await expect(page.getByTestId('tenant-suspension-message')).toHaveText(
    'Mensaje sintético de suspensión',
  )
  await expect(page.getByTestId('lifecycle-history')).toContainText('Activo → Suspendido')
  await expect(page.getByTestId('lifecycle-history')).toContainText('Suspensión sintética de E2E')
  await expect(page.getByTestId('action-history')).toContainText('Centro suspendido')
  await expect.poll(() => offered(page)).toEqual(['transition-reactivate'])

  await page.getByTestId('transition-reactivate').click()
  await page.locator('#transition-reason').fill('Reactivación sintética de E2E')
  await page.getByTestId('transition-form').getByRole('button', { name: 'Reactivar' }).click()
  await expect(page.getByTestId('tenant-status')).toHaveText('Activo')
  await expect(page.getByTestId('tenant-suspension-message')).toHaveCount(0)
  await expect.poll(() => offered(page)).toEqual(['transition-suspend'])
})

test('CA-BOUI-026 (REQ-BO-001): cambiar el identificador avisa de los efectos y exige motivo y reautenticación', async ({
  page,
}) => {
  const creator = account('superadmin')
  const who = account('superadmin2')
  const slug = uniqueSlug()
  const newSlug = uniqueSlug()

  await signIn(page, creator)
  const id = await createActiveTenant(page, creator, { name: `Centro Ficticio ${slug}`, slug })

  await signOut(page)
  await signIn(page, who)
  await page.goto(`/centros/${id}`)

  await expect(page.getByTestId('slug-warning')).toContainText(slug)
  await expect(page.getByTestId('slug-warning')).toContainText('dejará de funcionar')

  const section = page.locator('section[aria-labelledby="tenant-slug-title"]')
  const submit = section.getByRole('button', { name: 'Cambiar identificador' })

  await page.locator('#slug-new').fill(newSlug)
  await submit.click()
  await expect(page.locator('#slug-reason-error')).toHaveText('El motivo es obligatorio.')

  await page.locator('#slug-reason').fill('Cambio sintético de E2E')
  await submit.click()
  await page.getByTestId('reauth-dialog').getByRole('button', { name: 'Cancelar' }).click()
  await expect(section.getByRole('alert').last()).toContainText('No se ha hecho ningún cambio')
  await expect(page.getByTestId('tenant-slug')).toHaveText(slug)

  await submit.click()
  await confirmIdentity(page, who)
  await expect(page.getByTestId('tenant-slug')).toHaveText(newSlug)
  await expect(page.getByTestId('action-history')).toContainText('Identificador cambiado')

  // El identificador reservado se rechaza en el campo (`RN-BO-49`).
  await page.locator('#slug-new').fill('panel')
  await page.locator('#slug-reason').fill('Cambio sintético de E2E')
  await submit.click()
  await expect(page.locator('#slug-new-error')).toHaveText(
    'Ese identificador está reservado por la plataforma.',
  )
})
