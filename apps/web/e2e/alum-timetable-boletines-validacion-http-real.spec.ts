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
 * `CA-CALIF-180`, `-182` (`REQ-CALIF-002`, 1.17-b1, `docs/modulos/REQ-CALIF/boletines-1.17-b.md` §9): validación del
 * tutor por HTTP real (cookie de sesión y CSRF, sin navegador) con el `worker`, el servicio `pdf` y Garage reales: con la
 * opción activa no se publica sin validar, quien solo imparte no valida y la familia no ve un boletín sin validar, tampoco
 * el reemitido. A la familia se la comprueba por listado y detalle (el cupo de descargas lo agota el spec de `1.17-a`).
 *
 * Datos sintéticos (`REQ-SEED-005`). Accesos: 3. Deja el ajuste del centro como estaba.
 *
 * Solo con `E2E_REAL_API=1`: `npm run test:e2e:real:alum` (apps/web/scripts/e2e-real-alum.sh).
 */
test.describe('CA-CALIF-180 (REQ-CALIF-002): validación de boletines por HTTP real', () => {
  test.skip(
    process.env.E2E_REAL_API !== '1',
    'Necesita la API real, el worker, el servicio de PDF y un centro de pruebas: `npm run test:e2e:real:alum` (apps/web/scripts/e2e-real-alum.sh).',
  )
  skipUnlessLocalTarget()

  test('CA-CALIF-180 CA-CALIF-182 RN-CALIF-59: sin validar no se publica ni lo ve la familia; quien solo imparte no valida', async () => {
    test.setTimeout(360_000)
    const label = tag()
    const admin = await RealSession.login(centreA.slug, centreA.adminEmail, centreA.adminPassword)
    const sessions: RealSession[] = [admin]
    const login = async (email: string): Promise<RealSession> => {
      const session = await RealSession.login(centreA.slug, email, centreA.staffPassword)

      sessions.push(session)

      return session
    }
    let previous: boolean | null = null

    try {
      const tutorGrupo = await login(centreA.tutorGrupoEmail)
      const familia = await login(centreA.tutorEmail)

      previous = (await admin.json('GET', 'report-card-settings', 200))
        .tutor_validation_required as boolean
      await admin.json('PATCH', 'report-card-settings', 200, { tutor_validation_required: true })

      const year = await ensureActiveYear(admin)
      const structure = await createStructure(admin, year.id, `V${label}`)
      const one = await createStudent(admin, `Valida${label}`, 'Ficticio')
      const other = await createStudent(admin, `Otra${label}`, 'Ficticio')

      await enroll(admin, one.id, year, structure, structure.groupFrom)
      await enroll(admin, other.id, year, structure, structure.groupTo)

      const { guardian, unit } = await tutorGuardian(admin)
      const person = (await admin.json('GET', `students/${one.id}`, 200)).person.public_id as string

      await admin.json('POST', `family-units/${unit}/students`, 201, { student_person: person })
      await admin.json('POST', 'guardian-links', 201, {
        guardian,
        student_person: person,
        relationship: 'madre',
        is_legal_guardian: true,
      })

      const level = (await admin.json('GET', `courses/${structure.course}`, 200))
        .education_level as string
      const scale = (
        await admin.json('POST', 'grading-scales', 201, {
          academic_year: year.id,
          code: `NV${label}`,
          name_translations: { 'es-ES': `Numérica de validación ficticia ${label}` },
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
          name_translations: { 'es-ES': `Final de validación ficticia ${label}` },
        })
      ).public_id as string
      const opened = await admin.json(
        'POST',
        `evaluation-periods/${period}/group-evaluations`,
        200,
        { all: true },
      )
      const evaluationOf = (group: string): string =>
        (opened.data as any[]).find((e) => e.group === group).public_id as string
      const a = evaluationOf(structure.groupFrom)
      const b = evaluationOf(structure.groupTo)

      // La tutora tutoriza A y solo imparte en B.
      await admin.json('PUT', `groups/${structure.groupFrom}/tutors`, 200, {
        tutors: [centreA.tutorGrupoUser],
      })
      await admin.json('POST', 'teaching-assignments', 201, {
        teacher: centreA.tutorGrupoUser,
        group: structure.groupTo,
        subject: structure.subject,
      })

      const emit = async (evaluation: string): Promise<void> => {
        const run = (
          await admin.json('POST', 'report-card-runs', 202, { group_evaluation: evaluation })
        ).data[0]

        await expect
          .poll(
            async () => (await admin.json('GET', `report-card-runs/${run.public_id}`, 200)).status,
            { timeout: 180_000, intervals: [2_000] },
          )
          .toBe('completada')
      }
      const cardsOf = async (
        session: RealSession,
        evaluation: string,
        student: string,
      ): Promise<any[]> =>
        (
          await session.json(
            'GET',
            `report-cards?group_evaluation=${evaluation}&student=${student}&status=generado`,
            200,
          )
        ).data
      const statement = { statement_version: '1' }

      for (const evaluation of [a, b]) {
        await admin.json('POST', `group-evaluations/${evaluation}/closure`, 200, {
          confirm_missing: true,
        })
        await emit(evaluation)
      }

      const mine = await cardsOf(tutorGrupo, a, one.id)

      expect(mine.length).toBeGreaterThan(0)
      expect(mine[0]).toMatchObject({
        current: true,
        validation_required: true,
        validated_at: null,
      })

      // Con boletines sin validar no se publica.
      const blocked = await admin.send('POST', `group-evaluations/${a}/publication`)

      expect(blocked.status(), await blocked.text()).toBe(409)
      expect((await blocked.json()).errors.conflict[0]).toMatchObject({
        code: 'calif.conflict.report_cards_not_validated',
        params: { count: mine.length },
      })

      // `RN-CALIF-09`: quien solo imparte en B no valida los suyos.
      const theirs = (await cardsOf(admin, b, other.id))[0]

      expect(
        (
          await tutorGrupo.send('POST', `report-cards/${theirs.public_id}/validation`, statement)
        ).status(),
      ).toBe(404)
      expect(
        (
          await tutorGrupo.send('POST', `group-evaluations/${b}/report-card-validations`, {
            ...statement,
            report_cards: [theirs.public_id],
          })
        ).status(),
      ).toBe(404)

      expect(
        await tutorGrupo.json('POST', `group-evaluations/${a}/report-card-validations`, 200, {
          ...statement,
          report_cards: mine.map((card) => card.public_id),
        }),
      ).toEqual({ validated: mine.length, already_validated: 0 })
      await admin.json('POST', `group-evaluations/${a}/publication`, 200)

      const seen = await cardsOf(familia, a, one.id)

      expect(seen.map((card) => card.public_id).sort()).toEqual(
        mine.map((card) => card.public_id).sort(),
      )
      expect(seen[0]).not.toHaveProperty('validated_by_name')
      await familia.json('GET', `report-cards/${seen[0].public_id}`, 200)

      // Reemitido después de publicar: nace sin validar y la familia deja de verlo hasta que se valida.
      await emit(a)

      const reissued = await cardsOf(admin, a, one.id)

      expect(reissued[0].public_id).not.toBe(mine[0].public_id)
      expect(await cardsOf(familia, a, one.id)).toEqual([])
      expect((await familia.send('GET', `report-cards/${reissued[0].public_id}`)).status()).toBe(
        404,
      )

      for (const card of reissued) {
        await tutorGrupo.json('POST', `report-cards/${card.public_id}/validation`, 201, statement)
      }

      expect((await cardsOf(familia, a, one.id)).length).toBe(reissued.length)
    } finally {
      try {
        if (previous !== null) {
          await admin.json('PATCH', 'report-card-settings', 200, {
            tutor_validation_required: previous,
          })
        }
      } finally {
        for (const session of sessions) {
          await session.dispose()
        }
      }
    }
  })
})
