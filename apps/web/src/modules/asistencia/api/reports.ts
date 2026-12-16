/**
 * `REQ-ACAD-003` (1.13-b T3, `asistencia.md §6.1`, endpoints 7 a 14). Cliente de informes, justificación, ajustes y alertas en la
 * forma de `apps/api/openapi/paths/asistencia.yaml`. Lecturas con `cache: 'no-store'` (nombres de menores, `§11.3`). La
 * justificación exige `Idempotency-Key` (ULID, `RN-ACAD-184`).
 */
import { apiFetch } from '@/api/client'
import type {
  AttendanceAlert,
  AttendanceSettings,
  AttendanceSummary,
  MarkEntry,
  Page,
  PublicId,
} from '../types'

const NO_STORE: RequestInit = { cache: 'no-store' }

function qs(params: Record<string, string | number | undefined>): string {
  const query = new URLSearchParams()

  for (const [key, value] of Object.entries(params)) {
    if (value !== undefined && value !== '') query.set(key, String(value))
  }

  const text = query.toString()

  return text ? `?${text}` : ''
}

export interface ListMarksParams {
  enrollment: PublicId
  from?: string
  to?: string
  page?: number
  per_page?: number
}

/** `GET /attendance-marks` (`asistencia.leer`): marcas de una matrícula, `-date`. */
export function listMarks(params: ListMarksParams): Promise<Page<MarkEntry>> {
  return apiFetch<Page<MarkEntry>>(`/attendance-marks${qs({ ...params })}`, NO_STORE)
}

export interface SummaryParams {
  group: PublicId
  from: string
  to: string
}

/** `GET /attendance-summary` (`asistencia.leer`): sin paginar. */
export function getSummary(params: SummaryParams): Promise<AttendanceSummary> {
  return apiFetch<AttendanceSummary>(`/attendance-summary${qs({ ...params })}`, NO_STORE)
}

export interface JustificationCreate {
  enrollment: PublicId
  from: string
  to: string
}

/** `POST /attendance-justifications` (`asistencia.aprobar`, `Idempotency-Key` obligatoria). */
export function createJustification(
  payload: JustificationCreate,
  idempotencyKey: string,
): Promise<{ justified: number }> {
  return apiFetch<{ justified: number }>('/attendance-justifications', {
    method: 'POST',
    headers: { 'Idempotency-Key': idempotencyKey },
    body: JSON.stringify(payload),
  })
}

/** `DELETE /attendance-marks/{id}/justification` (`asistencia.aprobar`): `204`. */
export function retractJustification(markPublicId: PublicId): Promise<unknown> {
  return apiFetch<unknown>(`/attendance-marks/${encodeURIComponent(markPublicId)}/justification`, {
    method: 'DELETE',
  })
}

/** `GET /attendance-settings` (`configuracion_asistencia.leer`). */
export function getSettings(): Promise<AttendanceSettings> {
  return apiFetch<AttendanceSettings>('/attendance-settings', NO_STORE)
}

/** `PUT /attendance-settings` (`configuracion_asistencia.actualizar`): entero 1 a 999 o `null`. */
export function putSettings(threshold: number | null): Promise<AttendanceSettings> {
  return apiFetch<AttendanceSettings>('/attendance-settings', {
    method: 'PUT',
    body: JSON.stringify({ unjustified_absence_threshold: threshold }),
  })
}

export interface ListAlertsParams {
  academic_year: PublicId
  status?: string
  group?: PublicId
  page?: number
  per_page?: number
}

/** `GET /attendance-alerts` (`asistencia.leer`, ámbito `todos` o `grupo`). */
export function listAlerts(params: ListAlertsParams): Promise<Page<AttendanceAlert>> {
  return apiFetch<Page<AttendanceAlert>>(`/attendance-alerts${qs({ ...params })}`, NO_STORE)
}

/** `PATCH /attendance-alerts/{id}` (`asistencia.actualizar`): solo `atendida`. */
export function attendAlert(publicId: PublicId): Promise<AttendanceAlert> {
  return apiFetch<AttendanceAlert>(`/attendance-alerts/${encodeURIComponent(publicId)}`, {
    method: 'PATCH',
    body: JSON.stringify({ status: 'atendida' }),
  })
}
