import { test, expect } from '@playwright/test'
import { RealSession } from './fixtures/realSession'
import { browserState, pageAs, closeAll } from './fixtures/alumReal'

/**
 * `docs/proceso/e2e-real-ci.md §9.4`, `CA-E2ECI-37` (E2E-CI-d4, tramo 3, fila D-04 de `e2e-real-ci-matriz.md §4.2`): espacios del
 * centro (`/academico/espacios`; `POST`, `PATCH` y `DELETE /facilities`, permisos `espacios.crear`, `.actualizar` y `.eliminar`,
 * `RN-ACAD-100` a `-102`) por la interfaz del administrador contra la API real. Alta, un error de validación del servidor mostrado en
 * el formulario (código duplicado, `code_taken`: los campos del formulario son `required`, así que el código repetido es el rechazo
 * que el servidor puede dar desde la pantalla), edición y baja, cada paso confirmado con `GET /facilities`.
 *
 * Datos sintéticos propios (códigos con sufijo único) que el test borra por pantalla; `afterAll` borra por API lo que quede. Los
 * espacios no dependen del curso académico. Va en la suite `acad-structure` (la más corta de las `acad-*`); no toca la estructura.
 * Accesos: 1 (administrador).
 *
 * Solo con `E2E_REAL_API=1`: `npm run test:e2e:real` (apps/web/scripts/e2e-real-api.sh).
 */
const SLUG = process.env.E2E_TENANT_SLUG ?? 'demo'
const ADMIN_EMAIL = process.env.E2E_ADMIN_EMAIL ?? ''
const ADMIN_PASSWORD = process.env.E2E_ADMIN_PASSWORD ?? ''

interface Facility {
  public_id: string
  code: string
  name: string
  facility_type: string
}

test.describe('CA-E2ECI-37 (REQ-ACAD): espacios contra la API real', () => {
  test.skip(
    process.env.E2E_REAL_API !== '1',
    'Necesita la API real y un centro de pruebas: ejecútalo con `npm run test:e2e:real` (apps/web/scripts/e2e-real-api.sh).',
  )

  test.use({ baseURL: process.env.E2E_BASE_URL ?? 'http://demo.plataforma.test:5173' })

  let admin: RealSession
  const created: string[] = []

  test.beforeAll(async () => {
    admin = await RealSession.login(SLUG, ADMIN_EMAIL, ADMIN_PASSWORD)
  })

  test.afterAll(async () => {
    try {
      for (const id of created) {
        await admin.send('DELETE', `facilities/${id}`)
      }
    } finally {
      await closeAll()
      await admin.dispose()
    }
  })

  const listed = async (code: string): Promise<Facility[]> =>
    ((await admin.json('GET', 'facilities?per_page=100', 200)) as { data: Facility[] }).data.filter(
      (facility) => facility.code === code,
    )

  test('CA-E2ECI-37 (D-04): alta, código duplicado rechazado por el servidor, edición y baja de un espacio (GET /facilities)', async ({
    browser,
  }) => {
    const suffix = String(Date.now()).slice(-6)
    const code = `E2E${suffix}`
    const page = await pageAs(browser, await browserState(admin))

    await page.goto('/academico/espacios')
    await expect(page.getByRole('heading', { level: 1, name: 'Espacios' })).toBeVisible()

    // Alta.
    await page.getByRole('button', { name: 'Nuevo espacio' }).click()

    const dialog = page.getByRole('dialog')

    await dialog.getByLabel(/^Tipo de espacio/).click()
    await page.getByRole('option', { name: 'Aula', exact: true }).click()
    await dialog.getByLabel(/^Código/).fill(code)
    await dialog.getByLabel(/^Nombre/).fill(`Aula ficticia ${suffix}`)
    await dialog.getByRole('button', { name: 'Guardar' }).click()
    await expect(page.getByRole('status').filter({ hasText: 'Espacio creado.' })).toBeVisible()

    const [first] = await listed(code)

    expect(first.name).toBe(`Aula ficticia ${suffix}`)
    expect(first.facility_type).toBe('aula')
    created.push(first.public_id)

    // Error de validación del servidor: el mismo código otra vez. Se muestra en el formulario y no se crea nada.
    await page.getByRole('button', { name: 'Nuevo espacio' }).click()
    await dialog.getByLabel(/^Tipo de espacio/).click()
    await page.getByRole('option', { name: 'Aula', exact: true }).click()
    await dialog.getByLabel(/^Código/).fill(code)
    await dialog.getByLabel(/^Nombre/).fill(`Aula repetida ${suffix}`)
    await dialog.getByRole('button', { name: 'Guardar' }).click()
    await expect(dialog.locator('#acad-facility-code-errors')).toContainText(
      'Ya existe un elemento con ese código',
    )
    await expect(dialog.getByLabel(/^Código/)).toHaveAttribute('aria-invalid', 'true')
    expect(await listed(code)).toHaveLength(1)

    // Corregido el código, se crea el segundo espacio.
    await dialog.getByLabel(/^Código/).fill(`${code}B`)
    await dialog.getByRole('button', { name: 'Guardar' }).click()
    await expect(page.getByRole('status').filter({ hasText: 'Espacio creado.' })).toBeVisible()

    const [second] = await listed(`${code}B`)

    created.push(second.public_id)

    // Edición del primero: el nombre cambia, el tipo no.
    await page.getByRole('button', { name: `Editar el espacio ${code}`, exact: true }).click()
    await expect(dialog.getByText('El tipo de un espacio no se puede cambiar')).toBeVisible()
    await dialog.getByLabel(/^Nombre/).fill(`Aula ficticia editada ${suffix}`)
    await dialog.getByRole('button', { name: 'Guardar' }).click()
    await expect(page.getByRole('status').filter({ hasText: 'Espacio actualizado.' })).toBeVisible()

    const [edited] = await listed(code)

    expect(edited.name).toBe(`Aula ficticia editada ${suffix}`)
    expect(edited.facility_type).toBe('aula')

    // Baja de los dos por pantalla (con confirmación).
    for (const toDelete of [code, `${code}B`]) {
      await page.getByRole('button', { name: `Borrar el espacio ${toDelete}`, exact: true }).click()
      await page
        .getByRole('alertdialog')
        .getByRole('button', { name: `Borrar ${toDelete}`, exact: false })
        .click()
      await expect(page.getByRole('status').filter({ hasText: 'Espacio borrado.' })).toBeVisible()
      expect(await listed(toDelete)).toHaveLength(0)
    }

    created.length = 0
  })
})
