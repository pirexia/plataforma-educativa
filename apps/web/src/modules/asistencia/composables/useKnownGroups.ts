/**
 * `asistencia.md §9.1`: grupos que la pantalla puede ofrecer para elegir. Los de las sesiones del horario del usuario de hoy y, con
 * permiso de estructura, los del curso seleccionado. Es solo una ayuda: el servidor decide el ámbito (`INV-002`) y un grupo
 * fuera de él responde `404`. Módulo propio (`INV-007`): de `acad` solo se usa su `api/`.
 */
import { computed, ref, watch, type Ref } from 'vue'
import { listGroups } from '@/modules/acad/api'
import { getDaySheet } from '../api'
import { usePermissions } from './usePermissions'

export interface GroupOption {
  id: string
  name: string
}

export function useKnownGroups(yearId: Ref<string | null>) {
  const { can } = usePermissions()
  const known = ref<Map<string, string>>(new Map())

  async function load(): Promise<void> {
    const next = new Map<string, string>()

    try {
      for (const entry of (await getDaySheet()).entries) {
        if (entry.group) next.set(entry.group.public_id, entry.group.name)
      }
    } catch {
      // Ayuda para elegir; sin ella el usuario sigue pudiendo abrir un grupo por enlace.
    }

    if (can('estructura_academica.leer') && yearId.value) {
      try {
        const page = await listGroups({ academic_year: yearId.value, per_page: 100 })

        for (const item of page.data) next.set(item.public_id, item.name)
      } catch {
        // Idem.
      }
    }

    known.value = next
  }

  watch(yearId, () => void load(), { immediate: true })

  const options = computed<GroupOption[]>(() =>
    [...known.value.entries()]
      .map(([id, name]) => ({ id, name }))
      .sort((a, b) => a.name.localeCompare(b.name)),
  )

  return { options, reload: load }
}
