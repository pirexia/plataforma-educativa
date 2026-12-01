import { test, expect } from '@playwright/test'
import { RealSession } from './fixtures/realSession'
import { browserState, pageAs, closeAll } from './fixtures/alumReal'

/**
 * `docs/proceso/e2e-real-ci.md §9.4`, `CA-E2ECI-37` (E2E-CI-d4, tramo 3, filas U-02 y U-03 de `e2e-real-ci-matriz.md §4.2`):
 * edición de un curso académico en planificación (`PATCH /academic-years/{id}`) y reapertura de un curso cerrado
 * (`POST /academic-years/{id}/reopen`, `ADR-059`, `RN-CURSO-40` a `-48`), por la interfaz del administrador contra la API real, cada
 * una con un error de validación mostrado en pantalla y el resultado confirmado con `GET /academic-years/{id}`. El alta y el ciclo
 * activar y cerrar por pantalla ya los cubre `curso-academic-years.spec.ts` (`CA-CURSO-086`, suite `core`): no se repiten.
 *
 * **ESTADO COMPARTIDO** (curso académico del centro): el fichero va en la suite `curso-rollover` y su nombre ordena **antes** de
 * `curso-rollover.spec.ts` (Playwright ordena los ficheros por nombre: `curso-e…` < `curso-r…`). Usa un curso propio de 2024-2025,
 * fechas que no se solapan con el 2026-2027 de los specs siguientes, y lo deja **cerrado** (sin curso activo ni en planificación, que
 * es como los specs siguientes esperan el centro; `finally` lo cierra si el test falla con el curso activo). Un curso en
 * planificación no se puede borrar: por eso el curso termina el recorrido cerrado.
 *
 * Accesos: 1 (administrador); el navegador reutiliza su cookie.
 *
 * Solo con `E2E_REAL_API=1`: `npm run test:e2e:real` (suite `curso-rollover`, apps/web/scripts/e2e-real-api.sh).
 */
const SLUG = process.env.E2E_TENANT_SLUG ?? 'demo'
const ADMIN_EMAIL = process.env.E2E_ADMIN_EMAIL ?? ''
const ADMIN_PASSWORD = process.env.E2E_ADMIN_PASSWORD ?? ''

test.describe('CA-E2ECI-37 (REQ-CURSO): edición y reapertura de un curso académico contra la API real', () => {
  test.skip(
    process.env.E2E_REAL_API !== '1',
    'Necesita la API real y un centro de pruebas: ejecútalo con `npm run test:e2e:real` (apps/web/scripts/e2e-real-api.sh).',
  )

  test.use({ baseURL: process.env.E2E_BASE_URL ?? 'http://demo.plataforma.test:5173' })
  test.describe.configure({ mode: 'serial' })

  let admin: RealSession
  let adminState: Awaited<ReturnType<typeof browserState>>
  let yearId = ''

  test.beforeAll(async () => {
    admin = await RealSession.login(SLUG, ADMIN_EMAIL, ADMIN_PASSWORD)
    adminState = await browserState(admin)
    yearId = (
      await admin.json('POST', 'academic-years', 201, {
        code: '2024-2025',
        starts_on: '2024-09-01',
        ends_on: '2025-06-30',
      })
    ).public_id as string
  })

  test.afterAll(async () => {
    try {
      // Si un test falló con el curso activo, se cierra: los specs siguientes esperan el centro sin curso activo.
      if (yearId !== '') {
        const current = await admin.send('GET', `academic-years/${yearId}`)

        if (current.ok() && (await current.json()).status === 'activo') {
          await admin.send('POST', `academic-years/${yearId}/status`, { status: 'cerrado' })
        }
      }
    } finally {
      await closeAll()
      await admin.dispose()
    }
  })

  test('CA-E2ECI-37 (U-02): edición del curso en planificación: el servidor rechaza una fecha de fin anterior al inicio y, corregido, se guarda (GET /academic-years/{id})', async ({
    browser,
  }) => {
    const page = await pageAs(browser, adminState)

    await page.goto(`/administracion/cursos/${yearId}`)
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('2024-2025')
    await page.getByRole('link', { name: 'Editar' }).click()
    await expect(page).toHaveURL(new RegExp(`/administracion/cursos/${yearId}/editar$`))

    // Error de validación del servidor (ends_before_start): se muestra bajo el campo y no cambia nada.
    await page.getByLabel(/^Fecha de fin/).fill('2024-08-01')
    await page.getByRole('button', { name: 'Guardar' }).click()
    await expect(page.locator('#curso-form-ends_on-error')).toContainText(
      'La fecha de fin debe ser posterior a la de inicio.',
    )
    await expect(page.getByLabel(/^Fecha de fin/)).toHaveAttribute('aria-invalid', 'true')
    expect((await admin.json('GET', `academic-years/${yearId}`, 200)).ends_on).toBe('2025-06-30')

    // Corregido: código y fecha de fin nuevos se guardan.
    await page.getByLabel(/^Código/).fill('2024-2025-B')
    await page.getByLabel(/^Fecha de fin/).fill('2025-07-15')
    await page.getByRole('button', { name: 'Guardar' }).click()
    await expect(page.getByRole('status')).toContainText('Curso actualizado.')

    const saved = await admin.json('GET', `academic-years/${yearId}`, 200)

    expect(saved.code).toBe('2024-2025-B')
    expect(saved.ends_on).toBe('2025-07-15')
    expect(saved.starts_on).toBe('2024-09-01')
    expect(saved.status).toBe('planificacion')

    // El estado no se edita por PATCH: lo rechaza el servidor y el curso sigue en planificación.
    const status = await admin.send('PATCH', `academic-years/${yearId}`, { status: 'activo' })

    expect(status.status()).toBe(422)
    expect((await admin.json('GET', `academic-years/${yearId}`, 200)).status).toBe('planificacion')
  })

  test('CA-E2ECI-37 (U-03): reapertura de un curso cerrado: sin motivo no se reabre (pantalla y servidor) y, con motivo, vuelve a ser el activo (GET /academic-years/{id})', async ({
    browser,
  }) => {
    await admin.json('POST', `academic-years/${yearId}/status`, 200, { status: 'activo' })
    await admin.json('POST', `academic-years/${yearId}/status`, 200, { status: 'cerrado' })

    const page = await pageAs(browser, adminState)

    await page.goto(`/administracion/cursos/${yearId}`)
    await expect(page.getByRole('note')).toContainText('solo lectura')
    await page.getByRole('button', { name: 'Reabrir curso' }).click()

    // Sin motivo: el diálogo lo pide y no se envía nada.
    const dialog = page.getByRole('alertdialog')

    await dialog.getByRole('button', { name: /^Reabrir el curso 2024-2025/ }).click()
    await expect(dialog.getByRole('alert')).toContainText('Indica el motivo de la reapertura.')
    expect((await admin.json('GET', `academic-years/${yearId}`, 200)).status).toBe('cerrado')

    // El servidor tampoco lo admite (INV-010): motivo vacío o solo espacios, 422 y el curso sigue cerrado.
    for (const reason of ['', '   ']) {
      const rejected = await admin.send('POST', `academic-years/${yearId}/reopen`, { reason })

      expect(rejected.status()).toBe(422)
      expect(JSON.stringify(await rejected.json())).toContain('reason')
    }
    expect((await admin.json('GET', `academic-years/${yearId}`, 200)).status).toBe('cerrado')

    // Con motivo: se reabre.
    await dialog.getByLabel(/^Motivo de la reapertura/).fill('Cierre por error en la prueba E2E.')
    await dialog.getByRole('button', { name: /^Reabrir el curso 2024-2025/ }).click()
    await expect(page.getByRole('status')).toContainText('reabierto')
    await expect(page.getByRole('button', { name: 'Cerrar curso' })).toBeVisible()

    expect((await admin.json('GET', `academic-years/${yearId}`, 200)).status).toBe('activo')
    expect((await admin.json('GET', 'academic-years/current', 200)).public_id).toBe(yearId)

    // Se deja cerrado (sin curso activo), como esperan los specs siguientes de la suite.
    await admin.json('POST', `academic-years/${yearId}/status`, 200, { status: 'cerrado' })
    expect((await admin.json('GET', `academic-years/${yearId}`, 200)).status).toBe('cerrado')
  })
})
