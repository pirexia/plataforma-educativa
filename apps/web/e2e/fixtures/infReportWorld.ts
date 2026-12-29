/* eslint-disable @typescript-eslint/no-explicit-any -- cuerpos JSON de la API real, sin tipar a propósito. */
/**
 * `REQ-INF-002` (`1.18-e2a`/`-e2b`): mundo sintético (`REQ-SEED-005`) y ayudas de pantalla compartidas por los E2E de redacción y
 * de revisión del informe de desarrollo.
 */
import { expect, type Page } from '@playwright/test'
import type { RealSession } from './realSession'
import { centreA, ulid, type YearInfo } from './alumReal'

export const reports = 'infant-development-reports'

const plusDays = (from: string, days: number): string =>
  new Date(Date.parse(`${from}T00:00:00Z`) + days * 86_400_000).toISOString().slice(0, 10)

export const post = async (
  session: RealSession,
  path: string,
  data: Record<string, unknown>,
): Promise<string> => (await session.json('POST', path, 201, data)).public_id as string

export interface Actors {
  admin: RealSession
  secretaria: RealSession
  direccion: RealSession
  year: YearInfo
}

/** Etapa 0-3 con escala, período e indicador, grupo del docente y grupo del segundo docente, con un alumno cada uno. */
export const reportWorld = async (
  { admin, secretaria, direccion, year }: Actors,
  label: string,
) => {
  const levelId = await post(admin, 'education-levels', {
    academic_year: year.id,
    code: `W${label}`,
    name_translations: { 'es-ES': `Etapa ficticia ${label}` },
    stage: 'infantil',
    regime: 'privado',
  })
  const courseId = await post(admin, 'courses', {
    education_level: levelId,
    code: `CW${label}`,
    name_translations: { 'es-ES': `Curso ficticio ${label}` },
  })
  const cycle = await post(direccion, 'infant-cycle-levels', {
    academic_year: year.id,
    education_level: levelId,
    age_cutoff_date: year.startsOn,
  })
  const scale = await post(admin, 'grading-scales', {
    academic_year: year.id,
    code: `EW${label}`,
    name_translations: { 'es-ES': `Escala ficticia ${label}` },
    scale_type: 'cualitativa',
    values: ['Iniciado', 'En proceso', 'Conseguido'].map((text, i) => ({
      code: `V${i}`,
      label_translations: { 'es-ES': text },
      is_passing: i > 0,
    })),
  })

  await direccion.json('PATCH', `infant-cycle-levels/${cycle}`, 200, { development_scale: scale })

  const periodName = `Trimestre ficticio ${label}`
  const period = await post(admin, 'academic-periods', {
    education_level: levelId,
    period_type: 'trimestre',
    name_translations: { 'es-ES': periodName },
    starts_on: year.startsOn,
    ends_on: plusDays(year.startsOn, 90),
  })
  const indicatorText = `Indicador ficticio ${label}`
  const indicator = await post(direccion, 'infant-development-indicators', {
    academic_year: year.id,
    area: 'armonia',
    age_band: '0-1',
    position: 1,
    text: { 'es-ES': indicatorText },
  })
  const values = (await admin.json('GET', `grading-scales/${scale}`, 200)).values.map(
    (value: any) => value.public_id as string,
  )

  const group = async (code: string, tutor: string) => {
    const name = `Grupo ficticio ${code}${label}`
    const id = await post(admin, 'groups', { course: courseId, code: `${code}${label}`, name })

    await post(direccion, 'infant-groups', { group: id, age_band: '0-1' })
    await admin.json('PUT', `groups/${id}/tutors`, 200, { tutors: [tutor] })

    const student = await admin.json(
      'POST',
      'students',
      201,
      { given_name: 'Peque', family_name_1: `Ficticio${code}${label}`, birth_date: '2025-03-01' },
      { 'Idempotency-Key': ulid() },
    )
    const enrollment = await post(secretaria, 'enrollments', {
      student: student.public_id,
      academic_year: year.id,
      course: courseId,
      group: id,
      enrolled_on: year.startsOn,
    })

    return { id, name, kid: student.display_name as string, enrollment }
  }
  const mine = await group('A', centreA.docenteUser)
  const theirs = await group('B', process.env.E2E_A_DOCENTE2_USER ?? '')

  return { period, periodName, indicator, indicatorText, values, mine, theirs }
}

export type ReportWorld = Awaited<ReturnType<typeof reportWorld>>

export const draft = async (
  session: RealSession,
  s: ReportWorld,
  group: ReportWorld['mine'],
  body: Record<string, unknown> = {},
): Promise<string> => {
  const id = await post(session, reports, {
    enrollment: group.enrollment,
    kind: 'periodo',
    period: s.period,
    ...body,
  })

  await session.json('PATCH', `${reports}/${id}`, 200, {
    ratings: [{ indicator: s.indicator, scale_value: s.values[1] }],
    area_notes: [{ area: 'armonia', observation: 'Observación ficticia' }],
  })

  return id
}

/** Borrador con las tres observaciones: listo para enviar. */
export const completeDraft = async (
  session: RealSession,
  s: ReportWorld,
  body: Record<string, unknown> = {},
): Promise<string> => {
  const id = await draft(session, s, s.mine, body)

  await session.json('PATCH', `${reports}/${id}`, 200, {
    area_notes: ['entorno', 'comunicacion'].map((area) => ({
      area,
      observation: 'Observación ficticia',
    })),
  })

  return id
}

/** Lleva un informe por la API hasta donde se pida. */
export const advance = async (
  { direccion }: Pick<Actors, 'direccion'>,
  author: RealSession,
  id: string,
  until: 'pendiente_validacion' | 'validado' | 'publicado',
): Promise<void> => {
  await author.json('POST', `${reports}/${id}/submission`, 200, {})
  if (until === 'pendiente_validacion') return
  await direccion.json('POST', `${reports}/${id}/validation`, 200, {})
  if (until === 'validado') return
  await direccion.json('POST', `${reports}/${id}/publication`, 200, {})
}

export const openReports = async (page: Page) => {
  await page.goto('/infantil/informes')
  await expect(page.getByRole('button', { name: 'Consultar', exact: true })).toBeVisible({
    timeout: 30_000,
  })
}

export const consultReport = async (page: Page, id: string) => {
  await page.goto(`/infantil/informes/${id}`)
  await page.getByRole('button', { name: 'Consultar informe' }).click()
}

export const rating = (page: Page, indicator: string, value: string) =>
  page
    .getByRole('radiogroup', { name: indicator, exact: true })
    .getByRole('radio', { name: value, exact: true })
