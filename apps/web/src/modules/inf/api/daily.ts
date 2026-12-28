/**
 * `docs/modulos/REQ-INF/api.md §2` (`REQ-INF-003`, `1.18-e1b`): parte diario. **El día, el detalle y el histórico son lecturas
 * auditadas** (`RN-INF-30`): solo se llaman por una acción explícita del usuario (`funcional.md §13.6.2` punto 4).
 */
import { apiFetch } from '@/api/client'
import type {
  CreatedEntry,
  DailyEntry,
  DailyHistory,
  DailyLog,
  DayRow,
  EntryFields,
  EntryInput,
  Mood,
  PublicId,
} from '../types'
import { id, query, remove, send } from './shared'

export const getDailyDay = (group: PublicId, date: string) =>
  apiFetch<{ data: DayRow[] }>(`/infant-daily-logs/day${query({ group, date })}`)

export const getDailyLog = (publicId: PublicId) =>
  apiFetch<DailyLog>(`/infant-daily-logs/${id(publicId)}`)

export const getDailyHistory = (params: { student: PublicId; cursor?: string; limit?: number }) =>
  apiFetch<DailyHistory>(`/infant-daily-logs${query(params)}`)

export const createDailyLog = (body: {
  enrollment: PublicId
  date: string
  mood: Mood | null
  day_notes: string | null
}) => send<DailyLog>('/infant-daily-logs', 'POST', body)

export const updateDailyLog = (
  publicId: PublicId,
  body: { mood: Mood | null; day_notes: string | null },
) => send<DailyLog>(`/infant-daily-logs/${id(publicId)}`, 'PATCH', body)

export const deleteDailyLog = (publicId: PublicId) => remove(`/infant-daily-logs/${id(publicId)}`)

/** `RN-INF-27`: el mismo `client_ref` al reintentar el mismo contenido. */
export const createEntry = (
  body: EntryInput & { enrollment: PublicId; date: string; client_ref: string },
) => send<CreatedEntry>('/infant-daily-log-entries', 'POST', body)

export const updateEntry = (publicId: PublicId, body: EntryFields) =>
  send<DailyEntry>(`/infant-daily-log-entries/${id(publicId)}`, 'PATCH', body)

export const deleteEntry = (publicId: PublicId) =>
  remove(`/infant-daily-log-entries/${id(publicId)}`)

export const bulkEntries = (
  body: {
    group: PublicId
    date: string
    entries: EntryInput[]
    excluded_enrollments: PublicId[]
  },
  idempotencyKey: string,
) =>
  send<{ affected: number; excluded: number }>('/infant-daily-logs/bulk-entries', 'POST', body, {
    'Idempotency-Key': idempotencyKey,
  })

export const publishDailyLog = (publicId: PublicId) =>
  send<DailyLog>(`/infant-daily-logs/${id(publicId)}/publication`, 'POST', {})

export const publishDailyGroup = (group: PublicId, date: string) =>
  send<{ published: number }>('/infant-daily-logs/group-publication', 'POST', { group, date })
