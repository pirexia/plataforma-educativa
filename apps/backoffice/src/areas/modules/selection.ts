/**
 * P-32 (`RN-BO-81`): selección **explícita** de centros hecha en el inventario. Solo en memoria (`CA-BOUI-009`), se conserva al
 * paginar o filtrar y se vacía al cerrar la sesión.
 */
import { computed, ref, watch } from 'vue'

import { me } from '@/session/session'

export interface SelectedTenant {
  publicId: string
  name: string
}

const selected = ref<SelectedTenant[]>([])

export const selectedTenants = computed(() => selected.value)

export const isSelected = (publicId: string): boolean =>
  selected.value.some((tenant) => tenant.publicId === publicId)

export function setSelected(tenant: SelectedTenant, value: boolean): void {
  const others = selected.value.filter((entry) => entry.publicId !== tenant.publicId)

  selected.value = value ? [...others, tenant] : others
}

export function clearSelection(): void {
  selected.value = []
}

watch(me, (value) => {
  if (value === null) {
    clearSelection()
  }
})
