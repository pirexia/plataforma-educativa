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

// --- Parte diario (`api.md §2`, 1.18-e1b, `REQ-INF-003`) ----------------------------------------

export const ENTRY_KINDS = ['comida', 'descanso', 'higiene', 'hito', 'reposicion'] as const
export const MEAL_SERVICES = ['desayuno', 'media_manana', 'comida', 'merienda'] as const
export const MEAL_AMOUNTS = ['nada', 'poco', 'mitad', 'casi_todo', 'todo'] as const
export const SLEEP_QUALITIES = ['bueno', 'regular', 'malo'] as const
export const HYGIENE_KINDS = ['panal', 'deposicion', 'control_esfinteres'] as const
export const SUPPLY_ITEMS = ['panales', 'ropa_cambio', 'otro'] as const
export const MOODS = ['contento', 'tranquilo', 'inquieto', 'triste'] as const

export type EntryKind = (typeof ENTRY_KINDS)[number]
export type Mood = (typeof MOODS)[number]
export type PublicationStatus = 'borrador' | 'publicado'

/** Lo editable de una anotación; `null` en los campos que no son de su tipo. */
export interface EntryFields {
  occurred_at: string | null
  meal_service: string | null
  meal_amount: string | null
  sleep_minutes: number | null
  sleep_quality: string | null
  hygiene_kind: string | null
  supply_item: string | null
  detail: string | null
}

export interface EntryInput extends EntryFields {
  kind: EntryKind
}

export interface DailyEntry extends EntryInput {
  public_id: PublicId
  client_ref?: string | null
  created_at: string
  updated_at: string
}

export interface StudentRef {
  public_id: PublicId
  display_name: string
}

export interface DailyLog {
  public_id: PublicId
  academic_year: PublicId | null
  log_date: string
  group: { public_id: PublicId; name: string } | null
  enrollment: { public_id: PublicId } | null
  student: StudentRef | null
  mood: Mood | null
  day_notes: string | null
  status: PublicationStatus
  published_at: string | null
  entries: DailyEntry[]
}

export interface DayRow {
  enrollment: { public_id: PublicId }
  student: StudentRef
  daily_log: DailyLog | null
}

export interface DailyHistory {
  data: DailyLog[]
  meta: { next_cursor: string | null; has_more: boolean }
}

export type CreatedEntry = DailyEntry & {
  daily_log: { public_id: PublicId; status: PublicationStatus }
}

// --- Adaptación (`api.md §4`, 1.18-e1b, `REQ-INF-004`) -------------------------------------------

export interface PlanSummary {
  public_id: PublicId
  academic_year: PublicId | null
  group: { public_id: PublicId; name: string } | null
  student: StudentRef | null
  status: PublicationStatus
  published_at: string | null
  first_date?: string | null
  last_date?: string | null
}

export interface PlanDay {
  public_id: PublicId
  plan_date: string
  planned_entry: string
  planned_exit: string
  evolution: string | null
  evolution_recorded_at: string | null
}

export interface AdaptationPlan extends PlanSummary {
  enrollment: { public_id: PublicId } | null
  notes: string | null
  days: PlanDay[]
}

export interface PlanDayInput {
  date: string
  planned_entry: string
  planned_exit: string
}

// --- Indicadores e informes de desarrollo (`api.md §3`, 1.18-e2a, `REQ-INF-002`) -----------------

export const DEVELOPMENT_AREAS = ['armonia', 'entorno', 'comunicacion'] as const
export const REPORT_KINDS = ['periodo', 'final_ciclo'] as const
export const REPORT_STATUSES = [
  'borrador',
  'pendiente_validacion',
  'validado',
  'publicado',
  'sustituido',
] as const

export type DevelopmentArea = (typeof DEVELOPMENT_AREAS)[number]
export type ReportKind = (typeof REPORT_KINDS)[number]
export type ReportStatus = (typeof REPORT_STATUSES)[number]

/** `text` es un objeto por idioma solo con `all_locales=true` y permiso de edición de ámbito `todos`. */
export interface Indicator {
  public_id: PublicId
  academic_year: PublicId | null
  area: DevelopmentArea
  age_band: AgeBand
  text: string | Record<string, string>
  position: number
}

export interface ReportSummary {
  public_id: PublicId
  academic_year: PublicId | null
  kind: ReportKind
  period: { public_id: PublicId; name: string } | null
  version: number
  status: ReportStatus
  group: { public_id: PublicId; name: string } | null
  student: StudentRef | null
  published_at: string | null
  /** Solo personal: devuelto y aún sin volver a enviar. */
  returned?: boolean
}

export interface VersionRef {
  public_id: PublicId
  version: number
  status: ReportStatus
  published_at: string | null
}

export interface ScaleValueRef {
  public_id: PublicId
  label: string
}

export interface ReportArea {
  area: DevelopmentArea
  label: string
  observation: string | null
  ratings: {
    indicator: { public_id: PublicId; text: string }
    scale_value: ScaleValueRef | null
  }[]
}

export interface UserRef {
  public_id: PublicId
  display_name: string
}

export interface Report extends ReportSummary {
  enrollment: { public_id: PublicId } | null
  age_band: AgeBand | null
  scale: { public_id: PublicId; values: ScaleValueRef[] } | null
  areas: ReportArea[]
  global_comment: string | null
  authored_by: UserRef | null
  submitted_at: string | null
  validated_by: UserRef | null
  validated_at: string | null
  published_by: UserRef | null
  return_reason?: string | null
  /** Solo personal: quien lee lo redactó, envió o editó y no puede validarlo (`RN-INF-47`). */
  validation_excluded?: boolean
  superseded_by?: { public_id: PublicId; version: number } | null
  /** Solo personal. */
  versions?: VersionRef[]
}

/** Solo lo que ha cambiado (`funcional.md §13.7.2` punto 8). */
export interface ReportChanges {
  global_comment?: string
  ratings?: { indicator: PublicId; scale_value: PublicId | null }[]
  area_notes?: { area: DevelopmentArea; observation: string }[]
}
