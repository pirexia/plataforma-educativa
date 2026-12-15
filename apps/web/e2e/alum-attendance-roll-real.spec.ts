/* eslint-disable @typescript-eslint/no-explicit-any -- cuerpos JSON de la API real, sin tipar a propósito. */
import { test, expect } from '@playwright/test'
import { RealSession } from './fixtures/realSession'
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
 * `CA-ACAD-178` (`REQ-ACAD-003`, `docs/modulos/REQ-ACAD/asistencia.md §13.3`, `1.13-a2` T3): hoja del día y pase de lista **en
 * pantalla**, en navegador real contra la API real (cookie de sesión y CSRF reales; datos sintéticos de `REQ-SEED-005`).
 *
 * - Docente con asignación en el grupo: abre la hoja del día, pasa lista de su sesión con una falta y un retraso, reabre y
 *   corrige.
 * - Dirección (ámbito `todos`): abre el grupo (la hoja solo lista las sesiones de su propio horario, `RN-ACAD-177`) y hace el pase
 *   diario de **otro día**. (El centro de pruebas no tiene
 *   un usuario `tutor_grupo`; el ámbito `grupo` de la tutora lo cubre `AttendanceRollsTest` del servidor, no la pantalla.)
 * - Docente de otro grupo (sin asignación): no ve nada de ese grupo; la URL directa del pase da «no encontrado» y el servidor
 *   responde `404` a la hoja con ese grupo.
 *
 * **Orden y datos**: el nombre lo coloca antes de `alum-authorization-real.spec.ts` y de `alum-group-change-real.spec.ts` (que
 * cierra el curso activo); la estructura, los alumnos, el horario y la asignación son propios (sufijo único). Un único acceso por
 * actor (la API limita los accesos). Solo con `E2E_REAL_API=1`: `npm run test:e2e:real:alum` (scripts/e2e-real-alum.sh).
 */
function isoWeekday(day: string): number {
  const wd = new Date(`${day}T00:00:00Z`).getUTCDay()

  return wd === 0 ? 7 : wd
}

function addDays(day: string, n: number): string {
  const d = new Date(`${day}T00:00:00Z`)

  d.setUTCDate(d.getUTCDate() + n)

  return d.toISOString().slice(0, 10)
}

test.describe
  .serial('CA-ACAD-178 (REQ-ACAD-003): hoja del día y pase de lista en pantalla contra la API real', () => {
  test.skip(
    process.env.E2E_REAL_API !== '1',
    'Necesita la API real y un centro de pruebas: ejecútalo con `npm run test:e2e:real:alum` (apps/web/scripts/e2e-real-alum.sh).',
  )

  test.use({ baseURL: BASE_URL })

  const label = tag()
  const names = [`Ana${label}`, `Luis${label}`, `Marta${label}`]
  let year: YearInfo
  let structure: Structure
  let date: string
  let assignmentId = ''
  let admin: RealSession
  const states: Record<string, any> = {}
  const enrollments: string[] = []

  test.beforeAll(async () => {
    test.setTimeout(240_000)
    admin = await RealSession.login(centreA.slug, centreA.adminEmail, centreA.adminPassword)
    year = await ensureActiveYear(admin)
    structure = await createStructure(admin, year.id, label)
    date = year.startsOn

    for (const given of names) {
      const student = await createStudent(admin, given, 'Ficticio')

      enrollments.push(await enroll(admin, student.id, year, structure, structure.groupFrom))
    }

    const course = await admin.json('GET', `courses/${structure.course}`, 200)
    const frame = await admin.json('POST', 'timetable-frames', 201, {
      education_level: course.education_level,
      frame_type: 'ordinaria',
      name_translations: { 'es-ES': `Marco asistencia ${label}` },
      slots: [{ weekday: isoWeekday(date), starts_at: '08:30', ends_at: '09:25' }],
    })
    const assignment = await admin.json('POST', 'teaching-assignments', 201, {
      teacher: centreA.docenteUser,
      group: structure.groupFrom,
      subject: structure.subject,
    })

    assignmentId = assignment.public_id as string
    await admin.json('POST', 'timetable-sessions', 201, {
      time_slot: frame.slots[0].public_id,
      teaching_assignment: assignmentId,
    })

    states.docente = await loginState(centreA.docenteEmail, centreA.staffPassword)
    states.docente2 = await loginState(centreA.docente2Email, centreA.staffPassword)
    states.direccion = await loginState(centreA.direccionEmail, centreA.staffPassword)
  })

  test.afterAll(async () => {
    await closeAll()
    await admin?.dispose()
  })

  test('CA-ACAD-178: la docente abre la hoja del día, pasa lista con una falta y un retraso, reabre y corrige', async ({
    browser,
  }) => {
    const page = await pageAs(browser, states.docente)

    await page.goto(`/asistencia?date=${date}`)
    await expect(page.getByRole('heading', { level: 1, name: 'Pase de lista' })).toBeVisible()

    const entry = page.getByRole('link', { name: /08:30–09:25/ })

    await expect(entry).toContainText('Sin pase')
    await entry.click()

    const first = page.getByRole('radiogroup', { name: new RegExp(`Asistencia de ${names[0]}`) })
    const second = page.getByRole('radiogroup', { name: new RegExp(`Asistencia de ${names[1]}`) })

    await first.getByRole('radio', { name: 'Falta' }).click()
    await second.getByRole('radio', { name: 'Retraso' }).click()
    await expect(page.getByTestId('attendance-counter')).toHaveText('Faltas: 1. Retrasos: 1.')
    await page.getByRole('button', { name: 'Guardar' }).click()
    await expect(page.getByTestId('attendance-state')).toHaveText('Guardado')

    // Reabre desde la hoja del día: el pase figura guardado y conserva las marcas.
    await page.goto(`/asistencia?date=${date}`)
    await expect(page.getByRole('link', { name: /08:30–09:25/ })).toContainText('Pase guardado')
    await page.getByRole('link', { name: /08:30–09:25/ }).click()
    await expect(page.getByTestId('attendance-counter')).toHaveText('Faltas: 1. Retrasos: 1.')

    // Corrige: la falta pasa a presente y se guarda con la versión leída.
    await first.getByRole('radio', { name: 'Presente' }).click()
    await expect(page.getByTestId('attendance-state')).toHaveText('Sin guardar')
    await page.getByRole('button', { name: 'Guardar' }).click()
    await expect(page.getByTestId('attendance-state')).toHaveText('Guardado')
    await expect(page.getByTestId('attendance-counter')).toHaveText('Faltas: 0. Retrasos: 1.')

    const rolls = await admin.json(
      'GET',
      `attendance-rolls?academic_year=${year.id}&group=${structure.groupFrom}`,
      200,
    )

    expect(rolls.data).toHaveLength(1)
    expect(rolls.data[0].version).toBe(2)
    expect(rolls.data[0].marks.map((m: any) => m.type)).toEqual(['retraso'])
  })

  test('CA-ACAD-178: dirección (ámbito todos) abre el grupo y hace el pase diario de otro día', async ({
    browser,
  }) => {
    const page = await pageAs(browser, states.direccion)
    const other = addDays(date, 1)

    await page.goto(`/asistencia?date=${date}&group=${structure.groupFrom}`)
    // La hoja del día lista las sesiones del horario de quien la abre (`RN-ACAD-177`): la sesión de la docente no es suya.
    await expect(page.getByRole('link', { name: /Pase diario/ })).toBeVisible()
    await expect(page.getByRole('link', { name: /08:30–09:25/ })).toHaveCount(0)

    await page.goto(`/asistencia?date=${other}&group=${structure.groupFrom}`)
    await page
      .getByRole('link', { name: new RegExp(`Pase diario · ${structure.groupFromName}`) })
      .click()
    await page
      .getByRole('radiogroup', { name: new RegExp(`Asistencia de ${names[2]}`) })
      .getByRole('radio', { name: 'Falta' })
      .click()
    await page.getByRole('button', { name: 'Guardar' }).click()
    await expect(page.getByTestId('attendance-state')).toHaveText('Guardado')

    const daily = await admin.json(
      'GET',
      `attendance-rolls?academic_year=${year.id}&group=${structure.groupFrom}&from=${other}&to=${other}`,
      200,
    )

    expect(daily.data).toHaveLength(1)
    expect(daily.data[0].kind).toBe('diaria')
  })

  test('CA-ACAD-178: la docente de otro grupo no ve nada de ese grupo (hoja vacía, URL directa «no encontrado», 404 del servidor)', async ({
    browser,
  }) => {
    const page = await pageAs(browser, states.docente2)

    await page.goto(`/asistencia?date=${date}`)
    await expect(page.getByRole('heading', { level: 1, name: 'Pase de lista' })).toBeVisible()
    await expect(page.getByText('No hay sesiones en esta fecha')).toBeVisible()
    await expect(page.getByText(names[0]!)).toHaveCount(0)

    await page.goto(
      `/asistencia/pase?group=${structure.groupFrom}&date=${date}&session=${'0'.repeat(26)}`,
    )
    await expect(page.getByRole('alert')).toBeVisible()
    await expect(page.getByText(names[0]!)).toHaveCount(0)

    const docente2 = await RealSession.login(
      centreA.slug,
      centreA.docente2Email,
      centreA.staffPassword,
    )

    try {
      const sheet = await docente2.send(
        'GET',
        `attendance/day-sheet?date=${date}&group=${structure.groupFrom}`,
      )

      expect(sheet.status()).toBe(404)
    } finally {
      await docente2.dispose()
    }
  })
})
