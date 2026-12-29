/**
 * `funcional.md §13.7.2` punto 5: los períodos de evaluación de la etapa de un grupo, si se pueden leer la estructura y los
 * períodos. Son configuración sin datos personales.
 */
import { computed, shallowRef } from 'vue'
import { listAcademicPeriods, listCourses, listGroups } from '@/modules/acad/api'
import type { PublicId } from '../types'
import { allPages } from './allPages'
import { usePermissions } from './usePermissions'

export interface PeriodOption {
  public_id: PublicId
  name: string
}

export function usePeriods() {
  const { can } = usePermissions()
  const canRead = computed(
    () => can('estructura_academica.leer') && can('configuracion_academica.leer'),
  )
  const periods = shallowRef<PeriodOption[]>([])
  let sequence = 0

  async function load(year: PublicId | null, group: PublicId): Promise<void> {
    const current = ++sequence

    periods.value = []

    if (!canRead.value || !year || !group) return

    try {
      const base = { academic_year: year, per_page: 100 }
      const [groups, courses] = await Promise.all([
        allPages((page) => listGroups({ ...base, page })),
        allPages((page) => listCourses({ ...base, page })),
      ])
      const course = groups.find((item) => item.public_id === group)?.course
      const level = courses.find((item) => item.public_id === course)?.education_level

      if (!level || current !== sequence) return

      const next = await allPages((page) =>
        listAcademicPeriods({ ...base, page, education_level: [level] }),
      )

      if (current === sequence) {
        periods.value = next.map((item) => ({ public_id: item.public_id, name: item.name }))
      }
    } catch {
      // Sin períodos no hay filtro ni informe de período; el servidor valida el alta igualmente.
    }
  }

  return { canRead, periods, load }
}
