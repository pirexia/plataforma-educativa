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

/**
 * `REQ-INF-003`, `REQ-INF-004` (`1.18-e1b`, `docs/modulos/REQ-INF/funcional.md §13.6.4`): pantallas de agenda, parte y adaptación en
 * navegador real contra la API real. `CA-INF-144` (masivo y publicación táctil, `CA-INF-081`), `-145` (parte e histórico), `-146`
 * (lecturas solo por acción, `CA-INF-135`), `-147` (otro grupo, `INV-002`), `-148` (permisos, `CA-INF-137`), `-149` (plan de
 * adaptación) y `-150` (accesibilidad, `CA-INF-084`). Cada test usa su propio grupo y cada actor entra una vez. Datos sintéticos
 * (`REQ-SEED-005`). Solo con `E2E_REAL_API=1`: `npm run test:e2e:real:inf`.
 */
test.describe('CA-INF-144..150 (REQ-INF-003, REQ-INF-004): pantallas del día y adaptación', () => {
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
  ): Promise<any> => session.json('POST', path, 201, data)

  /** Etapa 0-3 privada, un grupo del docente con `children` alumnos y un grupo del segundo docente con uno. */
  const world = async (label: string, children = 1) => {
    const levelId = (
      await post(admin, 'education-levels', {
        academic_year: year.id,
        code: `I${label}`,
        name_translations: { 'es-ES': `Etapa ficticia ${label}` },
        stage: 'infantil',
        regime: 'privado',
      })
    ).public_id as string
    const courseId = (
      await post(admin, 'courses', {
        education_level: levelId,
        code: `C${label}`,
        name_translations: { 'es-ES': `Curso ficticio ${label}` },
      })
    ).public_id as string

    await post(direccion, 'infant-cycle-levels', {
      academic_year: year.id,
      education_level: levelId,
      age_cutoff_date: year.startsOn,
    })

    const group = async (code: string, tutor: string) => {
      const name = `Grupo ficticio ${code}${label}`
      const id = (await post(admin, 'groups', { course: courseId, code: `${code}${label}`, name }))
        .public_id as string

      await post(direccion, 'infant-groups', { group: id, age_band: '0-1' })
      await admin.json('PUT', `groups/${id}/tutors`, 200, { tutors: [tutor] })

      return { id, name }
    }
    const mine = await group('A', centreA.docenteUser)
    const theirs = await group('B', process.env.E2E_A_DOCENTE2_USER ?? '')

    const child = async (groupId: string, suffix: string) => {
      const student = await admin.json(
        'POST',
        'students',
        201,
        { given_name: 'Peque', family_name_1: `Ficticio${suffix}`, birth_date: '2025-03-01' },
        { 'Idempotency-Key': ulid() },
      )
      const enrollment = (
        await post(secretaria, 'enrollments', {
          student: student.public_id,
          academic_year: year.id,
          course: courseId,
          group: groupId,
          enrolled_on: year.startsOn,
        })
      ).public_id as string

      return { enrollment, name: student.display_name as string }
    }
    const kids: Array<{ enrollment: string; name: string }> = []

    for (let i = 0; i < children; i++) kids.push(await child(mine.id, `${label}n${i}`))

    const foreign = await child(theirs.id, `${label}x`)

    return { courseId, mine, theirs, kids, foreign }
  }

  // --- Ayudas de pantalla -------------------------------------------------------------------------

  /**
   * Con la lista larga (grupos acumulados), Reka convierte el desplazamiento en más altura del
   * desplegable y las opciones se mueven bajo el puntero; el salto de `scrollIntoView` de Playwright
   * no llega a asentarse. Se desplaza a pasos, como un dedo, hasta que la opción queda dentro.
   */
  const pick = async (page: Page, name: string, action: 'click' | 'tap') => {
    const option = page.getByRole('option', { name, exact: true })

    await option.evaluate(async (el) => {
      const view = el.closest('[data-reka-select-viewport]') as HTMLElement
      const frame = () => new Promise((done) => requestAnimationFrame(done))
      let still = 0

      for (let step = 0; step < 500 && still < 5; step++) {
        const item = el.getBoundingClientRect()
        const box = view.getBoundingClientRect()
        const delta =
          item.bottom > box.bottom ? item.bottom - box.bottom : Math.min(0, item.top - box.top)

        still = Math.abs(delta) < 1 ? still + 1 : 0
        if (still === 0) view.scrollTop += Math.sign(delta) * Math.min(Math.abs(delta), 80)
        await frame()
      }
    })
    await option[action]()
  }

  const choose = async (page: Page, combobox: string, option: string) => {
    await page.getByRole('combobox', { name: combobox, exact: true }).click()
    await pick(page, option, 'click')
  }

  const consultDay = async (page: Page, groupName: string) => {
    await choose(page, 'Grupo', groupName)
    await page.getByRole('button', { name: 'Consultar el día' }).click()
  }

  const openDaily = async (page: Page) => {
    await page.goto('/infantil/agenda')
    await expect(page.getByRole('heading', { level: 1, name: 'Agenda del día' })).toBeVisible({
      timeout: 30_000,
    })
  }

  const day = async (group: string, date: string): Promise<any[]> =>
    (await docente.json('GET', `infant-daily-logs/day?group=${group}&date=${date}`, 200))
      .data as any[]

  /** La fecha que usa la pantalla (la del navegador), para pedir lo mismo por la API. */
  const screenDate = (page: Page): Promise<string> => page.locator('#inf-day-date').inputValue()

  const annotate = async (enrollment: string, date: string): Promise<any> =>
    docente.json('POST', 'infant-daily-log-entries', 201, {
      enrollment,
      date,
      kind: 'comida',
      meal_service: 'comida',
      meal_amount: 'mitad',
      client_ref: ulid(),
    })

  const today = (): string => new Date().toLocaleDateString('en-CA', { timeZone: 'Europe/Madrid' })

  test('CA-INF-144 (REQ-INF-003, CA-INF-081): a 768 px y táctil, comida de todos menos uno y publicación, sin teclado', async ({
    browser,
  }) => {
    const s = await world(`${tag()}a`, 3)

    // Lista larga a propósito (el desplegable ordena por posición y código): 50 grupos delante dejan
    // el del docente al final, donde Reka lo mueve al desplazarlo.
    for (let i = 0; i < 50; i++) {
      await post(admin, 'groups', {
        course: s.courseId,
        code: `0R${i}${tag()}`,
        name: `Grupo ficticio relleno ${String(i).padStart(2, '0')}${tag()}`,
        position: 1,
      })
    }

    const context = await browser.newContext({
      baseURL: BASE_URL,
      storageState: await browserState(docente),
      viewport: { width: 768, height: 1024 },
      hasTouch: true,
      isMobile: true,
      locale: 'es-ES',
    })
    const page = await context.newPage()

    await openDaily(page)
    await page.getByRole('combobox', { name: 'Grupo', exact: true }).tap()
    await pick(page, s.mine.name, 'tap')
    await page.getByRole('button', { name: 'Consultar el día' }).tap()

    const bulk = page.getByRole('region', { name: 'Registro para todo el grupo' })
    const date = await screenDate(page)

    await bulk.getByRole('radio', { name: 'Almuerzo', exact: true }).tap()
    await bulk.getByRole('radio', { name: 'Todo', exact: true }).tap()
    await bulk.getByRole('checkbox', { name: s.kids[2]!.name }).tap()
    await bulk.getByRole('button', { name: 'Registrar (2)' }).tap()
    await expect(page.getByTestId('inf-bulk-message')).toContainText('2 alumnos')

    await page.getByRole('button', { name: 'Publicar el grupo' }).tap()
    await page.getByRole('alertdialog').getByRole('button', { name: 'Publicar' }).tap()
    await expect(page.getByTestId('inf-publish-message')).toContainText('Partes publicados: 2')

    const rows = await day(s.mine.id, date)
    const of = (enrollment: string) => rows.find((r) => r.enrollment.public_id === enrollment)

    for (const kid of s.kids.slice(0, 2)) {
      expect(of(kid.enrollment).daily_log.status).toBe('publicado')
      expect(of(kid.enrollment).daily_log.entries[0].meal_amount).toBe('todo')
    }
    expect(of(s.kids[2]!.enrollment).daily_log).toBeNull()
    await context.close()
  })

  test('CA-INF-145 (REQ-INF-003): anotar, corregir y borrar en el parte, y el histórico al pedirlo', async ({
    browser,
  }) => {
    const s = await world(`${tag()}b`)
    const kid = s.kids[0]!
    const page = await pageAs(browser, await browserState(docente))

    await openDaily(page)
    await consultDay(page, s.mine.name)

    const date = await screenDate(page)
    const logOfKid = async () => (await day(s.mine.id, date))[0].daily_log

    await page.getByRole('button', { name: new RegExp(`Anotar\\s*: Comida, ${kid.name}`) }).click()

    const dialog = page.getByRole('dialog')

    await dialog.getByRole('radio', { name: 'Almuerzo', exact: true }).click()
    await dialog.getByRole('radio', { name: 'Poco', exact: true }).click()
    await dialog.getByRole('button', { name: 'Guardar' }).click()
    await expect(dialog).toBeHidden()
    expect((await logOfKid()).entries[0].meal_amount).toBe('poco')

    await page.getByRole('link', { name: new RegExp(`Abrir parte\\s*: ${kid.name}`) }).click()
    await page.getByRole('button', { name: 'Consultar parte' }).click()
    await expect(page.getByRole('heading', { level: 2, name: kid.name })).toBeVisible()

    const entries = page.locator('[data-slot="inf-entry"]')

    await entries.getByRole('button', { name: /^Editar/ }).click()
    await dialog.getByRole('radio', { name: 'Casi todo', exact: true }).click()
    await dialog.getByRole('button', { name: 'Guardar' }).click()
    await expect(dialog).toBeHidden()
    await expect(entries).toContainText('Casi todo')
    expect((await logOfKid()).entries[0].meal_amount).toBe('casi_todo')

    await page.getByRole('button', { name: 'Añadir anotación' }).click()
    await dialog.getByRole('radio', { name: 'Higiene', exact: true }).click()
    await dialog.getByRole('radio', { name: 'Cambio de pañal', exact: true }).click()
    await dialog.getByRole('button', { name: 'Guardar' }).click()
    await expect(entries).toHaveCount(2)
    expect((await logOfKid()).entries).toHaveLength(2)

    await entries
      .filter({ hasText: 'Cambio de pañal' })
      .getByRole('button', { name: /^Eliminar/ })
      .click()
    await page.getByRole('alertdialog').getByRole('button', { name: 'Eliminar anotación' }).click()
    await expect(entries).toHaveCount(1)
    expect((await logOfKid()).entries).toHaveLength(1)

    await page.getByRole('button', { name: 'Ver histórico' }).click()

    const history = page.locator('[data-slot="inf-history-item"]')

    await expect(history).toHaveCount(1)
    await expect(history).toContainText('Casi todo')
  })

  test('CA-INF-146 (REQ-INF-003, CA-INF-135): agenda, parte y adaptación no leen nada hasta pulsar el botón', async ({
    browser,
  }) => {
    const s = await world(`${tag()}c`)
    const log = (await annotate(s.kids[0]!.enrollment, today())).daily_log.public_id as string
    const page = await pageAs(browser, await browserState(docente))
    const audited: string[] = []

    page.on('request', (request) => {
      const path = new URL(request.url()).pathname

      if (request.method() === 'GET' && /\/infant-(daily-logs|adaptation-plans)/.test(path)) {
        audited.push(path)
      }
    })

    await openDaily(page)
    await choose(page, 'Grupo', s.mine.name)
    await page.waitForTimeout(1000)
    expect(audited).toEqual([])
    await page.getByRole('button', { name: 'Consultar el día' }).click()
    await expect(page.getByRole('rowheader', { name: new RegExp(s.kids[0]!.name) })).toBeVisible()
    expect(audited).toHaveLength(1)

    await page.goto(`/infantil/agenda/${log}`)
    await expect(page.getByRole('button', { name: 'Consultar parte' })).toBeVisible()
    await page.waitForTimeout(1000)
    expect(audited).toHaveLength(1)
    await page.getByRole('button', { name: 'Consultar parte' }).click()
    await expect(page.getByRole('heading', { level: 2, name: s.kids[0]!.name })).toBeVisible()
    expect(audited).toHaveLength(2)

    await page.goto('/infantil/adaptacion')
    await expect(page.getByRole('button', { name: 'Consultar planes' })).toBeVisible()
    await page.waitForTimeout(1000)
    expect(audited).toHaveLength(2)
    await page.getByRole('button', { name: 'Consultar planes' }).click()
    await expect.poll(() => audited.length).toBe(3)
  })

  test('CA-INF-147 (REQ-INF-003, INV-002): el docente de otro grupo ve el motivo del 404 y ningún nombre', async ({
    browser,
  }) => {
    const s = await world(`${tag()}d`)
    const log = (await annotate(s.kids[0]!.enrollment, today())).daily_log.public_id as string
    const page = await pageAs(browser, await browserState(other))

    await openDaily(page)
    await consultDay(page, s.theirs.name)
    await expect(page.getByRole('rowheader', { name: new RegExp(s.foreign.name) })).toBeVisible()

    await consultDay(page, s.mine.name)
    await expect(page.getByTestId('inf-day-error')).toContainText('no está a su cargo')
    await expect(page.locator('main')).not.toContainText('Peque')

    await page.goto(`/infantil/agenda/${log}`)
    await page.getByRole('button', { name: 'Consultar parte' }).click()
    await expect(page.getByTestId('inf-log-error')).toContainText('no está a su cargo')
    await expect(page.locator('main')).not.toContainText('Peque')
  })

  test('CA-INF-148 (REQ-INF-003, CA-INF-137): dirección lee sin escribir y la familia solo ve el aviso', async ({
    browser,
  }) => {
    const s = await world(`${tag()}e`)

    await annotate(s.kids[0]!.enrollment, today())

    const manager = await pageAs(browser, await browserState(direccion))

    await openDaily(manager)
    await consultDay(manager, s.mine.name)
    await expect(
      manager.getByRole('rowheader', { name: new RegExp(s.kids[0]!.name) }),
    ).toBeVisible()
    await expect(manager.getByRole('region', { name: 'Registro para todo el grupo' })).toHaveCount(
      0,
    )

    for (const name of [/^Anotar/, 'Publicar el grupo', /^Ánimo y notas/, /^Registrar/]) {
      await expect(manager.getByRole('button', { name })).toHaveCount(0)
    }

    const page = await pageAs(browser, await browserState(family))
    const asked: string[] = []

    page.on('request', (request) => {
      const path = new URL(request.url()).pathname

      if (/\/api\/v1\/(infant-|education-levels|groups)/.test(path)) asked.push(path)
    })

    for (const path of ['/infantil/agenda', '/infantil/adaptacion']) {
      await page.goto(path)
      await expect(page.getByText('No puede elegir un grupo')).toBeVisible({ timeout: 30_000 })
      await expect(page.getByRole('button', { name: /^Consultar/ })).toHaveCount(0)
    }
    await page.waitForTimeout(1000)
    expect(asked).toEqual([])
  })

  test('CA-INF-149 (REQ-INF-004): el docente crea el plan, lo publica, anota la evolución de hoy y no puede quitar ese día', async ({
    browser,
  }) => {
    const s = await world(`${tag()}f`)
    const kid = s.kids[0]!
    const page = await pageAs(browser, await browserState(docente))
    const date = today()
    const plans = async (): Promise<any[]> =>
      (
        await docente.json(
          'GET',
          `infant-adaptation-plans?academic_year=${year.id}&group=${s.mine.id}`,
          200,
        )
      ).data

    await page.goto('/infantil/adaptacion')
    await choose(page, 'Grupo', s.mine.name)
    await page.getByRole('button', { name: 'Nuevo plan' }).click()

    const dialog = page.getByRole('dialog', { name: 'Nuevo plan' })

    await choose(page, 'Alumno', kid.name)
    await dialog.getByLabel('Día', { exact: true }).fill(date)
    await dialog.getByLabel('Entrada').fill('09:00')
    await dialog.getByLabel('Salida').fill('11:00')
    await dialog.getByRole('button', { name: 'Guardar' }).click()
    await expect(dialog).toBeHidden()

    const plan = page.locator('[data-slot="inf-plan"]')

    await expect(plan).toBeVisible()
    await plan.getByRole('button', { name: 'Publicar plan' }).click()
    await page.getByRole('alertdialog').getByRole('button', { name: 'Publicar' }).click()
    await expect(page.getByTestId('inf-plan-publish-message')).toContainText('Plan publicado')

    // #1166: con cambios sin guardar, «Nuevo plan» pregunta antes de descartarlos.
    await plan.getByLabel(/^Evolución del/).fill('Se queda tranquilo, ficticio')
    await page.getByRole('button', { name: 'Nuevo plan' }).click()

    const leave = page.getByRole('alertdialog')

    await expect(leave).toContainText('Hay cambios sin guardar')
    await leave.getByRole('button', { name: 'Seguir editando' }).click()
    await expect(leave).toBeHidden()
    await expect(dialog).toBeHidden()
    await expect(plan.getByLabel(/^Evolución del/)).toHaveValue('Se queda tranquilo, ficticio')
    await plan.getByRole('button', { name: /^Guardar evolución/ }).click()
    await expect(page.getByTestId('inf-evolution-message')).toContainText('Evolución guardada')

    const [summary] = await plans()

    expect(summary.status).toBe('publicado')

    const detail = await docente.json('GET', `infant-adaptation-plans/${summary.public_id}`, 200)

    expect(detail.days[0].evolution).toBe('Se queda tranquilo, ficticio')

    await plan.getByRole('button', { name: /^Quitar día/ }).click()
    await plan.getByRole('button', { name: 'Añadir día' }).click()

    const next = new Date(`${date}T00:00:00Z`)

    next.setUTCDate(next.getUTCDate() + 1)
    await plan.getByLabel('Día', { exact: true }).fill(next.toISOString().slice(0, 10))
    await plan.getByLabel('Entrada').fill('09:00')
    await plan.getByLabel('Salida').fill('12:00')
    await plan.getByRole('button', { name: 'Guardar calendario' }).click()
    await expect(page.getByTestId('inf-plan-message')).toContainText('evolución')
    expect(
      (await docente.json('GET', `infant-adaptation-plans/${summary.public_id}`, 200)).days[0]
        .plan_date,
    ).toBe(date)
  })

  test('CA-INF-150 (REQ-INF-003, REQ-INF-004, CA-INF-084): accesibilidad, teclado, foco, 44 px y 320 px', async ({
    browser,
  }) => {
    const s = await world(`${tag()}g`)
    const kid = s.kids[0]!
    const log = (await annotate(kid.enrollment, today())).daily_log.public_id as string

    await docente.json('POST', 'infant-adaptation-plans', 201, {
      enrollment: kid.enrollment,
      days: [{ date: today(), planned_entry: '09:00', planned_exit: '11:00' }],
    })

    const context = await browser.newContext({
      baseURL: BASE_URL,
      storageState: await browserState(docente),
      // Ventana alta, por el mismo motivo que en `CA-INF-143` (`target-size` del menú del *shell*).
      viewport: { width: 1280, height: 2400 },
      hasTouch: true,
      isMobile: true,
      locale: 'es-ES',
    })
    const page = await context.newPage()
    const narrow = async (where: string) => {
      await page.setViewportSize({ width: 320, height: 800 })
      await expect(page.getByRole('heading', { level: 1 })).toBeVisible()

      const overflow = await page.evaluate(
        () => document.documentElement.scrollWidth - document.documentElement.clientWidth,
      )

      expect(overflow, `desplazamiento horizontal en ${where}`).toBeLessThanOrEqual(0)
      await page.setViewportSize({ width: 1280, height: 2400 })
    }
    const tall = async (where: string) => {
      const sizes = await page
        .locator('label:has([role="radio"])')
        .evaluateAll((labels) => labels.map((l) => l.getBoundingClientRect().height))

      expect(sizes.length, where).toBeGreaterThan(0)
      expect(Math.min(...sizes), `botones de valor en ${where}`).toBeGreaterThanOrEqual(44)
    }

    await openDaily(page)
    await consultDay(page, s.mine.name)

    // El nombre del alumno va en el nombre accesible de cada botón de su fila.
    const add = page.getByRole('button', { name: new RegExp(`Anotar\\s*: Comida, ${kid.name}`) })

    await expect(add).toBeVisible()
    await expect(page.getByRole('link', { name: new RegExp(kid.name) })).toBeVisible()
    await tall('la agenda')
    await expectNoWcagViolations(page, 'agenda con datos')

    // El estado no depende solo del color: texto en la insignia y marca en la opción elegida.
    await expect(page.getByRole('rowheader')).toContainText('Borrador')

    // Teclado: se abre, se anota y el foco vuelve al botón al cerrar.
    await add.focus()
    await page.keyboard.press('Enter')

    const dialog = page.getByRole('dialog')

    await expect(dialog).toBeVisible()
    await expectNoWcagViolations(page, 'diálogo de anotación')
    await page.keyboard.press('Escape')
    await expect(dialog).toBeHidden()
    await expect(add).toBeFocused()

    await page.keyboard.press('Enter')
    await dialog.getByRole('radio', { name: 'Almuerzo', exact: true }).focus()
    await page.keyboard.press('Space')
    await dialog.getByRole('radio', { name: 'Nada', exact: true }).focus()
    await page.keyboard.press('Space')
    await expect(dialog.getByRole('radio', { name: 'Nada', exact: true })).toBeChecked()
    await dialog.getByRole('button', { name: 'Guardar' }).focus()
    await page.keyboard.press('Enter')
    await expect(dialog).toBeHidden()
    expect((await day(s.mine.id, today()))[0].daily_log.entries).toHaveLength(2)
    await narrow('la agenda')

    await page.goto(`/infantil/agenda/${log}`)
    await page.getByRole('button', { name: 'Consultar parte' }).click()
    await expect(page.getByRole('heading', { level: 2, name: kid.name })).toBeVisible()
    await tall('el parte')
    await expectNoWcagViolations(page, 'parte')
    await narrow('el parte')

    await page.goto('/infantil/adaptacion')
    await page.getByRole('button', { name: 'Consultar planes' }).click()
    await page.getByRole('button', { name: new RegExp(`Abrir\\s*: ${kid.name}`) }).click()
    await expect(page.locator('[data-slot="inf-plan"]')).toBeVisible()
    await expectNoWcagViolations(page, 'adaptación')
    await narrow('la adaptación')
    await context.close()
  })
})
