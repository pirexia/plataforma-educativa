/**
 * `REQ-CALIF/api.md §2`, `§3` (`1.16-d2`, `interfaz-1.16-d.md §6`): rejilla de calificaciones y elementos ponderados de
 * una clase. Cada lectura deja una fila `read` en el servidor: se piden solo por acción del usuario (`IU-2`).
 */
import { apiFetch } from '@/api/client'
import type {
  AcademicRecord,
  ComponentGradeWrite,
  ComponentRow,
  ComponentsView,
  ComponentWrite,
  GradeGrid,
  GradeWrite,
  GradingComponent,
  PublicId,
  SavedGrades,
} from '../types'
import { query } from './query'

const base = (evaluation: PublicId): string =>
  `/group-evaluations/${encodeURIComponent(evaluation)}`

const clase = (evaluation: PublicId, subject: PublicId): string =>
  `${base(evaluation)}/subjects/${encodeURIComponent(subject)}`

export async function getGradeGrid(evaluation: PublicId, subject: PublicId): Promise<GradeGrid> {
  return (await apiFetch<{ data: GradeGrid }>(`${base(evaluation)}/grades${query({ subject })}`))
    .data
}

export async function putGrades(
  evaluation: PublicId,
  subject: PublicId,
  grades: GradeWrite[],
): Promise<SavedGrades> {
  return (
    await apiFetch<{ data: SavedGrades }>(`${clase(evaluation, subject)}/grades`, {
      method: 'PUT',
      body: JSON.stringify({ grades }),
    })
  ).data
}

export async function getComponents(
  evaluation: PublicId,
  subject: PublicId,
): Promise<ComponentsView> {
  return (await apiFetch<{ data: ComponentsView }>(`${clase(evaluation, subject)}/components`)).data
}

export async function putComponents(
  evaluation: PublicId,
  subject: PublicId,
  components: ComponentWrite[],
): Promise<{ components: GradingComponent[] }> {
  return (
    await apiFetch<{ data: { components: GradingComponent[] } }>(
      `${clase(evaluation, subject)}/components`,
      { method: 'PUT', body: JSON.stringify({ components }) },
    )
  ).data
}

export async function putComponentGrades(
  evaluation: PublicId,
  subject: PublicId,
  grades: ComponentGradeWrite[],
): Promise<{ rows: ComponentRow[] }> {
  return (
    await apiFetch<{ data: { rows: ComponentRow[] } }>(
      `${clase(evaluation, subject)}/component-grades`,
      { method: 'PUT', body: JSON.stringify({ grades }) },
    )
  ).data
}

/** `GET /students/{id}/academic-record` (`calificacion.leer`): una fila `read` por petición (`IU-2`). */
export async function getAcademicRecord(
  student: PublicId,
  academicYear?: PublicId,
): Promise<AcademicRecord> {
  return (
    await apiFetch<{ data: AcademicRecord }>(
      `/students/${encodeURIComponent(student)}/academic-record${query({ academic_year: academicYear })}`,
    )
  ).data
}
