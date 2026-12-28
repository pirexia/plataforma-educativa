/* eslint-disable @typescript-eslint/no-explicit-any -- cuerpos JSON de la API real, sin tipar a propósito: el test comprueba el contrato, no lo importa. */
import { test, expect, request as playwrightRequest } from '@playwright/test'
import { RealSession, skipUnlessLocalTarget } from './fixtures/realSession'
import { ensureActiveYear, tag, ulid, type YearInfo } from './fixtures/alumReal'

/**
 * `REQ-INF-004` (1.18-d, `docs/modulos/REQ-INF/funcional.md §13.5.4`): plan de adaptación por HTTP real (cookie de sesión y
 * CSRF). `CA-INF-124` (borrador y publicado para la familia), `-125` (docente de otro grupo), `-126` (validaciones), `-127`
 * (permisos), `-128` (aislamiento), `-129` (lectura auditada), `-130` (vetos y baja), `-131` (categoría `salud` y revocación) y
 * `-132` (matrícula futura y día evaluado). La simultaneidad y el cupo los cubre Pest.
 *
 * Datos sintéticos (`REQ-SEED-005`): cada test monta su estructura y usa su propio alumno. Solo con `E2E_REAL_API=1`:
 * `npm run test:e2e:real:inf`.
 */
test.describe('CA-INF-124..132 (REQ-INF-004): plan de adaptación por HTTP real', () => {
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
  // Fechas civiles en la zona horaria del centro, desplazadas `offset` días desde hoy; dentro del curso activo.
  const date = (offset = 0): string =>
    new Date(Date.now() + offset * 86_400_000).toLocaleDateString('en-CA', {
      timeZone: 'Europe/Madrid',
    })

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
  const child = async (
    courseId: string,
    groupId: string,
    label: string,
    enrolledOn = year.startsOn,
  ) => {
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
      enrolled_on: enrolledOn,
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

  const status = async (
    session: RealSession,
    method: string,
    path: string,
    data?: unknown,
  ): Promise<number> => (await session.send(method, path, data)).status()

  const day = (offset: number, entry = '09:00', exit = '11:00') => ({
    date: date(offset),
    planned_entry: entry,
    planned_exit: exit,
  })

  const body = (kid: Child, days = [day(0), day(1)]) => ({
    enrollment: kid.enrollment,
    notes: 'Nota ficticia irrepetible',
    days,
  })

  const createPlan = async (kid: Child, days?: ReturnType<typeof day>[]): Promise<any> =>
    teacher.json('POST', 'infant-adaptation-plans', 201, body(kid, days))

  const publish = (plan: any) =>
    teacher.json('POST', `infant-adaptation-plans/${plan.public_id}/publication`, 200, {})

  const list = async (session: RealSession, query = ''): Promise<any> =>
    session.json('GET', `infant-adaptation-plans?academic_year=${year.id}${query}`, 200)

  const errorCodes = async (session: RealSession, data: unknown): Promise<string[]> => {
    const response = await session.send('POST', 'infant-adaptation-plans', data)

    expect(response.status(), await response.text()).toBe(422)

    return Object.values(((await response.json()) as any).errors).flatMap((field: any) =>
      field.map((error: any) => error.code),
    )
  }

  test('CA-INF-124 (CA-INF-061): borrador invisible para la familia; publicado, visible, con la evolución anotada después', async () => {
    test.setTimeout(180_000)
    const s = await world(`${tag()}a`)
    const kid = s.kids[0]!
    await link(kid)
    const plan = await createPlan(kid)

    expect(await status(family, 'GET', `infant-adaptation-plans/${plan.public_id}`)).toBe(404)
    expect(await list(family, `&student=${kid.student}`)).toMatchObject({
      data: [],
      meta: { total: 0 },
    })

    await publish(plan)
    await family.json('GET', `infant-adaptation-plans/${plan.public_id}`, 200)
    await teacher.json('PATCH', `infant-adaptation-plan-days/${plan.days[0].public_id}`, 200, {
      evolution: 'Evolución ficticia',
    })

    const seen = await family.json('GET', `infant-adaptation-plans/${plan.public_id}`, 200)

    expect(seen.days[0].evolution).toBe('Evolución ficticia')
    expect((await list(family, `&student=${kid.student}`)).meta.total).toBe(1)
  })

  test('CA-INF-125 (CA-INF-063): el docente de otro grupo no lo ve en el listado y recibe 404 al leer y en toda escritura', async () => {
    test.setTimeout(180_000)
    const s = await world(`${tag()}b`)
    const kid = s.kids[0]!
    const plan = await createPlan(kid)
    const second = await child(s.courseId, s.mine, `${tag()}s`)

    expect((await list(other)).data.map((row: any) => row.public_id)).not.toContain(plan.public_id)
    expect(await status(other, 'GET', `infant-adaptation-plans/${plan.public_id}`)).toBe(404)
    expect(await status(other, 'POST', 'infant-adaptation-plans', body(second))).toBe(404)
    expect(
      await status(other, 'PATCH', `infant-adaptation-plans/${plan.public_id}`, { notes: 'x' }),
    ).toBe(404)
    expect(
      await status(other, 'PATCH', `infant-adaptation-plan-days/${plan.days[0].public_id}`, {
        evolution: 'x',
      }),
    ).toBe(404)
    expect(
      await status(other, 'POST', `infant-adaptation-plans/${plan.public_id}/publication`, {}),
    ).toBe(404)
    expect(
      await teacher.json('GET', `infant-adaptation-plans/${plan.public_id}`, 200),
    ).toMatchObject({ status: 'borrador', notes: 'Nota ficticia irrepetible' })
  })

  test('CA-INF-126 (CA-INF-060, -062, -064): calendario inválido, fuera del curso, evolución futura y segundo plan son 422', async () => {
    test.setTimeout(180_000)
    const s = await world(`${tag()}c`)
    const kid = s.kids[0]!

    expect(await errorCodes(teacher, body(kid, [day(0), day(0)]))).toContain(
      'inf.validation.day_duplicated',
    )
    expect(await errorCodes(teacher, body(kid, [day(0, '11:00', '09:00')]))).toContain(
      'inf.validation.exit_before_entry',
    )
    expect(await errorCodes(teacher, body(kid, [day(0), day(800)]))).toContain(
      'inf.validation.date_outside_academic_year',
    )
    expect((await list(admin, `&student=${kid.student}`)).meta.total).toBe(0)

    const plan = await createPlan(kid)

    expect(
      await status(teacher, 'PATCH', `infant-adaptation-plan-days/${plan.days[1].public_id}`, {
        evolution: 'Evolución ficticia',
      }),
    ).toBe(422)
    expect(await errorCodes(teacher, body(kid))).toContain('inf.validation.plan_exists')

    const after = await teacher.json('GET', `infant-adaptation-plans/${plan.public_id}`, 200)

    expect(after.days.map((row: any) => row.evolution)).toEqual([null, null])
    expect((await list(admin, `&student=${kid.student}`)).meta.total).toBe(1)
  })

  test('CA-INF-127 (INV-002): la familia no escribe, dirección lee y no crea, el docente no elimina, secretaría no lee y sin sesión 401', async () => {
    test.setTimeout(180_000)
    const s = await world(`${tag()}d`, 2)
    const kid = s.kids[0]!
    await link(kid)
    const plan = await createPlan(kid)
    await publish(plan)
    const writes: Array<[string, string, unknown]> = [
      ['POST', 'infant-adaptation-plans', body(s.kids[1]!)],
      ['PATCH', `infant-adaptation-plans/${plan.public_id}`, { notes: 'x' }],
      ['PATCH', `infant-adaptation-plan-days/${plan.days[0].public_id}`, { evolution: 'x' }],
      ['POST', `infant-adaptation-plans/${plan.public_id}/publication`, {}],
      ['DELETE', `infant-adaptation-plans/${plan.public_id}`, undefined],
    ]

    for (const [method, path, data] of writes) {
      expect(await status(family, method, path, data), `familia ${method} ${path}`).toBe(403)
    }

    await direccion.json('GET', `infant-adaptation-plans/${plan.public_id}`, 200)
    expect(await status(direccion, 'POST', 'infant-adaptation-plans', body(s.kids[1]!))).toBe(403)
    expect(await status(teacher, 'DELETE', `infant-adaptation-plans/${plan.public_id}`)).toBe(403)
    expect(await status(secretaria, 'GET', `infant-adaptation-plans/${plan.public_id}`)).toBe(403)
    expect(
      await status(secretaria, 'GET', `infant-adaptation-plans?academic_year=${year.id}`),
    ).toBe(403)

    const anonymous = await playwrightRequest.newContext({
      extraHTTPHeaders: {
        Host: `${env('A_SLUG')}.${process.env.E2E_BASE_DOMAIN ?? 'plataforma.test'}:8000`,
        Accept: 'application/json',
      },
    })
    const api = process.env.E2E_API_URL ?? 'http://127.0.0.1:8000/api/v1'

    expect((await anonymous.get(`${api}/infant-adaptation-plans/${plan.public_id}`)).status()).toBe(
      401,
    )
    await anonymous.dispose()
  })

  test('CA-INF-128 (INV-001): el centro B no lee, cambia, anota, publica ni borra un plan de A', async () => {
    test.setTimeout(180_000)
    const s = await world(`${tag()}e`)
    const plan = await createPlan(s.kids[0]!)

    expect(await status(adminB, 'GET', `infant-adaptation-plans/${plan.public_id}`)).toBe(404)
    expect(
      await status(adminB, 'PATCH', `infant-adaptation-plans/${plan.public_id}`, { notes: 'x' }),
    ).toBe(404)
    expect(
      await status(adminB, 'PATCH', `infant-adaptation-plan-days/${plan.days[0].public_id}`, {
        evolution: 'x',
      }),
    ).toBe(404)
    expect(
      await status(adminB, 'POST', `infant-adaptation-plans/${plan.public_id}/publication`, {}),
    ).toBe(404)
    expect(await status(adminB, 'DELETE', `infant-adaptation-plans/${plan.public_id}`)).toBe(404)

    const yearB = await ensureActiveYear(adminB)
    const listed = await adminB.json(
      'GET',
      `infant-adaptation-plans?academic_year=${yearB.id}`,
      200,
    )

    expect(listed.data.map((row: any) => row.public_id)).not.toContain(plan.public_id)
    expect(
      await teacher.json('GET', `infant-adaptation-plans/${plan.public_id}`, 200),
    ).toMatchObject({ status: 'borrador', notes: 'Nota ficticia irrepetible' })
  })

  test('CA-INF-129 (RN-INF-63): cada lectura del detalle, también la de la familia, deja fila read sin nombres ni textos', async () => {
    test.setTimeout(180_000)
    const s = await world(`${tag()}f`)
    const kid = s.kids[0]!
    await link(kid)
    const plan = await createPlan(kid)
    await publish(plan)

    const reads = async (): Promise<any[]> =>
      (
        await admin.json(
          'GET',
          'audit-logs?auditable_type=infant_adaptation_plan&event=read&limit=200',
          200,
        )
      ).data.filter((row: any) => row.auditable_public_id === plan.public_id)
    // La publicación ya devuelve el plan y deja su fila: se cuenta a partir de ahí.
    const before = (await reads()).length

    await teacher.json('GET', `infant-adaptation-plans/${plan.public_id}`, 200)
    expect(await reads()).toHaveLength(before + 1)
    await family.json('GET', `infant-adaptation-plans/${plan.public_id}`, 200)

    const rows = await reads()
    const text = JSON.stringify(rows)

    expect(rows).toHaveLength(before + 2)
    expect(rows.every((row) => row.changes === null)).toBe(true)
    expect(text).not.toContain('irrepetible')
    expect(text).not.toContain(kid.family)
  })

  test('CA-INF-130 (CA-INF-134): con plan no se anula ni cambia el tramo; eliminado, la familia recibe 404 y se anula', async () => {
    test.setTimeout(180_000)
    const s = await world(`${tag()}g`)
    const kid = s.kids[0]!
    await link(kid)
    const plan = await createPlan(kid)
    await publish(plan)
    await family.json('GET', `infant-adaptation-plans/${plan.public_id}`, 200)

    expect(await status(admin, 'DELETE', `enrollments/${kid.enrollment}`)).toBe(409)
    expect(await status(direccion, 'PATCH', `infant-groups/${s.band}`, { age_band: '1-2' })).toBe(
      409,
    )

    await admin.json('DELETE', `infant-adaptation-plans/${plan.public_id}`, 204)

    expect(await status(family, 'GET', `infant-adaptation-plans/${plan.public_id}`)).toBe(404)
    await admin.json('DELETE', `enrollments/${kid.enrollment}`, 204)
  })

  test('CA-INF-131 (RN-INF-71): restringida la categoría salud o revocado el vínculo, la familia recibe 404', async () => {
    test.setTimeout(180_000)
    const s = await world(`${tag()}h`)
    const kid = s.kids[0]!
    const guardianLink = await link(kid)
    const plan = await createPlan(kid)
    await publish(plan)
    const path = `infant-adaptation-plans/${plan.public_id}`

    await family.json('GET', path, 200)
    await admin.json('PATCH', `guardian-links/${guardianLink}`, 200, {
      restricted_categories: ['salud'],
    })
    expect(await status(family, 'GET', path)).toBe(404)

    await admin.json('PATCH', `guardian-links/${guardianLink}`, 200, { restricted_categories: [] })
    await family.json('GET', path, 200)

    await admin.json('POST', `guardian-links/${guardianLink}/revocation`, 200, {
      reason: 'resolucion_judicial',
    })
    expect(await status(family, 'GET', path)).toBe(404)
  })

  test('CA-INF-132 (CA-INF-065, -066): matrícula que empieza mañana, se crea su plan; un día evaluado no se quita', async () => {
    test.setTimeout(180_000)
    const s = await world(`${tag()}i`)
    const soon = await child(s.courseId, s.mine, `${tag()}m`, date(1))
    const future = await createPlan(soon, [day(1), day(2)])

    expect(future.status).toBe('borrador')

    const plan = await createPlan(s.kids[0]!)

    await teacher.json('PATCH', `infant-adaptation-plan-days/${plan.days[0].public_id}`, 200, {
      evolution: 'Evolución ficticia',
    })
    expect(
      await status(teacher, 'PATCH', `infant-adaptation-plans/${plan.public_id}`, {
        days: [day(1)],
      }),
    ).toBe(409)

    const after = await teacher.json('GET', `infant-adaptation-plans/${plan.public_id}`, 200)

    expect(after.days.map((row: any) => row.plan_date)).toEqual([date(0), date(1)])
  })
})
