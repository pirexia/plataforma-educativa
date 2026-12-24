/* eslint-disable @typescript-eslint/no-explicit-any -- cuerpos JSON de la API real, sin tipar a propósito. */
import { test, expect, type Page } from '@playwright/test'
import { RealSession, skipUnlessLocalTarget } from './fixtures/realSession'
import {
  BASE_URL,
  centreA,
  closeAll,
  createStructure,
  createStudent,
  enroll,
  ensureActiveYear,
  loginState,
  pageAs,
  tag,
  type Structure,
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

/**
 * Rejilla de valoración (`1.16-e2`, `interfaz-competencias-1.16.md §8`): R1 (`CA-CALIF-150`), R2 (`-151`), R3 (`-152`),
 * R4 (`-153`), R5 (`-154`), R7 (`-159`) y R6 (`-158`). Grupo A (dos alumnos, lo tutoriza la cuenta docente y tutora) y
 * grupo B (un alumno, donde solo imparte). Mismo orden y mismas reglas que arriba.
 */
test.describe
  .serial('REQ-CALIF-001 (1.16-e2): valoración por competencias contra la API real', () => {
  test.skip(
    process.env.E2E_REAL_API !== '1',
    'Necesita la API real y un centro de pruebas: ejecútalo con `npm run test:e2e:real:alum` (apps/web/scripts/e2e-real-alum.sh).',
  )
  skipUnlessLocalTarget()

  test.use({ baseURL: BASE_URL })

  const label = tag()
  const periodName = `Final competencial ${label}`
  const [ana, bruno, carla] = [`Ana${label}`, `Bruno${label}`, `Carla${label}`]
  const states: Record<string, any> = {}
  let admin: RealSession
  let year: YearInfo
  let structure: Structure
  let a = ''
  let b = ''
  let low = ''
  let high = ''
  const competency: Record<string, string> = {}
  const enrolment: Record<string, string> = {}

  const cell = (page: Page, student: string, code: string) =>
    page.getByRole('combobox', { name: new RegExp(`^${student} .*, ${code} `) })
  const saveButton = (page: Page) => page.getByRole('button', { name: 'Guardar', exact: true })
  const message = (page: Page) => page.getByTestId('calif-grading-message')
  const reason = (page: Page) => page.locator('[data-slot="calif-grading-reason"]')
  const row = (page: Page, text: string) => page.getByRole('row').filter({ hasText: text })
  const resultsUrl = (evaluation: string) => `/evaluacion/grupos/${evaluation}/competencias`

  function recordPuts(page: Page): any[] {
    const puts: any[] = []

    page.on('request', (request) => {
      if (request.method() === 'PUT' && request.url().endsWith('/competency-results')) {
        puts.push(request.postDataJSON())
      }
    })

    return puts
  }

  async function stored(): Promise<Record<string, string>> {
    const body = await admin.json('GET', `group-evaluations/${a}/competency-results`, 200)
    const out: Record<string, string> = {}

    for (const line of body.data.enrollments) {
      for (const result of line.results) {
        out[`${line.enrollment}|${result.competency}`] = result.scale_value
      }
    }

    return out
  }

  test.beforeAll(async () => {
    test.setTimeout(240_000)
    admin = await RealSession.login(centreA.slug, centreA.adminEmail, centreA.adminPassword)
    year = await ensureActiveYear(admin)
    structure = await createStructure(admin, year.id, `M${label}`)

    for (const [given, group] of [
      [ana, structure.groupFrom],
      [bruno, structure.groupFrom],
      [carla, structure.groupTo],
    ] as const) {
      const student = await createStudent(admin, given, 'Ficticio')

      enrolment[given] = await enroll(admin, student.id, year, structure, group)
    }

    const level = (await admin.json('GET', `courses/${structure.course}`, 200))
      .education_level as string
    const qualitative = await admin.json('POST', 'grading-scales', 201, {
      academic_year: year.id,
      code: `MC${label}`,
      name_translations: { 'es-ES': `Cualitativa rejilla ${label}` },
      scale_type: 'cualitativa',
      values: [
        { code: 'EP', label_translations: { 'es-ES': 'En proceso' }, is_passing: false },
        { code: 'AD', label_translations: { 'es-ES': 'Adquirida' }, is_passing: true },
      ],
    })
    ;[low, high] = (qualitative.values as any[]).map((v) => v.public_id as string) as [
      string,
      string,
    ]

    const catalog = (
      await admin.json('POST', 'competency-catalogs', 201, {
        education_level: level,
        grading_scale: qualitative.public_id,
      })
    ).public_id as string

    for (const code of ['UNO', 'DOS']) {
      competency[code] = (
        await admin.json('POST', `competency-catalogs/${catalog}/competencies`, 201, {
          code,
          name_translations: { 'es-ES': `Competencia ficticia ${code}` },
        })
      ).public_id as string
    }

    const numeric = await admin.json('POST', 'grading-scales', 201, {
      academic_year: year.id,
      code: `MN${label}`,
      name_translations: { 'es-ES': `Numérica rejilla ${label}` },
      scale_type: 'numerica',
      min_value: '0',
      max_value: '10',
      decimals: 0,
      passing_min_value: '5',
    })

    await admin.json('POST', 'grading-scale-assignments', 201, {
      education_level: level,
      grading_scale: numeric.public_id,
    })

    const period = (
      await admin.json('POST', 'evaluation-periods', 201, {
        education_level: level,
        kind: 'final',
        name_translations: { 'es-ES': periodName },
      })
    ).public_id as string
    const opened = await admin.json('POST', `evaluation-periods/${period}/group-evaluations`, 200, {
      all: true,
    })
    const evaluationOf = (group: string): string =>
      (opened.data as any[]).find((e) => e.group === group).public_id as string

    a = evaluationOf(structure.groupFrom)
    b = evaluationOf(structure.groupTo)

    await admin.json('PUT', `groups/${structure.groupFrom}/tutors`, 200, {
      tutors: [centreA.docenteTutorUser],
    })
    await admin.json('POST', 'teaching-assignments', 201, {
      teacher: centreA.docenteTutorUser,
      group: structure.groupTo,
      subject: structure.subject,
    })
    await admin.json('POST', 'teaching-assignments', 201, {
      teacher: centreA.docenteUser,
      group: structure.groupFrom,
      subject: structure.subject,
    })
    // B no tiene notas pendientes: al cerrarla solo faltan sus dos valoraciones de competencias (R3).
    await admin.json('PUT', `group-evaluations/${b}/subjects/${structure.subject}/grades`, 200, {
      grades: [{ enrollment: enrolment[carla], value: '7' }],
    })

    states.admin = await loginState(centreA.adminEmail, centreA.adminPassword)
    states.docenteTutor = await loginState(centreA.docenteTutorEmail, centreA.staffPassword)
    states.docente = await loginState(centreA.docenteEmail, centreA.staffPassword)
    states.familia = await loginState(centreA.tutorEmail, centreA.staffPassword)
  })

  test.afterAll(async () => {
    await closeAll()
    await admin?.dispose()
  })

  test('R1 CA-CALIF-150: el tutor va del panel a la rejilla, valora tres celdas, guarda en un envío y persisten', async ({
    browser,
  }) => {
    const page = await pageAs(browser, states.docenteTutor)
    const puts = recordPuts(page)

    await page.goto('/')
    await page.getByRole('link', { name: 'Evaluaciones', exact: true }).first().click()
    await page
      .getByRole('link', {
        name: `Competencias de ${periodName} de ${structure.groupFromName}`,
      })
      .click()
    await expect(page).toHaveURL(new RegExp(`${resultsUrl(a)}$`))

    await cell(page, ana, 'UNO').selectOption(high)
    await cell(page, ana, 'DOS').selectOption(low)
    await cell(page, bruno, 'UNO').selectOption(high)
    await saveButton(page).click()
    await expect(message(page)).toHaveText('Guardadas: 3.')
    expect(puts.map((body) => body.results.length)).toEqual([3])

    await page.reload()
    await expect(cell(page, ana, 'UNO')).toHaveValue(high)
    await expect(cell(page, ana, 'DOS')).toHaveValue(low)
    await expect(cell(page, bruno, 'UNO')).toHaveValue(high)
    await expect(cell(page, bruno, 'DOS')).toHaveValue('')
  })

  test('R2 CA-CALIF-151: docente y tutor edita en su grupo y solo lee en el que no tutoriza', async ({
    browser,
  }) => {
    const page = await pageAs(browser, states.docenteTutor)

    await page.goto(resultsUrl(a))
    await expect(cell(page, ana, 'UNO')).toBeVisible()
    await expect(reason(page)).toHaveCount(0)

    await page.goto(resultsUrl(b))
    await expect(reason(page)).toHaveText('Solo puedes consultar las competencias de este grupo.')
    await expect(row(page, carla)).toBeVisible()
    await expect(cell(page, carla, 'UNO')).toHaveCount(0)
    await expect(saveButton(page)).toHaveCount(0)
  })

  test('R3 CA-CALIF-152: cerrar la final con dos competencias sin valorar pide una segunda confirmación', async ({
    browser,
  }) => {
    const page = await pageAs(browser, states.admin)
    const closures: unknown[] = []

    page.on('request', (request) => {
      if (request.url().endsWith('/closure')) closures.push(request.postDataJSON())
    })

    await page.goto(`/evaluacion/grupos?group=${structure.groupTo}`)

    const line = row(page, structure.groupToName)
    const dialog = page.getByRole('alertdialog')

    await line.getByRole('button', { name: /^Cerrar / }).click()
    await dialog.getByRole('button', { name: /^Cerrar / }).click()
    await expect(dialog).toContainText('Faltan 2 valoraciones de competencias')
    expect(closures).toEqual([{}])

    await dialog.getByRole('button', { name: /^Cerrar igualmente/ }).click()
    await expect(line).toContainText('Cerrada')
    expect(closures).toEqual([{}, { confirm_missing: true }])
  })

  test('R4 CA-CALIF-153: si se cierra mientras se edita, pasa a lectura y lo no guardado sigue visible', async ({
    browser,
  }) => {
    const page = await pageAs(browser, states.docenteTutor)

    await page.goto(resultsUrl(a))
    await cell(page, bruno, 'DOS').selectOption(high)
    await admin.json('POST', `group-evaluations/${a}/closure`, 200, { confirm_missing: true })

    await saveButton(page).click()
    await expect(reason(page)).toHaveText('La evaluación está cerrada.')
    await expect(cell(page, bruno, 'DOS')).toHaveCount(0)
    await expect(row(page, bruno)).toContainText('No guardado')
    await expect(row(page, bruno).locator(`[data-column="${competency.DOS}"]`)).toContainText(
      'Adquirida',
    )

    await admin.json('POST', `group-evaluations/${a}/reopening`, 200, {
      reason: 'Reapertura ficticia de la prueba',
    })
  })

  test('R5 CA-CALIF-154: ni el docente sin tutoría ni el tutor legal tienen enlace, y la URL directa no entra', async ({
    browser,
  }) => {
    const docente = await pageAs(browser, states.docente)

    await docente.goto('/evaluacion/grupos')
    await expect(row(docente, structure.groupFromName)).toBeVisible()
    await expect(docente.getByRole('link', { name: /^Competencias/ })).toHaveCount(0)

    const family = await pageAs(browser, states.familia)
    const requests: string[] = []

    family.on('request', (request) => {
      if (request.url().includes('/group-evaluations')) requests.push(request.url())
    })

    await family.goto('/')
    await expect(family.getByRole('heading', { level: 1 })).toBeVisible()
    await expect(family.getByRole('link', { name: /^(Evaluaciones|Competencias)/ })).toHaveCount(0)

    await family.goto(resultsUrl(a))
    await expect(family.getByText('No tienes permiso para ver este contenido.')).toBeVisible()
    // El guard de la ruta corta antes de pedir nada: no es la API la que deniega.
    expect(requests).toEqual([])
  })

  test('R7 CA-CALIF-159: poner un valor a quien falta no toca lo ya valorado ni envía nada hasta guardar', async ({
    browser,
  }) => {
    await admin.json('PUT', `group-evaluations/${a}/competency-results`, 200, {
      results: [
        { enrollment: enrolment[ana], competency: competency.UNO, scale_value: low },
        { enrollment: enrolment[bruno], competency: competency.UNO, scale_value: null },
      ],
    })

    const page = await pageAs(browser, states.docenteTutor)
    const puts = recordPuts(page)

    await page.goto(resultsUrl(a))
    await expect(cell(page, ana, 'UNO')).toHaveValue(low)
    await page.getByRole('combobox', { name: 'Valor para UNO' }).selectOption(high)
    await page.getByRole('button', { name: 'Poner un valor a quien falta en UNO' }).click()

    await expect(page.getByTestId('calif-fill-message')).toHaveText(
      'Casillas vacías rellenadas: 1.',
    )
    await expect(cell(page, ana, 'UNO')).toHaveValue(low)
    await expect(cell(page, bruno, 'UNO')).toHaveValue(high)
    expect(puts).toEqual([])

    await saveButton(page).click()
    await expect(message(page)).toHaveText('Guardadas: 1.')

    const results = await stored()

    expect(results[`${enrolment[ana]}|${competency.UNO}`]).toBe(low)
    expect(results[`${enrolment[bruno]}|${competency.UNO}`]).toBe(high)
  })

  test('R6 CA-CALIF-158: a 320 px y solo con teclado se valora una competencia de la clase y se guarda', async ({
    browser,
  }) => {
    const context = await browser.newContext({
      baseURL: BASE_URL,
      storageState: states.docenteTutor,
      viewport: { width: 320, height: 700 },
      hasTouch: true,
      isMobile: true,
    })
    const page = await context.newPage()
    const noHorizontalScroll = () =>
      page.evaluate(() => document.documentElement.scrollWidth <= 320)

    /** `Tab` desde donde esté el foco hasta `target`: acotado, así que nunca queda atrapado. */
    async function tabTo(target: ReturnType<typeof cell>): Promise<void> {
      for (let i = 0; i < 60; i++) {
        await page.keyboard.press('Tab')

        if (await target.evaluate((element) => element === document.activeElement)) return
      }

      throw new Error('No se llega al control con Tab')
    }

    try {
      await page.goto(resultsUrl(a))
      await expect(cell(page, ana, 'UNO')).toBeVisible()
      // Una competencia cada vez: la segunda no se ve hasta elegirla.
      await expect(cell(page, ana, 'DOS')).toBeHidden()
      expect(await noHorizontalScroll()).toBe(true)

      const shown = page.getByRole('combobox', { name: 'Competencia', exact: true })

      await tabTo(shown)
      await page.keyboard.press('ArrowDown')
      await expect(cell(page, ana, 'DOS')).toBeVisible()
      await expect(cell(page, ana, 'UNO')).toBeHidden()

      for (const student of [ana, bruno]) {
        await tabTo(cell(page, student, 'DOS'))
        await page.keyboard.type('Adq')
        await expect(cell(page, student, 'DOS')).toHaveValue(high)
      }

      await tabTo(saveButton(page))
      await page.keyboard.press('Enter')
      await expect(message(page)).toHaveText('Guardadas: 2.')
      expect(await noHorizontalScroll()).toBe(true)

      const results = await stored()

      expect(results[`${enrolment[ana]}|${competency.DOS}`]).toBe(high)
      expect(results[`${enrolment[bruno]}|${competency.DOS}`]).toBe(high)
    } finally {
      await context.close()
    }
  })
})
