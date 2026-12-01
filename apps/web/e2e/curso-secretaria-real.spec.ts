import { test, expect } from '@playwright/test'
import { RealSession, skipUnlessLocalTarget } from './fixtures/realSession'
import { browserState, closeAll, pageAs } from './fixtures/alumReal'

/**
 * `docs/proceso/e2e-real-ci.md §9.4`, `CA-E2ECI-42b` (`E2E-CI-d5`, fila U-01 de `e2e-real-ci-matriz.md`): `secretaria` (`curso_academico.leer`,
 * sin `.crear`, `.actualizar` ni `.activar`) abre `/administracion/cursos` y la ficha de un curso y los ve **sin acciones** de alta,
 * edición, activación ni cierre. Cada lectura se contrasta con la API real (`GET /academic-years` y `GET /academic-years/{id}`, con la
 * sesión de `secretaria`) y, como control de que el test detecta la ausencia, el administrador SÍ ve esas acciones en la misma ficha.
 *
 * Dónde: modo `door` (suite `fam-unit` de `e2e-real-api.sh`, job `resto` del CI), donde `secretaria` existe y el reparto tiene holgura;
 * el modo `alum` es el cuello del CI (`direccion` y su `/administracion/modulos` van en `alum-direccion-modules-real.spec.ts`).
 *
 * **ESTADO COMPARTIDO** (curso académico del centro `door`): crea un curso propio (2024-2025), lo activa y lo **cierra** en `afterAll`
 * (los demás specs del centro no esperan ninguno activo). Accesos: 2 (administrador y `secretaria`); los navegadores reutilizan la cookie.
 *
 * Solo con `E2E_REAL_API=1`: `npm run test:e2e:real` (suite `fam-unit`, apps/web/scripts/e2e-real-api.sh).
 */
const SLUG = process.env.E2E_TENANT_SLUG ?? 'demo'

test.describe('CA-E2ECI-42b (REQ-CURSO): cursos en solo lectura para secretaría contra la API real', () => {
  test.skip(
    process.env.E2E_REAL_API !== '1',
    'Necesita la API real y un centro de pruebas: ejecútalo con `npm run test:e2e:real` (apps/web/scripts/e2e-real-api.sh).',
  )
  skipUnlessLocalTarget()

  test.use({ baseURL: process.env.E2E_BASE_URL ?? 'http://demo.plataforma.test:5173' })

  let admin: RealSession | undefined
  let secretaria: RealSession | undefined
  let yearId = ''

  test.afterAll(async () => {
    try {
      if (admin && yearId !== '') {
        const current = await admin.send('GET', `academic-years/${yearId}`)

        if (current.ok() && (await current.json()).status === 'activo') {
          await admin.send('POST', `academic-years/${yearId}/status`, { status: 'cerrado' })
        }
      }
    } finally {
      await closeAll()
      await secretaria?.dispose()
      await admin?.dispose()
    }
  })

  test('CA-E2ECI-42b (U-01): secretaría ve el listado y la ficha de un curso sin acciones de alta, edición, activación ni cierre', async ({
    browser,
  }) => {
    admin = await RealSession.login(
      SLUG,
      process.env.E2E_ADMIN_EMAIL ?? '',
      process.env.E2E_ADMIN_PASSWORD ?? '',
    )
    secretaria = await RealSession.login(
      SLUG,
      process.env.E2E_SECRETARIA_EMAIL ?? '',
      process.env.E2E_STAFF_PASSWORD ?? '',
    )

    const year = (await admin.json('POST', 'academic-years', 201, {
      code: '2024-2025',
      starts_on: '2024-09-01',
      ends_on: '2025-06-30',
    })) as { public_id: string }

    yearId = year.public_id
    await admin.json('POST', `academic-years/${yearId}/status`, 200, { status: 'activo' })

    const page = await pageAs(browser, await browserState(secretaria))
    const adminPage = await pageAs(browser, await browserState(admin))

    // Listado: las filas son las de la API real para la secretaría, sin «Nuevo curso» ni «Abrir curso siguiente».
    const listed = (await secretaria.json('GET', 'academic-years?per_page=25&page=1', 200))
      .data as Array<{
      code: string
    }>

    expect(listed.map((row) => row.code)).toContain('2024-2025')

    await page.goto('/administracion/cursos')
    await expect(page.getByRole('heading', { level: 1, name: 'Cursos académicos' })).toBeVisible()
    await expect
      .poll(
        async () => (await page.locator('tbody tr th').allInnerTexts()).map((text) => text.trim()),
        {
          timeout: 15_000,
        },
      )
      .toEqual(listed.map((row) => row.code))
    await expect(page.getByRole('link', { name: 'Nuevo curso' })).toHaveCount(0)
    await expect(page.getByRole('link', { name: 'Abrir curso siguiente' })).toHaveCount(0)

    // Ficha: datos de la API real y ninguna acción de edición, activación ni cierre (ni reapertura).
    const detail = await secretaria.json('GET', `academic-years/${yearId}`, 200)

    expect(detail.status).toBe('activo')

    await page.getByRole('link', { name: '2024-2025', exact: true }).click()
    await expect(page).toHaveURL(new RegExp(`/administracion/cursos/${yearId}$`))
    await expect(page.getByRole('heading', { level: 1, name: detail.code as string })).toBeVisible()
    await expect(page.getByText(/^Activo · /)).toBeVisible()
    await expect(page.getByText('Este curso no admite más acciones.')).toBeVisible()

    const actions = page.getByRole('region', { name: 'Acciones' })

    await expect(actions.getByRole('link', { name: 'Editar' })).toHaveCount(0)
    await expect(actions.getByRole('button')).toHaveCount(0)
    await expect(
      page.getByRole('button', { name: /Activar curso|Cerrar curso|Reabrir curso/ }),
    ).toHaveCount(0)

    // Control: el administrador, en la misma ficha, sí tiene la acción de cierre (el test distingue «sin acciones» de «no cargó»).
    await adminPage.goto(`/administracion/cursos/${yearId}`)
    await expect(adminPage.getByRole('button', { name: 'Cerrar curso' })).toBeVisible()
  })
})
