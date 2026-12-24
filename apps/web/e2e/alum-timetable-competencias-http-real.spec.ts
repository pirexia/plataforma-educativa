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
 * `REQ-CALIF-001` (1.16-c1, `docs/modulos/REQ-CALIF/competencias-1.16-c.md` §7 y §11): catálogo de competencias por HTTP real
 * (cookie de sesión y CSRF reales, sin navegador; la pantalla es de `1.16-d`). Cubre `CA-CALIF-100` (un catálogo por
 * etapa), `CA-CALIF-102` (importar dos veces), `CA-CALIF-103` (lo editado y lo borrado siguen igual) y `CA-CALIF-110`
 * (denegación al docente y desde otro centro).
 *
 * La plantilla es **de prueba**, no un texto del BOE: `e2e-real-alum.sh` copia `apps/api/tests/Support/competency-templates/`
 * a `storage/app/competency-templates-test/`, que la API solo lee en `local` y `testing`, y lo retira al terminar.
 *
 * Solo con `E2E_REAL_API=1`: `npm run test:e2e:real:alum` (apps/web/scripts/e2e-real-alum.sh).
 */
test.describe('CA-CALIF-100..110 (REQ-CALIF-001): catálogo de competencias e importación por HTTP real', () => {
  test.skip(
    process.env.E2E_REAL_API !== '1',
    'Necesita la API real y un centro de pruebas: ejecútalo con `npm run test:e2e:real:alum` (apps/web/scripts/e2e-real-alum.sh).',
  )
  skipUnlessLocalTarget()

  test('CA-CALIF-100 CA-CALIF-102 CA-CALIF-103 CA-CALIF-110: crear, importar, editar, reimportar y denegar', async () => {
    test.setTimeout(180_000)
    const label = tag()
    const sessions: RealSession[] = []
    const login = async (slug: string, email: string, password: string): Promise<RealSession> => {
      const session = await RealSession.login(slug, email, password)

      sessions.push(session)

      return session
    }

    try {
      const admin = await login(centreA.slug, centreA.adminEmail, centreA.adminPassword)
      const docente = await login(centreA.slug, centreA.docenteEmail, centreA.staffPassword)
      const otherCentre = await login(
        process.env.E2E_B_SLUG ?? '',
        process.env.E2E_B_ADMIN_EMAIL ?? '',
        process.env.E2E_B_ADMIN_PASSWORD ?? '',
      )

      const year = await ensureActiveYear(admin)
      const structure = await createStructure(admin, year.id, label)
      const level = (await admin.json('GET', `courses/${structure.course}`, 200))
        .education_level as string

      // La plantilla de prueba de la etapa (ESO), con su norma y el aviso.
      const templates = (await admin.json('GET', 'competency-templates?stage=eso', 200))
        .data as any[]

      expect(templates.map((t) => [t.stage, t.version])).toEqual([['eso', 1]])
      expect(templates[0].norm).toContain('PLANTILLA DE PRUEBA')
      expect(templates[0].notices.length).toBeGreaterThan(0)

      const catalog = (
        await admin.json('POST', 'competency-catalogs', 201, { education_level: level })
      ).public_id as string
      const duplicated = await admin.send('POST', 'competency-catalogs', { education_level: level })

      expect(duplicated.status()).toBe(422)
      expect((await duplicated.json()).errors.education_level[0].code).toBe(
        'calif.validation.catalog_exists',
      )

      const importPath = `competency-catalogs/${catalog}/template-import`
      const first = await admin.json('POST', importPath, 200)

      expect(first).toMatchObject({ added: 9, unchanged: 0, skipped_deleted: [] })

      const imported = await admin.json('GET', `competency-catalogs/${catalog}`, 200)
      const [alpha, beta] = imported.competencies as any[]

      expect([alpha.code, alpha.template_key, alpha.template_version]).toEqual([
        'PRB-A',
        'prb_a',
        1,
      ])

      // El centro adapta un nombre y borra otra competencia; reimportar no toca ni una cosa ni la otra.
      await admin.json('PATCH', `competencies/${alpha.public_id}`, 200, {
        name_translations: { 'es-ES': `Nombre adaptado ${label}` },
      })
      expect((await admin.send('DELETE', `competencies/${beta.public_id}`)).status()).toBe(204)

      const again = await admin.json('POST', importPath, 200)

      expect(again).toMatchObject({ added: 0, unchanged: 6, skipped_deleted: ['PRB-B'] })

      const after = await admin.json('GET', `competency-catalogs/${catalog}`, 200)

      expect((after.competencies as any[]).map((c) => c.code)).toEqual(['PRB-A', 'PRB-C'])
      expect(after.competencies[0].name).toBe(`Nombre adaptado ${label}`)

      // CA-CALIF-110: el docente consulta, pero no escribe (`403`).
      await docente.json('GET', `competency-catalogs/${catalog}`, 200)
      expect((await docente.send('POST', importPath)).status()).toBe(403)
      expect(
        (await docente.send('POST', 'competency-catalogs', { education_level: level })).status(),
      ).toBe(403)
      expect(
        (await docente.send('PATCH', `competencies/${alpha.public_id}`, { position: 9 })).status(),
      ).toBe(403)

      // Desde otro centro, con su propio curso activo, el identificador no existe.
      await ensureActiveYear(otherCentre)
      expect((await otherCentre.send('GET', `competency-catalogs/${catalog}`)).status()).toBe(404)
      expect((await otherCentre.send('POST', importPath)).status()).toBe(404)
      expect(
        (
          await otherCentre.send('PATCH', `competencies/${alpha.public_id}`, { position: 9 })
        ).status(),
      ).toBe(404)
      expect(
        (await otherCentre.json('GET', 'competency-catalogs?per_page=100', 200)).data,
      ).not.toContainEqual(expect.objectContaining({ public_id: catalog }))
    } finally {
      for (const session of sessions) {
        await session.dispose()
      }
    }
  })
  test('CA-CALIF-120 CA-CALIF-122 CA-CALIF-124 CA-CALIF-125 CA-CALIF-126: valorar como tutor, cerrar, publicar y lo que ve la familia', async () => {
    test.setTimeout(240_000)
    const label = tag()
    const admin = await RealSession.login(centreA.slug, centreA.adminEmail, centreA.adminPassword)
    const sessions: RealSession[] = [admin]
    const login = async (email: string): Promise<RealSession> => {
      const session = await RealSession.login(centreA.slug, email, centreA.staffPassword)

      sessions.push(session)

      return session
    }

    try {
      const tutorGrupo = await login(centreA.tutorGrupoEmail)
      const familia = await login(centreA.tutorEmail)

      const year = await ensureActiveYear(admin)
      const structure = await createStructure(admin, year.id, `V${label}`)
      const one = await createStudent(admin, `Val${label}`, 'Ficticio')
      const two = await createStudent(admin, `Otro${label}`, 'Ficticio')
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

      const scale = await admin.json('POST', 'grading-scales', 201, {
        academic_year: year.id,
        code: `CV${label}`,
        name_translations: { 'es-ES': `Cualitativa de competencias ficticia ${label}` },
        scale_type: 'cualitativa',
        values: [
          { code: 'EP', label_translations: { 'es-ES': 'En proceso' }, is_passing: false },
          { code: 'AD', label_translations: { 'es-ES': 'Adquirida' }, is_passing: true },
        ],
      })
      const [low, high] = (scale.values as any[]).map((v) => v.public_id as string)
      const catalog = (
        await admin.json('POST', 'competency-catalogs', 201, {
          education_level: level,
          grading_scale: scale.public_id,
        })
      ).public_id as string
      const competency = (
        await admin.json('POST', `competency-catalogs/${catalog}/competencies`, 201, {
          code: 'UNO',
          name_translations: { 'es-ES': 'Competencia ficticia' },
        })
      ).public_id as string

      // Abrir evaluaciones exige una escala de notas asignada a la etapa (distinta de la de competencias).
      const numeric = await admin.json('POST', 'grading-scales', 201, {
        academic_year: year.id,
        code: `NV${label}`,
        name_translations: { 'es-ES': `Numérica de competencias ficticia ${label}` },
        scale_type: 'numerica',
        min_value: '0',
        max_value: '10',
        decimals: 0,
        passing_min_value: '5',
      })

      await admin.json('POST', 'grading-scale-assignments', 201, {
        education_level: level,
        grading_scale: numeric.public_id,
      })

      const period = (
        await admin.json('POST', 'evaluation-periods', 201, {
          education_level: level,
          kind: 'final',
          name_translations: { 'es-ES': `Final de competencias ficticia ${label}` },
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

      // La tutora tutoriza A e imparte en B: B está en sus grupos, pero no la tutoriza.
      await admin.json('PUT', `groups/${structure.groupFrom}/tutors`, 200, {
        tutors: [centreA.tutorGrupoUser],
      })
      await admin.json('POST', 'teaching-assignments', 201, {
        teacher: centreA.tutorGrupoUser,
        group: structure.groupTo,
        subject: structure.subject,
      })

      const path = `group-evaluations/${a}/competency-results`
      const results = {
        results: [
          { enrollment: enrolmentOne, competency, scale_value: high },
          { enrollment: enrolmentTwo, competency, scale_value: low },
        ],
      }

      await tutorGrupo.json('PUT', path, 200, results)
      expect(
        (
          await tutorGrupo.send('PUT', `group-evaluations/${b}/competency-results`, results)
        ).status(),
      ).toBe(404)
      expect(
        (await tutorGrupo.json('GET', `group-evaluations/${b}/competency-results`, 200)).data
          .writable,
      ).toBe(false)

      const familySeesNothing = async (): Promise<void> => {
        expect((await familia.send('GET', path)).status()).toBe(404)
      }

      await familySeesNothing()
      expect((await admin.send('DELETE', `competencies/${competency}`)).status()).toBe(409)

      await admin.json('POST', `group-evaluations/${a}/closure`, 200, { confirm_missing: true })

      const rewrite = await tutorGrupo.send('PUT', path, results)

      expect(rewrite.status()).toBe(409)
      expect((await rewrite.json()).errors.conflict[0].code).toBe(
        'calif.conflict.evaluation_closed',
      )
      await familySeesNothing()

      await admin.json('POST', `group-evaluations/${a}/publication`, 200)

      const seen = (await familia.json('GET', path, 200)).data

      expect(
        (seen.enrollments as any[]).map((r) => [r.enrollment, r.results[0].scale_value]),
      ).toEqual([[enrolmentOne, high]])

      await admin.json('POST', `group-evaluations/${a}/reopening`, 200, {
        reason: 'Motivo ficticio de reapertura',
      })
      await familySeesNothing()

      // Queda cerrada y publicada, para no bloquear los specs que cierran el curso.
      for (const evaluation of [a, b]) {
        await admin.json('POST', `group-evaluations/${evaluation}/closure`, 200, {
          confirm_missing: true,
        })
        await admin.json('POST', `group-evaluations/${evaluation}/publication`, 200)
      }
    } finally {
      for (const session of sessions) {
        await session.dispose()
      }
    }
  })
})
