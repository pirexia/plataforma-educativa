/**
 * REQ-PRL-004 / REQ-FAM-UNIT-005 (paso 1.14c-b, `REQ-PRL/api.md §8.9`). Autorizaciones de salida autónoma del menor y
 * reglas de edad mínima por etapa, en la forma de `apps/api/openapi/paths/fam-unit.yaml` (rutas `autonomous-exit-*`).
 * Permisos: `salida_autonoma.*` y `regla_salida_autonoma.*`; la interfaz oculta, el servidor decide (`INV-002`).
 * Ninguna de estas lecturas escribe auditoría de lectura (`RN-PRL-31`).
 */
import { apiFetch } from '@/api/client'
import type {
  AutonomousExitAgeRule,
  AutonomousExitAuthorization,
  AutonomousExitStage,
  AutonomousExitStatus,
  CreateAutonomousExitAuthorizationBody,
  Paginated,
  PublicId,
} from '../types'
import { buildQuery, encode } from './query'

/** Lecturas con datos de menores: el navegador no las guarda en su caché HTTP (UI-3). */
const NO_STORE: RequestInit = { cache: 'no-store' }

export interface ListAutonomousExitAuthorizationsParams {
  /** Uno o varios `public_id` de persona de alumno separados por coma. */
  student_person?: string
  status?: AutonomousExitStatus
  page?: number
  per_page?: number
}

/** `GET /autonomous-exit-authorizations` (`salida_autonoma.leer`), `created_at` descendente. */
export function listAutonomousExitAuthorizations(
  params: ListAutonomousExitAuthorizationsParams = {},
): Promise<Paginated<AutonomousExitAuthorization>> {
  return apiFetch<Paginated<AutonomousExitAuthorization>>(
    `/autonomous-exit-authorizations${buildQuery({ ...params })}`,
    NO_STORE,
  )
}

/** `POST /autonomous-exit-authorizations` (`salida_autonoma.crear`): `201`. */
export function createAutonomousExitAuthorization(
  body: CreateAutonomousExitAuthorizationBody,
): Promise<AutonomousExitAuthorization> {
  return apiFetch<AutonomousExitAuthorization>('/autonomous-exit-authorizations', {
    method: 'POST',
    body: JSON.stringify(body),
  })
}

/** `POST /autonomous-exit-authorizations/{publicId}/withdrawal` (`salida_autonoma.actualizar`): irreversible. */
export function withdrawAutonomousExitAuthorization(
  publicId: PublicId,
  notes?: string,
): Promise<AutonomousExitAuthorization> {
  return apiFetch<AutonomousExitAuthorization>(
    `/autonomous-exit-authorizations/${encode(publicId)}/withdrawal`,
    {
      method: 'POST',
      body: JSON.stringify(notes === undefined || notes === '' ? {} : { notes }),
    },
  )
}

/** `GET /autonomous-exit-age-rules` (`regla_salida_autonoma.leer`): solo las etapas que tienen regla. */
export function listAutonomousExitAgeRules(): Promise<{ data: AutonomousExitAgeRule[] }> {
  return apiFetch<{ data: AutonomousExitAgeRule[] }>('/autonomous-exit-age-rules', NO_STORE)
}

/** `PUT /autonomous-exit-age-rules` (`regla_salida_autonoma.actualizar`): fija o cambia la edad de una etapa (1 a 18). */
export function putAutonomousExitAgeRule(
  stage: AutonomousExitStage | string,
  minAgeYears: number,
): Promise<AutonomousExitAgeRule> {
  return apiFetch<AutonomousExitAgeRule>('/autonomous-exit-age-rules', {
    method: 'PUT',
    body: JSON.stringify({ stage, min_age_years: minAgeYears }),
  })
}

/** `DELETE /autonomous-exit-age-rules/{publicId}` (`regla_salida_autonoma.actualizar`): `204`, borrado lógico. */
export function deleteAutonomousExitAgeRule(publicId: PublicId): Promise<null> {
  return apiFetch<null>(`/autonomous-exit-age-rules/${encode(publicId)}`, { method: 'DELETE' })
}
