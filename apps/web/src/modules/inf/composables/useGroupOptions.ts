/**
 * `funcional.md §13.6.2` punto 3 (`CA-INF-137`): cómo se elige grupo. Con `ciclo_infantil.leer`, los grupos con tramo; si no,
 * los de las etapas de Infantil de régimen privado, por `acad` (`estructura_academica.leer`). Sin ninguno de los dos no hay forma
 * de elegir: la pantalla avisa y no pide nada a la API. Son lecturas de configuración, sin datos personales.
 */
import { computed, ref, shallowRef } from 'vue'
import { listCourses, listEducationLevels, listGroups } from '@/modules/acad/api'
import { resolveErrorState, type ShellErrorState } from '@/layouts/errorState'
import { listInfantGroups } from '../api'
import type { PublicId } from '../types'
import { allPages } from './allPages'
import { usePermissions } from './usePermissions'

export interface GroupOption {
  public_id: PublicId
  name: string
}

export function useGroupOptions() {
  const { can } = usePermissions()
  const byCycle = computed(() => can('ciclo_infantil.leer'))
  const canPick = computed(() => byCycle.value || can('estructura_academica.leer'))

  const groups = shallowRef<GroupOption[]>([])
  const loading = ref(false)
  const error = ref<ShellErrorState | null>(null)
  let sequence = 0

  async function load(year: string): Promise<void> {
    const current = ++sequence

    groups.value = []
    error.value = null

    if (!canPick.value) return

    loading.value = true

    try {
      let next: GroupOption[]

      if (byCycle.value) {
        next = (await listInfantGroups(year)).data.flatMap((row) =>
          row.group ? [{ public_id: row.group.public_id, name: row.group.name }] : [],
        )
      } else {
        const base = { academic_year: year, per_page: 100 }
        const [stages, courses, all] = await Promise.all([
          allPages((page) =>
            listEducationLevels({ ...base, page, stage: ['infantil'], regime: ['privado'] }),
          ),
          allPages((page) => listCourses({ ...base, page })),
          allPages((page) => listGroups({ ...base, page })),
        ])
        const stageIds = new Set(stages.map((stage) => stage.public_id))
        const courseIds = new Set(
          courses.filter((c) => stageIds.has(c.education_level)).map((c) => c.public_id),
        )

        next = all
          .filter((group) => courseIds.has(group.course))
          .map((group) => ({ public_id: group.public_id, name: group.name }))
      }

      if (current === sequence) groups.value = next
    } catch (err) {
      if (current === sequence) error.value = resolveErrorState(err) ?? { kind: 'unexpected' }
    } finally {
      if (current === sequence) loading.value = false
    }
  }

  return { canPick, groups, loading, error, load }
}
