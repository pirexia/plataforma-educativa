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
 * `REQ-CALIF-001` (`1.16-d1`, `docs/modulos/REQ-CALIF/interfaz-1.16-d.md §9.1`): pantallas de configuración y de
 * evaluaciones de grupo en navegador real contra la API real (cookie de sesión y CSRF reales; datos sintéticos de
 * `REQ-SEED-005`).
 *
 * - **E1** (`CA-CALIF-081`, `-082`): administración crea un período final, intenta abrir sin escala, asigna la escala a la
 *   etapa, abre todos los grupos y repite («0 nuevas»).
 * - **E8** (`CA-CALIF-084`, `-086`, `-087`): el tutor cierra con ausencias en dos confirmaciones, dirección publica y el tutor
 *   reabre con motivo.
 * - **E7** (parte de estas pantallas, `CA-CALIF-085`): docente y tutor a la vez solo ve «Cerrar» en su tutoría.
 *
 * E2-E6, E9 y E10 llegan con la rejilla y el historial (`1.16-d2`). Cada actor entra una sola vez (límite de 10 por minuto).
 * **ORDEN**: antes de `alum-group-change-real.spec.ts`, que cierra el curso activo. Solo con `E2E_REAL_API=1`:
 * `npm run test:e2e:real:alum` (scripts/e2e-real-alum.sh).
 */
test.describe
  .serial('REQ-CALIF-001 (1.16-d1): configuración y evaluaciones de grupo en pantalla contra la API real', () => {
  test.skip(
    process.env.E2E_REAL_API !== '1',
    'Necesita la API real y un centro de pruebas: ejecútalo con `npm run test:e2e:real:alum` (apps/web/scripts/e2e-real-alum.sh).',
  )
  skipUnlessLocalTarget()

  test.use({ baseURL: BASE_URL })

  const label = tag()
  const periodName = `Final ficticia ${label}`
  const states: Record<string, any> = {}
  let admin: RealSession
  let year: YearInfo
  let structure: Structure
  let scaleName = ''
  /** Segundo escenario (E8): evaluaciones ya abiertas, preparadas por la API. */
  let closing: Structure
  const closingPeriod = `Cierre ficticio ${label}`

  async function rowOf(page: Page, group: string) {
    return page.getByRole('row').filter({ hasText: group })
  }

  /** Configura escala y período de la etapa de `target` y abre sus evaluaciones. */
  async function openByApi(target: Structure, name: string): Promise<void> {
    const targetLevel = (await admin.json('GET', `courses/${target.course}`, 200))
      .education_level as string
    const scale = (
      await admin.json('POST', 'grading-scales', 201, {
        academic_year: year.id,
        code: `B${label}`,
        name_translations: { 'es-ES': `Escala cierre ${label}` },
        scale_type: 'numerica',
        min_value: '0',
        max_value: '10',
        decimals: 1,
        passing_min_value: '5',
      })
    ).public_id as string

    await admin.json('POST', 'grading-scale-assignments', 201, {
      education_level: targetLevel,
      grading_scale: scale,
    })

    const period = (
      await admin.json('POST', 'evaluation-periods', 201, {
        education_level: targetLevel,
        kind: 'final',
        name_translations: { 'es-ES': name },
      })
    ).public_id as string

    await admin.json('POST', `evaluation-periods/${period}/group-evaluations`, 200, { all: true })
  }

  test.beforeAll(async () => {
    test.setTimeout(240_000)
    admin = await RealSession.login(centreA.slug, centreA.adminEmail, centreA.adminPassword)
    year = await ensureActiveYear(admin)
    structure = await createStructure(admin, year.id, `A${label}`)
    scaleName = `Numérica pantalla ${label}`
    await admin.json('POST', 'grading-scales', 201, {
      academic_year: year.id,
      code: `P${label}`,
      name_translations: { 'es-ES': scaleName },
      scale_type: 'numerica',
      min_value: '0',
      max_value: '10',
      decimals: 1,
      passing_min_value: '5',
    })

    closing = await createStructure(admin, year.id, `C${label}`)

    for (const given of ['Uno', 'Dos']) {
      const student = await createStudent(admin, `${given}${label}`, 'Ficticio')

      await enroll(admin, student.id, year, closing, closing.groupFrom)
    }

    await openByApi(closing, closingPeriod)

    // El tutor de `tutor_grupo` tutoriza el grupo de cierre; la cuenta docente y tutora tutoriza el origen e imparte en el destino.
    await admin.json('PUT', `groups/${closing.groupFrom}/tutors`, 200, {
      tutors: [centreA.tutorGrupoUser, centreA.docenteTutorUser],
    })
    await admin.json('POST', 'teaching-assignments', 201, {
      teacher: centreA.docenteTutorUser,
      group: closing.groupTo,
      subject: closing.subject,
    })

    states.admin = await loginState(centreA.adminEmail, centreA.adminPassword)
    states.tutor = await loginState(centreA.tutorGrupoEmail, centreA.staffPassword)
    states.direccion = await loginState(centreA.direccionEmail, centreA.staffPassword)
    states.docenteTutor = await loginState(centreA.docenteTutorEmail, centreA.staffPassword)
  })

  test.afterAll(async () => {
    await closeAll()
    await admin?.dispose()
  })

  test('E1 CA-CALIF-081 CA-CALIF-082: administración crea un período, asigna la escala y abre las evaluaciones, sin repetirlas', async ({
    browser,
  }) => {
    const page = await pageAs(browser, states.admin)

    await page.goto('/evaluacion/configuracion')
    await expect(
      page.getByRole('heading', { level: 1, name: 'Configuración de evaluación' }),
    ).toBeVisible()

    await page.getByRole('button', { name: 'Nuevo período' }).first().click()

    const form = page.getByRole('dialog')

    await form.getByRole('combobox', { name: 'Etapa' }).click()
    await page.getByRole('option', { name: `Etapa ficticia A${label}` }).click()
    await form.getByRole('combobox', { name: 'Tipo' }).click()
    await page.getByRole('option', { name: 'Final', exact: true }).click()
    await form
      .getByRole('textbox', { name: /Nombre/ })
      .first()
      .fill(periodName)
    await form.getByRole('button', { name: 'Crear' }).click()
    await expect(page.getByTestId('calif-periods-message')).toHaveText('Período creado.')

    // CA-CALIF-082: sin escala no se abre nada, con el mensaje del servidor y el enlace.
    await page.getByRole('button', { name: `Abrir evaluaciones de ${periodName}` }).click()
    await page.getByRole('dialog').getByRole('button', { name: 'Abrir', exact: true }).click()
    await expect(page.getByRole('dialog').getByRole('alert')).toContainText(
      'no tiene una escala de calificación',
    )
    await page.getByRole('dialog').getByRole('button', { name: 'Asignar una escala' }).click()
    await expect(page.getByRole('dialog')).toHaveCount(0)

    await page.getByRole('button', { name: `Asignar escala a Etapa ficticia A${label}` }).click()
    await page.getByRole('dialog').getByRole('combobox', { name: 'Escala de calificación' }).click()
    await page.getByRole('option', { name: scaleName }).click()
    await page.getByRole('dialog').getByRole('button', { name: 'Guardar' }).click()
    await expect(page.getByTestId('calif-scales-message')).toHaveText('Escala guardada.')

    // CA-CALIF-081: todos los grupos de la etapa (dos) y, al repetir, ninguno nuevo.
    for (const expected of ['2 nuevas', '0 nuevas']) {
      await page.getByRole('button', { name: `Abrir evaluaciones de ${periodName}` }).click()
      await page.getByRole('dialog').getByRole('button', { name: 'Abrir', exact: true }).click()
      await expect(page.getByTestId('calif-periods-message')).toContainText(expected)
    }

    const rows = (
      await admin.json(
        'GET',
        `group-evaluations?group=${structure.groupFrom},${structure.groupTo}&per_page=100`,
        200,
      )
    ).data

    expect(rows).toHaveLength(2)
  })

  test('E8 CA-CALIF-084 CA-CALIF-086 CA-CALIF-087: el tutor cierra con ausencias, dirección publica y el tutor reabre con motivo', async ({
    browser,
  }) => {
    const tutor = await pageAs(browser, states.tutor)
    const periodRequests: string[] = []
    const closures: unknown[] = []

    tutor.on('request', (request) => {
      if (request.url().includes('/evaluation-periods')) periodRequests.push(request.url())
      if (request.url().endsWith('/closure')) closures.push(request.postDataJSON())
    })

    await tutor.goto('/evaluacion/grupos')

    const row = await rowOf(tutor, closing.groupFromName)

    await expect(row).toContainText(closingPeriod)
    await expect(row).toContainText('Abierta')

    // Cancelar la segunda confirmación la deja abierta.
    const closeButton = row.getByRole('button', { name: /^Cerrar / })

    await closeButton.click()
    await tutor
      .getByRole('alertdialog')
      .getByRole('button', { name: /^Cerrar / })
      .click()
    await expect(tutor.getByRole('alertdialog')).toContainText('Faltan 2 calificaciones')
    await tutor.getByRole('alertdialog').getByRole('button', { name: 'Cancelar' }).click()
    await expect(row).toContainText('Abierta')

    await closeButton.click()
    await tutor
      .getByRole('alertdialog')
      .getByRole('button', { name: /^Cerrar / })
      .click()
    await expect(tutor.getByRole('alertdialog')).toContainText('Faltan 2 calificaciones')
    await tutor
      .getByRole('alertdialog')
      .getByRole('button', { name: /^Cerrar igualmente/ })
      .click()
    await expect(row).toContainText('Cerrada')
    // CA-CALIF-086: el primer intento nunca lleva `confirm_missing`; CA-CALIF-084: el tutor no pide períodos.
    expect(closures).toEqual([{}, {}, { confirm_missing: true }])
    expect(periodRequests).toEqual([])

    const direccion = await pageAs(browser, states.direccion)

    await direccion.goto(`/evaluacion/grupos?group=${closing.groupFrom}`)

    const published = await rowOf(direccion, closing.groupFromName)

    await published.getByRole('button', { name: /^Publicar / }).click()
    await direccion
      .getByRole('alertdialog')
      .getByRole('button', { name: /^Publicar / })
      .click()
    await expect(published).toContainText('Publicada el')

    await tutor.reload()
    await expect(row).toContainText('Publicada el')
    await row.getByRole('button', { name: /^Reabrir / }).click()

    const dialog = tutor.getByRole('dialog')

    await expect(dialog).toContainText('Se retirará la publicación')
    await dialog.getByRole('button', { name: 'Reabrir' }).click()
    await expect(dialog).toContainText('El motivo es obligatorio')
    await dialog.getByRole('textbox', { name: 'Motivo' }).fill('Error ficticio en una calificación')
    await dialog.getByRole('button', { name: 'Reabrir' }).click()
    await expect(row).toContainText('Abierta')
    await expect(row).toContainText('Sin publicar')

    await row.getByRole('button', { name: /^Ver el registro/ }).click()
    await expect(tutor.getByRole('dialog')).toContainText('Publicación retirada')
    await expect(tutor.getByRole('dialog')).toContainText(
      'Motivo: Error ficticio en una calificación',
    )
  })

  test('E7 CA-CALIF-085: docente y tutor a la vez solo ve «Cerrar» en el grupo que tutoriza', async ({
    browser,
  }) => {
    const page = await pageAs(browser, states.docenteTutor)

    await page.goto('/evaluacion/grupos')

    const tutored = await rowOf(page, closing.groupFromName)
    const taught = await rowOf(page, closing.groupToName)

    await expect(tutored).toContainText('Abierta')
    await expect(taught).toContainText('Abierta')
    await expect(tutored.getByRole('button', { name: /^Cerrar / })).toHaveCount(1)
    await expect(taught.getByRole('button', { name: /^Cerrar / })).toHaveCount(0)
  })
})
