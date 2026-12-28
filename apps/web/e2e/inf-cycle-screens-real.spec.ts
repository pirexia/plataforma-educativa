/* eslint-disable @typescript-eslint/no-explicit-any -- cuerpos JSON de la API real, sin tipar a propósito. */
import { test, expect, type Page } from '@playwright/test'
import { RealSession } from './fixtures/realSession'
import { expectNoWcagViolations } from './fixtures/a11y'
import {
  BASE_URL,
  browserState,
  centreA,
  closeAll,
  createStudent,
  ensureActiveYear,
  pageAs,
  tag,
  type YearInfo,
} from './fixtures/alumReal'

/**
 * `REQ-INF-001` (`1.18-e1a`, `docs/modulos/REQ-INF/funcional.md §13.6.4`): pantallas del ciclo de Infantil en navegador real contra la
 * API real. `CA-INF-140` (configurar el ciclo), `-141` (permisos, `CA-INF-080`), `-142` (rechazo por ratio en el alta de matrícula,
 * `CA-INF-083`) y `-143` (accesibilidad, `CA-INF-084`). Cada test usa su propio grupo y cada actor entra una vez. Datos sintéticos
 * (`REQ-SEED-005`). Solo con `E2E_REAL_API=1`: `npm run test:e2e:real:inf`.
 */
test.describe('CA-INF-140..143 (REQ-INF-001): pantallas del ciclo de Infantil', () => {
  test.skip(
    process.env.E2E_REAL_API !== '1',
    'Necesita la API real y un centro de prueba: ejecútalo con `npm run test:e2e:real:inf` (apps/web/scripts/e2e-real-inf.sh).',
  )

  test.use({ baseURL: BASE_URL })
  test.describe.configure({ mode: 'serial', timeout: 120_000 })

  let admin: RealSession
  let secretaria: RealSession
  let direccion: RealSession
  let docente: RealSession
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
    year = await ensureActiveYear(admin)
  })

  test.afterAll(async () => {
    await closeAll()
    await Promise.all([admin, secretaria, direccion, docente].map((s) => s?.dispose()))
  })

  const post = async (path: string, data: Record<string, unknown>): Promise<any> =>
    admin.json('POST', path, 201, data)

  /** Etapa de Infantil privada, un curso y un grupo, por la API. */
  const structure = async (label: string) => {
    const stageName = `Etapa ficticia ${label}`
    const groupName = `Grupo ficticio ${label}`
    const levelId = (
      await post('education-levels', {
        academic_year: year.id,
        code: `I${label}`,
        name_translations: { 'es-ES': stageName },
        stage: 'infantil',
        regime: 'privado',
      })
    ).public_id as string
    const courseName = `Curso ficticio ${label}`
    const courseId = (
      await post('courses', {
        education_level: levelId,
        code: `C${label}`,
        name_translations: { 'es-ES': courseName },
      })
    ).public_id as string
    const groupId = (await post('groups', { course: courseId, code: `G${label}`, name: groupName }))
      .public_id as string

    return { levelId, courseId, groupId, stageName, courseName, groupName }
  }

  const ratioRows = async (): Promise<any[]> =>
    (await direccion.json('GET', `infant-ratio-status?academic_year=${year.id}`, 200)).data

  /** Deja la regla del tramo con ese máximo, por la API. */
  const rule = async (band: string, max: number) => {
    const rows = (await direccion.json('GET', `infant-ratio-rules?academic_year=${year.id}`, 200))
      .data as any[]
    const found = rows.find((r) => r.age_band === band)
    const body = { max_students_per_group: max, legal_reference: 'Norma ficticia 1/2026' }

    if (found) await direccion.json('PATCH', `infant-ratio-rules/${found.public_id}`, 200, body)
    else
      await direccion.json('POST', 'infant-ratio-rules', 201, {
        academic_year: year.id,
        age_band: band,
        ...body,
      })
  }

  const openCycle = async (page: Page) => {
    await page.goto('/infantil/ciclo')
    await expect(page.getByRole('heading', { level: 1, name: /Infantil 0-3/ })).toBeVisible()
    // La primera carga compila la SPA y lee el estado de todos los grupos del curso.
    await expect(page.getByRole('heading', { name: 'Etapas del primer ciclo' })).toBeVisible({
      timeout: 30_000,
    })
  }

  /** La tabla de estado pagina: el centro de pruebas acumula grupos de otros specs, así que se busca por nombre. */
  const statusRow = async (page: Page, groupName: string) => {
    await page.getByRole('searchbox').fill(groupName)

    return page.getByRole('row').filter({ hasText: groupName })
  }

  const choose = async (page: Page, combobox: string, option: string) => {
    await page.getByRole('combobox', { name: combobox }).click()
    await page.getByRole('option', { name: option, exact: true }).click()
  }

  test('CA-INF-140 (REQ-INF-001): dirección marca la etapa, da tramo y máximo y registra la autorización', async ({
    browser,
  }) => {
    const label = `A${tag()}`
    const data = await structure(label)
    const page = await pageAs(browser, await browserState(direccion))

    await openCycle(page)

    await choose(page, 'Etapa de Infantil', data.stageName)
    await page.getByLabel('Fecha de corte de la nueva etapa').fill(year.startsOn)
    await page.getByRole('button', { name: 'Marcar como primer ciclo' }).click()
    await expect(page.getByTestId('inf-levels-message')).toHaveText('Etapa marcada.')

    await choose(page, `Tramo de ${data.groupName}`, 'De 0 a 1 año')
    await page.getByRole('button', { name: `Guardar : ${data.groupName}` }).click()
    await expect(page.getByTestId('inf-groups-message')).toContainText('guardado')

    await page.locator('#inf-max-0-1').fill('7')
    await page.locator('#inf-reference-0-1').fill('Decreto ficticio 140/2026')
    await page.getByRole('button', { name: 'Guardar : De 0 a 1 año' }).click()
    await expect(page.getByTestId('inf-rules-message')).toContainText('Máximo guardado')

    const reference = `EXP-${label}`

    await page.getByRole('button', { name: 'Registrar autorización' }).click()
    const dialog = page.getByRole('dialog', { name: 'Registrar autorización' })

    await dialog.getByLabel('Referencia o expediente').fill(reference)
    await dialog.getByLabel('Organismo que la concede').fill('Consejería ficticia')
    await dialog.getByLabel('Válida desde').fill(year.startsOn)
    await dialog.getByRole('button', { name: 'Guardar' }).click()
    await expect(page.getByTestId('inf-authorization-message')).toHaveText('Autorización guardada.')

    // La API lo refleja y la pantalla muestra el estado de ratio del grupo.
    const levels = (
      await direccion.json('GET', `infant-cycle-levels?academic_year=${year.id}`, 200)
    ).data as any[]

    expect(levels.map((l) => l.education_level.public_id)).toContain(data.levelId)

    const row = (await ratioRows()).find((r) => r.group.public_id === data.groupId)

    expect(row.age_band).toBe('0-1')
    expect(row.max_students_per_group).toBe(7)
    expect(row.state).toBe('con_plazas')

    const authorizations = (await direccion.json('GET', 'infant-cycle-authorizations', 200))
      .data as any[]

    expect(authorizations.map((a) => a.reference)).toContain(reference)

    const status = await statusRow(page, data.groupName)

    await expect(status).toContainText('Con plazas')
    await expect(status).toContainText('7')

    // #1156: quitar el tramo o el máximo deja sin control de ratio y pide confirmación.
    const confirmation = page.getByRole('alertdialog')

    await choose(page, `Tramo de ${data.groupName}`, 'Sin tramo')
    await page.getByRole('button', { name: `Guardar : ${data.groupName}` }).click()
    await confirmation.getByRole('button', { name: 'Cancelar' }).click()
    await expect(confirmation).toBeHidden()
    expect((await ratioRows()).find((r) => r.group.public_id === data.groupId).age_band).toBe('0-1')
    await page.getByRole('button', { name: `Guardar : ${data.groupName}` }).click()
    await confirmation.getByRole('button', { name: `Dejar ${data.groupName} sin tramo` }).click()
    await expect(page.getByTestId('inf-groups-message')).toContainText('guardado')

    const bands = async (): Promise<string[]> =>
      (
        (await direccion.json('GET', `infant-ratio-rules?academic_year=${year.id}`, 200))
          .data as any[]
      ).map((r) => r.age_band)

    await page.getByRole('button', { name: 'Eliminar : De 0 a 1 año' }).click()
    await confirmation.getByRole('button', { name: 'Cancelar' }).click()
    await expect(confirmation).toBeHidden()
    expect(await bands()).toContain('0-1')
    await page.getByRole('button', { name: 'Eliminar : De 0 a 1 año' }).click()
    await confirmation.getByRole('button', { name: 'Eliminar el máximo: De 0 a 1 año' }).click()
    await expect(page.getByTestId('inf-rules-message')).toContainText('Máximo eliminado')
    expect(await bands()).not.toContain('0-1')
  })

  test('CA-INF-141 (REQ-INF-001, CA-INF-080): secretaría ve el ciclo sin acciones y el docente no puede montarlo', async ({
    browser,
  }) => {
    const page = await pageAs(browser, await browserState(secretaria))

    await openCycle(page)
    await expect(page.getByRole('heading', { name: 'Estado de ratio' })).toBeVisible()
    await expect(page.getByRole('heading', { name: 'Autorización administrativa' })).toBeVisible()

    for (const name of [
      /^Guardar/,
      'Marcar como primer ciclo',
      'Conceder excepción',
      /^Registrar/,
    ]) {
      await expect(page.getByRole('button', { name })).toHaveCount(0)
    }
    await expect(page.getByRole('link', { name: /agenda|parte diario/i })).toHaveCount(0)

    const teacher = await pageAs(browser, await browserState(docente))

    await teacher.goto('/')
    await expect(teacher.getByRole('heading', { level: 1 })).toBeVisible()
    await expect(teacher.getByRole('link', { name: 'Ciclo de Infantil 0-3' })).toHaveCount(0)

    await teacher.goto('/infantil/ciclo')
    await expect(teacher.getByRole('alert')).toBeVisible()
    await expect(teacher.getByRole('heading', { name: 'Etapas del primer ciclo' })).toHaveCount(0)
  })

  test('CA-INF-142 (REQ-INF-001, CA-INF-083): el alta en un grupo lleno muestra el motivo y con excepción entra', async ({
    browser,
  }) => {
    const label = `R${tag()}`
    const data = await structure(label)

    await direccion.json('POST', 'infant-cycle-levels', 201, {
      academic_year: year.id,
      education_level: data.levelId,
      age_cutoff_date: year.startsOn,
    })
    await direccion.json('POST', 'infant-groups', 201, { group: data.groupId, age_band: '1-2' })
    await rule('1-2', 1)

    const first = await createStudent(admin, 'Alumno', `Plaza${label}`)

    await secretaria.json('POST', 'enrollments', 201, {
      student: first.id,
      academic_year: year.id,
      course: data.courseId,
      group: data.groupId,
      enrolled_on: year.startsOn,
    })

    const second = await createStudent(admin, 'Alumno', `Espera${label}`)
    const enrollments = async (): Promise<any[]> =>
      (
        await secretaria.json(
          'GET',
          `enrollments?academic_year=${year.id}&group=${data.groupId}`,
          200,
        )
      ).data
    const page = await pageAs(browser, await browserState(secretaria))

    await page.goto(`/alumnado/${second.id}`)
    await page.getByRole('button', { name: 'Matricular', exact: true }).click()

    const form = page.getByRole('dialog', { name: 'Matricular al alumno' })

    await form.getByRole('combobox', { name: 'Curso', exact: true }).click()
    await page.getByRole('option', { name: data.courseName }).click()
    await form.getByRole('combobox', { name: 'Grupo' }).click()
    await page.getByRole('option', { name: data.groupName }).click()
    await form.getByLabel('Fecha de matrícula').fill(year.startsOn)
    await form.getByRole('button', { name: 'Matricular', exact: true }).click()

    await expect(form.locator('#alum-enrollment-group-errors')).toContainText(
      `${data.groupName} no admite más alumnos`,
    )
    await expect(form.getByRole('combobox', { name: 'Grupo' })).toHaveAttribute(
      'aria-invalid',
      'true',
    )
    expect(await enrollments()).toHaveLength(1)

    // Dirección concede la excepción en pantalla y la matrícula entra.
    const manager = await pageAs(browser, await browserState(direccion))

    await openCycle(manager)
    await choose(manager, 'Grupo de la excepción', data.groupName)
    await manager.getByLabel('Justificación').fill('Motivo organizativo ficticio')
    await manager.getByRole('button', { name: 'Conceder excepción' }).click()
    await expect(manager.getByTestId('inf-exceptions-message')).toHaveText('Excepción concedida.')

    await form.getByRole('button', { name: 'Matricular', exact: true }).click()
    await expect(form).toBeHidden()
    expect(await enrollments()).toHaveLength(2)
  })

  test('CA-INF-143 (REQ-INF-001, CA-INF-084): accesibilidad, teclado, foco y 320 px', async ({
    browser,
  }) => {
    const label = `W${tag()}`
    const data = await structure(label)

    await direccion.json('POST', 'infant-cycle-levels', 201, {
      academic_year: year.id,
      education_level: data.levelId,
      age_cutoff_date: year.startsOn,
    })
    await direccion.json('POST', 'infant-groups', 201, { group: data.groupId, age_band: '2-3' })
    await rule('2-3', 10)

    const page = await pageAs(browser, await browserState(direccion))

    await openCycle(page)
    await expect(await statusRow(page, data.groupName)).toBeVisible()
    await expect(page.getByText('Registrar autorización')).toBeVisible()
    await expectNoWcagViolations(page, 'ciclo de Infantil')

    // #1157: al desplazar la página, el menú lateral no pasa por debajo de la barra superior.
    await page.evaluate(() => window.scrollTo(0, document.documentElement.scrollHeight))
    expect((await page.locator('aside').boundingBox())!.y).toBeGreaterThanOrEqual(64)

    // Guardar un máximo solo con teclado.
    await page.locator('#inf-max-2-3').focus()
    await page.keyboard.press('ControlOrMeta+a')
    await page.keyboard.type('11')
    await page.keyboard.press('Enter')
    await expect(page.getByTestId('inf-rules-message')).toContainText('Máximo guardado')
    expect(
      (await ratioRows()).find((r) => r.group.public_id === data.groupId).max_students_per_group,
    ).toBe(11)

    // El foco vuelve al botón al cerrar el diálogo.
    const add = page.getByRole('button', { name: 'Registrar autorización' })

    await add.focus()
    await page.keyboard.press('Enter')
    await expect(page.getByRole('dialog')).toBeVisible()
    await expectNoWcagViolations(page, 'diálogo de autorización')
    await page.keyboard.press('Escape')
    await expect(page.getByRole('dialog')).toBeHidden()
    await expect(add).toBeFocused()

    await page.setViewportSize({ width: 320, height: 800 })
    await expect(page.getByRole('heading', { name: 'Estado de ratio' })).toBeVisible()

    const overflow = await page.evaluate(
      () => document.documentElement.scrollWidth - document.documentElement.clientWidth,
    )

    expect(overflow).toBeLessThanOrEqual(0)
  })
})
