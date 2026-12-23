/** `REQ-BO-001` (`CA-BOUI-025`, `CA-BO-123`): clonar un centro muestra lo copiado y lo no copiado. */
import {
  account,
  confirmIdentity,
  createActiveTenant,
  expect,
  signIn,
  signOut,
  test,
  uniqueSlug,
} from './support/fixtures'

test('CA-BOUI-025 (REQ-BO-001): clonar pide reautenticar y muestra `copied` y `not_copied`', async ({
  page,
}) => {
  const creator = account('superadmin')
  const who = account('superadmin2')
  const slug = uniqueSlug()
  const cloneSlug = uniqueSlug()

  await signIn(page, creator)
  const id = await createActiveTenant(page, creator, { name: `Centro Ficticio ${slug}`, slug })

  await signOut(page)
  await signIn(page, who)
  await page.goto(`/centros/${id}`)

  await page.getByTestId('clone-open').click()
  await page.locator('#clone-name').fill(`Centro Ficticio ${cloneSlug}`)
  await page.locator('#clone-slug').fill(cloneSlug)
  await page.locator('#clone-reason').fill('Clonado sintético de E2E')
  await page.locator('#clone-email').fill(`${cloneSlug}@example.com`)
  await page.locator('#clone-given-name').fill('Persona')
  await page.locator('#clone-family-name').fill('Sintética')

  const request = page.waitForRequest(
    (candidate) => candidate.method() === 'POST' && candidate.url().endsWith('/clone'),
  )

  await page.getByRole('button', { name: 'Crear clon' }).click()
  expect((await request).headers()['idempotency-key']).toMatch(/^[0-9A-HJKMNP-TV-Z]{26}$/)
  await confirmIdentity(page, who)

  await expect(page.getByTestId('tenant-cloned')).toBeVisible()
  await expect(page.getByTestId('clone-copied').getByRole('listitem')).toHaveText([
    'Configuración operativa',
    'Roles',
    'Permisos de los roles',
    'Módulos contratados',
  ])
  await expect(page.getByTestId('clone-not-copied').getByRole('listitem')).toHaveText([
    'Datos fiscales',
    'Imagen de marca',
    'Personas',
    'Usuarios',
    'Invitaciones',
    'Registro de auditoría',
    'Estado',
    'Condición de centro piloto',
  ])

  await page.getByRole('link', { name: 'Ver la ficha del clon' }).click()
  await expect(page.getByRole('heading', { level: 1 })).toHaveText(`Centro Ficticio ${cloneSlug}`)
  await expect(page.getByTestId('tenant-slug')).toHaveText(cloneSlug)
})
