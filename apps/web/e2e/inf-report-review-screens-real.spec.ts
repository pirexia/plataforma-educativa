/* eslint-disable @typescript-eslint/no-explicit-any -- cuerpos JSON de la API real, sin tipar a propósito. */
import { test, expect, type Page } from '@playwright/test'
import { RealSession } from './fixtures/realSession'
import { expectNoWcagViolations } from './fixtures/a11y'
import {
  advance,
  completeDraft,
  consultReport,
  openReports,
  reports,
  reportWorld,
} from './fixtures/infReportWorld'
import {
  BASE_URL,
  browserState,
  centreA,
  closeAll,
  ensureActiveYear,
  pageAs,
  tag,
  type YearInfo,
} from './fixtures/alumReal'
import { choose } from './fixtures/rekaPick'

/**
 * `REQ-INF-002` (`1.18-e2b`, `docs/modulos/REQ-INF/funcional.md §13.7.4`): bandeja, validación, devolución, publicación,
 * rectificación y versiones en navegador real contra la API real. `CA-INF-162` (`CA-INF-082`), `-163` (`CA-INF-044`, `-156`),
 * `-164` (`RN-INF-47`, `CA-INF-154`), `-165` (`CA-INF-049`, `-050`), `-166` (`CA-INF-153`) y `-167` (`CA-INF-084`). Cada test usa
 * su propio grupo, alumno, escala e indicadores, y cada actor entra una vez. Datos sintéticos (`REQ-SEED-005`). Solo con
 * `E2E_REAL_API=1`: `npm run test:e2e:real:inf`.
 */
test.describe('CA-INF-162..167 (REQ-INF-002): revisión y publicación del informe', () => {
  test.skip(
    process.env.E2E_REAL_API !== '1',
    'Necesita la API real y un centro de prueba: ejecútalo con `npm run test:e2e:real:inf` (apps/web/scripts/e2e-real-inf.sh).',
  )

  test.use({ baseURL: BASE_URL })
  test.describe.configure({ mode: 'default', timeout: 150_000 })

  let admin: RealSession
  let secretaria: RealSession
  let direccion: RealSession
  let docente: RealSession
  let family: RealSession
  let year: YearInfo
  let guardian: { guardian: string; unit: string }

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
    family = await RealSession.login(centreA.slug, centreA.tutorEmail, centreA.staffPassword)
    year = await ensureActiveYear(admin)

    const tutorUser = process.env.E2E_A_TUTOR_USER ?? ''
    const found = (await admin.json('GET', `guardians?user=${tutorUser}`, 200)).data as any[]

    if (found.length > 0) {
      guardian = { guardian: found[0].public_id, unit: found[0].family_unit }
    } else {
      const unit = (await admin.json('POST', 'family-units', 201, {})).public_id as string
      const created = await admin.json('POST', 'guardians', 201, {
        user: tutorUser,
        family_unit: unit,
      })

      guardian = { guardian: created.public_id as string, unit }
    }
  })

  test.afterAll(async () => {
    await closeAll()
    await Promise.all([admin, secretaria, direccion, docente, family].map((s) => s?.dispose()))
  })

  const world = (label: string) => reportWorld({ admin, secretaria, direccion, year }, label)

  const signedIn = async (browser: any, session: RealSession): Promise<Page> =>
    pageAs(browser, await browserState(session))

  const get = (id: string) => direccion.json('GET', `${reports}/${id}`, 200)

  const rows = (page: Page, kid: string) => page.getByRole('row').filter({ hasText: kid })

  /** La bandeja junta los informes de todos los grupos y pagina: avanza hasta la fila del alumno. */
  const openFromTray = async (page: Page, tray: 'Por validar' | 'Por publicar', kid: string) => {
    await openReports(page)
    await page.getByRole('button', { name: tray, exact: true }).click()
    await expect(page.getByRole('row').nth(1)).toBeVisible()

    const next = page.getByRole('button', { name: 'Página siguiente' })

    for (let i = 0; i < 20 && (await rows(page, kid).count()) === 0; i++) {
      await next.click()
      await page.waitForTimeout(500)
    }

    await rows(page, kid)
      .first()
      .getByRole('link', { name: /^Abrir/ })
      .click()
    await page.getByRole('button', { name: 'Consultar informe' }).click()
    await expect(page.getByRole('heading', { level: 2, name: kid })).toBeVisible()
  }

  const message = (page: Page) => page.getByTestId('inf-report-message')
  const button = (page: Page, name: string) => page.getByRole('button', { name, exact: true })
  const confirmation = (page: Page) => page.getByRole('alertdialog')

  const giveBack = async (page: Page, reason: string) => {
    await button(page, 'Devolver').click()
    await page.getByRole('dialog').getByLabel('Motivo de la devolución').fill(reason)
    await page.getByRole('dialog').getByRole('button', { name: 'Devolver al docente' }).click()
    await expect(message(page)).toContainText('Informe devuelto')
  }

  test('CA-INF-162 (REQ-INF-002, CA-INF-082): dirección valida y publica desde la bandeja; la familia solo lo ve publicado', async ({
    browser,
  }) => {
    const s = await world(`${tag()}f`)
    const id = await completeDraft(docente, s)
    const studentPublicId = (await get(id)).student.public_id as string
    const person = (await admin.json('GET', `students/${studentPublicId}`, 200)).person
      .public_id as string

    await admin.json('POST', `family-units/${guardian.unit}/students`, 201, {
      student_person: person,
    })
    await admin.json('POST', 'guardian-links', 201, {
      guardian: guardian.guardian,
      student_person: person,
      relationship: 'madre',
      is_legal_guardian: true,
    })

    const hidden = async () => {
      expect((await family.send('GET', `${reports}/${id}`)).status()).toBe(404)

      const list = await family.json(
        'GET',
        `${reports}?academic_year=${year.id}&student=${studentPublicId}`,
        200,
      )

      expect(list.meta.total).toBe(0)
    }

    const teacher = await signedIn(browser, docente)

    await consultReport(teacher, id)
    await button(teacher, 'Enviar a validación').click()
    await confirmation(teacher).getByRole('button', { name: 'Enviar' }).click()
    await expect(message(teacher)).toContainText('Informe enviado a validación')
    await hidden()

    const manager = await signedIn(browser, direccion)

    await openFromTray(manager, 'Por validar', s.mine.kid)
    await button(manager, 'Validar').click()
    await expect(message(manager)).toContainText('Informe validado')
    await hidden()

    await openFromTray(manager, 'Por publicar', s.mine.kid)
    await button(manager, 'Publicar').click()
    await expect(confirmation(manager)).toContainText('La familia lo verá')
    await confirmation(manager).getByRole('button', { name: 'Publicar informe' }).click()
    await expect(message(manager)).toContainText('Informe publicado')

    const seen = await family.json('GET', `${reports}/${id}`, 200)

    expect(seen.status).toBe('publicado')
  })

  test('CA-INF-163 (REQ-INF-002, CA-INF-044, CA-INF-156): dirección devuelve un pendiente y un validado; el docente los distingue y reenvía', async ({
    browser,
  }) => {
    const s = await world(`${tag()}g`)
    const pending = await completeDraft(docente, s)
    const validated = await completeDraft(docente, s, { kind: 'final_ciclo', period: undefined })

    await advance({ direccion }, docente, pending, 'pendiente_validacion')
    await advance({ direccion }, docente, validated, 'validado')

    const manager = await signedIn(browser, direccion)

    for (const id of [pending, validated]) {
      await consultReport(manager, id)
      await giveBack(manager, `Motivo ficticio ${id.slice(-4)}`)
      expect((await get(id)).status).toBe('borrador')
    }

    const teacher = await signedIn(browser, docente)

    await openReports(teacher)
    await choose(teacher, 'Grupo', s.mine.name)
    await button(teacher, 'Consultar').click()
    await expect(rows(teacher, s.mine.kid).getByText('Devuelto', { exact: true })).toHaveCount(2)

    for (const id of [pending, validated]) {
      await consultReport(teacher, id)
      await expect(teacher.locator('[data-slot="inf-return-reason"]')).toContainText(
        `Motivo ficticio ${id.slice(-4)}`,
      )
      await button(teacher, 'Enviar a validación').click()
      await confirmation(teacher).getByRole('button', { name: 'Enviar' }).click()
      await expect(message(teacher)).toContainText('Informe enviado a validación')
      expect((await get(id)).status).toBe('pendiente_validacion')
    }
  })

  test('CA-INF-164 (REQ-INF-002, RN-INF-47, CA-INF-154): dirección es avisada, corrige y no puede validar; el administrador sí', async ({
    browser,
  }) => {
    const s = await world(`${tag()}h`)
    const id = await completeDraft(docente, s)
    const manager = await signedIn(browser, direccion)

    await consultReport(manager, id)
    await button(manager, 'Editar el borrador').click()
    await expect(confirmation(manager)).toContainText('no puede validarlo después')
    await confirmation(manager).getByRole('button', { name: 'Entiendo, continuar' }).click()
    await manager.locator('#inf-report-comment').fill('Corrección ficticia de dirección')
    await button(manager, 'Guardar').click()
    await expect(message(manager)).toContainText('Informe guardado')

    await docente.json('POST', `${reports}/${id}/submission`, 200, {})
    await consultReport(manager, id)
    await expect(manager.locator('[data-slot="inf-validation-excluded"]')).toContainText(
      'No puede validar este informe',
    )
    await expect(button(manager, 'Validar')).toHaveCount(0)

    const other = await signedIn(browser, admin)

    await consultReport(other, id)
    await button(other, 'Validar').click()
    await expect(message(other)).toContainText('Informe validado')
    expect((await get(id)).status).toBe('validado')
  })

  test('CA-INF-165 (REQ-INF-002, CA-INF-049, CA-INF-050): el publicado no se edita; rectificado y publicado, la versión 1 enlaza a la 2', async ({
    browser,
  }) => {
    const s = await world(`${tag()}i`)
    const id = await completeDraft(docente, s)

    await advance({ direccion }, docente, id, 'publicado')

    const teacher = await signedIn(browser, docente)

    await consultReport(teacher, id)
    await expect(teacher.getByRole('heading', { level: 2, name: s.mine.kid })).toBeVisible()
    await expect(teacher.locator('textarea')).toHaveCount(0)
    for (const name of ['Guardar', 'Editar el borrador', 'Eliminar borrador']) {
      await expect(button(teacher, name)).toHaveCount(0)
    }

    await button(teacher, 'Rectificar').click()
    await expect(teacher.locator('header').last()).toContainText('Versión 2')
    await expect(teacher).not.toHaveURL(new RegExp(id))

    const copy = new URL(teacher.url()).pathname.split('/').pop()!

    await advance({ direccion }, docente, copy, 'publicado')
    await consultReport(teacher, id)

    const note = teacher.locator('[data-slot="inf-superseded"]')

    await expect(note).toContainText('sustituido por una versión posterior')
    await note.getByRole('link', { name: 'Ver la versión vigente' }).click()
    await expect(teacher).toHaveURL(new RegExp(copy))
    await button(teacher, 'Consultar informe').click()
    await expect(teacher.locator('header').last()).toContainText('Versión 2')
    await expect(teacher.locator('header').last()).toContainText('Publicado')
    await expect(teacher.locator('[data-slot="inf-versions"]')).toContainText('Sustituido')
  })

  test('CA-INF-166 (REQ-INF-002, CA-INF-153): cada perfil ve solo sus acciones y solo se elimina un borrador', async ({
    browser,
  }) => {
    const s = await world(`${tag()}j`)
    const state = await completeDraft(docente, s)
    const other = await completeDraft(docente, s, { kind: 'final_ciclo', period: undefined })
    const teacher = await signedIn(browser, docente)
    const manager = await signedIn(browser, direccion)

    const actions = async (page: Page, id: string, visible: string[], status: string) => {
      await consultReport(page, id)
      await expect(page.locator('header').last()).toContainText(status)

      for (const name of ['Validar', 'Devolver', 'Publicar', 'Eliminar borrador', 'Rectificar']) {
        await expect(button(page, name), `${name} en ${status}`).toHaveCount(
          visible.includes(name) ? 1 : 0,
        )
      }
    }

    await actions(teacher, state, [], 'Borrador')
    await actions(manager, state, ['Eliminar borrador'], 'Borrador')
    await docente.json('POST', `${reports}/${state}/submission`, 200, {})
    await actions(teacher, state, [], 'Pendiente de validación')
    await actions(manager, state, ['Validar', 'Devolver'], 'Pendiente de validación')
    await direccion.json('POST', `${reports}/${state}/validation`, 200, {})
    await actions(teacher, state, [], 'Validado')
    await actions(manager, state, ['Devolver', 'Publicar'], 'Validado')
    await direccion.json('POST', `${reports}/${state}/publication`, 200, {})
    await actions(teacher, state, ['Rectificar'], 'Publicado')
    await actions(manager, state, [], 'Publicado')

    await openReports(manager)
    await expect(button(manager, 'Nuevo informe')).toHaveCount(0)
    await consultReport(manager, other)
    await button(manager, 'Eliminar borrador').click()
    await confirmation(manager).getByRole('button', { name: 'Eliminar borrador' }).click()
    await expect(manager).toHaveURL(/\/infantil\/informes$/)
    expect((await direccion.send('GET', `${reports}/${other}`)).status()).toBe(404)
  })

  test('CA-INF-167 (REQ-INF-002, CA-INF-084): bandeja, pendiente, devolución y versiones accesibles, con teclado y a 320 px', async ({
    browser,
  }) => {
    const s = await world(`${tag()}k`)
    const published = await completeDraft(docente, s)

    await advance({ direccion }, docente, published, 'publicado')

    const copy = (await docente.json('POST', `${reports}/${published}/rectification`, 201, {}))
      .public_id as string

    await advance({ direccion }, docente, copy, 'pendiente_validacion')

    const context = await browser.newContext({
      baseURL: BASE_URL,
      storageState: await browserState(direccion),
      // Ventana alta, por el mismo motivo que en `CA-INF-143` (`target-size` del menú del *shell*).
      viewport: { width: 1280, height: 2400 },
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

    await openReports(page)
    await button(page, 'Por validar').click()
    await expect(page.getByRole('row').nth(1)).toBeVisible()
    await expectNoWcagViolations(page, 'bandeja')
    await narrow('la bandeja')

    await consultReport(page, copy)
    await expect(page.locator('[data-slot="inf-versions"]')).toContainText('Publicado')
    await expectNoWcagViolations(page, 'pendiente con versiones')
    await narrow('el informe pendiente')

    // Devolver solo con teclado.
    const open = button(page, 'Devolver')

    await open.focus()
    await page.keyboard.press('Enter')

    const dialog = page.getByRole('dialog')

    await expect(dialog).toBeVisible()
    await expectNoWcagViolations(page, 'diálogo de devolución')
    await page.setViewportSize({ width: 320, height: 800 })

    const overflow = await dialog.evaluate((el) => el.scrollWidth - el.clientWidth)

    expect(overflow, 'desplazamiento horizontal en el diálogo').toBeLessThanOrEqual(0)
    await page.setViewportSize({ width: 1280, height: 2400 })
    await page.keyboard.press('Escape')
    await expect(dialog).toBeHidden()
    await expect(open).toBeFocused()
    await page.keyboard.press('Enter')
    await dialog.locator('#inf-return-reason').focus()
    await page.keyboard.type('Motivo ficticio por teclado')

    const confirm = dialog.getByRole('button', { name: 'Devolver al docente' })

    await confirm.focus()
    await page.keyboard.press('Enter')
    await expect(message(page)).toContainText('Informe devuelto')
    await context.close()
  })
})
