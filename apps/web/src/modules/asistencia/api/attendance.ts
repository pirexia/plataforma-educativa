/**
 * `REQ-ACAD-003` (1.13-a2 T3, `asistencia.md §6.1`, endpoints 1, 3, 4 y 5). Cliente del pase de lista en la forma de
 * `apps/api/openapi/paths/asistencia.yaml`. Lecturas con `cache: 'no-store'`: llevan nombres de menores (`§11.3`, UI-3).
 * El alta exige `Idempotency-Key` (ULID, `RN-ACAD-169`); la corrección, `version` (`RN-ACAD-170`).
 */
import { apiFetch } from '@/api/client'
import type { AttendanceRoll, DaySheet, MarkInput, PublicId } from '../types'

const NO_STORE: RequestInit = { cache: 'no-store' }

export interface DaySheetParams {
  /** `AAAA-MM-DD`; sin ella, hoy en la zona del centro. */
  date?: string
  group?: PublicId
}

/** `GET /attendance/day-sheet` (`asistencia.leer`). `group` fuera de ámbito responde `404`, igual que inexistente. */
export function getDaySheet(params: DaySheetParams = {}): Promise<DaySheet> {
  const query = new URLSearchParams()

  if (params.date) query.set('date', params.date)
  if (params.group) query.set('group', params.group)

  const qs = query.toString()

  return apiFetch<DaySheet>(`/attendance/day-sheet${qs ? `?${qs}` : ''}`, NO_STORE)
}

/** `GET /attendance-rolls/{public_id}` (`asistencia.leer`): detalle con `roster` (la lista guardada) y `version`. */
export function getAttendanceRoll(publicId: PublicId): Promise<AttendanceRoll> {
  return apiFetch<AttendanceRoll>(`/attendance-rolls/${encodeURIComponent(publicId)}`, NO_STORE)
}

export interface AttendanceRollCreate {
  group: PublicId
  date: string
  timetable_session: PublicId | null
  recorded_at?: string
  marks: MarkInput[]
}

/** `POST /attendance-rolls` (`asistencia.crear`, `Idempotency-Key` obligatoria). */
export function createAttendanceRoll(
  payload: AttendanceRollCreate,
  idempotencyKey: string,
): Promise<AttendanceRoll> {
  return apiFetch<AttendanceRoll>('/attendance-rolls', {
    method: 'POST',
    headers: { 'Idempotency-Key': idempotencyKey },
    body: JSON.stringify(payload),
  })
}

export interface AttendanceRollUpdate {
  version: number
  recorded_at?: string
  marks: MarkInput[]
}

/** `PUT /attendance-rolls/{public_id}` (`asistencia.actualizar`): conjunto completo de marcas y la versión leída. */
export function updateAttendanceRoll(
  publicId: PublicId,
  payload: AttendanceRollUpdate,
): Promise<AttendanceRoll> {
  return apiFetch<AttendanceRoll>(`/attendance-rolls/${encodeURIComponent(publicId)}`, {
    method: 'PUT',
    body: JSON.stringify(payload),
  })
}
