/**
 * Tipos públicos de `calif` (`docs/modulos/REQ-CALIF/api.md §2`, `§3`, `§3.3`; `1.16-d1`). Los genéricos de la API se
 * reexportan de `core` (`AR-11`: solo se importa su superficie pública).
 */
import type { Paginated } from '@/modules/core/types'

export type { Paginated }

export type PublicId = string

export type TranslationLocale = 'es-ES' | 'en' | 'de' | 'fr'

export type Translations = Partial<Record<TranslationLocale, string>>

/** `RN-CALIF-10`: vocabulario cerrado; enumerado extensible en la lectura (`ADR-038 §7.3`). */
export type EvaluationKind = 'parcial' | 'final' | 'extraordinaria'

export interface EvaluationPeriod {
  public_id: PublicId
  academic_year: PublicId
  education_level: PublicId | null
  kind: EvaluationKind | (string & {})
  academic_period: PublicId | null
  position: number
  name: string
  name_translations: Translations
  created_at: string
  updated_at: string
}

export interface GradingScaleAssignment {
  public_id: PublicId
  academic_year: PublicId
  education_level: PublicId | null
  /** `null` = escala por defecto de la etapa. */
  subject: PublicId | null
  grading_scale: PublicId | null
  created_at: string
  updated_at: string
}

export type EvaluationStatus = 'abierta' | 'cerrada'

export interface GroupEvaluation {
  public_id: PublicId
  academic_year: PublicId
  evaluation_period: PublicId
  evaluation_period_name: string
  evaluation_period_kind: EvaluationKind | (string & {})
  group: PublicId | null
  group_name: string | null
  /** `evaluacion.aprobar` con `RN-CALIF-09`; no mira estado ni curso. */
  can_approve: boolean
  status: EvaluationStatus | (string & {})
  closed_at: string | null
  published_at: string | null
  created_at: string
  updated_at: string
}

export type TransitionKind = 'cierre' | 'reapertura' | 'publicacion' | 'retirada_publicacion'

export interface GroupEvaluationTransition {
  kind: TransitionKind | (string & {})
  occurred_at: string
  missing_grades: number | null
  /** Solo para quien puede reabrir la evaluación (`funcional.md §14.2` P9). */
  reason?: string | null
  actor?: string
}

export interface PeriodPublication {
  published: number
  already_published: number
  still_open: number
}

export interface OpenEvaluationsResult {
  data: GroupEvaluation[]
  meta: { created: number }
}
