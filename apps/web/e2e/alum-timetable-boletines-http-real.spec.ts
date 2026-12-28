/* eslint-disable @typescript-eslint/no-explicit-any -- cuerpos JSON de la API real, sin tipar a propósito: el test comprueba el contrato, no lo importa. */
import { execFileSync } from 'node:child_process'
import { createHash } from 'node:crypto'
import { test, expect, request as playwrightRequest } from '@playwright/test'
import { resolveContainerRuntime } from '../scripts/container-runtime'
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
 * `CA-CALIF-064` (`REQ-CALIF-002`, 1.17-a, `docs/modulos/REQ-CALIF/boletines-1.17.md` §6): emisión de boletines por HTTP real
 * (cookie de sesión y CSRF, sin navegador) con el `worker`, el servicio `pdf` y Garage reales. Cubre además `CA-CALIF-051`
 * (evaluación abierta), `-059` (familia solo lo publicado) y `-065` (`RN-CALIF-09`, quien solo imparte no emite).
 *
 * La API nunca expone la huella: se lee de la base de desarrollo (`docker|podman exec` en PostgreSQL) para compararla con lo
 * descargado. Datos sintéticos (`REQ-SEED-005`). Accesos: 4. El S3 real del proveedor no se prueba (`ADR-076 §2.3`).
 *
 * Solo con `E2E_REAL_API=1`: `npm run test:e2e:real:alum` (apps/web/scripts/e2e-real-alum.sh).
 */
const DB_CONTAINER = process.env.DB_CONTAINER ?? 'plataforma-postgres'

const centreB = {
  slug: process.env.E2E_B_SLUG ?? '',
  adminEmail: process.env.E2E_B_ADMIN_EMAIL ?? '',
  adminPassword: process.env.E2E_B_ADMIN_PASSWORD ?? '',
}

/** Huella y tamaño guardados del boletín (superusuario de la base de desarrollo: sin RLS). */
function storedFingerprint(publicId: string): { sha256: string; size: number } {
  expect(publicId).toMatch(/^[0-9A-HJKMNP-TV-Z]{26}$/i)

  const [sha256, size] = execFileSync(
    resolveContainerRuntime(),
    [
      'exec',
      DB_CONTAINER,
      'sh',
      '-c',
      'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" -v ON_ERROR_STOP=1 -tAc "$1"',
      '--',
      `SELECT sha256, size_bytes FROM report_cards WHERE public_id = '${publicId}'`,
    ],
    { encoding: 'utf8', timeout: 60_000 },
  )
    .trim()
    .split('|')

  return { sha256, size: Number(size) }
}

test.describe('CA-CALIF-064 (REQ-CALIF-002): emisión y descarga de boletines por HTTP real', () => {
  test.skip(
    process.env.E2E_REAL_API !== '1',
    'Necesita la API real, el worker, el servicio de PDF y un centro de pruebas: `npm run test:e2e:real:alum` (apps/web/scripts/e2e-real-alum.sh).',
  )
  skipUnlessLocalTarget()

  test('CA-CALIF-064 CA-CALIF-051 CA-CALIF-059 CA-CALIF-065: emitir, descargar el PDF y quién lo ve', async () => {
    test.setTimeout(360_000)
    const label = tag()
    const admin = await RealSession.login(centreA.slug, centreA.adminEmail, centreA.adminPassword)
    const sessions: RealSession[] = [admin]
    const login = async (slug: string, email: string, password: string): Promise<RealSession> => {
      const session = await RealSession.login(slug, email, password)

      sessions.push(session)

      return session
    }
    const store = await playwrightRequest.newContext()

    try {
      const tutorGrupo = await login(centreA.slug, centreA.tutorGrupoEmail, centreA.staffPassword)
      const familia = await login(centreA.slug, centreA.tutorEmail, centreA.staffPassword)
      const otroCentro = await login(centreB.slug, centreB.adminEmail, centreB.adminPassword)

      const year = await ensureActiveYear(admin)
      const structure = await createStructure(admin, year.id, `B${label}`)
      const one = await createStudent(admin, `Uno${label}`, 'Ficticio')
      const two = await createStudent(admin, `Dos${label}`, 'Ficticio')

      await enroll(admin, one.id, year, structure, structure.groupFrom)
      await enroll(admin, two.id, year, structure, structure.groupFrom)
      await enroll(
        admin,
        (await createStudent(admin, `Tres${label}`, 'Ficticio')).id,
        year,
        structure,
        structure.groupTo,
      )

      // El tutor legal lo es del alumno uno, no del dos.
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
          code: `NB${label}`,
          name_translations: { 'es-ES': `Numérica de boletines ficticia ${label}` },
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
          name_translations: { 'es-ES': `Final de boletines ficticia ${label}` },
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

      // Con la evaluación abierta no se emite.
      const early = await tutorGrupo.send('POST', 'report-card-runs', { group_evaluation: a })

      expect(early.status(), await early.text()).toBe(409)
      expect((await early.json()).errors.conflict[0].code).toBe('calif.conflict.not_closed')

      for (const evaluation of [a, b]) {
        await admin.json('POST', `group-evaluations/${evaluation}/closure`, 200, {
          confirm_missing: true,
        })
      }

      // `RN-CALIF-09`: quien solo imparte en B no emite sus boletines.
      expect(
        (await tutorGrupo.send('POST', 'report-card-runs', { group_evaluation: b })).status(),
      ).toBe(404)

      const run = (await tutorGrupo.json('POST', 'report-card-runs', 202, { group_evaluation: a }))
        .data[0]

      expect(run).toMatchObject({ status: 'pendiente', total: expect.any(Number) })

      await expect
        .poll(
          async () =>
            (await tutorGrupo.json('GET', `report-card-runs/${run.public_id}`, 200)).status,
          { timeout: 180_000, intervals: [2_000] },
        )
        .toBe('completada')

      const cardsOf = async (session: RealSession, student: string): Promise<any[]> =>
        (await session.json('GET', `report-cards?group_evaluation=${a}&student=${student}`, 200))
          .data
      const mine = (await cardsOf(admin, one.id))[0]
      const other = (await cardsOf(admin, two.id))[0]

      expect(mine.status).toBe('generado')
      expect(other.status).toBe('generado')

      // Descarga del personal: URL firmada del almacén, PDF y huella.
      const signed = await admin.json('GET', `report-cards/${mine.public_id}/download`, 200)

      expect(signed.url).toContain('X-Amz-Signature=')

      const file = await store.get(signed.url)

      expect(file.status()).toBe(200)

      const bytes = await file.body()
      const stored = storedFingerprint(mine.public_id)

      expect(bytes.subarray(0, 5).toString('latin1')).toBe('%PDF-')
      expect(createHash('sha256').update(bytes).digest('hex')).toBe(stored.sha256)
      expect(bytes.length).toBe(stored.size)
      expect(mine.size_bytes).toBe(stored.size)

      // Familia: nada sin publicar.
      const download = (session: RealSession, card: string) =>
        session.send('GET', `report-cards/${card}/download`)

      expect((await download(familia, mine.public_id)).status()).toBe(404)
      expect(await cardsOf(familia, one.id)).toEqual([])

      await admin.json('POST', `group-evaluations/${a}/publication`, 200)

      const published = await download(familia, mine.public_id)

      expect(published.status(), await published.text()).toBe(200)
      expect((await store.get((await published.json()).url)).status()).toBe(200)

      // Ni el boletín de otro alumno ni desde otro centro.
      expect((await download(familia, other.public_id)).status()).toBe(404)
      expect((await download(otroCentro, mine.public_id)).status()).toBe(404)

      // #1061: la descarga tiene cupo por usuario y centro (300 por hora). Esta familia no descarga en ningún otro spec.
      let limited = await download(familia, mine.public_id)

      for (let i = 0; i < 300 && limited.status() === 200; i++) {
        limited = await download(familia, mine.public_id)
      }

      expect(limited.status()).toBe(429)
      expect(Number(limited.headers()['retry-after'])).toBeGreaterThan(0)
      // El cupo es por usuario: el personal sigue descargando.
      expect((await download(admin, mine.public_id)).status()).toBe(200)
    } finally {
      await store.dispose()

      for (const session of sessions) {
        await session.dispose()
      }
    }
  })
})
