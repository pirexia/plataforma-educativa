/* eslint-disable @typescript-eslint/no-explicit-any -- cuerpos JSON de la API real, sin tipar a propósito: el test comprueba el contrato, no lo importa. */
import { test, expect, request as playwrightRequest } from '@playwright/test'
import { RealSession, skipUnlessLocalTarget } from './fixtures/realSession'
import { ensureActiveYear, tag, ulid, type YearInfo } from './fixtures/alumReal'

/**
 * `REQ-INF-003` (1.18-b, `docs/modulos/REQ-INF/funcional.md §13.3.4`): parte diario de Infantil por HTTP real (cookie de sesión
 * y CSRF). `CA-INF-096` (masivo con excluidos), `-097` (borrador y publicado para la familia), `-098` (docente de otro grupo),
 * `-099` (reintentos), `-104` (permisos), `-105` (aislamiento), `-106` (lectura auditada), `-107` (vetos y baja del parte) y
 * `-108` (categoría `salud` y revocación). La simultaneidad y el cupo los cubre Pest.
 *
 * Datos sintéticos (`REQ-SEED-005`): cada test monta su estructura. El centro tiene un solo tutor legal; cada test vincula a
 * su propio alumno. Solo con `E2E_REAL_API=1`: `npm run test:e2e:real:inf`.
 */
test.describe('CA-INF-096..109 (REQ-INF-003): parte diario por HTTP real', () => {
  test.skip(
    process.env.E2E_REAL_API !== '1',
    'Necesita la API real y dos centros de prueba: ejecútalo con `npm run test:e2e:real:inf` (apps/web/scripts/e2e-real-inf.sh).',
  )
  skipUnlessLocalTarget()

  const env = (name: string): string => process.env[`E2E_${name}`] ?? ''

  let admin: RealSession
  let secretaria: RealSession
  let direccion: RealSession
  let teacher: RealSession
  let other: RealSession
  let family: RealSession
  let adminB: RealSession
  let year: YearInfo
  let guardian: { guardian: string; unit: string }
  // Hoy en la zona horaria del centro: nunca futura y dentro del curso activo.
  const today = (): string => new Date().toLocaleDateString('en-CA', { timeZone: 'Europe/Madrid' })

  test.beforeAll(async () => {
    test.setTimeout(240_000)

    if (process.env.E2E_REAL_API !== '1') {
      return
    }

    const slug = env('A_SLUG')

    admin = await RealSession.login(slug, env('A_ADMIN_EMAIL'), env('A_ADMIN_PASSWORD'))
    secretaria = await RealSession.login(slug, env('A_SECRETARIA_EMAIL'), env('A_STAFF_PASSWORD'))
    direccion = await RealSession.login(slug, env('A_DIRECCION_EMAIL'), env('A_STAFF_PASSWORD'))
    teacher = await RealSession.login(slug, env('A_DOCENTE_EMAIL'), env('A_STAFF_PASSWORD'))
    other = await RealSession.login(slug, env('A_DOCENTE2_EMAIL'), env('A_STAFF_PASSWORD'))
    family = await RealSession.login(slug, env('A_TUTOR_EMAIL'), env('A_STAFF_PASSWORD'))
    adminB = await RealSession.login(env('B_SLUG'), env('B_ADMIN_EMAIL'), env('B_ADMIN_PASSWORD'))
    year = await ensureActiveYear(admin)

    const found = (await admin.json('GET', `guardians?user=${env('A_TUTOR_USER')}`, 200))
      .data as any[]

    if (found.length > 0) {
      guardian = { guardian: found[0].public_id, unit: found[0].family_unit }
    } else {
      const unit = (await admin.json('POST', 'family-units', 201, {})).public_id as string
      const created = await admin.json('POST', 'guardians', 201, {
        user: env('A_TUTOR_USER'),
        family_unit: unit,
      })

      guardian = { guardian: created.public_id as string, unit }
    }
  })

  test.afterAll(async () => {
    for (const session of [admin, secretaria, direccion, teacher, other, family, adminB]) {
      await session?.dispose()
    }
  })

  const post = async (
    session: RealSession,
    path: string,
    data: Record<string, unknown>,
  ): Promise<string> => (await session.json('POST', path, 201, data)).public_id as string

  /** Alumno de menos de dos años matriculado en el grupo desde el inicio del curso. */
  const child = async (courseId: string, groupId: string, label: string) => {
    const student = await admin.json(
      'POST',
      'students',
      201,
      { given_name: 'Peque', family_name_1: `Ficticio${label}`, birth_date: '2025-03-01' },
      { 'Idempotency-Key': ulid() },
    )
    const enrollment = await post(secretaria, 'enrollments', {
      student: student.public_id,
      academic_year: year.id,
      course: courseId,
      group: groupId,
      enrolled_on: year.startsOn,
    })

    return {
      student: student.public_id as string,
      person: student.person.public_id as string,
      enrollment,
      family: `Ficticio${label}`,
    }
  }

  /** Etapa 0-3, grupo del docente con `children` alumnos y un grupo del segundo docente con uno. */
  const world = async (label: string, children = 1) => {
    const levelId = await post(admin, 'education-levels', {
      academic_year: year.id,
      code: `I${label}`,
      name_translations: { 'es-ES': `Etapa ficticia ${label}` },
      stage: 'infantil',
      regime: 'privado',
    })
    const courseId = await post(admin, 'courses', {
      education_level: levelId,
      code: `CI${label}`,
      name_translations: { 'es-ES': `Curso ficticio ${label}` },
    })
    const group = (code: string) =>
      post(admin, 'groups', { course: courseId, code, name: `Grupo ficticio ${code}` })
    const mine = await group(`A${label}`)
    const theirs = await group(`B${label}`)

    await post(direccion, 'infant-cycle-levels', {
      academic_year: year.id,
      education_level: levelId,
      age_cutoff_date: year.startsOn,
    })

    const band = await post(direccion, 'infant-groups', { group: mine, age_band: '0-1' })
    await post(direccion, 'infant-groups', { group: theirs, age_band: '0-1' })
    await admin.json('PUT', `groups/${mine}/tutors`, 200, { tutors: [env('A_DOCENTE_USER')] })
    await admin.json('PUT', `groups/${theirs}/tutors`, 200, { tutors: [env('A_DOCENTE2_USER')] })

    const kids = []

    for (let i = 0; i < children; i++) {
      kids.push(await child(courseId, mine, `${label}n${i}`))
    }

    return { courseId, mine, theirs, band, kids }
  }

  type Child = Awaited<ReturnType<typeof child>>

  /** El tutor legal del centro, tutor de ese alumno. */
  const link = async (kid: Child): Promise<string> => {
    await admin.json('POST', `family-units/${guardian.unit}/students`, 201, {
      student_person: kid.person,
    })

    return post(admin, 'guardian-links', {
      guardian: guardian.guardian,
      student_person: kid.person,
      relationship: 'madre',
      is_legal_guardian: true,
    })
  }

  const meal = (kid: Child, extra: Record<string, unknown> = {}) => ({
    enrollment: kid.enrollment,
    date: today(),
    kind: 'comida',
    meal_service: 'comida',
    meal_amount: 'mitad',
    ...extra,
  })

  const day = async (session: RealSession, group: string): Promise<any[]> =>
    (await session.json('GET', `infant-daily-logs/day?group=${group}&date=${today()}`, 200))
      .data as any[]

  const entriesOfDay = async (group: string): Promise<number> =>
    (await day(teacher, group)).reduce((sum, row) => sum + (row.daily_log?.entries.length ?? 0), 0)

  const status = async (
    session: RealSession,
    method: string,
    path: string,
    data?: unknown,
    headers: Record<string, string> = {},
  ): Promise<number> => (await session.send(method, path, data, headers)).status()

  const history = async (session: RealSession, student: string): Promise<any[]> =>
    (await session.json('GET', `infant-daily-logs?student=${student}`, 200)).data as any[]

  const annotate = async (kid: Child, extra: Record<string, unknown> = {}) =>
    teacher.json('POST', 'infant-daily-log-entries', 201, meal(kid, extra))

  test('CA-INF-096 (CA-INF-020, -025): el masivo salta al excluido; con un valor inválido no escribe nada', async () => {
    test.setTimeout(180_000)
    const s = await world(`${tag()}a`, 3)
    const bulk = (entries: unknown[], excluded: string[]) =>
      teacher.send(
        'POST',
        'infant-daily-logs/bulk-entries',
        { group: s.mine, date: today(), entries, excluded_enrollments: excluded },
        { 'Idempotency-Key': ulid() },
      )
    const food = { kind: 'comida', meal_service: 'comida', meal_amount: 'todo' }

    const done = await bulk([food], [s.kids[2]!.enrollment])

    expect(done.status(), await done.text()).toBe(201)

    const rows = await day(teacher, s.mine)
    const of = (kid: Child) => rows.find((row) => row.enrollment.public_id === kid.enrollment)

    expect(rows).toHaveLength(3)
    expect(of(s.kids[0]!).daily_log.entries).toHaveLength(1)
    expect(of(s.kids[1]!).daily_log.entries).toHaveLength(1)
    expect(of(s.kids[2]!).daily_log).toBeNull()

    const invalid = await bulk([food, { ...food, meal_amount: 'muchisimo' }], [])

    expect(invalid.status(), await invalid.text()).toBe(422)
    expect(await entriesOfDay(s.mine)).toBe(2)
  })

  test('CA-INF-097 (CA-INF-022, -023, -028): borrador invisible para la familia; publicado, visible, también lo anotado después', async () => {
    test.setTimeout(180_000)
    const s = await world(`${tag()}b`)
    const kid = s.kids[0]!
    await link(kid)
    const log = (await annotate(kid)).daily_log.public_id as string

    expect(await status(family, 'GET', `infant-daily-logs/${log}`)).toBe(404)
    expect(await history(family, kid.student)).toEqual([])

    await teacher.json('POST', `infant-daily-logs/${log}/publication`, 200, {})

    const seen = await family.json('GET', `infant-daily-logs/${log}`, 200)

    expect(seen.entries).toHaveLength(1)
    expect(seen.entries[0]).not.toHaveProperty('client_ref')
    expect((await history(family, kid.student)).map((row) => row.public_id)).toEqual([log])

    await annotate(kid, {
      kind: 'hito',
      detail: 'Hito ficticio',
      meal_service: null,
      meal_amount: null,
    })

    expect((await family.json('GET', `infant-daily-logs/${log}`, 200)).entries).toHaveLength(2)
  })

  test('CA-INF-098 (CA-INF-021): el docente de otro grupo recibe 404 en el día, el detalle y toda escritura', async () => {
    test.setTimeout(180_000)
    const s = await world(`${tag()}c`)
    const kid = s.kids[0]!
    const log = (await annotate(kid)).daily_log.public_id as string

    expect(
      await status(other, 'GET', `infant-daily-logs/day?group=${s.mine}&date=${today()}`),
    ).toBe(404)
    expect(await status(other, 'GET', `infant-daily-logs/${log}`)).toBe(404)
    expect(await status(other, 'POST', 'infant-daily-log-entries', meal(kid))).toBe(404)
    expect(await status(other, 'POST', `infant-daily-logs/${log}/publication`, {})).toBe(404)
    expect(
      await status(
        other,
        'POST',
        'infant-daily-logs/bulk-entries',
        { group: s.mine, date: today(), entries: [{ kind: 'higiene', hygiene_kind: 'panal' }] },
        { 'Idempotency-Key': ulid() },
      ),
    ).toBe(404)
    expect(await entriesOfDay(s.mine)).toBe(1)
  })

  test('CA-INF-099 (CA-INF-026): reenviar con client_ref o Idempotency-Key no duplica; con otro cuerpo, 409', async () => {
    test.setTimeout(180_000)
    const s = await world(`${tag()}d`)
    const kid = s.kids[0]!
    const body = meal(kid, { client_ref: ulid() })
    const first = await teacher.json('POST', 'infant-daily-log-entries', 201, body)
    const again = await teacher.json('POST', 'infant-daily-log-entries', 200, body)

    expect(again.public_id).toBe(first.public_id)
    expect(
      await status(teacher, 'POST', 'infant-daily-log-entries', { ...body, meal_amount: 'todo' }),
    ).toBe(409)

    const key = { 'Idempotency-Key': ulid() }
    const bulk = {
      group: s.mine,
      date: today(),
      entries: [{ kind: 'higiene', hygiene_kind: 'panal' }],
    }
    const done = await teacher.json('POST', 'infant-daily-logs/bulk-entries', 201, bulk, key)
    const replay = await teacher.json('POST', 'infant-daily-logs/bulk-entries', 201, bulk, key)

    expect(replay).toEqual(done)
    expect(
      await status(
        teacher,
        'POST',
        'infant-daily-logs/bulk-entries',
        { ...bulk, entries: [{ kind: 'higiene', hygiene_kind: 'deposicion' }] },
        key,
      ),
    ).toBe(409)
    expect(await entriesOfDay(s.mine)).toBe(2)
  })

  test('CA-INF-104 (INV-002): la familia no escribe, dirección lee y no anota, secretaría no lee y sin sesión 401', async () => {
    test.setTimeout(180_000)
    const s = await world(`${tag()}e`)
    const kid = s.kids[0]!
    await link(kid)
    const entry = await annotate(kid)
    const log = entry.daily_log.public_id as string
    const writes: Array<[string, string, unknown]> = [
      ['POST', 'infant-daily-logs', { enrollment: kid.enrollment, date: today() }],
      ['POST', 'infant-daily-log-entries', meal(kid)],
      ['PATCH', `infant-daily-logs/${log}`, { mood: 'triste' }],
      ['PATCH', `infant-daily-log-entries/${entry.public_id}`, { meal_amount: 'todo' }],
      ['POST', `infant-daily-logs/${log}/publication`, {}],
      ['POST', 'infant-daily-logs/group-publication', { group: s.mine, date: today() }],
      ['DELETE', `infant-daily-logs/${log}`, undefined],
    ]

    for (const [method, path, data] of writes) {
      expect(await status(family, method, path, data), `familia ${method} ${path}`).toBe(403)
    }

    await direccion.json('GET', `infant-daily-logs/${log}`, 200)
    expect(await status(direccion, 'POST', 'infant-daily-log-entries', meal(kid))).toBe(403)
    expect(await status(secretaria, 'GET', `infant-daily-logs/${log}`)).toBe(403)
    expect(
      await status(secretaria, 'GET', `infant-daily-logs/day?group=${s.mine}&date=${today()}`),
    ).toBe(403)

    const anonymous = await playwrightRequest.newContext({
      extraHTTPHeaders: {
        Host: `${env('A_SLUG')}.${process.env.E2E_BASE_DOMAIN ?? 'plataforma.test'}:8000`,
        Accept: 'application/json',
      },
    })
    const api = process.env.E2E_API_URL ?? 'http://127.0.0.1:8000/api/v1'

    expect((await anonymous.get(`${api}/infant-daily-logs/${log}`)).status()).toBe(401)
    await anonymous.dispose()
  })

  test('CA-INF-105 (INV-001): el centro B no lee, cambia, publica ni borra un parte de A', async () => {
    test.setTimeout(180_000)
    const s = await world(`${tag()}f`)
    const log = (await annotate(s.kids[0]!)).daily_log.public_id as string

    expect(await status(adminB, 'GET', `infant-daily-logs/${log}`)).toBe(404)
    expect(await status(adminB, 'PATCH', `infant-daily-logs/${log}`, { mood: 'triste' })).toBe(404)
    expect(await status(adminB, 'POST', `infant-daily-logs/${log}/publication`, {})).toBe(404)
    expect(await status(adminB, 'DELETE', `infant-daily-logs/${log}`)).toBe(404)

    const own = await teacher.json('GET', `infant-daily-logs/${log}`, 200)

    expect(own).toMatchObject({ status: 'borrador', mood: null })
  })

  test('CA-INF-106 (CA-INF-029): la lectura del día y la de la familia dejan fila read sin nombres ni textos', async () => {
    test.setTimeout(180_000)
    const s = await world(`${tag()}g`)
    const kid = s.kids[0]!
    await link(kid)
    const log = (await annotate(kid, { detail: 'Detalle ficticio irrepetible' })).daily_log
      .public_id as string

    await teacher.json('POST', `infant-daily-logs/${log}/publication`, 200, {})
    await day(teacher, s.mine)
    await family.json('GET', `infant-daily-logs/${log}`, 200)

    const rows = async (type: string): Promise<any[]> =>
      (await admin.json('GET', `audit-logs?auditable_type=${type}&event=read&limit=200`, 200))
        .data as any[]
    const groupRead = (await rows('infant_group')).find((row) => row.auditable_public_id === s.band)
    const logRead = (await rows('infant_daily_log')).find((row) => row.auditable_public_id === log)

    expect(groupRead, 'fila read del día').toBeDefined()
    expect(logRead, 'fila read de la familia').toBeDefined()

    const text = JSON.stringify([groupRead, logRead])

    // La consulta de auditoría no expone el `context` (finalidad): se comprueba la fila, su actor y que no lleva datos.
    expect(groupRead).toMatchObject({ event: 'read', changes: null })
    expect(logRead).toMatchObject({ event: 'read', changes: null })
    expect(text).not.toContain('irrepetible')
    expect(text).not.toContain(kid.family)
  })

  test('CA-INF-107 (CA-INF-031, -032): con partes no se anula ni cambia el tramo; eliminado el parte, sí', async () => {
    test.setTimeout(180_000)
    const s = await world(`${tag()}h`)
    const kid = s.kids[0]!
    await link(kid)
    const log = (await annotate(kid)).daily_log.public_id as string

    await teacher.json('POST', `infant-daily-logs/${log}/publication`, 200, {})
    await family.json('GET', `infant-daily-logs/${log}`, 200)

    expect(await status(admin, 'DELETE', `enrollments/${kid.enrollment}`)).toBe(409)
    expect(await status(direccion, 'PATCH', `infant-groups/${s.band}`, { age_band: '1-2' })).toBe(
      409,
    )

    await admin.json('DELETE', `infant-daily-logs/${log}`, 204)

    expect(await status(family, 'GET', `infant-daily-logs/${log}`)).toBe(404)
    await admin.json('DELETE', `enrollments/${kid.enrollment}`, 204)
  })

  test('CA-INF-108 (CA-INF-023, RN-INF-71): restringida la categoría salud o revocado el vínculo, la familia recibe 404', async () => {
    test.setTimeout(180_000)
    const s = await world(`${tag()}i`)
    const kid = s.kids[0]!
    const guardianLink = await link(kid)
    const log = (await annotate(kid)).daily_log.public_id as string

    await teacher.json('POST', `infant-daily-logs/${log}/publication`, 200, {})
    await family.json('GET', `infant-daily-logs/${log}`, 200)

    await admin.json('PATCH', `guardian-links/${guardianLink}`, 200, {
      restricted_categories: ['salud'],
    })
    expect(await status(family, 'GET', `infant-daily-logs/${log}`)).toBe(404)
    expect(await history(family, kid.student)).toEqual([])

    await admin.json('PATCH', `guardian-links/${guardianLink}`, 200, { restricted_categories: [] })
    await family.json('GET', `infant-daily-logs/${log}`, 200)

    await admin.json('POST', `guardian-links/${guardianLink}/revocation`, 200, {
      reason: 'resolucion_judicial',
    })
    expect(await status(family, 'GET', `infant-daily-logs/${log}`)).toBe(404)
  })
})
