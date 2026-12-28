/**
 * `docs/modulos/REQ-INF/api.md §4` (`REQ-INF-004`, `1.18-e1b`): plan de adaptación. Listado y detalle son lecturas auditadas
 * (`RN-INF-63`): solo se llaman por una acción explícita del usuario.
 */
import { apiFetch } from '@/api/client'
import type {
  AdaptationPlan,
  Paginated,
  PlanDay,
  PlanDayInput,
  PlanSummary,
  PublicId,
} from '../types'
import { id, query, remove, send } from './shared'

export const listAdaptationPlans = (params: {
  academic_year: PublicId
  group?: PublicId
  page?: number
  per_page?: number
}) => apiFetch<Paginated<PlanSummary>>(`/infant-adaptation-plans${query(params)}`)

export const getAdaptationPlan = (publicId: PublicId) =>
  apiFetch<AdaptationPlan>(`/infant-adaptation-plans/${id(publicId)}`)

export const createAdaptationPlan = (body: {
  enrollment: PublicId
  notes: string | null
  days: PlanDayInput[]
}) => send<AdaptationPlan>('/infant-adaptation-plans', 'POST', body)

export const updateAdaptationPlan = (
  publicId: PublicId,
  body: { notes: string | null; days: PlanDayInput[] },
) => send<AdaptationPlan>(`/infant-adaptation-plans/${id(publicId)}`, 'PATCH', body)

export const recordEvolution = (dayPublicId: PublicId, evolution: string | null) =>
  send<PlanDay>(`/infant-adaptation-plan-days/${id(dayPublicId)}`, 'PATCH', { evolution })

export const publishAdaptationPlan = (publicId: PublicId) =>
  send<AdaptationPlan>(`/infant-adaptation-plans/${id(publicId)}/publication`, 'POST', {})

export const deleteAdaptationPlan = (publicId: PublicId) =>
  remove(`/infant-adaptation-plans/${id(publicId)}`)
