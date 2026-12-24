/* eslint-disable @typescript-eslint/no-explicit-any -- cuerpos JSON de la API real, sin tipar a propósito. */
import { test, expect, type Page } from '@playwright/test'
import { RealSession, skipUnlessLocalTarget } from './fixtures/realSession'
import {
  BASE_URL,
  centreA,
  closeAll,
  createStructure,
  ensureActiveYear,
  loginState,
  pageAs,
  tag,
  type YearInfo,
} from './fixtures/alumReal'

/**
 * `REQ-CALIF-001` (`1.16-e1`, `docs/modulos/REQ-CALIF/interfaz-competencias-1.16.md §8`): catálogo de competencias en
 * navegador real contra la API real (cookie de sesión y CSRF reales; datos sintéticos de `REQ-SEED-005`). La etapa de ESO
 * usa la **plantilla de prueba** (`PRB-*`) que instala `scripts/e2e-real-alum.sh`; la de FP no tiene plantilla.
 *
 * K1 (`CA-CALIF-140`, `-142`), K2 (`-143`), K3 (`-141`), K4 (`-144`), K5 (`-145`) y K6 (`-147`).
 *
 * Cada actor entra una sola vez (límite de 10 por minuto).
 * **ORDEN**: antes de `alum-group-change-real.spec.ts`, que cierra el curso activo. Solo con `E2E_REAL_API=1`.
 */
test.describe.serial('REQ-CALIF-001 (1.16-e1): catálogo de competencias contra la API real', () => {
  test.skip(
    process.env.E2E_REAL_API !== '1',
    'Necesita la API real y un centro de pruebas: ejecútalo con `npm run test:e2e:real:alum` (apps/web/scripts/e2e-real-alum.sh).',
  )
  skipUnlessLocalTarget()

  test.use({ baseURL: BASE_URL })

  const label = tag()
  const fpName = `Ciclo ficticio ${label}`
  const renamed = `Competencia renombrada ${label}`
  const numericScale = `Numérica competencias ${label}`
  const states: Record<string, any> = {}
  let admin: RealSession
  let year: YearInfo
  let esoCatalog = ''
  let fpCatalog = ''

  const url = (catalog: string) => `/evaluacion/configuracion/competencias/${catalog}`
  const items = (page: Page) => page.locator('[data-slot="calif-competency"]')
  const item = (page: Page, code: string) => items(page).filter({ hasText: `${code} ·` })
  const importResult = (page: Page) => page.getByTestId('calif-import-result')

  async function competencies(catalog: string): Promise<any[]> {
    return (await admin.json('GET', `competency-catalogs/${catalog}`, 200)).competencies
  }

  async function importTemplate(page: Page): Promise<void> {
    await page.getByRole('button', { name: 'Importar plantilla' }).click()
    await page.getByRole('dialog').getByRole('button', { name: 'Importar', exact: true }).click()
    await expect(importResult(page)).toBeVisible()
  }

  /** Competencia con descriptores creada por la API, para no depender de lo que escriben otros tests. */
  async function seedCompetency(catalog: string, code: string, descriptors: number): Promise<any> {
    const created = await admin.json('POST', `competency-catalogs/${catalog}/competencies`, 201, {
      code,
      name_translations: { 'es-ES': `Competencia ficticia ${code}` },
    })

    return admin.json('PUT', `competencies/${created.public_id}/descriptors`, 200, {
      descriptors: Array.from({ length: descriptors }, (_, i) => ({
        code: `${code}-${i + 1}`,
        description_translations: { 'es-ES': `Descriptor ficticio ${code}-${i + 1}` },
      })),
    })
  }

  test.beforeAll(async () => {
    test.setTimeout(240_000)
    admin = await RealSession.login(centreA.slug, centreA.adminEmail, centreA.adminPassword)
    year = await ensureActiveYear(admin)
    await createStructure(admin, year.id, `K${label}`)
    await admin.json('POST', 'grading-scales', 201, {
      academic_year: year.id,
      code: `K${label}`,
      name_translations: { 'es-ES': numericScale },
      scale_type: 'numerica',
      min_value: '0',
      max_value: '10',
      decimals: 1,
      passing_min_value: '5',
    })

    const fpLevel = (
      await admin.json('POST', 'education-levels', 201, {
        academic_year: year.id,
        code: `F${label}`,
        name_translations: { 'es-ES': fpName },
        stage: 'fp',
        regime: 'concertado',
      })
    ).public_id as string

    fpCatalog = (
      await admin.json('POST', 'competency-catalogs', 201, {
        education_level: fpLevel,
        grading_scale: null,
      })
    ).public_id as string

    states.admin = await loginState(centreA.adminEmail, centreA.adminPassword)
    states.docente = await loginState(centreA.docenteEmail, centreA.staffPassword)
  })

  test.afterAll(async () => {
    await closeAll()
    await admin?.dispose()
  })

  test('K1 CA-CALIF-140 CA-CALIF-142: crea el catálogo de una etapa, mira la plantilla e importa', async ({
    browser,
  }) => {
    const page = await pageAs(browser, states.admin)

    await page.goto('/evaluacion/configuracion')
    await page.getByRole('button', { name: `Crear catálogo de Etapa ficticia K${label}` }).click()

    const dialog = page.getByRole('dialog')

    await dialog.getByRole('combobox', { name: 'Escala de calificación' }).click()
    await expect(page.getByRole('option', { name: 'Sin escala' })).toBeVisible()
    await expect(page.getByRole('option', { name: numericScale })).toHaveCount(0)
    await page.keyboard.press('Escape')
    await dialog.getByRole('button', { name: 'Crear' }).click()

    await expect(page).toHaveURL(/\/evaluacion\/configuracion\/competencias\//)
    await expect(page.getByText('Este catálogo no tiene competencias')).toBeVisible()
    esoCatalog = new URL(page.url()).pathname.split('/').pop()!

    await page.getByRole('button', { name: 'Importar plantilla' }).click()
    await expect(dialog).toContainText('PLANTILLA DE PRUEBA')
    await expect(dialog).toContainText('Versión 1')
    await expect(dialog.getByRole('note').first()).toBeVisible()
    await dialog.getByRole('button', { name: 'Importar', exact: true }).click()
    await expect(importResult(page)).toContainText(/Elementos añadidos: [1-9]/)
    await dialog.getByRole('button', { name: 'Cerrar', exact: true }).click()

    // Sin recargar la página.
    await expect(item(page, 'PRB-A')).toBeVisible()
    await expect(item(page, 'PRB-B')).toContainText('De la plantilla, versión 1')
  })

  test('K2 CA-CALIF-143: lo editado se conserva y lo borrado no vuelve, con aviso', async ({
    browser,
  }) => {
    const page = await pageAs(browser, states.admin)
    const dialog = page.getByRole('dialog')

    await page.goto(url(esoCatalog))
    await page.getByRole('button', { name: 'Editar PRB-A', exact: true }).click()
    await dialog
      .getByRole('textbox', { name: /Nombre/ })
      .first()
      .fill(renamed)
    await dialog.getByRole('button', { name: 'Guardar' }).click()
    await expect(item(page, 'PRB-A')).toContainText(renamed)

    await page.getByRole('button', { name: 'Borrar PRB-B', exact: true }).click()
    await expect(page.getByRole('alertdialog')).toContainText('volver a importar no lo recuperará')
    await page.getByRole('alertdialog').getByRole('button', { name: 'Borrar PRB-B' }).click()
    await expect(item(page, 'PRB-B')).toHaveCount(0)

    await importTemplate(page)
    await expect(page.getByTestId('calif-import-skipped_deleted')).toContainText('PRB-B')
    await dialog.getByRole('button', { name: 'Cerrar', exact: true }).click()
    await expect(item(page, 'PRB-A')).toContainText(renamed)
    await expect(item(page, 'PRB-B')).toHaveCount(0)
  })

  test('K3 CA-CALIF-141: en una etapa sin plantilla se crea a mano una competencia con dos descriptores', async ({
    browser,
  }) => {
    const page = await pageAs(browser, states.admin)
    const dialog = page.getByRole('dialog')

    await page.goto(url(fpCatalog))
    await page.getByRole('button', { name: 'Importar plantilla' }).click()
    await expect(dialog).toContainText('Todavía no hay plantilla para esta etapa')
    await dialog.getByRole('button', { name: 'Añadir competencia' }).click()
    await dialog.getByRole('textbox', { name: 'Código' }).fill('FP-1')
    await dialog
      .getByRole('textbox', { name: /Nombre/ })
      .first()
      .fill(`Competencia manual ${label}`)
    await dialog.getByRole('button', { name: 'Crear' }).click()
    await expect(item(page, 'FP-1')).toContainText('Creada por el centro')

    await page.getByRole('button', { name: 'Editar los descriptores de FP-1' }).click()

    for (const position of [1, 2]) {
      await dialog.getByRole('button', { name: 'Añadir descriptor' }).click()
      await dialog
        .getByRole('textbox', { name: `Código del descriptor ${position}` })
        .fill(`FP-1.${position}`)
      await dialog
        .getByRole('textbox', { name: new RegExp(`^Texto del descriptor ${position}`) })
        .first()
        .fill(`Descriptor manual ${position}`)
    }

    await dialog.getByRole('button', { name: 'Guardar' }).click()
    await expect(dialog).toHaveCount(0)

    await page.reload()
    await item(page, 'FP-1').getByRole('heading').getByRole('button').click()
    await expect(item(page, 'FP-1')).toContainText('Descriptor manual 1')
    await expect(item(page, 'FP-1')).toContainText('Descriptor manual 2')
  })

  test('K4 CA-CALIF-144: editar un descriptor de tres deja los otros; un código repetido se marca en el suyo', async ({
    browser,
  }) => {
    const before = await seedCompetency(fpCatalog, 'FP-4', 3)
    const page = await pageAs(browser, states.admin)
    const dialog = page.getByRole('dialog')
    const codeOf = (n: number) =>
      dialog.getByRole('textbox', { name: `Código del descriptor ${n}` })
    const textOf = (n: number) =>
      dialog.getByRole('textbox', { name: new RegExp(`^Texto del descriptor ${n}`) }).first()

    await page.goto(url(fpCatalog))
    await page.getByRole('button', { name: 'Editar los descriptores de FP-4' }).click()
    await textOf(2).fill('Descriptor cambiado')
    await dialog.getByRole('button', { name: 'Guardar' }).click()
    await expect(dialog).toHaveCount(0)

    const after = (await competencies(fpCatalog)).find((c) => c.code === 'FP-4')

    expect(after.descriptors.map((d: any) => [d.public_id, d.code, d.description])).toEqual([
      [before.descriptors[0].public_id, 'FP-4-1', 'Descriptor ficticio FP-4-1'],
      [before.descriptors[1].public_id, 'FP-4-2', 'Descriptor cambiado'],
      [before.descriptors[2].public_id, 'FP-4-3', 'Descriptor ficticio FP-4-3'],
    ])

    await page.getByRole('button', { name: 'Editar los descriptores de FP-4' }).click()
    await codeOf(3).fill('FP-4-1')
    await textOf(3).fill('Texto que no se pierde')
    await dialog.getByRole('button', { name: 'Guardar' }).click()
    await expect(codeOf(3)).toHaveAttribute('aria-invalid', 'true')
    await expect(codeOf(1)).not.toHaveAttribute('aria-invalid', 'true')
    await expect(codeOf(3)).toHaveValue('FP-4-1')
    await expect(textOf(3)).toHaveValue('Texto que no se pierde')
  })

  test('K5 CA-CALIF-145: el docente ve el catálogo sin acciones de escritura', async ({
    browser,
  }) => {
    const page = await pageAs(browser, states.docente)

    await page.goto(url(esoCatalog))
    await expect(item(page, 'PRB-A')).toContainText(renamed)
    await expect(
      page.getByRole('button', { name: /^(Cambiar|Importar|Borrar|Añadir|Editar|Descriptores)/ }),
    ).toHaveCount(0)
  })

  test('K6 CA-CALIF-147: a 320 px y con teclado se crea, ordena y borra sin desplazamiento ni pérdida del foco', async ({
    browser,
  }) => {
    await seedCompetency(fpCatalog, 'FP-6', 2)

    const context = await browser.newContext({
      baseURL: BASE_URL,
      storageState: states.admin,
      viewport: { width: 320, height: 700 },
      hasTouch: true,
      isMobile: true,
    })
    const page = await context.newPage()
    const dialog = page.getByRole('dialog')
    const noHorizontalScroll = () =>
      // Contra 320 y no `innerWidth`: en móvil emulado el viewport crece con el contenido y nunca fallaría.
      page.evaluate(() => document.documentElement.scrollWidth <= 320)

    async function press(name: string | RegExp, scope: Page = page): Promise<void> {
      const button = scope.getByRole('button', { name, exact: true })

      await button.focus()
      await page.keyboard.press('Enter')
    }

    try {
      await page.goto(url(fpCatalog))
      await expect(item(page, 'FP-6')).toBeVisible()
      expect(await noHorizontalScroll()).toBe(true)

      await press('Añadir competencia')
      await dialog.getByRole('textbox', { name: 'Código' }).focus()
      await page.keyboard.type('FP-7')
      await dialog
        .getByRole('textbox', { name: /Nombre/ })
        .first()
        .focus()
      await page.keyboard.type('Competencia-ficticia-de-nombre-largo-sin-espacios-para-320')
      await page.keyboard.press('Enter')
      await expect(dialog).toHaveCount(0)
      await expect(item(page, 'FP-7')).toBeVisible()
      expect(await noHorizontalScroll()).toBe(true)

      await press('Editar los descriptores de FP-6')
      await press('Subir el descriptor 2')
      await expect(dialog.getByRole('button', { name: 'Bajar el descriptor 1' })).toBeFocused()
      await expect(dialog.getByRole('status')).toContainText('posición 1 de 2')
      await dialog.getByRole('button', { name: 'Guardar' }).focus()
      await page.keyboard.press('Enter')
      await expect(dialog).toHaveCount(0)

      const sorted = (await competencies(fpCatalog)).find((c) => c.code === 'FP-6')

      expect(sorted.descriptors.map((d: any) => d.code)).toEqual(['FP-6-2', 'FP-6-1'])

      await press('Borrar FP-6')
      await page.getByRole('alertdialog').getByRole('button', { name: 'Borrar FP-6' }).focus()
      await page.keyboard.press('Enter')
      await expect(item(page, 'FP-6')).toHaveCount(0)
      // El foco pasa al elemento siguiente.
      await expect(item(page, 'FP-7').getByRole('heading').getByRole('button')).toBeFocused()
      expect(await noHorizontalScroll()).toBe(true)
    } finally {
      await context.close()
    }
  })
})
