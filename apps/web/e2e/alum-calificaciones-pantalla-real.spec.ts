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
  tutorGuardian,
  ulid,
  type Structure,
  type YearInfo,
} from './fixtures/alumReal'

/**
 * `REQ-CALIF-001` (`1.16-d1` y `1.16-d2`, `docs/modulos/REQ-CALIF/interfaz-1.16-d.md §9.1`): pantallas de configuración y de
 * evaluaciones de grupo en navegador real contra la API real (cookie de sesión y CSRF reales; datos sintéticos de
 * `REQ-SEED-005`).
 *
 * - **E1** (`CA-CALIF-081`, `-082`): administración crea un período final, intenta abrir sin escala, asigna la escala a la
 *   etapa, abre todos los grupos y repite («0 nuevas»).
 * - **E8** (`CA-CALIF-084`, `-086`, `-087`): el tutor cierra con ausencias en dos confirmaciones, dirección publica y el tutor
 *   reabre con motivo.
 * - **E7** (parte de estas pantallas, `CA-CALIF-085`): docente y tutor a la vez solo ve «Cerrar» en su tutoría.
 *
 * Rejilla (`1.16-d2`, `interfaz-1.16-d.md §6`):
 *
 * - **E2** (`CA-CALIF-088`, `-090`): el docente llega desde el panel en ≤3 clics, califica tres, comenta, guarda y recarga.
 * - **E3** (`CA-CALIF-091`): `422` en la segunda fila enviada y corrección.
 * - **E4** (`CA-CALIF-092`): salir y cambiar de asignatura con cambios.
 * - **E5** (`CA-CALIF-095`, `-096`): elementos al 90 y al 100, notas, propuesta y «Usar propuestas».
 * - **E6** (`CA-CALIF-093`): administración cierra por la API mientras el docente edita.
 * - **E7** (`CA-CALIF-089`): docente y tutor edita la suya y lee la ajena.
 * - **E10** (`CA-CALIF-098`, `-099`): a 320 px y solo con teclado.
 *
 * Historial (`interfaz-1.16-d.md §7`):
 *
 * - **E9** (`CA-CALIF-170`, `-173`): secretaría va de la ficha al historial y ve nombres; el tutor legal no tiene enlace y la
 *   URL directa da «sin permiso». Los **dos cursos** de `CA-CALIF-170` los cubre Vitest: la API solo crea períodos de
 *   evaluación en el curso activo.
 *
 * Cada actor entra una sola vez (límite de 10 por minuto).
 * **ORDEN**: antes de `alum-group-change-real.spec.ts`, que cierra el curso activo. Solo con `E2E_REAL_API=1`:
 * `npm run test:e2e:real:alum` (scripts/e2e-real-alum.sh).
 */
test.describe
  .serial('REQ-CALIF-001 (1.16-d): configuración, evaluaciones, rejilla e historial en pantalla contra la API real', () => {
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

  /** Tercer escenario (rejilla): un grupo, dos asignaturas, tres alumnos. */
  let grading: Structure
  let secondSubject = ''
  let gradingEvaluation = ''
  /** El primer alumno de la rejilla, hijo del tutor legal (E9). */
  let anaId = ''
  const gradingPeriod = `Rejilla ficticia ${label}`
  const students = ['Ana', 'Bruno', 'Carla'].map((given) => `${given}${label}`)
  const [ana, bruno, carla] = students as [string, string, string]
  const subjectName = `Asignatura ficticia R${label}`
  const secondName = `Asignatura segunda R${label}`

  const valueOf = (page: Page, student: string) =>
    page.getByRole('textbox', { name: new RegExp(`^Calificación de ${student} `) })
  const saveButton = (page: Page) => page.getByRole('button', { name: 'Guardar', exact: true })
  const message = (page: Page) => page.getByTestId('calif-grading-message')

  async function openGrading(page: Page): Promise<void> {
    await page.goto(`/evaluacion/grupos/${gradingEvaluation}`)
    await expect(valueOf(page, ana)).toBeVisible()
  }

  /** La asignatura que ve y escribe el docente por defecto es la primera. */
  async function gradesByApi(subject: string): Promise<Record<string, any>> {
    const body = await admin.json(
      'GET',
      `group-evaluations/${gradingEvaluation}/grades?subject=${subject}`,
      200,
    )

    return Object.fromEntries(
      body.data.enrollments.map((row: any) => [row.student_name.split(' ')[0], row.grades[0]]),
    )
  }

  async function comment(page: Page, student: string, text: string): Promise<void> {
    await page
      .getByRole('button', { name: new RegExp(`(Añadir|Editar) comentario de ${student} `) })
      .click()
    await page.getByRole('textbox', { name: 'Comentario' }).fill(text)
    await page.getByRole('button', { name: 'Aceptar' }).click()
    await expect(page.getByRole('dialog')).toHaveCount(0)
  }

  async function rowOf(page: Page, group: string) {
    return page.getByRole('row').filter({ hasText: group })
  }

  /** Configura escala y período de la etapa de `target` y abre sus evaluaciones. */
  async function openByApi(target: Structure, name: string, code = 'B'): Promise<void> {
    const targetLevel = (await admin.json('GET', `courses/${target.course}`, 200))
      .education_level as string
    const scale = (
      await admin.json('POST', 'grading-scales', 201, {
        academic_year: year.id,
        code: `${code}${label}`,
        name_translations: { 'es-ES': `Escala ${code} ${label}` },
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

    grading = await createStructure(admin, year.id, `R${label}`)
    secondSubject = (
      await admin.json('POST', 'subjects', 201, {
        course: grading.course,
        code: `T${label}`,
        name_translations: { 'es-ES': secondName },
      })
    ).public_id as string
    await admin.json('PUT', `groups/${grading.groupFrom}/subjects`, 200, {
      subjects: [grading.subject, secondSubject],
    })

    // La primera alumna es hija del tutor legal (E9): el alta va en su unidad familiar.
    const { guardian, unit } = await tutorGuardian(admin)
    const child = await admin.json(
      'POST',
      'students',
      201,
      { given_name: ana, family_name_1: 'Ficticio', birth_date: '2015-04-12', family_unit: unit },
      { 'Idempotency-Key': ulid() },
    )

    anaId = child.public_id as string
    await admin.json('POST', 'guardian-links', 201, {
      guardian,
      student_person: child.person.public_id,
      relationship: 'madre',
      is_legal_guardian: true,
    })
    await enroll(admin, anaId, year, grading, grading.groupFrom)

    for (const given of [bruno, carla]) {
      const student = await createStudent(admin, given, 'Ficticio')

      await enroll(admin, student.id, year, grading, grading.groupFrom)
    }

    await openByApi(grading, gradingPeriod, 'G')
    gradingEvaluation = (
      await admin.json('GET', `group-evaluations?group=${grading.groupFrom}`, 200)
    ).data[0].public_id as string

    for (const subject of [grading.subject, secondSubject]) {
      await admin.json('POST', 'teaching-assignments', 201, {
        teacher: centreA.docenteUser,
        group: grading.groupFrom,
        subject,
      })
    }

    await admin.json('PUT', `groups/${grading.groupFrom}/tutors`, 200, {
      tutors: [centreA.docenteTutorUser],
    })
    await admin.json('POST', 'teaching-assignments', 201, {
      teacher: centreA.docenteTutorUser,
      group: grading.groupFrom,
      subject: secondSubject,
    })

    states.admin = await loginState(centreA.adminEmail, centreA.adminPassword)
    states.docente = await loginState(centreA.docenteEmail, centreA.staffPassword)
    states.tutor = await loginState(centreA.tutorGrupoEmail, centreA.staffPassword)
    states.direccion = await loginState(centreA.direccionEmail, centreA.staffPassword)
    states.docenteTutor = await loginState(centreA.docenteTutorEmail, centreA.staffPassword)
    states.secretaria = await loginState(centreA.secretariaEmail, centreA.staffPassword)
    states.familia = await loginState(centreA.tutorEmail, centreA.staffPassword)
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

  test('E2 CA-CALIF-088 CA-CALIF-090: el docente llega a su clase en tres clics, califica, comenta, guarda y recarga', async ({
    browser,
  }) => {
    const page = await pageAs(browser, states.docente)

    await page.goto('/')
    await page.getByRole('link', { name: 'Evaluaciones', exact: true }).first().click()
    await (await rowOf(page, grading.groupFromName)).getByRole('link').click()
    await expect(page).toHaveURL(new RegExp(`/evaluacion/grupos/${gradingEvaluation}`))
    await expect(page.getByRole('combobox', { name: 'Asignatura' })).toHaveValue(grading.subject)

    await valueOf(page, ana).fill('7,5')
    await valueOf(page, bruno).fill('8')
    await valueOf(page, carla).fill('4')
    await comment(page, ana, 'Comentario ficticio de Ana')
    await saveButton(page).click()
    await expect(message(page)).toHaveText('Guardadas: 3.')

    // Solo cambia la nota de Ana: su comentario viaja igualmente y no se pierde.
    await valueOf(page, ana).fill('9')
    await saveButton(page).click()
    await expect(message(page)).toHaveText('Guardadas: 1.')

    await page.reload()
    await expect(valueOf(page, ana)).toHaveValue('9,0')
    await expect(valueOf(page, bruno)).toHaveValue('8,0')
    await expect(valueOf(page, carla)).toHaveValue('4,0')

    const stored = await gradesByApi(grading.subject)

    expect(stored[ana].comment).toBe('Comentario ficticio de Ana')
  })

  test('E3 CA-CALIF-091: una nota fuera de rango en la segunda fila enviada se marca en su alumno', async ({
    browser,
  }) => {
    const page = await pageAs(browser, states.docente)

    await openGrading(page)
    await valueOf(page, bruno).fill('6')
    await valueOf(page, carla).fill('12')
    await saveButton(page).click()

    await expect(page.locator('[data-slot="calif-error-summary"]')).toContainText(carla)
    await expect(valueOf(page, carla)).toHaveAttribute('aria-invalid', 'true')
    await expect(valueOf(page, bruno)).not.toHaveAttribute('aria-invalid', 'true')
    await expect(valueOf(page, bruno)).toHaveValue('6')
    expect((await gradesByApi(grading.subject))[bruno].value).toBe('8.0')

    await valueOf(page, carla).fill('7')
    await saveButton(page).click()
    await expect(message(page)).toHaveText('Guardadas: 2.')
  })

  test('E4 CA-CALIF-092: salir o cambiar de asignatura con cambios sin guardar pide confirmación', async ({
    browser,
  }) => {
    const page = await pageAs(browser, states.docente)
    const select = page.getByRole('combobox', { name: 'Asignatura' })

    await openGrading(page)
    await valueOf(page, ana).fill('3')

    await page.getByRole('link', { name: 'Evaluaciones', exact: true }).first().click()
    await expect(page.getByRole('alertdialog')).toContainText('Cambios sin guardar')
    await page.getByRole('button', { name: 'Seguir editando' }).click()
    await expect(page).toHaveURL(new RegExp(`/evaluacion/grupos/${gradingEvaluation}`))
    await expect(valueOf(page, ana)).toHaveValue('3')

    await select.selectOption({ label: secondName })
    await page.getByRole('button', { name: 'Seguir editando' }).click()
    await expect(select).toHaveValue(grading.subject)
    await expect(valueOf(page, ana)).toHaveValue('3')

    await select.selectOption({ label: secondName })
    await page.getByRole('button', { name: 'Descartar cambios' }).click()
    await expect(select).toHaveValue(secondSubject)
    await expect(valueOf(page, ana)).toHaveValue('')

    // Sin cambios no hay aviso.
    await select.selectOption({ label: subjectName })
    await expect(valueOf(page, ana)).toHaveValue('9,0')
    await expect(page.getByRole('alertdialog')).toHaveCount(0)
  })

  test('E5 CA-CALIF-095 CA-CALIF-096: elementos, propuesta del servidor y «Usar propuestas» solo en las vacías', async ({
    browser,
  }) => {
    const page = await pageAs(browser, states.docente)

    await openGrading(page)
    await page.getByRole('combobox', { name: 'Asignatura' }).selectOption({ label: secondName })
    await expect(valueOf(page, ana)).toHaveValue('')
    await valueOf(page, ana).fill('3')
    await saveButton(page).click()
    await expect(message(page)).toHaveText('Guardadas: 1.')

    await page.getByRole('button', { name: 'Elementos ponderados' }).click()

    for (const [position, name, weight] of [
      [1, 'Examen', '60'],
      [2, 'Trabajo', '30'],
    ] as const) {
      await page.getByRole('button', { name: 'Añadir elemento' }).click()
      await page.getByRole('textbox', { name: `Nombre del elemento ${position}` }).fill(name)
      await page.getByRole('textbox', { name: `Peso del elemento ${position} (%)` }).fill(weight)
    }

    await expect(page.getByTestId('calif-components-total')).toHaveText('Suman 90 de 100')
    await page.getByRole('button', { name: 'Guardar elementos' }).click()
    await expect(page.locator('[data-slot="calif-components"]').getByRole('alert')).toContainText(
      '100',
    )
    await page.getByRole('textbox', { name: 'Peso del elemento 2 (%)' }).fill('40')
    await page.getByRole('button', { name: 'Guardar elementos' }).click()
    await expect(page.getByTestId('calif-components-message')).toHaveText('Elementos guardados.')

    for (const student of [ana, bruno]) {
      await page
        .getByRole('textbox', { name: new RegExp(`^Examen \\(60 %\\) de ${student} `) })
        .fill('8')
      await page
        .getByRole('textbox', { name: new RegExp(`^Trabajo \\(40 %\\) de ${student} `) })
        .fill('9')
    }

    await page.getByRole('button', { name: 'Guardar notas' }).click()
    await expect(page.getByTestId('calif-components-message')).toHaveText('Notas guardadas.')

    await page.getByRole('button', { name: 'Usar propuestas en las vacías' }).click()
    await expect(valueOf(page, bruno)).toHaveValue('8,4')
    await expect(valueOf(page, ana)).toHaveValue('3,0')
    await expect(valueOf(page, carla)).toHaveValue('')
    expect((await gradesByApi(secondSubject))[bruno].value).toBeNull()

    await saveButton(page).click()
    await expect(message(page)).toHaveText('Guardadas: 1.')
    expect((await gradesByApi(secondSubject))[bruno].value).toBe('8.4')
  })

  test('E6 CA-CALIF-093: si se cierra mientras se edita, pasa a lectura y lo no guardado sigue visible', async ({
    browser,
  }) => {
    const page = await pageAs(browser, states.docente)

    await openGrading(page)
    await valueOf(page, carla).fill('2')
    await admin.json('POST', `group-evaluations/${gradingEvaluation}/closure`, 200, {
      confirm_missing: true,
    })

    await saveButton(page).click()
    await expect(page.locator('[data-slot="calif-grading-reason"]')).toHaveText(
      'La evaluación está cerrada.',
    )
    await expect(valueOf(page, carla)).toHaveCount(0)

    const row = page.getByRole('row').filter({ hasText: carla })

    await expect(row).toContainText('No guardado')
    await expect(row.locator('[data-column="value"]')).toContainText('2')

    await admin.json('POST', `group-evaluations/${gradingEvaluation}/reopening`, 200, {
      reason: 'Reapertura ficticia de la prueba',
    })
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

  test('E7 CA-CALIF-089: docente y tutor a la vez edita su asignatura y lee la ajena en modo texto', async ({
    browser,
  }) => {
    const page = await pageAs(browser, states.docenteTutor)

    await openGrading(page)

    const select = page.getByRole('combobox', { name: 'Asignatura' })

    await expect(select).toHaveValue(secondSubject)
    await expect(page.getByRole('button', { name: 'Cerrar', exact: true })).toBeVisible()

    await select.selectOption({ label: subjectName })
    await expect(page.locator('[data-slot="calif-grading-reason"]')).toHaveText(
      'Solo puedes consultar esta asignatura.',
    )
    await expect(page.getByRole('row').filter({ hasText: ana })).toContainText('9,0')
    await expect(page.getByRole('textbox')).toHaveCount(0)
    await expect(saveButton(page)).toHaveCount(0)
  })

  test('E10 CA-CALIF-098 CA-CALIF-099: a 320 px y solo con teclado se califica y se guarda', async ({
    browser,
  }) => {
    const context = await browser.newContext({
      baseURL: BASE_URL,
      storageState: states.docente,
      viewport: { width: 320, height: 700 },
      hasTouch: true,
      isMobile: true,
    })
    const page = await context.newPage()
    const noHorizontalScroll = () =>
      // Contra 320 y no `innerWidth`: en móvil emulado el viewport crece con el contenido y nunca fallaría (#1072).
      page.evaluate(() => document.documentElement.scrollWidth <= 320)

    try {
      await page.goto('/evaluacion/grupos')
      await expect(page.getByRole('link', { name: new RegExp(gradingPeriod) })).toBeVisible()
      expect(await noHorizontalScroll()).toBe(true)

      await openGrading(page)
      expect(await noHorizontalScroll()).toBe(true)
      // La rejilla tampoco se desplaza dentro de su contenedor: a 320 px son tarjetas, no una tabla recortada.
      expect(
        await page
          .locator('[data-slot="calif-grading-grid"] [data-slot="table-container"]')
          .first()
          .evaluate((element) => element.scrollWidth <= element.clientWidth),
      ).toBe(true)

      /** `Tab` desde donde esté el foco hasta `target`: acotado, así que nunca queda atrapado. */
      async function tabTo(target: ReturnType<typeof valueOf>): Promise<void> {
        for (let i = 0; i < 60; i++) {
          await page.keyboard.press('Tab')

          if (await target.evaluate((element) => element === document.activeElement)) return
        }

        throw new Error('No se llega al control con Tab')
      }

      await tabTo(valueOf(page, ana))
      await page.keyboard.press('Control+a')
      await page.keyboard.type('5')
      await page.keyboard.press('Enter')
      await expect(valueOf(page, bruno)).toBeFocused()
      await page.keyboard.press('Control+a')
      await page.keyboard.type('4')
      await tabTo(saveButton(page))

      for (const control of [valueOf(page, ana), saveButton(page)]) {
        expect((await control.boundingBox())!.height).toBeGreaterThanOrEqual(44)
      }

      await page.keyboard.press('Enter')
      await expect(message(page)).toHaveText('Guardadas: 2.')
      expect((await gradesByApi(grading.subject))[bruno].value).toBe('4.0')
    } finally {
      await context.close()
    }
  })

  test('E9 CA-CALIF-170 CA-CALIF-173: secretaría va de la ficha al historial con nombres; el tutor legal no entra', async ({
    browser,
  }) => {
    // El historial solo trae evaluaciones cerradas.
    await admin.json('POST', `group-evaluations/${gradingEvaluation}/closure`, 200, {
      confirm_missing: true,
    })

    const page = await pageAs(browser, states.secretaria)
    const requests: string[] = []

    page.on('request', (request) => {
      if (request.url().includes('/academic-record')) requests.push(request.url())
    })

    await page.goto(`/alumnado/${anaId}`)
    await page.getByRole('link', { name: 'Historial académico' }).click()

    await expect(page).toHaveURL(new RegExp(`/evaluacion/alumnos/${anaId}$`))
    await expect(page.getByRole('heading', { level: 1 })).toContainText(ana)

    const main = page.getByRole('main')

    await expect(
      main.getByRole('heading', { level: 3, name: new RegExp(gradingPeriod) }),
    ).toContainText(grading.groupFromName)

    const row = main.getByRole('row').filter({ hasText: subjectName })

    // La nota que dejó E10.
    await expect(row).toContainText('5,0')
    await expect(row).toContainText('Comentario ficticio de Ana')
    await expect(row).toContainText('Definitiva')
    // Ningún identificador (ULID) a la vista, una sola petición y nada escribible.
    expect(await main.innerText()).not.toMatch(/[0-9A-HJKMNP-TV-Z]{26}/i)
    await expect(main.getByRole('textbox')).toHaveCount(0)
    expect(requests).toHaveLength(1)

    const family = await pageAs(browser, states.familia)

    await family.goto(`/alumnado/${anaId}`)
    await expect(family.getByRole('heading', { level: 1 })).toContainText(ana)
    await expect(family.getByRole('link', { name: 'Historial académico' })).toHaveCount(0)

    await family.goto(`/evaluacion/alumnos/${anaId}`)
    await expect(family.getByText('No tienes permiso para ver este contenido.')).toBeVisible()
    await expect(family.getByText(subjectName)).toHaveCount(0)
  })
})
