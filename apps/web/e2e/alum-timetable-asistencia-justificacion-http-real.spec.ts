/* eslint-disable @typescript-eslint/no-explicit-any -- cuerpos JSON de la API real, sin tipar a propósito: el test comprueba el contrato, no lo importa. */
import { test, expect } from '@playwright/test'
import { RealSession } from './fixtures/realSession'
import {
  centreA,
  createStructure,
  createStudent,
  enroll,
  ensureActiveYear,
  tag,
  ulid,
} from './fixtures/alumReal'

/**
 * `REQ-ACAD-003` (1.13-b T2, `docs/modulos/REQ-ACAD/asistencia.md` §3.4 a §3.6, §6 y §13): justificación, informes, ajustes y alertas
 * por HTTP real (cookie de sesión y CSRF reales, sin navegador; la pantalla es de T3). Cubre `CA-ACAD-187` (umbral del centro),
 * `CA-ACAD-184` (la segunda falta sin justificar crea una alerta en la transacción del pase), `CA-ACAD-180` (justificar un intervalo,
 * repetirlo con la misma `Idempotency-Key`), `CA-ACAD-181` (retirar la justificación), `CA-ACAD-182` (el resumen con diario y sesión
 * separados), `CA-ACAD-183` (marcas de la matrícula, `-fecha`), `CA-ACAD-185` (atender la alerta) y `RN-ACAD-183` (un docente sin
 * asignación en el grupo recibe `404` idéntico al de lo inexistente, y `403` sin `asistencia.aprobar`). `CA-ACAD-208` (`RN-ACAD-194`):
 * las lecturas de las marcas y del resumen aparecen en el registro de auditoría del centro con su actor, y la denegada no.
 *
 * Datos: estructura y alumnado sintéticos (`REQ-SEED-005`) que el propio test crea; tres pases diarios en las tres primeras fechas del
 * curso activo. **ORDEN**: el nombre lo ordena DESPUÉS de `alum-enrollments-real.spec.ts` y de `alum-timetable-asistencia-http-real.spec.ts`
 * (Playwright ordena por nombre). El umbral del centro se deja a `null` al terminar. Accesos: 2 (administrador y un docente).
 *
 * Solo con `E2E_REAL_API=1`: `npm run test:e2e:real:alum` (apps/web/scripts/e2e-real-alum.sh).
 */
test.describe('CA-ACAD-180..187 (REQ-ACAD-003): justificación, informes, ajustes y alertas por HTTP real', () => {
  test.skip(
    process.env.E2E_REAL_API !== '1',
    'Necesita la API real y un centro de pruebas: ejecútalo con `npm run test:e2e:real:alum` (apps/web/scripts/e2e-real-alum.sh).',
  )

  const addDays = (day: string, n: number): string => {
    const d = new Date(`${day}T00:00:00Z`)

    d.setUTCDate(d.getUTCDate() + n)

    return d.toISOString().slice(0, 10)
  }

  test('CA-ACAD-180..187: umbral, alerta en el pase, justificación, retirada, resumen, marcas, atención y ámbito del docente', async () => {
    test.setTimeout(180_000)
    const label = tag()
    const admin = await RealSession.login(centreA.slug, centreA.adminEmail, centreA.adminPassword)
    let docente: RealSession | null = null

    try {
      docente = await RealSession.login(centreA.slug, centreA.docenteEmail, centreA.staffPassword)

      const year = await ensureActiveYear(admin)
      const structure = await createStructure(admin, year.id, label)
      const one = await createStudent(admin, `Uno${label}`, 'Ficticio')
      const two = await createStudent(admin, `Dos${label}`, 'Ficticio')
      const enrolmentOne = await enroll(admin, one.id, year, structure, structure.groupFrom)

      await enroll(admin, two.id, year, structure, structure.groupFrom)

      const days = [year.startsOn, addDays(year.startsOn, 1), addDays(year.startsOn, 2)]

      // CA-ACAD-187: sin fila el umbral es nulo; 0 es 422 threshold_invalid; 2 se guarda.
      expect(
        (await admin.json('GET', 'attendance-settings', 200)).unjustified_absence_threshold,
      ).toBeNull()
      expect(
        (
          await admin.send('PUT', 'attendance-settings', { unjustified_absence_threshold: 0 })
        ).status(),
      ).toBe(422)
      expect(
        (await admin.json('PUT', 'attendance-settings', 200, { unjustified_absence_threshold: 2 }))
          .unjustified_absence_threshold,
      ).toBe(2)

      // CA-ACAD-184: la primera falta no avisa; la segunda crea una alerta (recuento 2) en la transacción del pase.
      const roll = async (day: string): Promise<any> =>
        admin.json(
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

      const firstRoll = await roll(days[0])

      const noAlerts = await admin.json('GET', `attendance-alerts?academic_year=${year.id}`, 200)

      expect(noAlerts.data.filter((a: any) => a.enrollment === enrolmentOne)).toHaveLength(0)

      await roll(days[1])
      await roll(days[2])

      const alerts = (
        await admin.json('GET', `attendance-alerts?academic_year=${year.id}`, 200)
      ).data.filter((a: any) => a.enrollment === enrolmentOne)

      expect(alerts).toHaveLength(1)
      expect(alerts[0]).toMatchObject({ absence_count: 2, threshold: 2, status: 'abierta' })

      // CA-ACAD-180: justificar las dos primeras fechas; la misma Idempotency-Key devuelve lo original; repetir con otra, cero.
      const body = { enrollment: enrolmentOne, from: days[0], to: days[1] }
      const key = ulid()
      const justified = await admin.send('POST', 'attendance-justifications', body, {
        'Idempotency-Key': key,
      })

      expect(justified.status(), await justified.text()).toBe(200)
      expect((await justified.json()).justified).toBe(2)

      const replay = await admin.send('POST', 'attendance-justifications', body, {
        'Idempotency-Key': key,
      })

      expect((await replay.json()).justified).toBe(2)
      expect(replay.headers()['idempotency-replayed']).toBe('true')
      expect(
        (
          await admin.json('POST', 'attendance-justifications', 200, body, {
            'Idempotency-Key': ulid(),
          })
        ).justified,
      ).toBe(0)
      expect((await admin.send('POST', 'attendance-justifications', body)).status()).toBe(400)
      // El intervalo de más de 31 días es 422.
      expect(
        (
          await admin.send(
            'POST',
            'attendance-justifications',
            { ...body, to: addDays(days[0], 40) },
            { 'Idempotency-Key': ulid() },
          )
        ).status(),
      ).toBe(422)

      // CA-ACAD-183: marcas de la matrícula, de la más reciente a la más antigua, con su estado de justificación.
      const marks = await admin.json('GET', `attendance-marks?enrollment=${enrolmentOne}`, 200)

      expect(marks.data.map((m: any) => m.date)).toEqual([days[2], days[1], days[0]])
      expect(marks.data.map((m: any) => m.justified)).toEqual([false, true, true])
      expect(marks.meta.total).toBe(3)
      expect((await admin.send('GET', 'attendance-marks')).status()).toBe(422)

      // CA-ACAD-182: resumen del grupo (tres pases diarios, ninguno de sesión).
      const summary = await admin.json(
        'GET',
        `attendance-summary?group=${structure.groupFrom}&from=${days[0]}&to=${days[2]}`,
        200,
      )
      const row = summary.rows.find((r: any) => r.enrollment === enrolmentOne)

      expect(row.daily).toEqual({
        rolls: 3,
        absences_unjustified: 1,
        absences_justified: 2,
        tardies: 0,
      })
      expect(row.session.rolls).toBe(0)
      expect(summary.totals.daily.rolls).toBe(3)
      expect(JSON.stringify(summary)).not.toMatch(/"(id|(?!public_id")[a-z_]+_id)":/)

      // CA-ACAD-181: retirar la justificación de una marca (204) la devuelve a «sin justificar»; retirarla otra vez es 204.
      const justifiedMark = marks.data.find((m: any) => m.date === days[0])

      expect(
        (
          await admin.send('DELETE', `attendance-marks/${justifiedMark.public_id}/justification`)
        ).status(),
      ).toBe(204)
      expect(
        (
          await admin.send('DELETE', `attendance-marks/${justifiedMark.public_id}/justification`)
        ).status(),
      ).toBe(204)

      const after = await admin.json('GET', `attendance-marks?enrollment=${enrolmentOne}`, 200)

      expect(after.data.map((m: any) => m.justified)).toEqual([false, true, false])

      // CA-ACAD-185: atender la alerta (quién y cuándo); atenderla otra vez no cambia nada.
      const attended = await admin.json('PATCH', `attendance-alerts/${alerts[0].public_id}`, 200, {
        status: 'atendida',
      })

      expect(attended.status).toBe('atendida')
      expect(attended.attended_by).not.toBeNull()

      const again = await admin.json('PATCH', `attendance-alerts/${alerts[0].public_id}`, 200, {
        status: 'atendida',
      })

      expect(again.attended_at).toBe(attended.attended_at)
      expect(
        (
          await admin.send('PATCH', `attendance-alerts/${alerts[0].public_id}`, {
            status: 'abierta',
          })
        ).status(),
      ).toBe(422)

      // RN-ACAD-183: el docente sin asignación en el grupo recibe 404 idéntico al de una matrícula o un grupo inexistentes
      // (y no sabe si existen); sin `asistencia.aprobar` o sin ajustes, 403; no ve la bandeja de alertas (clase).
      const ghost = '01ARZ3NDEKTSV4RRFFQ69G5FAV'
      const realMarks = await docente.send('GET', `attendance-marks?enrollment=${enrolmentOne}`)
      const ghostMarks = await docente.send('GET', `attendance-marks?enrollment=${ghost}`)

      expect(realMarks.status()).toBe(404)
      const withoutRequestId = (body: Record<string, unknown>) => ({
        ...body,
        request_id: undefined,
      })

      expect(withoutRequestId(await realMarks.json())).toEqual(
        withoutRequestId(await ghostMarks.json()),
      )
      expect(
        (
          await docente.send(
            'GET',
            `attendance-summary?group=${structure.groupFrom}&from=${days[0]}&to=${days[2]}`,
          )
        ).status(),
      ).toBe(404)
      expect(
        (
          await docente.send(
            'POST',
            'attendance-justifications',
            { enrollment: enrolmentOne, from: days[0], to: days[1] },
            { 'Idempotency-Key': ulid() },
          )
        ).status(),
      ).toBe(403)
      // CA-ACAD-208 (RN-ACAD-194): las dos consultas de marcas del administrador y sus dos justificaciones constan en la auditoría, sin valores; el 404 del
      // docente, no. El resumen consta sobre el grupo.
      const reads = await admin.json(
        'GET',
        `audit-logs?event=read&auditable_id=${enrolmentOne}`,
        200,
      )

      expect(reads.data).toHaveLength(4)

      for (const read of reads.data) {
        expect(read).toMatchObject({ event: 'read', actor_type: 'user' })
        expect(read.changes ?? null).toBeNull()
      }

      expect(new Set(reads.data.map((r: any) => r.actor.public_id)).size).toBe(1)
      expect(JSON.stringify(reads.data)).not.toContain(`Uno${label}`)

      const groupReads = await admin.json(
        'GET',
        `audit-logs?event=read&auditable_id=${structure.groupFrom}`,
        200,
      )

      expect(groupReads.data).toHaveLength(1)

      // La bandeja, atender dos veces y el `409` de una corrección con versión caducada (que devuelve las marcas) también constan.
      const readsOf = async (id: string): Promise<number> =>
        (await admin.json('GET', `audit-logs?event=read&auditable_id=${id}`, 200)).data.length

      expect(await readsOf(alerts[0].public_id)).toBe(3)

      const rollReads = await readsOf(firstRoll.public_id)

      expect(
        (
          await admin.send('PUT', `attendance-rolls/${firstRoll.public_id}`, {
            version: 99,
            marks: [],
          })
        ).status(),
      ).toBe(409)
      expect(await readsOf(firstRoll.public_id)).toBe(rollReads + 1)
      expect((await docente.send('GET', 'attendance-settings')).status()).toBe(403)
      expect(
        (
          await docente.send('PUT', 'attendance-settings', { unjustified_absence_threshold: 1 })
        ).status(),
      ).toBe(403)
      expect(
        (await docente.json('GET', `attendance-alerts?academic_year=${year.id}`, 200)).data,
      ).toEqual([])
      expect(
        (
          await docente.send('PATCH', `attendance-alerts/${alerts[0].public_id}`, {
            status: 'atendida',
          })
        ).status(),
      ).toBe(404)

      // El centro queda sin umbral (otros specs no deben recibir alertas).
      expect(
        (
          await admin.json('PUT', 'attendance-settings', 200, {
            unjustified_absence_threshold: null,
          })
        ).unjustified_absence_threshold,
      ).toBeNull()
    } finally {
      await Promise.all([admin.dispose(), docente?.dispose()])
    }
  })
})
