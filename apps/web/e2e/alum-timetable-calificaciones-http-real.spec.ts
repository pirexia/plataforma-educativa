/* eslint-disable @typescript-eslint/no-explicit-any -- cuerpos JSON de la API real, sin tipar a propósito: el test comprueba el contrato, no lo importa. */
import { test, expect } from '@playwright/test'
import { RealSession, skipUnlessLocalTarget } from './fixtures/realSession'
import {
  centreA,
  createStructure,
  createStudent,
  enroll,
  ensureActiveYear,
  tag,
} from './fixtures/alumReal'
import { setModule } from './fixtures/realModule'

/**
 * `REQ-CALIF-001` (1.16-a, `docs/modulos/REQ-CALIF/api.md` §2): flujo completo por HTTP real (cookie de sesión y CSRF reales, sin
 * navegador; la pantalla es de `1.16-d`). Cubre `CA-CALIF-001` (período), `CA-CALIF-005` (escala resuelta), `CA-CALIF-010`
 * (apertura idempotente), `CA-CALIF-011` (el docente guarda su clase), `CA-CALIF-012` (fuera de su clase, `404`), `CA-CALIF-014`
 * (rejilla y detalle por ámbito), `CA-CALIF-018` (`PUT` idempotente), `CA-CALIF-019` (valor como cadena y aprobado),
 * `CA-CALIF-024` (auditoría de lectura sin valores) y `RN-CALIF-38` (la etapa configurada no se borra). Un sujeto sin permiso de
 * escritura recibe `403`; fuera de ámbito, `404`.
 *
 * Datos sintéticos (`REQ-SEED-005`) creados por el propio test; el módulo `calif` lo contrata `e2e-real-tenant.php` (modo `alum`).
 * **ORDEN**: el nombre lo ordena después de `alum-enrollments-real.spec.ts`. Accesos: 4.
 *
 * Solo con `E2E_REAL_API=1`: `npm run test:e2e:real:alum` (apps/web/scripts/e2e-real-alum.sh).
 */
test.describe('CA-CALIF-001..024 (REQ-CALIF-001): configurar, abrir, calificar y leer por HTTP real', () => {
  test.skip(
    process.env.E2E_REAL_API !== '1',
    'Necesita la API real y un centro de pruebas: ejecútalo con `npm run test:e2e:real:alum` (apps/web/scripts/e2e-real-alum.sh).',
  )
  skipUnlessLocalTarget()

  test('CA-CALIF-001 CA-CALIF-005 CA-CALIF-010 CA-CALIF-011 CA-CALIF-012 CA-CALIF-014 CA-CALIF-018 CA-CALIF-019 CA-CALIF-024: período, escala, apertura, calificación del docente, rejilla, detalle y denegaciones', async () => {
    test.setTimeout(180_000)
    const label = tag()
    const admin = await RealSession.login(centreA.slug, centreA.adminEmail, centreA.adminPassword)
    const sessions: RealSession[] = [admin]
    const login = async (email: string): Promise<RealSession> => {
      const session = await RealSession.login(centreA.slug, email, centreA.staffPassword)

      sessions.push(session)

      return session
    }

    try {
      const docente = await login(centreA.docenteEmail)
      const otro = await login(centreA.docente2Email)
      const tutor = await login(centreA.tutorEmail)

      const year = await ensureActiveYear(admin)
      const structure = await createStructure(admin, year.id, label)
      const one = await createStudent(admin, `Alfa${label}`, 'Ficticio')
      const two = await createStudent(admin, `Beta${label}`, 'Ficticio')
      const enrolmentOne = await enroll(admin, one.id, year, structure, structure.groupFrom)
      const enrolmentTwo = await enroll(admin, two.id, year, structure, structure.groupFrom)
      const level = (await admin.json('GET', `courses/${structure.course}`, 200))
        .education_level as string

      // Configuración: escala de 0 a 10 con un decimal asignada a la etapa y período final.
      const scale = (
        await admin.json('POST', 'grading-scales', 201, {
          academic_year: year.id,
          code: `N${label}`,
          name_translations: { 'es-ES': `Numérica ficticia ${label}` },
          scale_type: 'numerica',
          min_value: '0',
          max_value: '10',
          decimals: 1,
          passing_min_value: '5',
        })
      ).public_id as string
      await admin.json('POST', 'grading-scale-assignments', 201, {
        education_level: level,
        grading_scale: scale,
      })
      const period = (
        await admin.json('POST', 'evaluation-periods', 201, {
          education_level: level,
          kind: 'final',
          name_translations: { 'es-ES': `Final ficticia ${label}` },
        })
      ).public_id as string

      // RN-CALIF-38: la etapa configurada no se borra.
      const blocked = await admin.send('DELETE', `education-levels/${level}`)

      expect(blocked.status()).toBe(409)
      expect((await blocked.json()).errors.dependents[0].params.dependents).toEqual(
        expect.arrayContaining(['evaluation_periods', 'grading_scale_assignments']),
      )

      // CA-CALIF-010: apertura de los dos grupos, idempotente.
      const openPath = `evaluation-periods/${period}/group-evaluations`
      const opened = await admin.json('POST', openPath, 200, { all: true })

      expect(opened.meta.created).toBe(2)
      expect((await admin.json('POST', openPath, 200, { all: true })).meta.created).toBe(0)

      const evaluation = (opened.data as any[]).find((e) => e.group === structure.groupFrom)
        .public_id as string
      const foreign = (opened.data as any[]).find((e) => e.group === structure.groupTo)
        .public_id as string

      await admin.json('POST', 'teaching-assignments', 201, {
        teacher: centreA.docenteUser,
        group: structure.groupFrom,
        subject: structure.subject,
      })

      // CA-CALIF-005, RN-CALIF-35: el docente lista y ve solo las evaluaciones de sus clases (`evaluacion.leer` en `clase`), con la
      // escala resuelta de la asignatura; la ajena es `404`, igual que cualquiera para un docente sin asignación.
      const listed = await docente.json('GET', `group-evaluations?evaluation_period=${period}`, 200)

      expect((listed.data as any[]).map((e) => e.public_id)).toEqual([evaluation])

      const detail = await docente.json('GET', `group-evaluations/${evaluation}`, 200)

      expect(detail.subjects[0].grading_scale.public_id).toBe(scale)
      expect((await docente.send('GET', `group-evaluations/${foreign}`)).status()).toBe(404)
      expect((await otro.send('GET', `group-evaluations/${evaluation}`)).status()).toBe(404)

      // CA-CALIF-011 y -019: guarda su clase.
      const putPath = `group-evaluations/${evaluation}/subjects/${structure.subject}/grades`
      const body = {
        grades: [
          { enrollment: enrolmentOne, value: '7.5', comment: 'Comentario ficticio' },
          { enrollment: enrolmentTwo, value: 4 },
        ],
      }
      const saved = await docente.json('PUT', putPath, 200, body)

      expect(saved.data.grades.map((g: any) => [g.value, g.is_passing, g.status])).toEqual([
        ['7.5', true, 'provisional'],
        ['4.0', false, 'provisional'],
      ])

      // CA-CALIF-018: repetir no cambia nada.
      expect((await docente.json('PUT', putPath, 200, body)).data.grades).toEqual(saved.data.grades)

      // RN-CALIF-31: fuera de rango, `422` en el elemento y nada se escribe.
      const invalid = await docente.send('PUT', putPath, {
        grades: [{ enrollment: enrolmentOne, value: '11' }],
      })

      expect(invalid.status()).toBe(422)
      expect((await invalid.json()).errors['grades.0.value'][0].code).toBe(
        'calif.validation.value_out_of_range',
      )

      // #978, RN-CALIF-33: una clave mal escrita es `422` y no borra la nota.
      const typo = await docente.send('PUT', putPath, {
        grades: [{ enrollment: enrolmentOne, valor: '8' }],
      })

      expect(typo.status()).toBe(422)
      expect((await typo.json()).errors['grades.0.valor'][0].code).toBe(
        'calif.validation.unknown_field',
      )

      // CA-CALIF-014: rejilla y detalle.
      const grid = await docente.json('GET', `group-evaluations/${evaluation}/grades`, 200)

      expect(grid.data.subjects.map((s: any) => s.public_id)).toEqual([structure.subject])
      expect(
        (grid.data.enrollments as any[]).map((r) => [r.enrollment, r.grades[0].value]),
      ).toEqual([
        [enrolmentOne, '7.5'],
        [enrolmentTwo, '4.0'],
      ])
      expect(grid.data.enrollments[0].student_name).toContain(`Alfa${label}`)

      const gradeId = saved.data.grades[0].public_id as string
      const grade = await docente.json('GET', `grades/${gradeId}`, 200)

      expect([grade.value, grade.enrollment, grade.comment]).toEqual([
        '7.5',
        enrolmentOne,
        'Comentario ficticio',
      ])

      // CA-CALIF-012: fuera de ámbito, `404` (otro docente, otro grupo); sin permiso de escritura, `403`.
      expect((await otro.send('GET', `group-evaluations/${evaluation}/grades`)).status()).toBe(404)
      expect((await otro.send('GET', `grades/${gradeId}`)).status()).toBe(404)
      expect((await otro.send('PUT', putPath, body)).status()).toBe(404)
      expect((await docente.send('GET', `group-evaluations/${foreign}/grades`)).status()).toBe(404)
      expect((await tutor.send('GET', `grades/${gradeId}`)).status()).toBe(404)
      expect((await tutor.send('PUT', putPath, body)).status()).toBe(403)

      // #1143, RN-ACAD-21 / RN-ACAD-77: con `calif` desactivado, lo que sus datos referencian sigue sin poder borrarse.
      setModule('calif', 'off')

      try {
        expect((await admin.send('GET', `group-evaluations/${evaluation}`)).status()).toBe(403)

        for (const [path, dependent] of [
          [`education-levels/${level}`, 'evaluation_periods'],
          [`groups/${structure.groupFrom}`, 'group_evaluations'],
          [`subjects/${structure.subject}`, 'grades'],
          [`grading-scales/${scale}`, 'grades'],
        ]) {
          const response = await admin.send('DELETE', path)

          expect(response.status(), await response.text()).toBe(409)
          const refused = (await response.json()).errors.dependents[0]
          expect(refused.params.dependents).toContain(dependent)
          // #1171: el mensaje avisa de que hay que reactivar el módulo para borrarlos.
          expect(refused.message).toContain('que lo reactive')
        }
      } finally {
        setModule('calif', 'on')
      }

      // #979, RN-ALUM-05: con una baja fechada a futuro el alumno sigue ocupando plaza y no se puede borrar.
      const later = new Date(Math.max(Date.now(), Date.parse(year.startsOn)) + 30 * 86_400_000)

      await admin.json('POST', `enrollments/${enrolmentTwo}/withdrawal`, 200, {
        withdrawn_on: later.toISOString().slice(0, 10),
        withdrawal_reason: 'traslado',
      })
      const refused = await admin.send('DELETE', `students/${two.id}`)

      expect(refused.status()).toBe(409)
      expect((await refused.json()).errors.student[0].code).toBe(
        'alum.conflict.has_active_enrollments',
      )

      // CA-CALIF-024: las lecturas servidas dejan rastro sin valores.
      for (const type of ['group_evaluation', 'grade']) {
        const logs = await admin.json(
          'GET',
          `audit-logs?auditable_type=${type}&event=read&per_page=100`,
          200,
        )

        expect((logs.data as any[]).length, type).toBeGreaterThan(0)
        expect(JSON.stringify(logs.data)).not.toContain('Comentario ficticio')
      }
    } finally {
      for (const session of sessions) {
        await session.dispose()
      }
    }
  })
})
