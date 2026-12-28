/**
 * `docs/modulos/REQ-INF/api.md §1` (`REQ-INF-001`, `1.18-e1a`). Tipos de la configuración del primer ciclo, en la forma exacta en
 * que la API los entrega (`snake_case`, sin mapeo). Superficie pública del módulo (`AR-11`).
 */
import type { PublicId } from '@/modules/core/types'

export type { PublicId, Paginated, PageMeta } from '@/modules/core/types'

export const AGE_BANDS = ['0-1', '1-2', '2-3'] as const

export type AgeBand = (typeof AGE_BANDS)[number]

export interface Ref {
  public_id: PublicId
  name: string
}

export interface GroupRef extends Ref {
  code: string
}

export interface CycleLevel {
  public_id: PublicId
  academic_year: { public_id: PublicId; code: string } | null
  education_level: Ref | null
  age_cutoff_date: string
  development_scale: Ref | null
}

export interface InfantGroup {
  public_id: PublicId
  group: GroupRef | null
  age_band: AgeBand
}

export interface RatioRule {
  public_id: PublicId
  academic_year: PublicId
  age_band: AgeBand
  max_students_per_group: number
  legal_reference: string
}

export type RatioState = 'sin_control' | 'con_plazas' | 'completo' | 'excedido'

export type AuthorizationState = 'no_iniciada' | 'vigente' | 'proxima_a_caducar' | 'caducada'

export interface RatioStatusRow {
  group: GroupRef
  age_band: AgeBand | null
  active_enrollments: number
  total_active_enrollments: number
  max_students_per_group: number | null
  open_exceptions: number
  capacity: number | null
  state: RatioState
  authorization_state: AuthorizationState | null
}

export interface RatioException {
  public_id: PublicId
  group: GroupRef | null
  state: 'vigente' | 'consumida' | 'anulada'
  justification: string
  granted_by: { public_id: PublicId; display_name: string } | null
  granted_at: string
  consumed_by_enrollment: { public_id: PublicId } | null
  consumed_at: string | null
  cancelled_at: string | null
  cancellation_reason: string | null
}

export interface RatioRecord {
  group: GroupRef | null
  record_date: string
  age_band: AgeBand
  active_enrollments: number
  max_allowed: number
  exception_places: number
  exceeded: boolean
}

export interface CycleAuthorization {
  public_id: PublicId
  reference: string
  issuing_body: string
  valid_from: string
  valid_until: string | null
  notes: string | null
  state: AuthorizationState
}

export interface AuthorizationInput {
  reference: string
  issuing_body: string
  valid_from: string
  valid_until: string | null
  notes: string | null
}
