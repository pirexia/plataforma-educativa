/* eslint-disable @typescript-eslint/no-explicit-any -- cuerpos JSON de la API real, sin tipar a propósito: el test comprueba el contrato, no lo importa. */
import { test, expect, request as playwrightRequest } from '@playwright/test'
import { RealSession, skipUnlessLocalTarget } from './fixtures/realSession'
import { ensureActiveYear, tag, ulid, type YearInfo } from './fixtures/alumReal'

/**
 * `REQ-INF-002` (1.18-c, `docs/modulos/REQ-INF/funcional.md §13.4.4`): informe de desarrollo por HTTP real (cookie de sesión y
 * CSRF). `CA-INF-113` (flujo y familia), `-114` (quien envía no valida), `-115` (transiciones), `-116` (inmutable y
 * rectificación), `-117` (docente de otro grupo), `-118` (permisos), `-119` (aislamiento), `-120` (escala, tramo e idioma),
 * `-121` (lectura auditada) y `-122` (vetos). La simultaneidad y el cupo los cubre Pest.
 *
 * Datos sintéticos (`REQ-SEED-005`): cada test monta su estructura y usa su propio alumno. Solo con `E2E_REAL_API=1`:
 * `npm run test:e2e:real:inf`.
 */
test.describe('CA-INF-113..122 (REQ-INF-002): informe de desarrollo por HTTP real', () => {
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

  const status = async (
    session: RealSession,
    method: string,
    path: string,
    data?: unknown,
  ): Promise<number> => (await session.send(method, path, data)).status()

  const errorCodes = async (
    session: RealSession,
    method: string,
    path: string,
    data: unknown,
  ): Promise<string[]> => {
    const response = await session.send(method, path, data)

    expect(response.status(), await response.text()).toBe(422)

    return Object.values(((await response.json()) as any).errors).flatMap((field: any) =>
      field.map((error: any) => error.code),
    )
  }

  const reports = 'infant-development-reports'
  const plusDays = (from: string, days: number): string =>
    new Date(Date.parse(`${from}T00:00:00Z`) + days * 86_400_000).toISOString().slice(0, 10)

  const qualitative = (code: string) =>
    post(admin, 'grading-scales', {
      academic_year: year.id,
      code,
      name_translations: { 'es-ES': `Escala ficticia ${code}` },
      scale_type: 'cualitativa',
      values: ['Iniciado', 'En proceso', 'Conseguido'].map((label, i) => ({
        code: `V${i}`,
        label_translations: { 'es-ES': label },
        is_passing: i > 0,
      })),
    })

  /** Etapa 0-3 con escala, período e indicador, grupo del docente con un alumno y grupo del segundo docente. */
  const world = async (label: string) => {
    const levelId = await post(admin, 'education-levels', {
      academic_year: year.id,
      code: `R${label}`,
      name_translations: { 'es-ES': `Etapa ficticia ${label}` },
      stage: 'infantil',
      regime: 'privado',
    })
    const courseId = await post(admin, 'courses', {
      education_level: levelId,
      code: `CR${label}`,
      name_translations: { 'es-ES': `Curso ficticio ${label}` },
    })
    const group = (code: string) =>
      post(admin, 'groups', { course: courseId, code, name: `Grupo ficticio ${code}` })
    const mine = await group(`A${label}`)
    const theirs = await group(`B${label}`)
    const cycle = await post(direccion, 'infant-cycle-levels', {
      academic_year: year.id,
      education_level: levelId,
      age_cutoff_date: year.startsOn,
    })
    const band = await post(direccion, 'infant-groups', { group: mine, age_band: '0-1' })
    await post(direccion, 'infant-groups', { group: theirs, age_band: '0-1' })
    await admin.json('PUT', `groups/${mine}/tutors`, 200, { tutors: [env('A_DOCENTE_USER')] })
    await admin.json('PUT', `groups/${theirs}/tutors`, 200, { tutors: [env('A_DOCENTE2_USER')] })

    const scale = await qualitative(`Q${label}`)
    await direccion.json('PATCH', `infant-cycle-levels/${cycle}`, 200, { development_scale: scale })
    const period = await post(admin, 'academic-periods', {
      education_level: levelId,
      period_type: 'trimestre',
      name_translations: { 'es-ES': 'Primer trimestre' },
      starts_on: year.startsOn,
      ends_on: plusDays(year.startsOn, 90),
    })
    const indicator = await post(direccion, 'infant-development-indicators', {
      academic_year: year.id,
      area: 'armonia',
      age_band: '0-1',
      position: 1,
      text: { 'es-ES': `Indicador ficticio ${label}` },
    })
    const values = (await admin.json('GET', `grading-scales/${scale}`, 200)).values.map(
      (value: any) => value.public_id as string,
    )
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
      group: mine,
      enrolled_on: year.startsOn,
    })
    const kid = {
      student: student.public_id as string,
      person: student.person.public_id as string,
      enrollment,
      family: `Ficticio${label}`,
    }

    return { levelId, mine, theirs, cycle, band, scale, period, indicator, values, kid }
  }

  type World = Awaited<ReturnType<typeof world>>

  /** El tutor legal del centro, tutor de ese alumno. */
  const link = async (s: World): Promise<string> => {
    await admin.json('POST', `family-units/${guardian.unit}/students`, 201, {
      student_person: s.kid.person,
    })

    return post(admin, 'guardian-links', {
      guardian: guardian.guardian,
      student_person: s.kid.person,
      relationship: 'madre',
      is_legal_guardian: true,
    })
  }

  const newReport = (s: World) => ({
    enrollment: s.kid.enrollment,
    kind: 'periodo',
    period: s.period,
  })

  const content = (s: World, areas = ['armonia', 'entorno', 'comunicacion']) => ({
    global_comment: 'Comentario ficticio irrepetible',
    ratings: [{ indicator: s.indicator, scale_value: s.values[1] }],
    area_notes: areas.map((area) => ({ area, observation: `Observación ficticia ${area}` })),
  })

  const draft = async (s: World, areas?: string[]): Promise<string> => {
    const id = await post(teacher, reports, newReport(s))
    await teacher.json('PATCH', `${reports}/${id}`, 200, content(s, areas))

    return id
  }

  const act = (session: RealSession, id: string, action: string, code = 200, data = {}) =>
    session.json('POST', `${reports}/${id}/${action}`, code, data)

  const published = async (s: World): Promise<string> => {
    const id = await draft(s)
    await act(teacher, id, 'submission')
    await act(direccion, id, 'validation')
    await act(direccion, id, 'publication')

    return id
  }

  const list = (session: RealSession, query = ''): Promise<any> =>
    session.json('GET', `${reports}?academic_year=${year.id}${query}`, 200)

  test('CA-INF-113 (CA-INF-047, -048, -053): la familia no ve nada hasta publicar; después, el informe con sus tres autores; revocada, 404', async () => {
    test.setTimeout(240_000)
    const s = await world(`${tag()}a`)
    const guardianLink = await link(s)
    const id = await draft(s)
    const hidden = async () => {
      expect(await status(family, 'GET', `${reports}/${id}`)).toBe(404)
      expect(await list(family, `&student=${s.kid.student}`)).toMatchObject({
        data: [],
        meta: { total: 0 },
      })
    }

    await hidden()
    await act(teacher, id, 'submission')
    await hidden()
    await act(direccion, id, 'validation')
    await hidden()
    await act(direccion, id, 'publication')

    const seen = await family.json('GET', `${reports}/${id}`, 200)

    for (const who of ['authored_by', 'validated_by', 'published_by']) {
      expect(seen[who]?.display_name, who).toBeTruthy()
    }

    expect(
      seen.areas[0].ratings.find((row: any) => row.indicator.public_id === s.indicator).scale_value
        .label,
    ).toBe('En proceso')
    expect((await list(family, `&student=${s.kid.student}`)).meta.total).toBe(1)

    await admin.json('POST', `guardian-links/${guardianLink}/revocation`, 200, {
      reason: 'resolucion_judicial',
    })
    expect(await status(family, 'GET', `${reports}/${id}`)).toBe(404)
  })

  test('CA-INF-114 (CA-INF-045, -059): dirección, que lo envió, no puede validarlo; otra persona con permiso sí', async () => {
    test.setTimeout(240_000)
    const s = await world(`${tag()}b`)
    const id = await draft(s)

    await act(direccion, id, 'submission')
    await act(direccion, id, 'validation', 403)
    expect((await teacher.json('GET', `${reports}/${id}`, 200)).status).toBe('pendiente_validacion')
    expect((await act(admin, id, 'validation')).status).toBe('validado')

    // #1149: tampoco valida quien escribió contenido sin crear ni enviar, ni tras devolverlo.
    await act(admin, id, 'return', 200, { reason: 'Motivo ficticio' })
    await direccion.json('PATCH', `${reports}/${id}`, 200, {
      global_comment: 'Comentario ficticio de dirección',
    })
    await act(teacher, id, 'submission')
    await act(direccion, id, 'validation', 403)
    expect((await act(admin, id, 'validation')).status).toBe('validado')
  })

  test('CA-INF-115 (CA-INF-043, -044, -046): sin una observación no se envía, sin validar no se publica y devolver exige motivo', async () => {
    test.setTimeout(240_000)
    const s = await world(`${tag()}c`)
    const id = await draft(s, ['armonia', 'entorno'])

    expect(await errorCodes(teacher, 'POST', `${reports}/${id}/submission`, {})).toContain(
      'inf.validation.area_notes_incomplete',
    )
    await act(direccion, id, 'publication', 409)
    await teacher.json('PATCH', `${reports}/${id}`, 200, content(s))
    await act(teacher, id, 'submission')
    await act(direccion, id, 'publication', 409)
    expect(await errorCodes(direccion, 'POST', `${reports}/${id}/return`, {})).toContain(
      'inf.validation.reason_required',
    )
    expect(await act(direccion, id, 'return', 200, { reason: 'Motivo ficticio' })).toMatchObject({
      status: 'borrador',
      return_reason: 'Motivo ficticio',
    })

    // También se devuelve un informe validado y sin publicar (`OPEN-INF-37`).
    await act(teacher, id, 'submission')
    await act(direccion, id, 'validation')
    expect((await act(direccion, id, 'return', 200, { reason: 'Otro motivo' })).status).toBe(
      'borrador',
    )
  })

  test('CA-INF-116 (CA-INF-049, -050): el publicado no se edita ni se borra; rectificado y publicado, la familia ve solo la versión 2', async () => {
    test.setTimeout(240_000)
    const s = await world(`${tag()}d`)
    await link(s)
    const id = await published(s)

    expect(await status(admin, 'PATCH', `${reports}/${id}`, { global_comment: 'x' })).toBe(409)
    expect(await status(admin, 'DELETE', `${reports}/${id}`)).toBe(409)

    const copy = (await act(teacher, id, 'rectification', 201)).public_id as string

    await act(teacher, id, 'rectification', 409)
    expect(await status(family, 'GET', `${reports}/${copy}`)).toBe(404)
    await act(teacher, copy, 'submission')
    await act(direccion, copy, 'validation')
    await act(direccion, copy, 'publication')

    const mine = await list(family, `&student=${s.kid.student}`)

    expect(mine.data.map((row: any) => row.public_id)).toEqual([copy])
    expect(await status(family, 'GET', `${reports}/${id}`)).toBe(404)

    const old = await admin.json('GET', `${reports}/${id}`, 200)

    expect(old.status).toBe('sustituido')
    expect(old.global_comment).toBe('Comentario ficticio irrepetible')
    expect(old.versions.map((row: any) => row.status)).toEqual(['sustituido', 'publicado'])
  })

  test('CA-INF-117 (CA-INF-051): el docente de otro grupo no lo ve y recibe 404 al leer, crear, editar, enviar y rectificar', async () => {
    test.setTimeout(240_000)
    const s = await world(`${tag()}e`)
    const id = await draft(s)

    expect((await list(other)).data.map((row: any) => row.public_id)).not.toContain(id)
    expect(await status(other, 'GET', `${reports}/${id}`)).toBe(404)
    expect(await status(other, 'POST', reports, newReport(s))).toBe(404)
    expect(await status(other, 'PATCH', `${reports}/${id}`, { global_comment: 'x' })).toBe(404)
    expect(await status(other, 'POST', `${reports}/${id}/submission`, {})).toBe(404)
    expect(await status(other, 'POST', `${reports}/${id}/rectification`, {})).toBe(404)
    expect((await teacher.json('GET', `${reports}/${id}`, 200)).status).toBe('borrador')
  })

  test('CA-INF-118 (INV-002): la familia no escribe, el docente no valida ni publica ni toca indicadores, secretaría no lee y sin sesión 401', async () => {
    test.setTimeout(240_000)
    const s = await world(`${tag()}f`)
    await link(s)
    const id = await published(s)
    const writes: Array<[string, string, unknown]> = [
      ['POST', reports, newReport(s)],
      ['PATCH', `${reports}/${id}`, { global_comment: 'x' }],
      ['DELETE', `${reports}/${id}`, undefined],
      ['POST', `${reports}/${id}/submission`, {}],
      ['POST', `${reports}/${id}/validation`, {}],
      ['POST', `${reports}/${id}/return`, { reason: 'x' }],
      ['POST', `${reports}/${id}/publication`, {}],
      ['POST', `${reports}/${id}/rectification`, {}],
      ['DELETE', `infant-development-indicators/${s.indicator}`, undefined],
    ]

    for (const [method, path, data] of writes) {
      expect(await status(family, method, path, data), `familia ${method} ${path}`).toBe(403)
    }

    expect(await status(teacher, 'POST', `${reports}/${id}/validation`, {})).toBe(403)
    expect(await status(teacher, 'POST', `${reports}/${id}/publication`, {})).toBe(403)
    expect(
      await status(teacher, 'PATCH', `infant-development-indicators/${s.indicator}`, {
        position: 2,
      }),
    ).toBe(403)
    expect(await status(secretaria, 'GET', `${reports}/${id}`)).toBe(403)
    expect(await status(secretaria, 'GET', `${reports}?academic_year=${year.id}`)).toBe(403)

    const anonymous = await playwrightRequest.newContext({
      extraHTTPHeaders: {
        Host: `${env('A_SLUG')}.${process.env.E2E_BASE_DOMAIN ?? 'plataforma.test'}:8000`,
        Accept: 'application/json',
      },
    })
    const api = process.env.E2E_API_URL ?? 'http://127.0.0.1:8000/api/v1'

    expect((await anonymous.get(`${api}/${reports}/${id}`)).status()).toBe(401)
    await anonymous.dispose()
  })

  test('CA-INF-119 (INV-001): el centro B no lee, cambia, publica ni borra un informe de A', async () => {
    test.setTimeout(240_000)
    const s = await world(`${tag()}g`)
    const id = await draft(s)

    expect(await status(adminB, 'GET', `${reports}/${id}`)).toBe(404)
    expect(await status(adminB, 'PATCH', `${reports}/${id}`, { global_comment: 'x' })).toBe(404)
    expect(await status(adminB, 'POST', `${reports}/${id}/publication`, {})).toBe(404)
    expect(await status(adminB, 'DELETE', `${reports}/${id}`)).toBe(404)

    const yearB = await ensureActiveYear(adminB)
    const listed = await adminB.json('GET', `${reports}?academic_year=${yearB.id}`, 200)

    expect(listed.data.map((row: any) => row.public_id)).not.toContain(id)
    expect(await teacher.json('GET', `${reports}/${id}`, 200)).toMatchObject({
      status: 'borrador',
      global_comment: 'Comentario ficticio irrepetible',
    })
  })

  test('CA-INF-120 (CA-INF-040 a -042, -055): escala numérica, otro tramo u otra escala son 422 y el indicador sale en alemán', async () => {
    test.setTimeout(240_000)
    const s = await world(`${tag()}h`)
    const numeric = await post(admin, 'grading-scales', {
      academic_year: year.id,
      code: `N${tag()}`,
      name_translations: { 'es-ES': 'Numérica ficticia' },
      scale_type: 'numerica',
      min_value: '0',
      max_value: 10,
      decimals: 2,
      passing_min_value: '5',
    })

    expect(
      await errorCodes(direccion, 'PATCH', `infant-cycle-levels/${s.cycle}`, {
        development_scale: numeric,
      }),
    ).toContain('inf.validation.scale_not_qualitative')

    const id = await post(teacher, reports, newReport(s))
    const elder = await post(direccion, 'infant-development-indicators', {
      academic_year: year.id,
      area: 'armonia',
      age_band: '1-2',
      position: 1,
      text: { 'es-ES': 'Indicador ficticio de otro tramo' },
    })
    const foreign = await qualitative(`O${tag()}`)
    const foreignValue = (await admin.json('GET', `grading-scales/${foreign}`, 200)).values[0]
      .public_id as string

    expect(
      await errorCodes(teacher, 'PATCH', `${reports}/${id}`, {
        ratings: [{ indicator: elder, scale_value: s.values[0] }],
      }),
    ).toContain('inf.validation.indicator_wrong_band')
    expect(
      await errorCodes(teacher, 'PATCH', `${reports}/${id}`, {
        ratings: [{ indicator: s.indicator, scale_value: foreignValue }],
      }),
    ).toContain('inf.validation.scale_value_wrong_scale')

    await admin.json('PATCH', 'tenant/settings', 200, {
      regional: { active_locales: ['es-ES', 'de'] },
    })

    try {
      await direccion.json('PATCH', `infant-development-indicators/${s.indicator}`, 200, {
        text: { de: 'Fiktiver Indikator' },
      })
      await teacher.json('PATCH', 'me', 200, { person: { locale: 'de' } })
      const seen = await teacher.json('GET', `${reports}/${id}`, 200)

      // Los indicadores son del curso y el tramo: los de otros tests también salen, se busca el propio.
      const own = seen.areas[0].ratings.find((row: any) => row.indicator.public_id === s.indicator)

      expect(own.indicator.text).toBe('Fiktiver Indikator')
    } finally {
      await teacher.json('PATCH', 'me', 200, { person: { locale: 'es-ES' } })
      await admin.json('PATCH', 'tenant/settings', 200, { regional: { active_locales: ['es-ES'] } })
    }
  })

  test('CA-INF-121 (CA-INF-052): cada lectura del detalle, también la de la familia, deja fila read sin nombres ni textos', async () => {
    test.setTimeout(240_000)
    const s = await world(`${tag()}i`)
    await link(s)
    const id = await published(s)
    const reads = async (): Promise<any[]> =>
      (
        await admin.json(
          'GET',
          'audit-logs?auditable_type=infant_development_report&event=read&limit=200',
          200,
        )
      ).data.filter((row: any) => row.auditable_public_id === id)
    // Las escrituras del flujo ya devuelven el informe y dejan su fila: se cuenta a partir de ahí.
    const before = (await reads()).length

    await teacher.json('GET', `${reports}/${id}`, 200)
    expect(await reads()).toHaveLength(before + 1)
    await family.json('GET', `${reports}/${id}`, 200)

    const rows = await reads()
    const text = JSON.stringify(rows)

    expect(rows).toHaveLength(before + 2)
    expect(rows.every((row) => row.changes === null)).toBe(true)
    expect(text).not.toContain('irrepetible')
    expect(text).not.toContain(s.kid.family)
  })

  test('CA-INF-122 (CA-INF-054): con un informe no se borra el período, se anula ni cambia el tramo; eliminado el borrador, se anula', async () => {
    test.setTimeout(240_000)
    const s = await world(`${tag()}j`)
    const id = await draft(s)

    expect(await status(admin, 'DELETE', `academic-periods/${s.period}`)).toBe(409)
    expect(await status(admin, 'DELETE', `enrollments/${s.kid.enrollment}`)).toBe(409)
    expect(await status(direccion, 'PATCH', `infant-groups/${s.band}`, { age_band: '1-2' })).toBe(
      409,
    )

    await admin.json('DELETE', `${reports}/${id}`, 204)
    await admin.json('DELETE', `enrollments/${s.kid.enrollment}`, 204)
  })
})
