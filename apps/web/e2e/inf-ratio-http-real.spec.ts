/* eslint-disable @typescript-eslint/no-explicit-any -- cuerpos JSON de la API real, sin tipar a propósito: el test comprueba el contrato, no lo importa. */
import { test, expect, request as playwrightRequest } from '@playwright/test'
import { RealSession } from './fixtures/realSession'
import { createStudent, ensureActiveYear, tag, type YearInfo } from './fixtures/alumReal'

/**
 * `REQ-INF-001` (1.18-a1, `docs/modulos/REQ-INF/funcional.md §13.1.3`): ciclo, tramos y ratio por HTTP real (cookie de sesión y CSRF
 * reales, sin navegador). Cubre `CA-INF-085` (marca, tramo, máximo y rechazo del alta), `CA-INF-086` (asignación y cambio de grupo),
 * `CA-INF-087` (permisos), `CA-INF-088` (aislamiento entre centros) y `CA-INF-089` (borrado vetado en `acad`).
 *
 * Datos: estructura y alumnado sintéticos (`REQ-SEED-005`) que crea el propio test; cada test monta su estructura. La regla de ratio es
 * única por tramo y curso, así que cada test fija el máximo que necesita. La simultaneidad (`CA-INF-009`) y el centro sin `inf`
 * (`CA-INF-014`) los cubre Pest.
 *
 * Solo con `E2E_REAL_API=1`: `npm run test:e2e:real:inf` (apps/web/scripts/e2e-real-inf.sh).
 */
test.describe('CA-INF-085..089 (REQ-INF-001): ratio del primer ciclo por HTTP real', () => {
  test.skip(
    process.env.E2E_REAL_API !== '1',
    'Necesita la API real y dos centros de prueba: ejecútalo con `npm run test:e2e:real:inf` (apps/web/scripts/e2e-real-inf.sh).',
  )

  const env = (name: string): string => process.env[`E2E_${name}`] ?? ''

  let admin: RealSession
  let secretaria: RealSession
  let direccion: RealSession
  let docente: RealSession
  let adminB: RealSession
  let year: YearInfo

  test.beforeAll(async () => {
    test.setTimeout(180_000)
    const slug = env('A_SLUG')

    admin = await RealSession.login(slug, env('A_ADMIN_EMAIL'), env('A_ADMIN_PASSWORD'))
    secretaria = await RealSession.login(slug, env('A_SECRETARIA_EMAIL'), env('A_STAFF_PASSWORD'))
    direccion = await RealSession.login(slug, env('A_DIRECCION_EMAIL'), env('A_STAFF_PASSWORD'))
    docente = await RealSession.login(slug, env('A_DOCENTE_EMAIL'), env('A_STAFF_PASSWORD'))
    adminB = await RealSession.login(env('B_SLUG'), env('B_ADMIN_EMAIL'), env('B_ADMIN_PASSWORD'))
    year = await ensureActiveYear(admin)
  })

  test.afterAll(async () => {
    for (const session of [admin, secretaria, direccion, docente, adminB]) {
      await session?.dispose()
    }
  })

  const post = async (
    session: RealSession,
    path: string,
    data: Record<string, unknown>,
  ): Promise<string> => (await session.json('POST', path, 201, data)).public_id as string

  const level = (session: RealSession, yearId: string, code: string, stage = 'infantil') =>
    post(session, 'education-levels', {
      academic_year: yearId,
      code,
      name_translations: { 'es-ES': `Etapa ficticia ${code}` },
      stage,
      regime: 'privado',
    })

  const course = (levelId: string, code: string) =>
    post(admin, 'courses', {
      education_level: levelId,
      code,
      name_translations: { 'es-ES': `Curso ficticio ${code}` },
    })

  const group = (courseId: string, code: string) =>
    post(admin, 'groups', { course: courseId, code, name: `Grupo ficticio ${code}` })

  const mark = (levelId: string) =>
    post(direccion, 'infant-cycle-levels', {
      academic_year: year.id,
      education_level: levelId,
      age_cutoff_date: year.startsOn,
    })

  const band = (groupId: string) =>
    post(direccion, 'infant-groups', { group: groupId, age_band: '1-2' })

  /** La regla del tramo `1-2` del curso con ese máximo (la crea o la cambia). */
  const rule = async (max: number): Promise<string> => {
    const rows = (await direccion.json('GET', `infant-ratio-rules?academic_year=${year.id}`, 200))
      .data as any[]
    const found = rows.find((row) => row.age_band === '1-2')

    if (found === undefined) {
      return post(direccion, 'infant-ratio-rules', {
        academic_year: year.id,
        age_band: '1-2',
        max_students_per_group: max,
        legal_reference: 'Norma ficticia 1/2026',
      })
    }

    await direccion.json('PATCH', `infant-ratio-rules/${found.public_id}`, 200, {
      max_students_per_group: max,
    })

    return found.public_id as string
  }

  /** Etapa de Infantil marcada, un curso y dos grupos: `banded` con tramo `1-2` y `free` sin tramo. */
  const infantStructure = async (label: string) => {
    const levelId = await level(admin, year.id, `I${label}`)
    const courseId = await course(levelId, `CI${label}`)
    const banded = await group(courseId, `A${label}`)
    const free = await group(courseId, `B${label}`)
    const markId = await mark(levelId)
    const bandId = await band(banded)

    return { levelId, courseId, banded, free, markId, bandId }
  }

  const enrollment = async (courseId: string, groupId: string | null, family: string) => {
    const student = await createStudent(admin, `Nombre${family}`, family)
    const response = await secretaria.send('POST', 'enrollments', {
      student: student.id,
      academic_year: year.id,
      course: courseId,
      ...(groupId === null ? {} : { group: groupId }),
      enrolled_on: year.startsOn,
    })

    return { response, family }
  }

  const enrolled = async (courseId: string, groupId: string | null, family: string) => {
    const { response } = await enrollment(courseId, groupId, family)

    expect(response.status(), await response.text()).toBe(201)

    return (await response.json()).public_id as string
  }

  const inGroup = async (groupId: string): Promise<number> =>
    (await admin.json('GET', `enrollments?academic_year=${year.id}&group=${groupId}`, 200)).data
      .length

  const expectRatioExceeded = async (response: {
    status(): number
    text(): Promise<string>
  }): Promise<any> => {
    const text = await response.text()

    expect(response.status(), text).toBe(409)

    const body = JSON.parse(text)

    expect(body.errors.group[0].code).toBe('inf.conflict.ratio_exceeded')

    return body.errors.group[0].params
  }

  test('CA-INF-085: marcar, dar tramo y máximo 1; el segundo alta recibe 409 sin nombres; sin tramo, 201', async () => {
    test.setTimeout(120_000)
    const label = `${tag()}5`
    const levelId = await level(admin, year.id, `I${label}`)
    const primary = await level(admin, year.id, `P${label}`, 'primaria')
    const courseId = await course(levelId, `CI${label}`)
    const banded = await group(courseId, `A${label}`)
    const free = await group(courseId, `B${label}`)

    await mark(levelId)
    expect(
      (
        await direccion.send('POST', 'infant-cycle-levels', {
          academic_year: year.id,
          education_level: primary,
          age_cutoff_date: year.startsOn,
        })
      ).status(),
    ).toBe(422)
    await band(banded)
    await rule(1)

    const first = await enrolled(courseId, banded, `Primero${label}`)

    // CA-INF-018: una baja fechada a futuro sigue ocupando la plaza hasta ese día.
    await secretaria.json('POST', `enrollments/${first}/withdrawal`, 200, {
      withdrawn_on: new Date(Math.max(Date.now(), Date.parse(year.startsOn)) + 30 * 864e5)
        .toISOString()
        .slice(0, 10),
      withdrawal_reason: 'traslado',
    })

    const second = await enrollment(courseId, banded, `Segundo${label}`)
    const params = await expectRatioExceeded(second.response)

    expect(params).toMatchObject({ group: banded, capacity: 1, occupancy: 1 })
    expect(await second.response.text()).not.toContain(`Primero${label}`)
    expect(await second.response.text()).not.toContain(second.family)
    expect(await inGroup(banded)).toBe(1)

    await enrolled(courseId, free, `Libre${label}`)
    await enrolled(courseId, free, `Holgado${label}`)
    expect(await inGroup(free)).toBe(2)
  })

  test('CA-INF-086: ni se asigna ni se cambia a un grupo lleno; con una plaza más, la aprobación pasa', async () => {
    test.setTimeout(120_000)
    const label = `${tag()}6`
    const s = await infantStructure(label)

    await rule(1)
    await enrolled(s.courseId, s.banded, `Ocupa${label}`)

    const loose = await enrolled(s.courseId, null, `Suelto${label}`)

    await expectRatioExceeded(
      await secretaria.send('PATCH', `enrollments/${loose}`, { group: s.banded }),
    )
    expect((await admin.json('GET', `enrollments/${loose}`, 200)).group).toBeNull()

    const other = await enrolled(s.courseId, s.free, `Cambia${label}`)
    const requestId = await post(secretaria, 'group-change-requests', {
      enrollment: other,
      to_group: s.banded,
      reason: 'Motivo ficticio',
    })

    await expectRatioExceeded(
      await direccion.send('POST', `group-change-requests/${requestId}/approval`, {}),
    )
    expect((await admin.json('GET', `group-change-requests/${requestId}`, 200)).status).toBe(
      'pendiente',
    )
    expect(await inGroup(s.banded)).toBe(1)
    expect(await inGroup(s.free)).toBe(1)

    await rule(2)
    await direccion.json('POST', `group-change-requests/${requestId}/approval`, 200, {})

    const status = (
      await secretaria.json('GET', `infant-ratio-status?academic_year=${year.id}`, 200)
    ).data as any[]

    expect(status.find((row) => row.group.public_id === s.banded)).toMatchObject({
      total_active_enrollments: 2,
      capacity: 2,
      state: 'completo',
    })
  })

  test('CA-INF-087: secretaría lee pero no crea reglas; docente, 403; sin sesión, 401', async () => {
    await secretaria.json('GET', `infant-ratio-status?academic_year=${year.id}`, 200)

    const attempt = await secretaria.send('POST', 'infant-ratio-rules', {
      academic_year: year.id,
      age_band: '2-3',
      max_students_per_group: 5,
      legal_reference: 'Norma ficticia 2/2026',
    })

    expect(attempt.status(), await attempt.text()).toBe(403)
    expect(
      (await docente.send('GET', `infant-ratio-status?academic_year=${year.id}`)).status(),
    ).toBe(403)

    const anonymous = await playwrightRequest.newContext({
      extraHTTPHeaders: {
        Host: `${env('A_SLUG')}.${process.env.E2E_BASE_DOMAIN ?? 'plataforma.test'}:8000`,
        Accept: 'application/json',
      },
    })
    const api = process.env.E2E_API_URL ?? 'http://127.0.0.1:8000/api/v1'

    expect(
      (await anonymous.get(`${api}/infant-ratio-status?academic_year=${year.id}`)).status(),
    ).toBe(401)
    await anonymous.dispose()
  })

  test('CA-INF-088: el centro B no lee, cambia ni borra la marca, el tramo ni la regla de A', async () => {
    test.setTimeout(120_000)
    const label = `${tag()}8`
    const s = await infantStructure(label)
    const ruleId = await rule(3)
    const yearB = await ensureActiveYear(adminB)
    const status = async (method: string, path: string, data?: unknown): Promise<number> =>
      (await adminB.send(method, path, data)).status()

    expect(await status('GET', `infant-cycle-levels/${s.markId}`)).toBe(404)
    expect(
      await status('PATCH', `infant-cycle-levels/${s.markId}`, { age_cutoff_date: yearB.startsOn }),
    ).toBe(404)
    expect(await status('DELETE', `infant-cycle-levels/${s.markId}`)).toBe(404)
    expect(await status('PATCH', `infant-groups/${s.bandId}`, { age_band: '0-1' })).toBe(404)
    expect(await status('DELETE', `infant-groups/${s.bandId}`)).toBe(404)
    expect(
      await status('PATCH', `infant-ratio-rules/${ruleId}`, { max_students_per_group: 99 }),
    ).toBe(404)
    expect(await status('DELETE', `infant-ratio-rules/${ruleId}`)).toBe(404)

    for (const path of ['infant-cycle-levels', 'infant-groups', 'infant-ratio-rules']) {
      const list = await adminB.json('GET', `${path}?academic_year=${yearB.id}`, 200)

      expect(list.data, path).toEqual([])
      expect(await status('GET', `${path}?academic_year=${year.id}`), path).toBe(404)
    }

    expect(
      await status('POST', 'infant-cycle-levels', {
        academic_year: yearB.id,
        education_level: s.levelId,
        age_cutoff_date: yearB.startsOn,
      }),
    ).toBe(422)
    expect(await status('POST', 'infant-groups', { group: s.free, age_band: '1-2' })).toBe(422)

    expect((await admin.json('GET', `infant-cycle-levels/${s.markId}`, 200)).age_cutoff_date).toBe(
      year.startsOn,
    )

    const groups = (await admin.json('GET', `infant-groups?academic_year=${year.id}`, 200))
      .data as any[]
    const rules = (await admin.json('GET', `infant-ratio-rules?academic_year=${year.id}`, 200))
      .data as any[]

    expect(groups.find((row) => row.public_id === s.bandId)?.age_band).toBe('1-2')
    expect(rules.find((row) => row.public_id === ruleId)?.max_students_per_group).toBe(3)
  })

  test('CA-INF-089: acad no borra una etapa marcada ni un grupo con tramo; quitados, sí', async () => {
    const label = `${tag()}9`
    const s = await infantStructure(label)
    // Etapa marcada sin cursos y grupo con tramo sin matrículas ni otros dependientes: solo `inf` puede vetar.
    const empty = await level(admin, year.id, `V${label}`)
    const emptyMark = await mark(empty)
    const dependents = async (path: string): Promise<string[]> => {
      const response = await admin.send('DELETE', path)
      const text = await response.text()

      expect(response.status(), text).toBe(409)

      return JSON.parse(text).errors.dependents[0].params.dependents as string[]
    }

    expect(await dependents(`education-levels/${empty}`)).toEqual(['infant_cycle_levels'])
    expect(await dependents(`groups/${s.banded}`)).toEqual(['infant_groups'])

    await direccion.json('DELETE', `infant-groups/${s.bandId}`, 204)
    await direccion.json('DELETE', `infant-cycle-levels/${emptyMark}`, 204)
    await admin.json('DELETE', `groups/${s.banded}`, 204)
    await admin.json('DELETE', `education-levels/${empty}`, 204)
  })
})
