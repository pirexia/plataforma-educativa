/**
 * `REQ-CALIF/competencias-1.16-c.md §7` (`1.16-e2`): rejilla de valoraciones por competencia. Cada lectura deja una fila
 * `read` en el servidor: se pide solo por acción del usuario (`IU-2`).
 */
import { apiFetch } from '@/api/client'
import type {
  CompetencyResultsGrid,
  CompetencyResultWrite,
  PublicId,
  SavedCompetencyResults,
} from '../types'

const path = (evaluation: PublicId): string =>
  `/group-evaluations/${encodeURIComponent(evaluation)}/competency-results`

export async function getCompetencyResults(evaluation: PublicId): Promise<CompetencyResultsGrid> {
  return (await apiFetch<{ data: CompetencyResultsGrid }>(path(evaluation))).data
}

export async function putCompetencyResults(
  evaluation: PublicId,
  results: CompetencyResultWrite[],
): Promise<SavedCompetencyResults> {
  return (
    await apiFetch<{ data: SavedCompetencyResults }>(path(evaluation), {
      method: 'PUT',
      body: JSON.stringify({ results }),
    })
  ).data
}
