/**
 * `REQ-CALIF/api.md §2`, `§3` (`1.16-d1`, `interfaz-1.16-d.md §4`): períodos de evaluación, asignaciones de escala,
 * apertura y publicación en bloque de un período. Permisos `configuracion_evaluacion.*`, `evaluacion.crear` y
 * `evaluacion.publicar`.
 */
import { apiFetch } from '@/api/client'
import type {
  EvaluationKind,
  EvaluationPeriod,
  GradingScaleAssignment,
  OpenEvaluationsResult,
  Paginated,
  PeriodPublication,
  PublicId,
  Translations,
} from '../types'
import { query } from './query'

const periods = (id?: PublicId): string =>
  id === undefined ? '/evaluation-periods' : `/evaluation-periods/${encodeURIComponent(id)}`

const assignments = (id?: PublicId): string =>
  id === undefined
    ? '/grading-scale-assignments'
    : `/grading-scale-assignments/${encodeURIComponent(id)}`

export interface ListByYearParams {
  academic_year?: PublicId
  education_level?: PublicId[]
  sort?: string
  page?: number
  per_page?: number
}

export function listEvaluationPeriods(
  params: ListByYearParams = {},
): Promise<Paginated<EvaluationPeriod>> {
  return apiFetch<Paginated<EvaluationPeriod>>(`${periods()}${query(params)}`)
}

/** El curso académico no se envía: es el de la etapa. */
export interface EvaluationPeriodCreate {
  education_level: PublicId
  kind: EvaluationKind | (string & {})
  academic_period?: PublicId
  name_translations: Translations
  position?: number
}

export function createEvaluationPeriod(payload: EvaluationPeriodCreate): Promise<EvaluationPeriod> {
  return apiFetch<EvaluationPeriod>(periods(), { method: 'POST', body: JSON.stringify(payload) })
}

/** Solo nombre y posición: lo demás es inmutable (`RN-CALIF-02`, `-10`). */
export interface EvaluationPeriodUpdate {
  name_translations?: Record<string, string | null>
  position?: number
}

export function updateEvaluationPeriod(
  id: PublicId,
  payload: EvaluationPeriodUpdate,
): Promise<EvaluationPeriod> {
  return apiFetch<EvaluationPeriod>(periods(id), {
    method: 'PATCH',
    body: JSON.stringify(payload),
  })
}

export function deleteEvaluationPeriod(id: PublicId): Promise<void> {
  return apiFetch<void>(periods(id), { method: 'DELETE' })
}

export function listScaleAssignments(
  params: ListByYearParams = {},
): Promise<Paginated<GradingScaleAssignment>> {
  return apiFetch<Paginated<GradingScaleAssignment>>(`${assignments()}${query(params)}`)
}

export interface ScaleAssignmentCreate {
  education_level: PublicId
  subject?: PublicId
  grading_scale: PublicId
}

export function createScaleAssignment(
  payload: ScaleAssignmentCreate,
): Promise<GradingScaleAssignment> {
  return apiFetch<GradingScaleAssignment>(assignments(), {
    method: 'POST',
    body: JSON.stringify(payload),
  })
}

export function updateScaleAssignment(
  id: PublicId,
  gradingScale: PublicId,
): Promise<GradingScaleAssignment> {
  return apiFetch<GradingScaleAssignment>(assignments(id), {
    method: 'PATCH',
    body: JSON.stringify({ grading_scale: gradingScale }),
  })
}

export function deleteScaleAssignment(id: PublicId): Promise<void> {
  return apiFetch<void>(assignments(id), { method: 'DELETE' })
}

/** `groups` **o** `all: true`, exactamente uno (`api.md §2`). */
export function openGroupEvaluations(
  period: PublicId,
  body: { all: true } | { groups: PublicId[] },
): Promise<OpenEvaluationsResult> {
  return apiFetch<OpenEvaluationsResult>(`${periods(period)}/group-evaluations`, {
    method: 'POST',
    body: JSON.stringify(body),
  })
}

export function publishPeriod(period: PublicId): Promise<PeriodPublication> {
  return apiFetch<PeriodPublication>(`${periods(period)}/publication`, { method: 'POST' })
}
