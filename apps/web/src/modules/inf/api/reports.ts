/**
 * `docs/modulos/REQ-INF/api.md §3` (`REQ-INF-002`, `1.18-e2a`): indicadores e informes de desarrollo. La lista y el informe son
 * lecturas auditadas: solo se llaman por una acción explícita (`RN-INF-51`). Los indicadores no son datos personales.
 */
import { apiFetch } from '@/api/client'
import type {
  AgeBand,
  DevelopmentArea,
  Indicator,
  Paginated,
  PublicId,
  Report,
  ReportChanges,
  ReportKind,
  ReportStatus,
  ReportSummary,
} from '../types'
import { id, query, remove, send } from './shared'

export const listIndicators = (academicYear: PublicId) =>
  apiFetch<{ data: Indicator[] }>(
    `/infant-development-indicators${query({ academic_year: academicYear, all_locales: true })}`,
  )

export const createIndicator = (body: {
  academic_year: PublicId
  area: DevelopmentArea
  age_band: AgeBand
  position: number
  text: Record<string, string>
}) => send<Indicator>('/infant-development-indicators', 'POST', body)

export const updateIndicator = (
  publicId: PublicId,
  body: { position?: number; text?: Record<string, string | null> },
) => send<Indicator>(`/infant-development-indicators/${id(publicId)}`, 'PATCH', body)

export const deleteIndicator = (publicId: PublicId) =>
  remove(`/infant-development-indicators/${id(publicId)}`)

export const listReports = (params: {
  academic_year: PublicId
  group?: PublicId
  period?: PublicId
  status?: ReportStatus
  include_superseded?: boolean
  page?: number
  per_page?: number
}) => apiFetch<Paginated<ReportSummary>>(`/infant-development-reports${query(params)}`)

export const getReport = (publicId: PublicId) =>
  apiFetch<Report>(`/infant-development-reports/${id(publicId)}`)

export const createReport = (body: { enrollment: PublicId; kind: ReportKind; period?: PublicId }) =>
  send<Report>('/infant-development-reports', 'POST', body)

export const updateReport = (publicId: PublicId, body: ReportChanges) =>
  send<Report>(`/infant-development-reports/${id(publicId)}`, 'PATCH', body)

export const submitReport = (publicId: PublicId) =>
  send<Report>(`/infant-development-reports/${id(publicId)}/submission`, 'POST', {})

const act = (publicId: PublicId, action: string, body: Record<string, unknown> = {}) =>
  send<Report>(`/infant-development-reports/${id(publicId)}/${action}`, 'POST', body)

export const validateReport = (publicId: PublicId) => act(publicId, 'validation')

export const returnReport = (publicId: PublicId, reason: string) =>
  act(publicId, 'return', { reason })

export const publishReport = (publicId: PublicId) => act(publicId, 'publication')

export const rectifyReport = (publicId: PublicId) => act(publicId, 'rectification')

export const deleteReport = (publicId: PublicId) =>
  remove(`/infant-development-reports/${id(publicId)}`)
