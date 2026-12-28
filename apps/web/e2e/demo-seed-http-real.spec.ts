/* eslint-disable @typescript-eslint/no-explicit-any -- cuerpos JSON de la API real, sin tipar a propósito: el test comprueba el contrato, no lo importa. */
import { execFileSync } from 'node:child_process'
import { test, expect } from '@playwright/test'
import { RealSession, skipUnlessLocalTarget } from './fixtures/realSession'

/**
 * `REQ-SEED` (1.15b-a, `docs/modulos/REQ-SEED/funcional.md §16.5`): datos de `demo:seed` por HTTP real (cookie de sesión y CSRF).
 * Cubre `CA-SEED-004` (rechazo con un centro sin marca; lo ejecuta el guion y aquí se asevera), `RN-SEED-01`/`-02` (`--env=local` no
 * salta la guarda), acceso con cuentas generadas en dos centros (`CA-SEED-010`, `-018`), `CA-SEED-013` (módulo no contratado) y
 * `CA-SEED-031` (petición cruzada de usuarios entre centros). Con 1.15b-b: `CA-SEED-015` (el docente solo ve sus grupos), `-016`
 * (tutor revocado), `-017` (estados de consentimiento) y `-049` (ratio 0-3). Con 1.15b-c: `-050` (resumen de asistencia por
 * ámbito de docente), `-052` (rejilla de notas; grupo ajeno, 404) y las salidas de la puerta (`student-movements`). Con 1.15b-d: `-045`
 * y `-046` (`demo:purge`; va el último porque borra un centro).
 *
 * Solo con `E2E_REAL_API=1`: `npm run test:e2e:real:demo` (apps/web/scripts/e2e-real-demo.sh), que genera los centros.
 */
test.describe('CA-SEED-004, -013, -015, -016, -017, -031, -049, -050, -052 (REQ-SEED, con CALIF 1.16-b e INF 1.18-a2): centros de demostración por HTTP real', () => {
  test.skip(
    process.env.E2E_REAL_API !== '1',
    'Necesita la API real y los centros generados: ejecútalo con `npm run test:e2e:real:demo` (apps/web/scripts/e2e-real-demo.sh).',
  )
  skipUnlessLocalTarget()

  const env = (name: string): string => process.env[name] ?? ''

  const CONCERTADO = 'demo-concertado'
  const PUBLICO = 'demo-publico'
  const DOMAIN = '@example.com'

  const sessions: RealSession[] = []
  let adminA: RealSession
  let adminB: RealSession
  let conserjeA: RealSession
  let conserjeB: RealSession

  const login = async (slug: string, account: string): Promise<RealSession> => {
    const session = await RealSession.login(
      slug,
      `${account}.${slug}${DOMAIN}`,
      env('DEMO_SEED_PASSWORD'),
    )
    sessions.push(session)

    return session
  }

  test.beforeAll(async () => {
    test.setTimeout(180_000)

    if (env('E2E_REAL_API') !== '1') {
      return
    }

    adminA = await login(CONCERTADO, 'admin')
    adminB = await login(PUBLICO, 'admin')
    conserjeA = await login(CONCERTADO, 'conserjeria1')
    conserjeB = await login(PUBLICO, 'conserjeria1')
  })

  test.afterAll(async () => {
    for (const session of sessions) {
      await session.dispose()
    }
  })

  const users = async (session: RealSession): Promise<{ total: number; data: any[] }> => {
    const body = await session.json('GET', 'users?per_page=100&sort=email', 200)

    return { total: body.meta.total, data: body.data }
  }

  test('CA-SEED-004: con un centro sin marca, demo:seed sale con 2 y no crea ningún centro', () => {
    expect(env('E2E_DEMO_GUARD_EXIT')).toBe('2')
    expect(env('E2E_DEMO_GUARD_CREATED')).toBe('0')
  })

  test('RN-SEED-01/-02: `--env=local` no salta la guarda de un despliegue en production', () => {
    expect(env('E2E_DEMO_ENV_EXIT')).toBe('2')
    expect(env('E2E_DEMO_ENV_CREATED')).toBe('0')
  })

  test('CA-SEED-010: las cuentas generadas entran en dos centros y ven su propio centro', async () => {
    const teacher = await login(PUBLICO, 'docente1')
    const me = await teacher.json('GET', 'me', 200)
    expect(JSON.stringify(me)).toContain(`docente1.${PUBLICO}${DOMAIN}`)

    for (const [session, slug] of [
      [adminA, CONCERTADO],
      [adminB, PUBLICO],
    ] as const) {
      const { total, data } = await users(session)
      expect(total).toBeGreaterThan(16)
      expect(data.every((u) => u.email.endsWith(`.${slug}${DOMAIN}`))).toBe(true)
    }

    // `CA-SEED-018`: los cuatro idiomas preferidos entre las cuentas.
    for (const locale of ['es-ES', 'en', 'de', 'fr']) {
      const body = await adminA.json('GET', `users?locale=${locale}&per_page=1`, 200)
      expect(body.meta.total, locale).toBeGreaterThan(0)
    }
  })

  test('CA-SEED-013: el módulo no contratado responde 403 module-disabled y el contratado funciona', async () => {
    const contracted = await conserjeA.send('GET', 'door/students?q=ana')
    expect(contracted.status(), await contracted.text()).toBeLessThan(300)

    const disabled = await conserjeB.send('GET', 'door/students?q=ana')
    expect(disabled.status()).toBe(403)
    expect(((await disabled.json()) as any).type).toBe('urn:pge:error:module-disabled')
  })

  test('CA-SEED-031: un usuario de un centro no existe para otro, ni en el detalle ni en el listado', async () => {
    const other = (await users(adminB)).data[0]
    const own = (await users(adminA)).data[0]

    expect((await adminB.send('GET', `users/${other.public_id}`)).status()).toBe(200)
    expect((await adminA.send('GET', `users/${other.public_id}`)).status()).toBe(404)
    expect((await adminB.send('GET', `users/${own.public_id}`)).status()).toBe(404)

    const search = await adminA.json('GET', `users?q=${encodeURIComponent(other.email)}`, 200)
    expect(search.meta.total).toBe(0)
  })

  /** Todas las filas de un listado paginado por número de página. */
  const all = async (session: RealSession, path: string): Promise<any[]> => {
    const rows: any[] = []
    const separator = path.includes('?') ? '&' : '?'

    for (let page = 1; ; page++) {
      const body = await session.json('GET', `${path}${separator}per_page=100&page=${page}`, 200)
      rows.push(...body.data)

      // Los listados sin paginar no traen `meta`.
      if (!body.meta || body.data.length === 0 || rows.length >= body.meta.total) {
        return rows
      }
    }
  }

  const activeYear = async (session: RealSession): Promise<string> =>
    (await all(session, 'academic-years')).find((year) => year.status === 'activo').public_id

  /** La cuenta (parte local del correo) de un usuario, vista por el administrador. */
  const accountOf = async (admin: RealSession, user: string): Promise<string> =>
    ((await admin.json('GET', `users/${user}`, 200)).email as string).split('.')[0] as string

  const marksIn = (summary: any): number =>
    summary.rows.reduce(
      (total: number, row: any) =>
        total +
        ['daily', 'session'].reduce((sum, kind) => {
          const counters = row[kind]

          return counters
            ? sum + counters.absences_unjustified + counters.absences_justified + counters.tardies
            : sum
        }, 0),
      0,
    )

  test('CA-SEED-015: un docente ve solo las matrículas de sus grupos', async () => {
    const email = `docente1.${CONCERTADO}${DOMAIN}`
    const account = (await adminA.json('GET', `users?q=${encodeURIComponent(email)}`, 200)).data[0]
    const year = await activeYear(adminA)
    const assigned = new Set(
      (
        await all(adminA, `teaching-assignments?academic_year=${year}&teacher=${account.public_id}`)
      ).map((a) => a.group),
    )
    const enrollments = await all(adminA, `enrollments?academic_year=${year}`)
    const others = enrollments.filter((e) => !assigned.has(e.group.public_id))
    expect(assigned.size).toBeGreaterThan(0)
    expect(others.length).toBeGreaterThan(0)

    const teacher = await login(CONCERTADO, 'docente1')
    const seen = await all(teacher, `enrollments?academic_year=${year}`)

    expect([...new Set(seen.map((e) => e.group.public_id))].sort()).toEqual([...assigned].sort())
    expect(seen.length).toBe(enrollments.length - others.length)
    expect((await teacher.send('GET', `students/${others[0].student.public_id}`)).status()).toBe(
      404,
    )
  })

  test('CA-SEED-016: el tutor revocado recibe lo mismo que por un alumno que no existe', async () => {
    const revoked = await all(adminA, 'guardian-links?status=revocado')
    expect(revoked.length).toBeGreaterThan(0)
    const link = revoked[0]
    expect(link.revocation.reason).toBe('resolucion_judicial')

    const account = async (guardian: string): Promise<string> => {
      const user = (await adminA.json('GET', `guardians/${guardian}`, 200)).user
      const email: string = (await adminA.json('GET', `users/${user}`, 200)).email

      return email.split('.')[0] as string
    }

    // El otro tutor de la misma unidad conserva el acceso: da el `public_id` del alumno y prueba que el endpoint sirve.
    const sibling = (
      await all(adminA, `guardian-links?student_person=${link.student_person}`)
    ).find((l) => l.status === 'activo')
    const parent = await login(CONCERTADO, await account(sibling.guardian))
    const children = (await parent.json('GET', 'students', 200)).data
    expect(children).toHaveLength(1)
    const student = children[0].public_id
    expect((await parent.send('GET', `students/${student}`)).status()).toBe(200)

    const excluded = await login(CONCERTADO, await account(link.guardian))
    const real = await excluded.send('GET', `students/${student}`)
    const missing = await excluded.send('GET', 'students/01ARZ3NDEKTSV4RRFFQ69G5FAV')
    const comparable = async (response: typeof real): Promise<unknown> => {
      const body = (await response.json()) as any

      return { status: response.status(), type: body.type, title: body.title, detail: body.detail }
    }

    expect(real.status()).toBe(404)
    expect(await comparable(real)).toEqual(await comparable(missing))
    expect((await excluded.json('GET', 'students', 200)).data).toHaveLength(0)
  })

  test('CA-SEED-017: hay alumnos en los tres estados de consentimiento en los dos niveles', async () => {
    for (const level of ['web', 'redes_sociales']) {
      for (const state of ['autorizo', 'no_autorizo', 'pendiente']) {
        const body = await adminA.json(
          'GET',
          `image-consents?level=${level}&state=${state}&per_page=1`,
          200,
        )
        expect(body.meta.total, `${level}.${state}`).toBeGreaterThan(0)
      }
    }
  })

  test('CA-SEED-049: ningún grupo 0-3 supera su ratio y matricular en uno lleno da 409', async () => {
    const year = await activeYear(adminA)
    const rules = new Map(
      (await all(adminA, `infant-ratio-rules?academic_year=${year}`)).map((r) => [
        r.age_band,
        r.max_students_per_group,
      ]),
    )
    expect(rules.size).toBeGreaterThan(0)
    let full: any = null

    for (const infant of await all(adminA, `infant-groups?academic_year=${year}`)) {
      const active = await all(
        adminA,
        `enrollments?academic_year=${year}&group=${infant.group.public_id}&status=activa`,
      )
      expect(active.length).toBeLessThanOrEqual(rules.get(infant.age_band))

      if (active.length === rules.get(infant.age_band)) {
        full = active[0]
      }
    }

    expect(full, 'ningún grupo 0-3 lleno').not.toBeNull()

    const student = await adminA.json(
      'POST',
      'students',
      201,
      {
        given_name: 'Ana',
        family_name_1: 'Arias',
        birth_date: full.enrolled_on.replace(/^\d{4}/, (y: string) => String(Number(y) - 1)),
        document_type: 'pasaporte',
        document_number: `DEMOZ${String(Date.now()).slice(-5)}`,
      },
      { 'Idempotency-Key': '01ARZ3NDEKTSV4RRFFQ69G5FAV' },
    )
    const response = await adminA.send('POST', 'enrollments', {
      student: student.public_id,
      academic_year: full.academic_year.public_id,
      course: full.course.public_id,
      group: full.group.public_id,
      enrolled_on: full.enrolled_on,
    })

    expect(response.status(), await response.text()).toBe(409)
    expect(await response.text()).toContain('inf.conflict.ratio_exceeded')
  })

  test('CA-SEED-050: un docente ve el resumen de asistencia de sus clases y no el de un grupo ajeno', async () => {
    const years = await all(adminA, 'academic-years')
    const year = years.find((y) => y.status === 'activo')
    const range = `from=${year.starts_on}&to=${year.ends_on}`
    const assignments = await all(adminA, `teaching-assignments?academic_year=${year.public_id}`)
    const summaryOf = (session: RealSession, group: string): Promise<any> =>
      session.json('GET', `attendance-summary?group=${group}&${range}`, 200)

    // El primer grupo que pasa lista por sesión y, en él, el primer docente con pases en sus clases.
    let group = ''
    let total: any = null

    for (const candidate of new Set<string>(assignments.map((a) => a.group))) {
      total = await summaryOf(adminA, candidate)

      if (total.totals.session.rolls > 0) {
        group = candidate
        break
      }
    }

    expect(group, 'ningún grupo con pases de sesión').not.toBe('')
    expect(marksIn(total)).toBeGreaterThan(0)

    let teacher: RealSession | null = null
    let own: any = null
    let teacherId = ''

    for (const id of new Set<string>(
      assignments.filter((a) => a.group === group).map((a) => a.teacher.public_id),
    )) {
      const session = await login(CONCERTADO, await accountOf(adminA, id))
      const summary = await summaryOf(session, group)

      if (summary.totals.session.rolls > 0 && marksIn(summary) > 0) {
        teacher = session
        own = summary
        teacherId = id
        break
      }
    }

    expect(teacher, 'ningún docente del grupo ve pases con marcas').not.toBeNull()
    // Ámbito `clase`: solo sus sesiones, nunca el pase diario ni las de otras materias.
    expect(own.totals.daily.rolls).toBe(0)
    expect(own.totals.session.rolls).toBeLessThan(total.totals.session.rolls)

    const reached = new Set(
      assignments.filter((a) => a.teacher.public_id === teacherId).map((a) => a.group),
    )
    const foreign = assignments.find((a) => !reached.has(a.group))
    expect(foreign, 'el docente alcanza todos los grupos').toBeDefined()
    expect(
      (await teacher!.send('GET', `attendance-summary?group=${foreign.group}&${range}`)).status(),
    ).toBe(404)
  })

  test('CA-SEED-052: la rejilla de un docente trae notas de la primera evaluación y la de un grupo ajeno se deniega', async () => {
    const year = await activeYear(adminA)
    const assignments = await all(adminA, `teaching-assignments?academic_year=${year}`)
    const mine = assignments[0]
    const reached = new Set(
      assignments.filter((a) => a.teacher.public_id === mine.teacher.public_id).map((a) => a.group),
    )
    const foreign = assignments.find((a) => !reached.has(a.group))
    expect(foreign, 'el docente alcanza todos los grupos').toBeDefined()

    const evaluations = await all(adminA, `group-evaluations?academic_year=${year}`)
    const evaluationOf = (group: string): string =>
      evaluations.find((e) => e.group === group).public_id
    const teacher = await login(CONCERTADO, await accountOf(adminA, mine.teacher.public_id))

    const grid = await teacher.json(
      'GET',
      `group-evaluations/${evaluationOf(mine.group)}/grades?subject=${mine.subject}`,
      200,
    )
    const cells = grid.data.enrollments.flatMap((row: any) => row.grades)
    expect(cells.length).toBeGreaterThan(0)
    expect(
      cells.filter((cell: any) => (cell.value ?? cell.scale_value ?? null) !== null).length,
    ).toBeGreaterThan(0)

    const denied = await teacher.send(
      'GET',
      `group-evaluations/${evaluationOf(foreign.group)}/grades`,
    )
    expect(denied.status(), await denied.text()).toBe(404)
  })

  test('REQ-SEED (REQ-CALIF 1.16-b): hay evaluaciones abiertas, cerradas y publicadas', async () => {
    const year = await activeYear(adminA)
    const evaluations = await all(adminA, `group-evaluations?academic_year=${year}`)

    expect(evaluations.filter((e) => e.status === 'abierta').length).toBe(1)
    expect(
      evaluations.filter((e) => e.status === 'cerrada' && e.published_at === null).length,
    ).toBe(1)
    expect(evaluations.filter((e) => e.published_at !== null).length).toBe(evaluations.length - 2)
  })

  test('REQ-SEED (REQ-INF 1.18-a2): autorización del 0-3 y una excepción de ratio anulada', async () => {
    const year = await activeYear(adminA)

    expect((await all(adminA, 'infant-cycle-authorizations')).map((a) => a.reference)).toEqual([
      'DEMO-AUT-0-3',
    ])
    expect(
      (await all(adminA, `infant-ratio-exceptions?academic_year=${year}`)).map((e) => e.state),
    ).toEqual(['anulada'])
  })

  test('REQ-SEED puerta: conserjería ve las salidas generadas y un docente no', async () => {
    const movements = await conserjeA.json('GET', 'student-movements?limit=50', 200)
    expect(movements.data.length).toBeGreaterThan(0)

    for (const movement of movements.data) {
      expect(movement.direction).toBe('salida')
      expect(movement.picked_up_by).not.toBeNull()
    }

    const teacher = await login(CONCERTADO, 'docente1')
    expect((await teacher.send('GET', 'student-movements')).status()).toBe(403)
  })

  test('CA-INF-109 (REQ-INF-003): un docente del 0-3 ve un día con partes y una familia, los publicados de su hijo', async () => {
    test.setTimeout(180_000)
    const year = await activeYear(adminA)
    const groups = (await all(adminA, `infant-groups?academic_year=${year}`)).map(
      (row) => row.group.public_id as string,
    )
    const logs: any[] = []

    for (const candidate of groups) {
      // Histórico por cursor: una sola página basta (`all` pagina por número).
      const found = (
        await adminA.json(
          'GET',
          `infant-daily-logs?group=${candidate}&status=publicado&limit=60`,
          200,
        )
      ).data as any[]
      logs.push(...found)
    }

    expect(logs.length, 'ningún grupo 0-3 con partes publicados').toBeGreaterThan(0)
    const group = logs[0].group.public_id as string

    const tutor = (await all(adminA, `groups/${group}/tutors`))[0]
    const teacher = await login(CONCERTADO, await accountOf(adminA, tutor.public_id))
    const day = (
      await teacher.json(
        'GET',
        `infant-daily-logs/day?group=${group}&date=${logs[0].log_date}`,
        200,
      )
    ).data as any[]
    expect(day.filter((row) => row.daily_log !== null).length).toBeGreaterThan(0)

    // Alguna familia con cuenta activa de un alumno del 0-3.
    let parent: RealSession | null = null
    let student = ''

    for (const log of logs) {
      const person = (await adminA.json('GET', `students/${log.student.public_id}`, 200)).person
        .public_id as string

      for (const link of await all(
        adminA,
        `guardian-links?student_person=${person}&status=activo`,
      )) {
        const user = (await adminA.json('GET', `guardians/${link.guardian}`, 200)).user
        const account = await adminA.json('GET', `users/${user}`, 200)

        if (account.status === 'activo') {
          parent = await login(CONCERTADO, (account.email as string).split('.')[0] as string)
          student = log.student.public_id as string
          break
        }
      }

      if (parent !== null) {
        break
      }
    }

    expect(parent, 'ninguna familia activa en el 0-3').not.toBeNull()

    const mine = (await parent!.json('GET', `infant-daily-logs?student=${student}`, 200))
      .data as any[]
    expect(mine.length).toBeGreaterThan(0)
    expect(mine.every((log) => log.status === 'publicado')).toBe(true)
  })

  test('CA-INF-133 (REQ-INF-004): un docente del 0-3 ve planes de su grupo y una familia, el publicado de su hijo', async () => {
    test.setTimeout(180_000)
    const year = await activeYear(adminA)
    const published = await all(
      adminA,
      `infant-adaptation-plans?academic_year=${year}&status=publicado`,
    )
    expect(published.length, 'ningún plan de adaptación publicado').toBeGreaterThan(0)

    const group = published[0].group.public_id as string
    const tutor = (await all(adminA, `groups/${group}/tutors`))[0]
    const teacher = await login(CONCERTADO, await accountOf(adminA, tutor.public_id))
    const mineOfGroup = await all(
      teacher,
      `infant-adaptation-plans?academic_year=${year}&group=${group}`,
    )
    expect(mineOfGroup.length).toBeGreaterThan(0)

    // Alguna familia con cuenta activa de un alumno con plan publicado.
    let parent: RealSession | null = null
    let student = ''
    let plan = ''

    for (const row of published) {
      const person = (await adminA.json('GET', `students/${row.student.public_id}`, 200)).person
        .public_id as string

      for (const link of await all(
        adminA,
        `guardian-links?student_person=${person}&status=activo`,
      )) {
        const user = (await adminA.json('GET', `guardians/${link.guardian}`, 200)).user
        const account = await adminA.json('GET', `users/${user}`, 200)

        if (account.status === 'activo') {
          parent = await login(CONCERTADO, (account.email as string).split('.')[0] as string)
          student = row.student.public_id as string
          plan = row.public_id as string
          break
        }
      }

      if (parent !== null) {
        break
      }
    }

    expect(parent, 'ninguna familia activa con plan publicado').not.toBeNull()

    const own = await all(
      parent!,
      `infant-adaptation-plans?academic_year=${year}&student=${student}`,
    )
    expect(own.map((row) => row.public_id)).toEqual([plan])

    const detail = await parent!.json('GET', `infant-adaptation-plans/${plan}`, 200)
    expect(detail.status).toBe('publicado')
    expect(detail.days.some((day: any) => day.evolution !== null)).toBe(true)
  })

  test('CA-INF-123 (REQ-INF-002): un docente del 0-3 ve informes de su grupo y una familia, el publicado de su hijo', async () => {
    test.setTimeout(180_000)
    const year = await activeYear(adminA)
    const published = await all(
      adminA,
      `infant-development-reports?academic_year=${year}&status=publicado`,
    )
    expect(published.length, 'ningún informe de desarrollo publicado').toBeGreaterThan(0)

    const group = published[0].group.public_id as string
    const tutor = (await all(adminA, `groups/${group}/tutors`))[0]
    const teacher = await login(CONCERTADO, await accountOf(adminA, tutor.public_id))
    const mineOfGroup = await all(
      teacher,
      `infant-development-reports?academic_year=${year}&group=${group}`,
    )
    expect(mineOfGroup.length).toBeGreaterThan(0)

    // Alguna familia con cuenta activa de un alumno con informe publicado.
    let parent: RealSession | null = null
    let student = ''
    let report = ''

    for (const row of published) {
      const person = (await adminA.json('GET', `students/${row.student.public_id}`, 200)).person
        .public_id as string

      for (const link of await all(
        adminA,
        `guardian-links?student_person=${person}&status=activo`,
      )) {
        const user = (await adminA.json('GET', `guardians/${link.guardian}`, 200)).user
        const account = await adminA.json('GET', `users/${user}`, 200)

        if (account.status === 'activo') {
          parent = await login(CONCERTADO, (account.email as string).split('.')[0] as string)
          student = row.student.public_id as string
          report = row.public_id as string
          break
        }
      }

      if (parent !== null) {
        break
      }
    }

    expect(parent, 'ninguna familia activa con informe publicado').not.toBeNull()

    const own = await all(
      parent!,
      `infant-development-reports?academic_year=${year}&student=${student}`,
    )
    expect(own.map((row) => row.public_id)).toEqual([report])

    const detail = await parent!.json('GET', `infant-development-reports/${report}`, 200)
    expect(detail.status).toBe('publicado')
    expect(detail.areas.every((area: any) => area.observation !== null)).toBe(true)
    expect(detail.areas[0].ratings[0].scale_value.label).toBeTruthy()
  })

  test('CA-SEED-045, -046: purgar un centro exige confirmarlo y no toca a los demás', async ({
    request,
  }) => {
    test.setTimeout(180_000)
    const PRIVADO = 'demo-privado'
    const purge = (...args: string[]): string =>
      execFileSync('bash', ['../../infra/tools/demo-purge.sh', ...args], {
        encoding: 'utf8',
        stdio: 'pipe',
      })
    const before = (await users(adminA)).total

    expect(() => purge(PRIVADO, '--confirm', PUBLICO)).toThrow()
    const privado = await login(PRIVADO, 'admin')
    expect((await users(privado)).total).toBeGreaterThan(0)

    expect(purge(PRIVADO, '--confirm', PRIVADO)).toContain(PRIVADO)

    // Sin cookies: con la sesión anterior la API responde 500 en un host que ya no existe (#1075).
    const gone = await request.get('http://127.0.0.1:8000/api/v1/tenant/branding', {
      headers: { Host: `${PRIVADO}.plataforma.test:8000`, Accept: 'application/json' },
    })
    expect(gone.status(), await gone.text()).toBe(404)
    expect((await users(adminA)).total).toBe(before)
    expect((await users(adminB)).total).toBeGreaterThan(0)
  })
})
