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
  ulid,
  type Structure,
  type YearInfo,
} from './fixtures/alumReal'

/**
 * `CA-ACAD-190` (`REQ-ACAD-003`, `docs/modulos/REQ-ACAD/asistencia.md §13.4`, `1.13-b` T3): informes, ficha del alumno, alertas y
 * ajustes **en pantalla**, en navegador real contra la API real (cookie de sesión y CSRF reales; datos sintéticos de `REQ-SEED-005`).
 *
 * Flujo de dirección (`asistencia.*` y `configuracion_asistencia.*`, ámbito `todos`): fija el umbral en 2 desde Ajustes, se provoca
 * una alerta con dos faltas sin justificar (pases por la API), la atiende desde la bandeja, abre el informe del grupo, entra en la
 * ficha del alumno, justifica el intervalo, retira la justificación de una marca y comprueba el resumen. Un docente sin
 * `configuracion_asistencia.leer` no ve los ajustes (y el servidor responde `403`). La vista de familia es de `1.22`.
 *
 * **Orden y datos**: el nombre lo coloca antes de `alum-attendance-roll-real.spec.ts` y de `alum-group-change-real.spec.ts` (que
 * cierra el curso activo); estructura y alumnado propios (sufijo único). El umbral del centro se deja a `null` al terminar.
 * Solo con `E2E_REAL_API=1`: `npm run test:e2e:real:alum` (scripts/e2e-real-alum.sh).
 */
function addDays(day: string, n: number): string {
  const d = new Date(`${day}T00:00:00Z`)

  d.setUTCDate(d.getUTCDate() + n)

  return d.toISOString().slice(0, 10)
}

test.describe
  .serial('CA-ACAD-190 (REQ-ACAD-003): informes, ficha, alertas y ajustes en pantalla contra la API real', () => {
  test.skip(
    process.env.E2E_REAL_API !== '1',
    'Necesita la API real y un centro de pruebas: ejecútalo con `npm run test:e2e:real:alum` (apps/web/scripts/e2e-real-alum.sh).',
  )

  test.use({ baseURL: BASE_URL })

  const label = tag()
  const nameOne = `Uno${label}`
  let year: YearInfo
  let structure: Structure
  let admin: RealSession
  let enrolmentOne = ''
  let days: string[] = []
  const states: Record<string, any> = {}

  test.beforeAll(async () => {
    test.setTimeout(240_000)
    admin = await RealSession.login(centreA.slug, centreA.adminEmail, centreA.adminPassword)
    year = await ensureActiveYear(admin)
    structure = await createStructure(admin, year.id, label)
    days = [year.startsOn, addDays(year.startsOn, 1)]

    const one = await createStudent(admin, nameOne, 'Ficticio')
    const two = await createStudent(admin, `Dos${label}`, 'Ficticio')

    enrolmentOne = await enroll(admin, one.id, year, structure, structure.groupFrom)
    await enroll(admin, two.id, year, structure, structure.groupFrom)

    states.direccion = await loginState(centreA.direccionEmail, centreA.staffPassword)
    states.docente = await loginState(centreA.docenteEmail, centreA.staffPassword)
  })

  test.afterAll(async () => {
    try {
      await admin?.json('PUT', 'attendance-settings', 200, { unjustified_absence_threshold: null })
    } finally {
      await closeAll()
      await admin?.dispose()
    }
  })

  test('CA-ACAD-190: dirección fija el umbral desde Ajustes y una alerta se provoca y se atiende desde la bandeja', async ({
    browser,
  }) => {
    const page = await pageAs(browser, states.direccion)

    await page.goto('/asistencia/ajustes')
    await expect(
      page.getByRole('heading', { level: 1, name: 'Ajustes de asistencia' }),
    ).toBeVisible()
    await page.getByLabel('Umbral de faltas sin justificar').fill('2')
    await page.getByRole('button', { name: 'Guardar' }).click()
    await expect(page.getByTestId('attendance-settings-message')).toHaveText('Ajustes guardados.')
    expect(
      (await admin.json('GET', 'attendance-settings', 200)).unjustified_absence_threshold,
    ).toBe(2)

    // Dos faltas sin justificar en dos pases diarios: la segunda crea la alerta en la transacción del pase (CA-ACAD-184).
    for (const day of days) {
      await admin.json(
        'POST',
        'attendance-rolls',
        201,
        {
          group: structure.groupFrom,
          date: day,
          marks: [{ enrollment: enrolmentOne, type: 'falta' }],
        },
        { 'Idempotency-Key': ulid() },
      )
    }

    await page.goto('/asistencia/alertas')
    await expect(page.getByRole('heading', { level: 1, name: /Alertas de faltas/ })).toBeVisible()

    const row = page.getByRole('row', { name: new RegExp(nameOne) })

    await expect(row).toContainText('Abierta')
    await expect(row).toContainText('2 (umbral 2)')
    await row.getByRole('button', { name: /Atender/ }).click()
    await expect(page.getByTestId('attendance-alerts-message')).toHaveText('Alerta atendida.')
    await expect(page.getByRole('row', { name: new RegExp(nameOne) })).toHaveCount(0)

    const alerts = (
      await admin.json('GET', `attendance-alerts?academic_year=${year.id}`, 200)
    ).data.filter((a: any) => a.enrollment === enrolmentOne)

    expect(alerts).toHaveLength(1)
    expect(alerts[0].status).toBe('atendida')
    expect(alerts[0].attended_by).not.toBeNull()
  })

  test('CA-ACAD-190: informe del grupo, ficha del alumno, justificar el intervalo y retirar una justificación', async ({
    browser,
  }) => {
    const page = await pageAs(browser, states.direccion)

    await page.goto(
      `/asistencia/informes?group=${structure.groupFrom}&from=${days[0]}&to=${days[1]}`,
    )
    await expect(page.getByTestId('attendance-report-totals')).toContainText('2 pases diarios')

    const row = page.getByRole('row', { name: new RegExp(nameOne) })

    // Diario: dos faltas sin justificar, ninguna justificada, ningún retraso, dos pases.
    const cells = (await row.getByRole('cell').allTextContents()).map((text) => text.trim())

    expect(cells).toEqual(['2', '0', '0', '2', '0', '0', '0', '0'])

    await row.getByRole('link', { name: new RegExp(nameOne) }).click()
    await expect(page.getByRole('heading', { level: 1 })).toContainText(`Asistencia de ${nameOne}`)
    await expect(page.getByText('Sin justificar', { exact: true })).toHaveCount(2)

    await page.getByRole('button', { name: 'Justificar intervalo' }).click()
    await expect(page.getByTestId('attendance-student-message')).toHaveText('2 marcas justificadas')
    await expect(page.getByText('Sin justificar', { exact: true })).toHaveCount(0)

    await page
      .getByRole('button', { name: /Retirar justificación/ })
      .first()
      .click()
    await expect(page.getByTestId('attendance-student-message')).toHaveText(
      'Justificación retirada.',
    )
    await expect(page.getByText('Sin justificar', { exact: true })).toHaveCount(1)

    const marks = await admin.json(
      'GET',
      `attendance-marks?enrollment=${enrolmentOne}&from=${days[0]}&to=${days[1]}`,
      200,
    )

    expect(marks.data.map((m: any) => m.justified).sort()).toEqual([false, true])

    // El resumen refleja una falta justificada y otra sin justificar.
    await page.getByRole('link', { name: 'Volver al informe' }).click()
    await expect(page.getByTestId('attendance-report-totals')).toContainText('2 pases diarios')

    const back = (
      await page
        .getByRole('row', { name: new RegExp(nameOne) })
        .getByRole('cell')
        .allTextContents()
    ).map((text) => text.trim())

    expect(back).toEqual(['1', '1', '0', '2', '0', '0', '0', '0'])

    const summary = await admin.json(
      'GET',
      `attendance-summary?group=${structure.groupFrom}&from=${days[0]}&to=${days[1]}`,
      200,
    )
    const mine = summary.rows.find((r: any) => r.enrollment === enrolmentOne)

    expect(mine.daily).toMatchObject({ absences_unjustified: 1, absences_justified: 1, rolls: 2 })
  })

  test('CA-ACAD-190: un docente sin configuracion_asistencia.leer no ve los ajustes y el servidor responde 403', async ({
    browser,
  }) => {
    // El acceso puede tener que esperar el límite de 10 por minuto y centro (`RealSession.login`, hasta 60 s): sin esto caduca (#1063).
    test.setTimeout(120_000)
    const page = await pageAs(browser, states.docente)

    await page.goto('/asistencia/ajustes')
    await expect(page.getByLabel('Umbral de faltas sin justificar')).toHaveCount(0)

    const docente = await RealSession.login(
      centreA.slug,
      centreA.docenteEmail,
      centreA.staffPassword,
    )

    try {
      expect((await docente.send('GET', 'attendance-settings')).status()).toBe(403)
    } finally {
      await docente.dispose()
    }
  })
})
