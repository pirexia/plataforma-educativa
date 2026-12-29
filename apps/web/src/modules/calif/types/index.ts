/**
 * Tipos públicos de `calif` (`docs/modulos/REQ-CALIF/api.md §2`, `§3`, `§3.4`; `1.16-d1`). Los genéricos de la API se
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
  competencies_available: boolean
  /** `boletines-1.17-b.md` P9: permiso y tutoría; no miran estado ni curso. */
  can_issue_report_cards: boolean
  can_validate_report_cards: boolean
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
  /** `boletines-1.17-b.md` P4: cerradas omitidas por tener boletines sin validar. */
  not_validated: number
}

export interface OpenEvaluationsResult {
  data: GroupEvaluation[]
  meta: { created: number }
}

/** `REQ-CALIF/api.md §2`: escala resuelta de una asignatura de la rejilla. Decimales como cadena. */
export interface ScaleValue {
  public_id: PublicId
  code: string
  label: string
  is_passing: boolean | null
}

export interface GradingScaleInfo {
  public_id: PublicId
  scale_type: 'numerica' | 'cualitativa' | 'mixta' | (string & {})
  min_value: string | null
  max_value: string | null
  decimals: number | null
  values: ScaleValue[]
}

/** `subjects[]` del detalle de una evaluación de grupo (H2). */
export interface EvaluationSubject {
  public_id: PublicId
  code: string
  name: string
  grading_scale: GradingScaleInfo | null
  readable: boolean
  writable: boolean
}

export interface GroupEvaluationDetail extends GroupEvaluation {
  subjects: EvaluationSubject[]
}

export interface GradeCell {
  public_id: PublicId | null
  value: string | null
  scale_value: PublicId | null
  label: string | null
  is_passing: boolean | null
  comment: string | null
  status: 'provisional' | 'definitiva' | (string & {})
}

export interface GradeGridRow {
  enrollment: PublicId
  student_name: string
  enrollment_active: boolean
  grades: (GradeCell & { subject: PublicId; calculated_value?: string | null })[]
}

export interface GradeGrid {
  subjects: { public_id: PublicId; name: string; grading_scale: GradingScaleInfo | null }[]
  enrollments: GradeGridRow[]
}

/** `PUT …/grades`: fila **completa**; omitir un campo lo borra (`#978`). */
export interface GradeWrite {
  enrollment: PublicId
  value?: string | null
  scale_value?: PublicId | null
  comment: string | null
}

export interface SavedGrades {
  grades: (GradeCell & { enrollment: PublicId })[]
}

export interface GradingComponent {
  public_id: PublicId
  name: string
  weight: number
  position: number
}

export interface ComponentRow {
  enrollment: PublicId
  enrollment_active: boolean
  student: string
  grades: { component: PublicId; value: string | null }[]
  calculated_value: string | null
}

export interface ComponentsView {
  components: GradingComponent[]
  rows: ComponentRow[]
}

export interface ComponentWrite {
  public_id?: PublicId
  name: string
  weight: number
}

export interface ComponentGradeWrite {
  component: PublicId
  enrollment: PublicId
  value: string | null
}

/** `GET /students/{id}/academic-record` (`api.md §3.4`, H4): los nombres llegan resueltos. */
export interface AcademicRecordGrade extends GradeCell {
  subject: PublicId
  subject_code: string
  subject_name: string
}

export interface AcademicRecordEvaluation {
  group_evaluation: PublicId
  evaluation_period: PublicId
  evaluation_period_name: string
  evaluation_period_kind: EvaluationKind | (string & {})
  group: PublicId | null
  group_name: string | null
  /** Solo llega a quien alcanza las notas como personal. */
  published_at?: string | null
  grades: AcademicRecordGrade[]
}

export interface AcademicRecord {
  student: PublicId
  academic_years: {
    academic_year: PublicId
    academic_year_code: string
    enrollments: { enrollment: PublicId; evaluations: AcademicRecordEvaluation[] }[]
  }[]
}

/** `competencias-1.16-c.md §7` (`1.16-e1`). `name_locale`/`description_locale` = idioma del que sale el texto. */
export interface CompetencyDescriptor {
  public_id: PublicId
  code: string
  description: string
  description_locale: TranslationLocale | null
  description_translations: Translations
  position: number
  template_key: string | null
  template_version: number | null
}

export interface Competency {
  public_id: PublicId
  code: string
  name: string
  name_locale: TranslationLocale | null
  name_translations: Translations
  position: number
  template_key: string | null
  template_version: number | null
  descriptors: CompetencyDescriptor[]
}

export interface CompetencyCatalog {
  public_id: PublicId
  academic_year: PublicId
  education_level: PublicId | null
  grading_scale: PublicId | null
  created_at: string
  updated_at: string
}

export interface CompetencyCatalogDetail extends CompetencyCatalog {
  competencies: Competency[]
}

export interface CompetencyTemplate {
  stage: string
  version: number
  norm: string
  annex: string
  url: string
  consulted_on: string
  version_date: string
  notices: string[]
  competencies: {
    key: string
    code: string
    name: string
    name_locale: TranslationLocale | null
    descriptors: {
      key: string
      code: string
      description: string
      description_locale: TranslationLocale | null
    }[]
  }[]
}

/** `GET …/competency-results` (`competencias-1.16-c.md §7`, C1; `1.16-e2`). */
export interface CompetencyResultsGrid {
  writable: boolean
  grading_scale: GradingScaleInfo
  competencies: {
    public_id: PublicId
    code: string
    name: string
    name_locale: TranslationLocale | null
    descriptors: {
      code: string
      description: string
      description_locale: TranslationLocale | null
    }[]
  }[]
  enrollments: {
    enrollment: PublicId
    student_name: string
    enrollment_active: boolean
    results: CompetencyResultCell[]
  }[]
}

export interface CompetencyResultCell {
  competency: PublicId
  scale_value: PublicId | null
  label: string | null
}

/** `scale_value: null` borra; lo que no viaja no se toca. */
export interface CompetencyResultWrite {
  enrollment: PublicId
  competency: PublicId
  scale_value: PublicId | null
}

export interface SavedCompetencyResults {
  results: (CompetencyResultCell & { enrollment: PublicId })[]
}

export interface TemplateImportResult {
  added: number
  unchanged: number
  skipped_deleted: string[]
  code_conflicts: string[]
  changed_in_template: string[]
}

/** `GET /report-cards` (`api.md §4`; los campos opcionales solo llegan al personal, `boletines-1.17-b.md` P9). */
export interface ReportCard {
  public_id: PublicId
  group_evaluation: PublicId | null
  academic_year: PublicId | null
  enrollment: PublicId | null
  student_name: string | null
  locale: TranslationLocale | (string & {})
  status: 'pendiente' | 'generado' | 'sustituido' | 'fallido' | (string & {})
  failure_code: string | null
  page_count: number | null
  size_bytes: number | null
  generated_at: string | null
  group_name?: string | null
  evaluation_period_name?: string | null
  current?: boolean
  validation_required?: boolean
  validated_at?: string | null
  validated_by_name?: string | null
}

export interface ReportCardRun {
  public_id: PublicId
  group_evaluation: PublicId | null
  academic_year: PublicId | null
  status:
    'pendiente' | 'en_curso' | 'completada' | 'completada_con_errores' | 'fallida' | (string & {})
  total: number
  generated: number
  failed: number
  created_at: string
  finished_at: string | null
}

export interface ReportCardDownload {
  url: string
  expires_at: string
}

export interface ReportCardValidationBatch {
  validated: number
  already_validated: number
}

export interface ReportCardSettings {
  footer: string | null
  footer_translations: Translations
  tutor_validation_required: boolean
  updated_at: string | null
}
