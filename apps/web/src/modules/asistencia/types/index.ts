/**
 * `REQ-ACAD-003` (1.13-a2 T3, `docs/modulos/REQ-ACAD/asistencia.md §6`). Formas de `apps/api/openapi/components.yaml`
 * (`AttendanceRoll`, `DaySheet`), que es la fuente de verdad (`INV-006`). Sin fotografía, documento ni contacto (`RN-ACAD-162`).
 */
export type PublicId = string

/** Enumerado extensible (`ADR-038 §7.3`). */
export type MarkType = 'falta' | 'retraso'

export interface AttendanceUserRef {
  public_id: PublicId
  display_name: string
}

export interface AttendanceMark {
  public_id: PublicId
  enrollment: PublicId
  name: string
  type: MarkType | (string & {})
  justified: boolean
}

export interface RosterEntry {
  enrollment: PublicId
  name: string
}

export interface TimetableSessionRef {
  public_id: PublicId
  weekday: number
  starts_at: string
  ends_at: string
}

export interface AttendanceRoll {
  public_id: PublicId
  academic_year: { public_id: PublicId }
  group: { public_id: PublicId; name: string } | null
  date: string
  kind: 'diaria' | 'sesion'
  timetable_session: TimetableSessionRef | null
  subject: { public_id: PublicId; code: string; name: string } | null
  version: number
  taken_by: AttendanceUserRef | null
  updated_by: AttendanceUserRef | null
  recorded_at: string | null
  created_at: string
  updated_at: string
  marks: AttendanceMark[]
  roster?: RosterEntry[]
}

export interface DaySheetEntry {
  kind: 'diaria' | 'sesion'
  group: { public_id: PublicId; name: string } | null
  subject: { public_id: PublicId; code: string } | null
  timetable_session: TimetableSessionRef | null
  roster: RosterEntry[]
  roll: AttendanceRoll | null
}

export interface DaySheet {
  date: string
  entries: DaySheetEntry[]
}

export interface MarkInput {
  enrollment: PublicId
  type: MarkType
}

/** `REQ-ACAD-003` (1.13-b T3). Formas de `AttendanceMarkEntry`, `AttendanceSummary`, `AttendanceSettings` y `AttendanceAlert`. */
export interface Page<T> {
  data: T[]
  meta: { current_page: number; per_page: number; total: number; last_page: number }
}

export interface MarkEntry {
  public_id: PublicId
  date: string
  kind: 'diaria' | 'sesion'
  type: MarkType | (string & {})
  justified: boolean
  subject: { public_id: PublicId; code: string; name: string } | null
  /** Ausente para quien solo tiene `unidad_familiar` (`RN-ACAD-182`). */
  timetable_session?: TimetableSessionRef | null
}

export interface SummaryCounters {
  rolls: number
  absences_unjustified: number
  absences_justified: number
  tardies: number
}

export interface SummaryRow {
  enrollment: PublicId
  name: string
  daily: SummaryCounters
  session: SummaryCounters
}

export interface AttendanceSummary {
  group: { public_id: PublicId; name: string }
  academic_year: { public_id: PublicId }
  from: string
  to: string
  totals: {
    daily: { rolls: number; roster_total: number }
    session: { rolls: number; roster_total: number }
  }
  rows: SummaryRow[]
}

export interface AttendanceSettings {
  unjustified_absence_threshold: number | null
  updated_at: string | null
}

export interface AttendanceAlert {
  public_id: PublicId
  academic_year: { public_id: PublicId }
  enrollment: PublicId
  name: string
  group: { public_id: PublicId; name: string } | null
  absence_count: number
  threshold: number
  status: 'abierta' | 'atendida' | (string & {})
  attended_by: AttendanceUserRef | null
  attended_at: string | null
  created_at: string
}
