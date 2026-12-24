/** `REQ-CALIF/api.md §2`, `§3` (`1.16-d1`, `interfaz-1.16-d.md §5`): evaluaciones de grupo y sus transiciones. */
import { apiFetch } from '@/api/client'
import type {
  GroupEvaluation,
  GroupEvaluationDetail,
  GroupEvaluationTransition,
  Paginated,
  PublicId,
} from '../types'
import { query } from './query'

const evaluations = (id?: PublicId, suffix = ''): string =>
  id === undefined ? '/group-evaluations' : `/group-evaluations/${encodeURIComponent(id)}${suffix}`

export interface ListGroupEvaluationsParams {
  academic_year?: PublicId
  evaluation_period?: PublicId[]
  group?: PublicId[]
  status?: string[]
  published?: 'true' | 'false'
  sort?: string
  page?: number
  per_page?: number
}

export function listGroupEvaluations(
  params: ListGroupEvaluationsParams = {},
): Promise<Paginated<GroupEvaluation>> {
  return apiFetch<Paginated<GroupEvaluation>>(`${evaluations()}${query(params)}`)
}

export function getGroupEvaluation(id: PublicId): Promise<GroupEvaluationDetail> {
  return apiFetch<GroupEvaluationDetail>(evaluations(id))
}

/** `confirmMissing` solo se envía tras la segunda confirmación (`CA-CALIF-086`). */
export function closeGroupEvaluation(
  id: PublicId,
  confirmMissing = false,
): Promise<GroupEvaluation> {
  return apiFetch<GroupEvaluation>(evaluations(id, '/closure'), {
    method: 'POST',
    body: JSON.stringify(confirmMissing ? { confirm_missing: true } : {}),
  })
}

export function reopenGroupEvaluation(id: PublicId, reason: string): Promise<GroupEvaluation> {
  return apiFetch<GroupEvaluation>(evaluations(id, '/reopening'), {
    method: 'POST',
    body: JSON.stringify({ reason }),
  })
}

export function publishGroupEvaluation(id: PublicId): Promise<GroupEvaluation> {
  return apiFetch<GroupEvaluation>(evaluations(id, '/publication'), { method: 'POST' })
}

export function listTransitions(id: PublicId): Promise<Paginated<GroupEvaluationTransition>> {
  return apiFetch<Paginated<GroupEvaluationTransition>>(
    `${evaluations(id, '/transitions')}${query({ per_page: 100 })}`,
  )
}
