import { test, expect } from '@playwright/test'
import { RealSession, skipUnlessLocalTarget } from './fixtures/realSession'
import { browserState, closeAll, pageAs } from './fixtures/alumReal'

/**
 * `docs/proceso/e2e-real-ci.md §9.4`, `CA-E2ECI-42c` (`E2E-CI-d5`, fila X-06 de `e2e-real-ci-matriz.md`; `RN-ACAD-40`,
 * `docs/modulos/REQ-ACAD/funcional.md §10.2`): en una pantalla con `meta.academicYearScoped` (`/academico/estructura`) el usuario elige
 * otro curso académico en el selector del *shell* (`#academic-year-select`) y la URL pasa a llevar `?academic_year=<id>`, el contenido
 * es el de ese curso según la API real (`GET /education-levels?academic_year=`) y, al recargar, el selector conserva la elección
 * (el curso vive solo en la URL, `RN-ACAD-40`).
 *
 * Datos: dos cursos cerrados y antiguos (2022-2023 con una etapa y 2023-2024 con dos), que el propio test crea por la API (la etapa se
 * crea con el curso activo: un curso cerrado es de solo lectura, `RN-ACAD-42`) y deja cerrados. **ORDEN / ESTADO COMPARTIDO** (suite
 * `acad-structure`): el fichero ordena **antes** de `acad-structure.spec.ts` (`acad-se…` < `acad-st…`, Playwright ordena por nombre) y no
 * deja ningún curso activo ni en planificación, que es como `acad-structure.spec.ts` espera el centro; sus fechas no se solapan con las
 * del 2026-2027 que crea ese spec. Accesos: 1 (administrador); el navegador reutiliza su cookie.
 *
 * Solo con `E2E_REAL_API=1`: `npm run test:e2e:real` (suite `acad-structure`, apps/web/scripts/e2e-real-api.sh).
 */
const SLUG = process.env.E2E_TENANT_SLUG ?? 'demo'

const YEARS = [
  { code: '2022-2023', starts_on: '2022-09-01', ends_on: '2023-06-30', levels: ['SELA1'] },
  { code: '2023-2024', starts_on: '2023-09-01', ends_on: '2024-06-30', levels: ['SELB1', 'SELB2'] },
]

test.describe('CA-E2ECI-42c (REQ-ACAD, REQ-CURSO): selector de curso académico del shell contra la API real', () => {
  test.skip(
    process.env.E2E_REAL_API !== '1',
    'Necesita la API real y un centro de pruebas: ejecútalo con `npm run test:e2e:real` (apps/web/scripts/e2e-real-api.sh).',
  )
  skipUnlessLocalTarget()

  test.use({ baseURL: process.env.E2E_BASE_URL ?? 'http://demo.plataforma.test:5173' })

  let admin: RealSession | undefined
  const ids: string[] = []

  test.afterAll(async () => {
    try {
      // Si un paso falló con un curso activo, se cierra: `acad-structure.spec.ts` espera el centro sin curso activo.
      for (const id of ids) {
        const current = await admin?.send('GET', `academic-years/${id}`)

        if (current?.ok() && (await current.json()).status === 'activo') {
          await admin?.send('POST', `academic-years/${id}/status`, { status: 'cerrado' })
        }
      }
    } finally {
      await closeAll()
      await admin?.dispose()
    }
  })

  test('CA-E2ECI-42c (X-06): elegir otro curso en el selector pone ?academic_year=, muestra sus etapas (API real) y se conserva al recargar', async ({
    browser,
  }) => {
    admin = await RealSession.login(
      SLUG,
      process.env.E2E_ADMIN_EMAIL ?? '',
      process.env.E2E_ADMIN_PASSWORD ?? '',
    )

    for (const year of YEARS) {
      const created = (await admin.json('POST', 'academic-years', 201, {
        code: year.code,
        starts_on: year.starts_on,
        ends_on: year.ends_on,
      })) as { public_id: string }

      ids.push(created.public_id)
      await admin.json('POST', `academic-years/${created.public_id}/status`, 200, {
        status: 'activo',
      })

      for (const code of year.levels) {
        await admin.json('POST', 'education-levels', 201, {
          academic_year: created.public_id,
          code,
          name_translations: { 'es-ES': `Etapa ficticia ${code}` },
          stage: 'eso',
          regime: 'concertado',
        })
      }

      await admin.json('POST', `academic-years/${created.public_id}/status`, 200, {
        status: 'cerrado',
      })
    }

    const [yearA, yearB] = ids as [string, string]
    const apiCodes = async (year: string): Promise<string[]> =>
      (
        (await admin!.json('GET', `education-levels?academic_year=${year}&per_page=25&page=1`, 200))
          .data as Array<{ code: string }>
      ).map((level) => level.code)
    const apiA = await apiCodes(yearA)
    const apiB = await apiCodes(yearB)

    // Sin esto la comprobación sería vacua: cada curso tiene sus propias etapas.
    expect(apiA).toEqual(YEARS[0]!.levels)
    expect(apiB).toEqual(YEARS[1]!.levels)

    const page = await pageAs(browser, await browserState(admin))
    const rows = async (): Promise<string[]> =>
      (await page.locator('tbody tr th').allInnerTexts()).map((text) => text.trim())
    const selector = page.locator('#academic-year-select')

    await page.goto(`/academico/estructura?academic_year=${yearA}`)
    await expect(selector).toContainText('2022-2023')
    await expect.poll(rows, { timeout: 15_000 }).toEqual(apiA)

    // Elegir el otro curso en el selector del shell: la URL lo lleva y el contenido es el de ese curso.
    await page.getByLabel('Curso académico').click()
    await page.getByRole('option', { name: /2023-2024/ }).click()
    await expect(page).toHaveURL(new RegExp(`[?&]academic_year=${yearB}(&|$)`))
    await expect(selector).toContainText('2023-2024')
    await expect.poll(rows, { timeout: 15_000 }).toEqual(apiB)

    // Recargar: el curso vive en la URL, el selector y el contenido siguen siendo los del curso elegido.
    await page.reload()
    await expect(page).toHaveURL(new RegExp(`[?&]academic_year=${yearB}(&|$)`))
    await expect(selector).toContainText('2023-2024')
    await expect.poll(rows, { timeout: 15_000 }).toEqual(apiB)
  })
})
