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
  tutorGuardian,
} from './fixtures/alumReal'

/**
 * `REQ-CALIF-001` y `-003` (1.16-b, `docs/modulos/REQ-CALIF/funcional.md` §14.5): elementos ponderados, cierre, publicación,
 * reapertura e historial por HTTP real (cookie de sesión y CSRF, sin navegador). Cubre `CA-CALIF-030` (media propuesta),
 * `CA-CALIF-034` (cerrar con pendientes), `CA-CALIF-035` (en cerrada no se escribe), `CA-CALIF-037` (validación de cierre del
 * curso, solo por su `409`), `CA-CALIF-038`/`-039` (la familia solo ve lo publicado de su hijo), `CA-CALIF-040` (reapertura),
 * `CA-CALIF-043` y `CA-CALIF-049` (historial por ámbito) y `CA-CALIF-047` (elementos fuera de ámbito).
 *
 * El centro y el curso activo se comparten con la suite: el curso **no** se cierra aquí (se comprueba que no se puede mientras
 * hay una evaluación pendiente). Estructura, escala y período propios. Datos sintéticos (`REQ-SEED-005`). Accesos: 5.
 *
 * Solo con `E2E_REAL_API=1`: `npm run test:e2e:real:alum` (apps/web/scripts/e2e-real-alum.sh).
 */
test.describe('CA-CALIF-030..049 (REQ-CALIF-001, REQ-CALIF-003): cierre, publicación e historial por HTTP real', () => {
  test.skip(
    process.env.E2E_REAL_API !== '1',
    'Necesita la API real y un centro de pruebas: ejecútalo con `npm run test:e2e:real:alum` (apps/web/scripts/e2e-real-alum.sh).',
  )
  skipUnlessLocalTarget()

  test('CA-CALIF-030 CA-CALIF-034 CA-CALIF-035 CA-CALIF-037 CA-CALIF-038 CA-CALIF-039 CA-CALIF-040 CA-CALIF-043 CA-CALIF-047 CA-CALIF-049: elementos, cierre, publicación, historial y reapertura', async () => {
    test.setTimeout(240_000)
    const label = tag()
    const admin = await RealSession.login(centreA.slug, centreA.adminEmail, centreA.adminPassword)
    const sessions: RealSession[] = [admin]
    const login = async (email: string): Promise<RealSession> => {
      const session = await RealSession.login(centreA.slug, email, centreA.staffPassword)

      sessions.push(session)

      return session
    }
    const code = async (response: Awaited<ReturnType<RealSession['send']>>): Promise<string> =>
      (await response.json()).errors.conflict[0].code as string

    try {
      const docente = await login(centreA.docenteEmail)
      const ajeno = await login(centreA.docente2Email)
      const tutorGrupo = await login(centreA.tutorGrupoEmail)
      const familia = await login(centreA.tutorEmail)

      const year = await ensureActiveYear(admin)
      const structure = await createStructure(admin, year.id, `C${label}`)
      const one = await createStudent(admin, `Uno${label}`, 'Ficticio')
      const two = await createStudent(admin, `Dos${label}`, 'Ficticio')
      const enrolmentOne = await enroll(admin, one.id, year, structure, structure.groupFrom)
      const enrolmentTwo = await enroll(admin, two.id, year, structure, structure.groupFrom)
      const level = (await admin.json('GET', `courses/${structure.course}`, 200))
        .education_level as string

      // El tutor legal es tutor del alumno uno, no del dos.
      const { guardian, unit } = await tutorGuardian(admin)
      const person = (await admin.json('GET', `students/${one.id}`, 200)).person.public_id as string

      await admin.json('POST', `family-units/${unit}/students`, 201, { student_person: person })
      await admin.json('POST', 'guardian-links', 201, {
        guardian,
        student_person: person,
        relationship: 'madre',
        is_legal_guardian: true,
      })

      const scale = (
        await admin.json('POST', 'grading-scales', 201, {
          academic_year: year.id,
          code: `NC${label}`,
          name_translations: { 'es-ES': `Numérica de cierre ficticia ${label}` },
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
          name_translations: { 'es-ES': `Final de cierre ficticia ${label}` },
        })
      ).public_id as string
      const opened = await admin.json(
        'POST',
        `evaluation-periods/${period}/group-evaluations`,
        200,
        {
          all: true,
        },
      )
      const evaluationOf = (group: string): string =>
        (opened.data as any[]).find((e) => e.group === group).public_id as string
      const a = evaluationOf(structure.groupFrom)
      const b = evaluationOf(structure.groupTo)

      // El docente imparte A; la tutora tutoriza A e imparte B (B está en sus grupos, pero no la tutoriza).
      await admin.json('POST', 'teaching-assignments', 201, {
        teacher: centreA.docenteUser,
        group: structure.groupFrom,
        subject: structure.subject,
      })
      await admin.json('PUT', `groups/${structure.groupFrom}/tutors`, 200, {
        tutors: [centreA.tutorGrupoUser],
      })
      await admin.json('POST', 'teaching-assignments', 201, {
        teacher: centreA.tutorGrupoUser,
        group: structure.groupTo,
        subject: structure.subject,
      })

      // Elementos ponderados y media propuesta (CA-CALIF-030).
      const classPath = `group-evaluations/${a}/subjects/${structure.subject}`
      const components = (
        await docente.json('PUT', `${classPath}/components`, 200, {
          components: [
            { name: 'Examen ficticio', weight: 50 },
            { name: 'Trabajo ficticio', weight: 50 },
          ],
        })
      ).data.components.map((c: any) => c.public_id as string) as string[]
      const notes = (
        await docente.json('PUT', `${classPath}/component-grades`, 200, {
          grades: [
            { component: components[0], enrollment: enrolmentOne, value: '6' },
            { component: components[1], enrollment: enrolmentOne, value: '8' },
            { component: components[0], enrollment: enrolmentTwo, value: '5' },
          ],
        })
      ).data.rows as any[]

      expect(notes.map((r) => [r.enrollment, r.calculated_value])).toEqual([
        [enrolmentOne, '7.0'],
        [enrolmentTwo, null],
      ])

      // Calificar: solo el alumno uno; el dos queda pendiente.
      const gradesBody = { grades: [{ enrollment: enrolmentOne, value: '7.5' }] }
      const gradeId = (await docente.json('PUT', `${classPath}/grades`, 200, gradesBody)).data
        .grades[0].public_id as string

      // CA-CALIF-038, CA-CALIF-047: el tutor legal no ve nada sin publicar, ni los elementos.
      const record = `students/${one.id}/academic-record`
      const familySeesNothing = async (): Promise<void> => {
        expect((await familia.send('GET', `grades/${gradeId}`)).status()).toBe(404)
        expect((await familia.send('GET', `group-evaluations/${a}/grades`)).status()).toBe(404)
        expect((await familia.json('GET', record, 200)).data.academic_years).toEqual([])
      }

      await familySeesNothing()
      expect((await familia.send('GET', `${classPath}/components`)).status()).toBe(404)

      // Cerrar B sin tutorizarlo, `404`; cerrar A con pendientes, `409` con el recuento y luego `200`.
      expect(
        (
          await tutorGrupo.send('POST', `group-evaluations/${b}/closure`, { confirm_missing: true })
        ).status(),
      ).toBe(404)

      const pending = await tutorGrupo.send('POST', `group-evaluations/${a}/closure`)

      expect(pending.status()).toBe(409)
      expect((await pending.json()).errors.conflict[0]).toMatchObject({
        code: 'calif.conflict.missing_grades',
        params: { missing: 1 },
      })
      expect(
        (
          await tutorGrupo.json('POST', `group-evaluations/${a}/closure`, 200, {
            confirm_missing: true,
          })
        ).status,
      ).toBe('cerrada')

      // CA-CALIF-035: en una evaluación cerrada no se escribe.
      const rewrite = await docente.send('PUT', `${classPath}/grades`, {
        grades: [{ enrollment: enrolmentOne, value: '9' }],
      })

      expect(rewrite.status()).toBe(409)
      expect(await code(rewrite)).toBe('calif.conflict.evaluation_closed')

      const renote = await docente.send('PUT', `${classPath}/component-grades`, {
        grades: [{ component: components[0], enrollment: enrolmentOne, value: '1' }],
      })

      expect(renote.status()).toBe(409)

      // Cerrada y sin publicar: la familia sigue sin ver nada; el personal ya la tiene en el historial.
      await familySeesNothing()

      const staff = (await docente.json('GET', record, 200)).data.academic_years[0].enrollments[0]
        .evaluations as any[]

      expect(staff.map((e) => [e.group_evaluation, e.published_at, e.grades[0].value])).toEqual([
        [a, null, '7.5'],
      ])
      expect((await ajeno.send('GET', record)).status()).toBe(404)

      // CA-CALIF-037: con evaluaciones pendientes el curso no se cierra.
      const closing = await admin.send('POST', `academic-years/${year.id}/status`, {
        status: 'cerrado',
      })

      expect(closing.status(), await closing.text()).toBe(409)

      const blockers = (await closing.json()).errors.closure as any[]
      const unpublished = blockers.find((e) => e.code === 'calif.conflict.unpublished_evaluations')

      expect(unpublished?.params.open).toBeGreaterThanOrEqual(1)
      expect(unpublished?.params.unpublished).toBeGreaterThanOrEqual(1)

      // CA-CALIF-039: publicada, el tutor legal ve solo lo de su hijo, en la rejilla y en el historial.
      await admin.json('POST', `group-evaluations/${a}/publication`, 200)

      const grid = await familia.json('GET', `group-evaluations/${a}/grades`, 200)

      expect(
        (grid.data.enrollments as any[]).map((r) => [r.enrollment, r.grades[0].value]),
      ).toEqual([[enrolmentOne, '7.5']])
      expect(grid.data.enrollments[0].grades[0]).not.toHaveProperty('calculated_value')

      const seen = (await familia.json('GET', record, 200)).data

      expect(seen.student).toBe(one.id)
      expect(seen.academic_years.map((y: any) => y.academic_year)).toEqual([year.id])
      expect(seen.academic_years[0].enrollments[0].enrollment).toBe(enrolmentOne)

      const published = seen.academic_years[0].enrollments[0].evaluations[0]

      expect([published.group_evaluation, published.grades[0].value]).toEqual([a, '7.5'])
      expect(published).not.toHaveProperty('published_at')
      expect((await familia.send('GET', `students/${two.id}/academic-record`)).status()).toBe(404)

      // CA-CALIF-040: reabrir retira la publicación.
      await admin.json('POST', `group-evaluations/${a}/reopening`, 200, {
        reason: 'Motivo ficticio de reapertura',
      })
      await familySeesNothing()

      const logs = await admin.json('GET', 'audit-logs?event=read&per_page=100', 200)

      expect(JSON.stringify(logs.data)).not.toContain('Motivo ficticio de reapertura')
    } finally {
      for (const session of sessions) {
        await session.dispose()
      }
    }
  })
})
