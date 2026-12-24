/* eslint-disable @typescript-eslint/no-explicit-any -- cuerpos JSON de la API real, sin tipar a propósito. */
import { test, expect } from '@playwright/test'
import { RealSession } from './fixtures/realSession'
import {
  centreA,
  createStructure,
  createStudent,
  enroll,
  ensureActiveYear,
  tag,
  tutorGuardian,
  ulid,
} from './fixtures/alumReal'
import { mailLogMark, waitForMails } from './fixtures/mailLog'

/**
 * `REQ-ACAD-003` punto 3 (`asistencia.md §8.4`, `OPEN-COM-34`, `CA-ACAD-188`): al alcanzar el umbral de faltas sin justificar, el
 * tutor legal recibe el aviso en la aplicación y por correo. HTTP real con cookie de sesión y CSRF, sin navegador (la campana la
 * cubre `core-notifications-ui-real`), con el `worker` real (colas `notify`, mailer `log`).
 *
 * **Orden**: en `alum-http`, después de `alum-enrollments-real` (que da de alta al tutor compartido) y lejos del final: sus dos
 * inicios de sesión al final del grupo agotaban el límite (10 por minuto y centro) y los primeros specs de navegador caducaban. Vincula
 * un alumno más al tutor y borra el vínculo al acabar.
 */
test.describe('REQ-ACAD-003: aviso a la familia por faltas injustificadas', () => {
  test.skip(
    process.env.E2E_REAL_API !== '1',
    'Necesita la API real y un centro de pruebas: ejecútalo con `npm run test:e2e:real:alum` (apps/web/scripts/e2e-real-alum.sh).',
  )

  test('CA-ACAD-188: la segunda falta sin justificar crea el aviso del tutor legal y envía su correo, sin el nombre en el asunto', async () => {
    test.setTimeout(180_000)
    const label = tag()
    const name = `Aviso${label}`
    const admin = await RealSession.login(centreA.slug, centreA.adminEmail, centreA.adminPassword)
    let tutor: RealSession | null = null
    let link = ''

    try {
      const year = await ensureActiveYear(admin)
      const structure = await createStructure(admin, year.id, label)
      const student = await createStudent(admin, name, 'Ficticio')
      const enrolment = await enroll(admin, student.id, year, structure, structure.groupFrom)
      const { guardian } = await tutorGuardian(admin)
      const person = (await admin.json('GET', `students/${student.id}`, 200)).person.public_id
      link = (
        await admin.json('POST', 'guardian-links', 201, {
          guardian,
          student_person: person,
          relationship: 'madre',
          is_legal_guardian: true,
        })
      ).public_id

      await admin.json('PUT', 'attendance-settings', 200, { unjustified_absence_threshold: 2 })
      const mark = await mailLogMark()
      const day = new Date(`${year.startsOn}T00:00:00Z`)

      for (let i = 0; i < 2; i++) {
        await admin.json(
          'POST',
          'attendance-rolls',
          201,
          {
            group: structure.groupFrom,
            date: day.toISOString().slice(0, 10),
            marks: [{ enrollment: enrolment, type: 'falta' }],
          },
          { 'Idempotency-Key': ulid() },
        )
        day.setUTCDate(day.getUTCDate() + 1)
      }

      const [mail] = await waitForMails(mark, centreA.tutorEmail, 1)

      expect(mail).toContain(name)
      expect(/^Subject: (.*)$/m.exec(mail)?.[1] ?? '').not.toContain(name)

      tutor = await RealSession.login(centreA.slug, centreA.tutorEmail, centreA.staffPassword)
      const notices = ((await tutor.json('GET', 'me/notifications', 200)).data as any[]).filter(
        (n) => JSON.stringify(n).includes(name),
      )

      expect(notices).toHaveLength(1)
      expect(notices[0].type).toBe('asistencia.faltas_sin_justificar')
    } finally {
      await admin.json('PUT', 'attendance-settings', 200, { unjustified_absence_threshold: null })

      if (link !== '') {
        await admin.json('DELETE', `guardian-links/${link}`, 204)
      }

      await tutor?.dispose()
      await admin.dispose()
    }
  })
})
