/**
 * `docs/modulos/REQ-INF/api.md §1.1`-`§1.7` (`REQ-INF-001`, `1.18-e1a`): configuración del primer ciclo y ratio. Ninguna de estas
 * lecturas es auditada como lectura sensible (configuración sin datos personales). Todo identificador de ruta va codificado.
 */
import { apiFetch } from '@/api/client'
import type {
  AgeBand,
  AuthorizationInput,
  CycleAuthorization,
  CycleLevel,
  InfantGroup,
  Paginated,
  PublicId,
  RatioException,
  RatioRecord,
  RatioRule,
  RatioStatusRow,
} from '../types'

function query(params: object): string {
  const search = new URLSearchParams()

  for (const [key, value] of Object.entries(params)) {
    if (value !== undefined && value !== null && value !== '') search.set(key, String(value))
  }

  const text = search.toString()

  return text ? `?${text}` : ''
}

const id = (value: PublicId): string => encodeURIComponent(value)

const send = <T>(url: string, method: 'POST' | 'PATCH', body: unknown, headers?: HeadersInit) =>
  apiFetch<T>(url, { method, body: JSON.stringify(body), ...(headers ? { headers } : {}) })

const remove = (url: string) => apiFetch<void>(url, { method: 'DELETE' })

interface List<T> {
  data: T[]
}

export const listCycleLevels = (academicYear: PublicId) =>
  apiFetch<List<CycleLevel>>(`/infant-cycle-levels${query({ academic_year: academicYear })}`)

export const createCycleLevel = (body: {
  academic_year: PublicId
  education_level: PublicId
  age_cutoff_date: string
}) => send<CycleLevel>('/infant-cycle-levels', 'POST', body)

export const updateCycleLevel = (
  publicId: PublicId,
  body: { age_cutoff_date?: string; development_scale?: PublicId | null },
) => send<CycleLevel>(`/infant-cycle-levels/${id(publicId)}`, 'PATCH', body)

export const deleteCycleLevel = (publicId: PublicId) =>
  remove(`/infant-cycle-levels/${id(publicId)}`)

export const listInfantGroups = (academicYear: PublicId) =>
  apiFetch<List<InfantGroup>>(`/infant-groups${query({ academic_year: academicYear })}`)

export const createInfantGroup = (body: { group: PublicId; age_band: AgeBand }) =>
  send<InfantGroup>('/infant-groups', 'POST', body)

export const updateInfantGroup = (publicId: PublicId, ageBand: AgeBand) =>
  send<InfantGroup>(`/infant-groups/${id(publicId)}`, 'PATCH', { age_band: ageBand })

export const deleteInfantGroup = (publicId: PublicId) => remove(`/infant-groups/${id(publicId)}`)

export const listRatioRules = (academicYear: PublicId) =>
  apiFetch<List<RatioRule>>(`/infant-ratio-rules${query({ academic_year: academicYear })}`)

export const createRatioRule = (body: {
  academic_year: PublicId
  age_band: AgeBand
  max_students_per_group: number
  legal_reference: string
}) => send<RatioRule>('/infant-ratio-rules', 'POST', body)

export const updateRatioRule = (
  publicId: PublicId,
  body: { max_students_per_group: number; legal_reference: string },
) => send<RatioRule>(`/infant-ratio-rules/${id(publicId)}`, 'PATCH', body)

export const deleteRatioRule = (publicId: PublicId) => remove(`/infant-ratio-rules/${id(publicId)}`)

export const getRatioStatus = (academicYear: PublicId) =>
  apiFetch<List<RatioStatusRow>>(`/infant-ratio-status${query({ academic_year: academicYear })}`)

export const listRatioExceptions = (params: {
  academic_year: PublicId
  page?: number
  per_page?: number
}) => apiFetch<Paginated<RatioException>>(`/infant-ratio-exceptions${query(params)}`)

/** `RN-INF-27`: la misma `Idempotency-Key` al reintentar el mismo contenido. */
export const grantRatioException = (
  body: { group: PublicId; justification: string },
  idempotencyKey: string,
) =>
  send<RatioException>('/infant-ratio-exceptions', 'POST', body, {
    'Idempotency-Key': idempotencyKey,
  })

export const cancelRatioException = (publicId: PublicId, reason: string) =>
  send<RatioException>(`/infant-ratio-exceptions/${id(publicId)}/cancellation`, 'POST', { reason })

export const listRatioRecords = (params: {
  academic_year: PublicId
  group?: PublicId
  exceeded?: string
  page?: number
  per_page?: number
}) => apiFetch<Paginated<RatioRecord>>(`/infant-ratio-records${query(params)}`)

export const listAuthorizations = () =>
  apiFetch<List<CycleAuthorization>>('/infant-cycle-authorizations')

export const createAuthorization = (body: AuthorizationInput) =>
  send<CycleAuthorization>('/infant-cycle-authorizations', 'POST', body)

export const updateAuthorization = (publicId: PublicId, body: AuthorizationInput) =>
  send<CycleAuthorization>(`/infant-cycle-authorizations/${id(publicId)}`, 'PATCH', body)

export const deleteAuthorization = (publicId: PublicId) =>
  remove(`/infant-cycle-authorizations/${id(publicId)}`)
