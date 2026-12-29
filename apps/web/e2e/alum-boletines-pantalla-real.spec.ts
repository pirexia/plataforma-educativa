/* eslint-disable @typescript-eslint/no-explicit-any -- cuerpos JSON de la API real, sin tipar a propósito. */
import { test, expect, type Page } from '@playwright/test'
import { expectNoWcagViolations } from './fixtures/a11y'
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
} from './fixtures/alumReal'

/**
 * `REQ-CALIF-002` (`1.17-b1`, `docs/modulos/REQ-CALIF/boletines-1.17-b.md` §7 a §9): pantallas de boletines en navegador
 * real contra la API real (cookie de sesión y CSRF reales, `worker`, servicio `pdf` y Garage; datos sintéticos de
 * `REQ-SEED-005`). Ajuste desde su pantalla, emisión desde «Boletines» con progreso, descarga, freno a publicar,
 * validación del tutor y publicación (`CA-CALIF-180`, `-190` a `-193`); quién no valida y quién no entra (`-189`, `-190`).
 *
 * Grupo A: lo tutoriza `tutor_grupo` (dos alumnos). Grupo B: `tutor_grupo` solo imparte (un alumno, emitido por la API).
 * Publica Dirección: `tutor_grupo` no tiene `evaluacion.publicar`. Deja el ajuste del centro como estaba.
 *
 * Cada actor entra una sola vez (límite de 10 por minuto).
 * **ORDEN**: antes de `alum-group-change-real.spec.ts`, que cierra el curso activo. Solo con `E2E_REAL_API=1`:
 * `npm run test:e2e:real:alum` (scripts/e2e-real-alum.sh).
 */
test.describe.serial('REQ-CALIF-002 (1.17-b1): boletines en pantalla contra la API real', () => {
  test.skip(
    process.env.E2E_REAL_API !== '1',
    'Necesita la API real, el worker, el servicio de PDF y un centro de pruebas: `npm run test:e2e:real:alum` (apps/web/scripts/e2e-real-alum.sh).',
  )
  skipUnlessLocalTarget()

  test.use({ baseURL: BASE_URL })

  const label = tag()
  const periodName = `Final boletines pantalla ${label}`
  const validationLabel =
    'Exigir la validación del tutor o la tutora antes de entregar el boletín a las familias'
  const statement = 'He revisado este boletín y confirmo que puede entregarse a la familia.'
  const states: Record<string, any> = {}
  let admin: RealSession
  let structure: Structure
  let a = ''
  let b = ''
  let previous: boolean | null = null

  const cardsUrl = (evaluation: string) => `/evaluacion/boletines?evaluation=${evaluation}`
  const validatedCells = (page: Page) => page.getByRole('cell', { name: /^Validado por / })
  const validateButtons = (page: Page) => page.getByRole('button', { name: /^Validar/ })
  const run = (page: Page) => page.locator('[data-slot="calif-report-run"]')
  const publishName = () => `Publicar ${periodName} de ${structure.groupFromName}`

  async function publishFromList(page: Page): Promise<void> {
    await page.goto(`/evaluacion/grupos?group=${structure.groupFrom}`)
    await page.getByRole('button', { name: publishName() }).click()
    await page.getByRole('alertdialog').getByRole('button', { name: publishName() }).click()
  }

  test.beforeAll(async () => {
    test.setTimeout(420_000)
    admin = await RealSession.login(centreA.slug, centreA.adminEmail, centreA.adminPassword)
    previous = (await admin.json('GET', 'report-card-settings', 200))
      .tutor_validation_required as boolean
    await admin.json('PATCH', 'report-card-settings', 200, { tutor_validation_required: false })

    const year = await ensureActiveYear(admin)

    structure = await createStructure(admin, year.id, `P${label}`)

    for (const [given, group] of [
      [`Alda${label}`, structure.groupFrom],
      [`Berto${label}`, structure.groupFrom],
      [`Ciro${label}`, structure.groupTo],
    ] as const) {
      const student = await createStudent(admin, given, 'Ficticio')

      await enroll(admin, student.id, year, structure, group)
    }

    const level = (await admin.json('GET', `courses/${structure.course}`, 200))
      .education_level as string
    const scale = (
      await admin.json('POST', 'grading-scales', 201, {
        academic_year: year.id,
        code: `BP${label}`,
        name_translations: { 'es-ES': `Numérica boletines pantalla ${label}` },
        scale_type: 'numerica',
        min_value: '0',
        max_value: '10',
        decimals: 1,
        passing_min_value: '5',
      })
    ).public_id as string

    await admin.json('POST', 'grading-scale-assignments', 201, {
      education_level: level,
      grading_scale: scale,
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
      tutors: [centreA.tutorGrupoUser],
    })
    await admin.json('POST', 'teaching-assignments', 201, {
      teacher: centreA.tutorGrupoUser,
      group: structure.groupTo,
      subject: structure.subject,
    })

    for (const evaluation of [a, b]) {
      await admin.json('POST', `group-evaluations/${evaluation}/closure`, 200, {
        confirm_missing: true,
      })
    }

    states.admin = await loginState(centreA.adminEmail, centreA.adminPassword)
    states.tutor = await loginState(centreA.tutorGrupoEmail, centreA.staffPassword)
    states.direccion = await loginState(centreA.direccionEmail, centreA.staffPassword)
    states.secretaria = await loginState(centreA.secretariaEmail, centreA.staffPassword)
    states.docente = await loginState(centreA.docenteEmail, centreA.staffPassword)
    states.familia = await loginState(centreA.tutorEmail, centreA.staffPassword)
  })

  test.afterAll(async () => {
    try {
      await closeAll()

      if (previous !== null) {
        await admin.json('PATCH', 'report-card-settings', 200, {
          tutor_validation_required: previous,
        })
      }
    } finally {
      await admin?.dispose()
    }
  })

  test('CA-CALIF-180 CA-CALIF-193: administración activa la validación desde los ajustes', async ({
    browser,
  }) => {
    const page = await pageAs(browser, states.admin)

    await page.goto('/evaluacion/configuracion')
    await page.getByRole('link', { name: 'Ajustes del boletín' }).click()
    await expect(page).toHaveURL(/\/evaluacion\/boletines\/ajustes/)
    await expect(
      page.getByText('Se aplica a los boletines que se emitan a partir de ahora.'),
    ).toBeVisible()
    await expectNoWcagViolations(page, 'ajustes del boletín')

    // Con teclado: el foco en la casilla y en «Guardar».
    await page.getByRole('checkbox', { name: validationLabel }).focus()
    await page.keyboard.press('Space')
    await page.getByRole('button', { name: 'Guardar', exact: true }).focus()
    await page.keyboard.press('Enter')
    await expect(page.getByTestId('calif-report-settings-message')).toHaveText('Ajustes guardados.')

    await page.reload()
    await expect(page.getByRole('checkbox', { name: validationLabel })).toBeChecked()
  })

  test('CA-CALIF-190 CA-CALIF-191: el tutor abre desde Evaluaciones, emite, ve el progreso y descarga', async ({
    browser,
  }) => {
    test.setTimeout(300_000)
    const page = await pageAs(browser, states.tutor)

    await page.goto(`/evaluacion/grupos?group=${structure.groupFrom}`)
    await page
      .getByRole('link', { name: `Boletines de ${periodName} de ${structure.groupFromName}` })
      .click()
    await expect(page).toHaveURL(new RegExp(`/evaluacion/boletines\\?.*evaluation=${a}`))

    await page.getByRole('button', { name: 'Emitir boletines' }).click()
    await page.getByRole('alertdialog').getByRole('button', { name: 'Emitir', exact: true }).click()

    // Sin recargar: la pantalla consulta sola hasta que la emisión termina.
    await expect(run(page)).toContainText('completada: 2 de 2 generados', { timeout: 180_000 })
    await expect(page.getByRole('cell', { name: 'Pendiente de validar' })).toHaveCount(2)

    const reply = page.waitForResponse((r) => /\/report-cards\/[^/]+\/download$/.test(r.url()))

    await page
      .getByRole('button', { name: new RegExp(`^Descargar el boletín de Alda${label} `) })
      .click()

    const response = await reply

    expect(response.status()).toBe(200)

    const file = await page.request.get((await response.json()).url as string)

    expect((await file.body()).subarray(0, 4).toString()).toBe('%PDF')
    expect(page.url()).not.toContain('X-Amz')
    await expectNoWcagViolations(page, 'boletines con pendientes de validar')
  })

  test('CA-CALIF-189 CA-CALIF-190: quien no puede validar no ve la acción; quien no tiene permiso no pide nada', async ({
    browser,
  }) => {
    test.setTimeout(240_000)

    // B, con boletines pendientes que emite administración.
    const emitted = (await admin.json('POST', 'report-card-runs', 202, { group_evaluation: b }))
      .data[0]

    await expect
      .poll(
        async () => (await admin.json('GET', `report-card-runs/${emitted.public_id}`, 200)).status,
        { timeout: 180_000, intervals: [2_000] },
      )
      .toBe('completada')

    // Secretaría lee boletines y no valida ni emite; la tutora de A solo imparte en B.
    for (const state of [states.secretaria, states.tutor]) {
      const page = await pageAs(browser, state)

      await page.goto(cardsUrl(b))
      await expect(page.getByRole('cell', { name: 'Pendiente de validar' })).toHaveCount(1)
      await expect(page.locator('[data-slot="calif-who-validates"]')).toBeVisible()
      await expect(validateButtons(page)).toHaveCount(0)
      await expect(page.getByRole('button', { name: 'Emitir boletines' })).toHaveCount(0)
    }

    const teacher = await pageAs(browser, states.docente)
    const asked: string[] = []

    teacher.on('request', (request) => {
      if (/\/report-card/.test(new URL(request.url()).pathname)) asked.push(request.url())
    })
    await teacher.goto(cardsUrl(a))
    await expect(teacher.getByText('No tienes permiso para ver los boletines')).toBeVisible()
    await teacher.waitForLoadState('networkidle')
    expect(asked.filter((url) => url.includes('/api/'))).toEqual([])

    const family = await pageAs(browser, states.familia)

    await family.goto(cardsUrl(a))
    await expect(family.getByText('No tienes permiso para ver este contenido.')).toBeVisible()
  })

  test('CA-CALIF-180 CA-CALIF-190: no se publica sin validar; el tutor valida y se publica', async ({
    browser,
  }) => {
    const direction = await pageAs(browser, states.direccion)

    await publishFromList(direction)

    const alert = direction.getByRole('alert')

    await expect(alert).toContainText('Faltan boletines por validar antes de publicar: 2.')
    await alert.getByRole('link', { name: 'Ir a los boletines' }).click()
    await expect(direction).toHaveURL(new RegExp(`evaluation=${a}`))

    const page = await pageAs(browser, states.tutor)
    const dialog = page.getByRole('alertdialog')

    await page.goto(cardsUrl(a))
    await page.getByRole('button', { name: 'Seleccionar los pendientes' }).focus()
    await page.keyboard.press('Enter')
    await page.getByRole('button', { name: 'Validar seleccionados (2)' }).focus()
    await page.keyboard.press('Enter')
    await expect(dialog).toContainText(statement)
    await expect(dialog).toContainText('Validar 2 boletines')
    await expectNoWcagViolations(page, 'diálogo de validación')
    await dialog.getByRole('button', { name: 'Confirmar validación' }).click()
    await expect(page.getByTestId('calif-report-cards-message')).toHaveText(
      'Validación registrada.',
    )
    await expect(validatedCells(page)).toHaveCount(2)
    await expect(validateButtons(page)).toHaveCount(0)

    await publishFromList(direction)
    await expect(direction.getByTestId('calif-evaluations-message')).toHaveText(
      'Evaluación publicada.',
    )
  })

  test('CA-CALIF-193: las dos pantallas en en, de y fr cumplen la comprobación automática', async ({
    browser,
  }) => {
    const before = (await admin.json('GET', 'tenant/settings', 200)).regional
      .active_locales as string[]

    try {
      await admin.json('PATCH', 'tenant/settings', 200, {
        regional: { active_locales: ['es-ES', 'en', 'de', 'fr'] },
      })

      const page = await pageAs(browser, states.admin)

      for (const [locale, cards, settings] of [
        ['en', 'Report cards', 'Report card settings'],
        ['de', 'Zeugnisse', 'Zeugniseinstellungen'],
        ['fr', 'Bulletins', 'Paramètres du bulletin'],
      ] as const) {
        await admin.json('PATCH', 'me', 200, { person: { locale } })
        await page.goto(cardsUrl(a))
        await expect(
          page.getByRole('heading', { level: 1, name: cards, exact: true }),
        ).toBeVisible()
        await expect(page.getByRole('row')).toHaveCount(3)
        await expectNoWcagViolations(page, `boletines (${locale})`)
        await page.goto('/evaluacion/boletines/ajustes')
        await expect(
          page.getByRole('heading', { level: 1, name: settings, exact: true }),
        ).toBeVisible()
        await expect(page.getByRole('checkbox')).toBeVisible()
        await expectNoWcagViolations(page, `ajustes del boletín (${locale})`)
      }
    } finally {
      await admin.json('PATCH', 'me', 200, { person: { locale: 'es-ES' } })
      await admin.json('PATCH', 'tenant/settings', 200, { regional: { active_locales: before } })
    }
  })
})
