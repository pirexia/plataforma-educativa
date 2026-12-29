/* eslint-disable @typescript-eslint/no-explicit-any -- cuerpos JSON de la API real, sin tipar a propósito. */
import { test, expect, type Page } from '@playwright/test'
import { RealSession } from './fixtures/realSession'
import { expectNoWcagViolations } from './fixtures/a11y'
import {
  BASE_URL,
  browserState,
  centreA,
  closeAll,
  ensureActiveYear,
  pageAs,
  tag,
  ulid,
  type YearInfo,
} from './fixtures/alumReal'
import { choose } from './fixtures/rekaPick'

/**
 * `REQ-INF-002` (`1.18-e2a`, `docs/modulos/REQ-INF/funcional.md §13.7.4`): indicadores, lista y redacción de informes en navegador
 * real contra la API real. `CA-INF-157` (indicadores), `-158` (redactar y enviar, `CA-INF-043`), `-159` (lecturas solo por
 * acción, `CA-INF-151`), `-160` (otro grupo y familia, `INV-002`) y `-161` (accesibilidad, `CA-INF-084`). Cada test usa su propio
 * grupo, alumno, escala e indicadores, y cada actor entra una vez. Datos sintéticos (`REQ-SEED-005`). Solo con
 * `E2E_REAL_API=1`: `npm run test:e2e:real:inf`.
 */
test.describe('CA-INF-157..161 (REQ-INF-002): indicadores y redacción del informe', () => {
  test.skip(
    process.env.E2E_REAL_API !== '1',
    'Necesita la API real y un centro de prueba: ejecútalo con `npm run test:e2e:real:inf` (apps/web/scripts/e2e-real-inf.sh).',
  )

  test.use({ baseURL: BASE_URL })
  test.describe.configure({ mode: 'default', timeout: 120_000 })

  let admin: RealSession
  let secretaria: RealSession
  let direccion: RealSession
  let docente: RealSession
  let other: RealSession
  let family: RealSession
  let year: YearInfo

  test.beforeAll(async () => {
    test.setTimeout(240_000)
    admin = await RealSession.login(centreA.slug, centreA.adminEmail, centreA.adminPassword)
    secretaria = await RealSession.login(
      centreA.slug,
      centreA.secretariaEmail,
      centreA.staffPassword,
    )
    direccion = await RealSession.login(centreA.slug, centreA.direccionEmail, centreA.staffPassword)
    docente = await RealSession.login(centreA.slug, centreA.docenteEmail, centreA.staffPassword)
    other = await RealSession.login(centreA.slug, centreA.docente2Email, centreA.staffPassword)
    family = await RealSession.login(centreA.slug, centreA.tutorEmail, centreA.staffPassword)
    year = await ensureActiveYear(admin)
  })

  test.afterAll(async () => {
    await closeAll()
    await Promise.all(
      [admin, secretaria, direccion, docente, other, family].map((s) => s?.dispose()),
    )
  })

  const post = async (
    session: RealSession,
    path: string,
    data: Record<string, unknown>,
  ): Promise<string> => (await session.json('POST', path, 201, data)).public_id as string

  const reports = 'infant-development-reports'
  const plusDays = (from: string, days: number): string =>
    new Date(Date.parse(`${from}T00:00:00Z`) + days * 86_400_000).toISOString().slice(0, 10)

  /** Etapa 0-3 con escala, período e indicador, grupo del docente y grupo del segundo docente, con un alumno cada uno. */
  const world = async (label: string) => {
    const levelId = await post(admin, 'education-levels', {
      academic_year: year.id,
      code: `W${label}`,
      name_translations: { 'es-ES': `Etapa ficticia ${label}` },
      stage: 'infantil',
      regime: 'privado',
    })
    const courseId = await post(admin, 'courses', {
      education_level: levelId,
      code: `CW${label}`,
      name_translations: { 'es-ES': `Curso ficticio ${label}` },
    })
    const cycle = await post(direccion, 'infant-cycle-levels', {
      academic_year: year.id,
      education_level: levelId,
      age_cutoff_date: year.startsOn,
    })
    const scale = await post(admin, 'grading-scales', {
      academic_year: year.id,
      code: `EW${label}`,
      name_translations: { 'es-ES': `Escala ficticia ${label}` },
      scale_type: 'cualitativa',
      values: ['Iniciado', 'En proceso', 'Conseguido'].map((text, i) => ({
        code: `V${i}`,
        label_translations: { 'es-ES': text },
        is_passing: i > 0,
      })),
    })

    await direccion.json('PATCH', `infant-cycle-levels/${cycle}`, 200, { development_scale: scale })

    const periodName = `Trimestre ficticio ${label}`
    const period = await post(admin, 'academic-periods', {
      education_level: levelId,
      period_type: 'trimestre',
      name_translations: { 'es-ES': periodName },
      starts_on: year.startsOn,
      ends_on: plusDays(year.startsOn, 90),
    })
    const indicatorText = `Indicador ficticio ${label}`
    const indicator = await post(direccion, 'infant-development-indicators', {
      academic_year: year.id,
      area: 'armonia',
      age_band: '0-1',
      position: 1,
      text: { 'es-ES': indicatorText },
    })
    const values = (await admin.json('GET', `grading-scales/${scale}`, 200)).values.map(
      (value: any) => value.public_id as string,
    )

    const group = async (code: string, tutor: string) => {
      const name = `Grupo ficticio ${code}${label}`
      const id = await post(admin, 'groups', { course: courseId, code: `${code}${label}`, name })

      await post(direccion, 'infant-groups', { group: id, age_band: '0-1' })
      await admin.json('PUT', `groups/${id}/tutors`, 200, { tutors: [tutor] })

      const student = await admin.json(
        'POST',
        'students',
        201,
        { given_name: 'Peque', family_name_1: `Ficticio${code}${label}`, birth_date: '2025-03-01' },
        { 'Idempotency-Key': ulid() },
      )
      const enrollment = await post(secretaria, 'enrollments', {
        student: student.public_id,
        academic_year: year.id,
        course: courseId,
        group: id,
        enrolled_on: year.startsOn,
      })

      return { id, name, kid: student.display_name as string, enrollment }
    }
    const mine = await group('A', centreA.docenteUser)
    const theirs = await group('B', process.env.E2E_A_DOCENTE2_USER ?? '')

    return { period, periodName, indicator, indicatorText, values, mine, theirs }
  }

  type World = Awaited<ReturnType<typeof world>>

  const draft = async (session: RealSession, s: World, group: World['mine']): Promise<string> => {
    const id = await post(session, reports, {
      enrollment: group.enrollment,
      kind: 'periodo',
      period: s.period,
    })

    await session.json('PATCH', `${reports}/${id}`, 200, {
      ratings: [{ indicator: s.indicator, scale_value: s.values[1] }],
      area_notes: [{ area: 'armonia', observation: 'Observación ficticia' }],
    })

    return id
  }

  // --- Ayudas de pantalla -------------------------------------------------------------------------

  const openIndicators = async (page: Page) => {
    await page.goto('/infantil/indicadores')
    await expect(
      page.getByRole('heading', { level: 1, name: 'Indicadores de desarrollo' }),
    ).toBeVisible({ timeout: 30_000 })
  }

  const openReports = async (page: Page) => {
    await page.goto('/infantil/informes')
    await expect(page.getByRole('button', { name: 'Consultar', exact: true })).toBeVisible({
      timeout: 30_000,
    })
  }

  const indicatorRow = (page: Page, text: string) =>
    page.locator('[data-slot="inf-indicator"]').filter({ hasText: text })

  const indicators = async (): Promise<any[]> =>
    (await direccion.json('GET', `infant-development-indicators?academic_year=${year.id}`, 200))
      .data as any[]

  const consultReport = async (page: Page, id: string) => {
    await page.goto(`/infantil/informes/${id}`)
    await page.getByRole('button', { name: 'Consultar informe' }).click()
  }

  const rating = (page: Page, indicator: string, value: string) =>
    page
      .getByRole('radiogroup', { name: indicator, exact: true })
      .getByRole('radio', { name: value, exact: true })

  test('CA-INF-157 (REQ-INF-002): dirección crea, corrige y borra indicadores; el docente los ve sin acciones', async ({
    browser,
  }) => {
    const label = `${tag()}a`
    const s = await world(label)

    await draft(docente, s, s.mine)

    const page = await pageAs(browser, await browserState(direccion))
    const text = `Indicador nuevo ficticio ${label}`
    const corrected = `Indicador corregido ficticio ${label}`
    const dialog = page.getByRole('dialog')

    await openIndicators(page)
    await page.getByRole('button', { name: 'Nuevo indicador' }).click()
    await dialog.locator('#inf-ind-text-es-ES').fill(text)
    await dialog.getByLabel('Posición').fill('5')
    await dialog.getByRole('button', { name: 'Guardar' }).click()
    await expect(dialog).toBeHidden()
    await expect(indicatorRow(page, text)).toBeVisible()

    await indicatorRow(page, text)
      .getByRole('button', { name: /^Editar/ })
      .click()
    await dialog.locator('#inf-ind-text-es-ES').fill(corrected)
    await dialog.getByLabel('Posición').fill('9')
    await dialog.getByRole('button', { name: 'Guardar' }).click()
    await expect(dialog).toBeHidden()

    const found = (await indicators()).find((i) => i.text === corrected)

    expect(found?.position).toBe(9)

    const confirmation = page.getByRole('alertdialog')

    await indicatorRow(page, corrected)
      .getByRole('button', { name: /^Eliminar/ })
      .click()
    await confirmation.getByRole('button', { name: 'Eliminar indicador' }).click()
    await expect(indicatorRow(page, corrected)).toHaveCount(0)
    expect((await indicators()).map((i) => i.text)).not.toContain(corrected)

    // Uno ya valorado no se puede borrar: se ve el motivo.
    await indicatorRow(page, s.indicatorText)
      .getByRole('button', { name: /^Eliminar/ })
      .click()
    await confirmation.getByRole('button', { name: 'Eliminar indicador' }).click()
    await expect(page.getByTestId('inf-indicators-message')).toContainText('ya se ha valorado')
    await expect(indicatorRow(page, s.indicatorText)).toBeVisible()

    const teacher = await pageAs(browser, await browserState(docente))

    await openIndicators(teacher)
    await expect(indicatorRow(teacher, s.indicatorText)).toBeVisible()

    for (const name of ['Nuevo indicador', /^Editar/, /^Eliminar/]) {
      await expect(teacher.getByRole('button', { name })).toHaveCount(0)
    }
  })

  test('CA-INF-158 (REQ-INF-002, CA-INF-043): el docente crea, redacta, guarda y envía; sin las tres observaciones ve qué falta', async ({
    browser,
  }) => {
    const s = await world(`${tag()}b`)
    const page = await pageAs(browser, await browserState(docente))
    const dialog = page.getByRole('dialog', { name: 'Nuevo informe' })

    await openReports(page)
    await page.getByRole('button', { name: 'Nuevo informe' }).click()
    await choose(page, 'Grupo', s.mine.name)
    await choose(page, 'Alumno', s.mine.kid)
    await choose(page, 'Período', s.periodName)
    await dialog.getByRole('button', { name: 'Crear informe' }).click()

    await expect(page.getByRole('heading', { level: 2, name: s.mine.kid })).toBeVisible()

    const id = new URL(page.url()).pathname.split('/').pop()!
    const saved = page.getByTestId('inf-report-message')
    const submit = page.getByRole('button', { name: 'Enviar a validación' })
    const confirmation = page.getByRole('alertdialog')

    await rating(page, s.indicatorText, 'En proceso').click()
    await page.locator('#inf-note-armonia').fill('Observación ficticia de armonía')
    await page.locator('#inf-note-entorno').fill('Observación ficticia de entorno')
    await expect(submit).toBeDisabled()
    await page.getByRole('button', { name: 'Guardar', exact: true }).click()
    await expect(saved).toContainText('Informe guardado')

    await submit.click()
    await confirmation.getByRole('button', { name: 'Enviar' }).click()
    await expect(saved).toContainText('Falta la observación de alguna de las tres áreas')

    await page.locator('#inf-note-comunicacion').fill('Observación ficticia de comunicación')
    await page.getByRole('button', { name: 'Guardar', exact: true }).click()
    await expect(saved).toContainText('Informe guardado')
    await submit.click()
    await confirmation.getByRole('button', { name: 'Enviar' }).click()
    await expect(saved).toContainText('Informe enviado a validación')
    await expect(page.locator('main')).toContainText('Pendiente de validación')
    await expect(page.locator('#inf-note-armonia')).toHaveCount(0)

    const report = await docente.json('GET', `${reports}/${id}`, 200)
    const area = (code: string) => report.areas.find((a: any) => a.area === code)

    expect(report.status).toBe('pendiente_validacion')
    expect(area('entorno').observation).toBe('Observación ficticia de entorno')
    expect(
      area('armonia').ratings.find((r: any) => r.indicator.public_id === s.indicator).scale_value
        .label,
    ).toBe('En proceso')
  })

  test('CA-INF-159 (REQ-INF-002, CA-INF-151): la lista y el informe no se leen hasta pulsar el botón', async ({
    browser,
  }) => {
    const s = await world(`${tag()}c`)
    const id = await draft(docente, s, s.mine)
    const page = await pageAs(browser, await browserState(docente))
    const audited: string[] = []

    page.on('request', (request) => {
      const path = new URL(request.url()).pathname

      if (request.method() === 'GET' && /\/infant-development-reports/.test(path)) {
        audited.push(path)
      }
    })

    await openReports(page)
    await choose(page, 'Grupo', s.mine.name)
    await page.waitForTimeout(1000)
    expect(audited).toEqual([])
    await page.getByRole('button', { name: 'Consultar', exact: true }).click()
    await expect(page.getByRole('rowheader', { name: s.mine.kid })).toBeVisible()
    expect(audited).toHaveLength(1)

    await page.goto(`/infantil/informes/${id}`)
    await expect(page.getByRole('button', { name: 'Consultar informe' })).toBeVisible()
    await page.waitForTimeout(1000)
    expect(audited).toHaveLength(1)
    await page.getByRole('button', { name: 'Consultar informe' }).click()
    await expect(page.getByRole('heading', { level: 2, name: s.mine.kid })).toBeVisible()
    expect(audited).toHaveLength(2)
  })

  test('CA-INF-160 (REQ-INF-002, INV-002): el docente de otro grupo ve el motivo del 404 y la familia solo el aviso', async ({
    browser,
  }) => {
    const s = await world(`${tag()}d`)
    const id = await draft(docente, s, s.mine)
    const own = await draft(other, s, s.theirs)
    const page = await pageAs(browser, await browserState(other))

    await consultReport(page, own)
    await expect(page.getByRole('heading', { level: 2, name: s.theirs.kid })).toBeVisible()

    // Sin recargar la SPA: el informe anterior no puede quedarse en pantalla.
    await page.evaluate((path) => {
      history.pushState({}, '', path)
      dispatchEvent(new PopStateEvent('popstate', { state: {} }))
    }, `/infantil/informes/${id}`)
    await expect(page).toHaveURL(new RegExp(id))
    await expect(page.locator('main')).not.toContainText('Peque')
    await page.getByRole('button', { name: 'Consultar informe' }).click()
    await expect(page.getByTestId('inf-report-error')).toContainText('no está a su cargo')
    await expect(page.locator('main')).not.toContainText('Peque')

    const relative = await pageAs(browser, await browserState(family))
    const asked: string[] = []

    relative.on('request', (request) => {
      const path = new URL(request.url()).pathname

      if (/\/api\/v1\/(infant-|education-levels|groups)/.test(path)) asked.push(path)
    })

    for (const path of ['/infantil/informes', `/infantil/informes/${id}`]) {
      await relative.goto(path)
      await expect(relative.getByText('No puede elegir un grupo')).toBeVisible({ timeout: 30_000 })
      await expect(relative.getByRole('button', { name: /^Consultar/ })).toHaveCount(0)
    }
    await expect(
      relative.getByRole('link', { name: 'Informes de Infantil 0-3' }).first(),
    ).toBeVisible()
    await expect(relative.getByRole('link', { name: 'Indicadores de Infantil 0-3' })).toHaveCount(0)
    await relative.waitForTimeout(1000)
    expect(asked).toEqual([])
  })

  test('CA-INF-161 (REQ-INF-002, CA-INF-084): accesibilidad, teclado, foco, 44 px y 320 px', async ({
    browser,
  }) => {
    const s = await world(`${tag()}e`)
    const id = await draft(docente, s, s.mine)
    const context = async (session: RealSession) => {
      const created = await browser.newContext({
        baseURL: BASE_URL,
        storageState: await browserState(session),
        // Ventana alta, por el mismo motivo que en `CA-INF-143` (`target-size` del menú del *shell*).
        viewport: { width: 1280, height: 2400 },
        hasTouch: true,
        isMobile: true,
        locale: 'es-ES',
      })

      return created.newPage()
    }
    const narrow = async (page: Page, where: string) => {
      await page.setViewportSize({ width: 320, height: 800 })
      await expect(page.getByRole('heading', { level: 1 })).toBeVisible()

      const overflow = await page.evaluate(
        () => document.documentElement.scrollWidth - document.documentElement.clientWidth,
      )

      expect(overflow, `desplazamiento horizontal en ${where}`).toBeLessThanOrEqual(0)
      await page.setViewportSize({ width: 1280, height: 2400 })
    }

    const manager = await context(direccion)

    await openIndicators(manager)
    await expect(indicatorRow(manager, s.indicatorText)).toBeVisible()
    await expectNoWcagViolations(manager, 'indicadores')
    await narrow(manager, 'los indicadores')

    const add = manager.getByRole('button', { name: 'Nuevo indicador' })

    await add.focus()
    await manager.keyboard.press('Enter')
    await expect(manager.getByRole('dialog')).toBeVisible()
    await expectNoWcagViolations(manager, 'diálogo de indicador')
    await manager.keyboard.press('Escape')
    await expect(manager.getByRole('dialog')).toBeHidden()
    await expect(add).toBeFocused()

    const page = await context(docente)

    await openReports(page)
    await choose(page, 'Grupo', s.mine.name)
    await page.getByRole('button', { name: 'Consultar', exact: true }).click()
    await expect(page.getByRole('rowheader', { name: s.mine.kid })).toBeVisible()
    await expectNoWcagViolations(page, 'lista de informes')
    await narrow(page, 'la lista')

    await consultReport(page, id)

    const value = rating(page, s.indicatorText, 'Conseguido')

    await expect(value).toBeVisible()

    const heights = await page
      .locator('label:has([role="radio"])')
      .evaluateAll((labels) => labels.map((l) => l.getBoundingClientRect().height))

    expect(Math.min(...heights), 'botones de valor').toBeGreaterThanOrEqual(44)
    await expectNoWcagViolations(page, 'borrador')

    // Valorar y guardar solo con teclado.
    await value.focus()
    await page.keyboard.press('Space')
    await expect(value).toBeChecked()

    const save = page.getByRole('button', { name: 'Guardar', exact: true })

    await save.focus()
    await page.keyboard.press('Enter')
    await expect(page.getByTestId('inf-report-message')).toContainText('Informe guardado')

    // El foco vuelve al botón al cerrar la confirmación del envío.
    const submit = page.getByRole('button', { name: 'Enviar a validación' })

    await submit.focus()
    await page.keyboard.press('Enter')
    await expect(page.getByRole('alertdialog')).toBeVisible()
    await page.keyboard.press('Escape')
    await expect(page.getByRole('alertdialog')).toBeHidden()
    await expect(submit).toBeFocused()
    await narrow(page, 'el borrador')
  })
})
