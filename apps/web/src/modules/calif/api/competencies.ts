/**
 * `REQ-CALIF/competencias-1.16-c.md §7` (`1.16-e1`): catálogo de competencias y plantillas. Permisos
 * `configuracion_evaluacion.*`.
 */
import { apiFetch } from '@/api/client'
import type {
  Competency,
  CompetencyCatalog,
  CompetencyCatalogDetail,
  CompetencyTemplate,
  Paginated,
  PublicId,
  TemplateImportResult,
} from '../types'
import { query } from './query'

const catalogs = (id?: PublicId): string =>
  id === undefined ? '/competency-catalogs' : `/competency-catalogs/${encodeURIComponent(id)}`

const competency = (id: PublicId): string => `/competencies/${encodeURIComponent(id)}`

export function listCompetencyCatalogs(params: {
  academic_year?: PublicId
  page?: number
  per_page?: number
}): Promise<Paginated<CompetencyCatalog>> {
  return apiFetch<Paginated<CompetencyCatalog>>(`${catalogs()}${query(params)}`)
}

export function getCompetencyCatalog(id: PublicId): Promise<CompetencyCatalogDetail> {
  return apiFetch<CompetencyCatalogDetail>(catalogs(id))
}

export function createCompetencyCatalog(payload: {
  education_level: PublicId
  grading_scale: PublicId | null
}): Promise<CompetencyCatalogDetail> {
  return apiFetch<CompetencyCatalogDetail>(catalogs(), {
    method: 'POST',
    body: JSON.stringify(payload),
  })
}

export function updateCompetencyCatalog(
  id: PublicId,
  gradingScale: PublicId | null,
): Promise<CompetencyCatalogDetail> {
  return apiFetch<CompetencyCatalogDetail>(catalogs(id), {
    method: 'PATCH',
    body: JSON.stringify({ grading_scale: gradingScale }),
  })
}

export function deleteCompetencyCatalog(id: PublicId): Promise<void> {
  return apiFetch<void>(catalogs(id), { method: 'DELETE' })
}

export function listCompetencyTemplates(stage: string): Promise<{ data: CompetencyTemplate[] }> {
  return apiFetch<{ data: CompetencyTemplate[] }>(`/competency-templates${query({ stage })}`)
}

/** No devuelve el catálogo: hay que volver a pedirlo. */
export function importCompetencyTemplate(id: PublicId): Promise<TemplateImportResult> {
  return apiFetch<TemplateImportResult>(`${catalogs(id)}/template-import`, { method: 'POST' })
}

export interface CompetencyCreate {
  code: string
  name_translations: Record<string, string>
  position?: number
}

export function createCompetency(
  catalog: PublicId,
  payload: CompetencyCreate,
): Promise<Competency> {
  return apiFetch<Competency>(`${catalogs(catalog)}/competencies`, {
    method: 'POST',
    body: JSON.stringify(payload),
  })
}

export interface CompetencyUpdate {
  code?: string
  name_translations?: Record<string, string | null>
  position?: number
}

export function updateCompetency(id: PublicId, payload: CompetencyUpdate): Promise<Competency> {
  return apiFetch<Competency>(competency(id), { method: 'PATCH', body: JSON.stringify(payload) })
}

export function deleteCompetency(id: PublicId): Promise<void> {
  return apiFetch<void>(competency(id), { method: 'DELETE' })
}

export interface DescriptorWrite {
  public_id?: PublicId
  code: string
  description_translations: Record<string, string | null>
}

/** El conjunto **completo** en el orden mostrado; lo que no viaja se borra. */
export function putCompetencyDescriptors(
  id: PublicId,
  descriptors: DescriptorWrite[],
): Promise<Competency> {
  return apiFetch<Competency>(`${competency(id)}/descriptors`, {
    method: 'PUT',
    body: JSON.stringify({ descriptors }),
  })
}
