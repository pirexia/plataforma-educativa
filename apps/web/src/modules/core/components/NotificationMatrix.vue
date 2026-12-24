<script setup lang="ts">
/**
 * Categorías × canales (REQ-CORE-007): un grupo por categoría con una casilla etiquetada por canal; a 320 px se apila sin
 * desplazamiento horizontal. No es una tabla de datos (`RN-CORE-53`). Las celdas fijas se ven como no modificables, con
 * texto además del estado de la casilla (nunca solo color).
 */
import { computed } from 'vue'
import { useT } from '@/i18n'
import { Checkbox } from '@/components/ui/checkbox'
import { Label } from '@/components/ui/label'
import { cellKey } from '../notificationCells'
import type { NotificationCategory, NotificationCell } from '../types'

const props = defineProps<{
  idPrefix: string
  cells: readonly (NotificationCell & { optional?: boolean })[]
  values: Readonly<Record<string, boolean>>
}>()

const emit = defineEmits<{ change: [key: string, enabled: boolean] }>()

const t = useT()

const groups = computed(() => {
  const categories = [...new Set(props.cells.map((cell) => cell.category))]

  return categories.map((category) => {
    const cells = props.cells.filter((cell) => cell.category === category)

    return { category, cells, fixed: cells.some((cell) => cell.optional === false) }
  })
})

function fixedText(category: NotificationCategory): string {
  return category === 'informativa_comercial'
    ? t('core.notificationPreferences.unavailable')
    : t('core.notificationPreferences.alwaysOn')
}
</script>

<template>
  <div class="flex flex-col gap-3">
    <fieldset
      v-for="group in groups"
      :key="group.category"
      :data-category="group.category"
      :aria-describedby="group.fixed ? `${idPrefix}-${group.category}-fixed` : undefined"
      class="border-border flex flex-col gap-2 rounded-md border p-3"
    >
      <legend class="px-1 text-sm font-medium">
        {{ t(`core.notificationPreferences.category.${group.category}`) }}
      </legend>
      <p
        v-if="group.fixed"
        :id="`${idPrefix}-${group.category}-fixed`"
        class="text-muted-foreground text-xs"
      >
        {{ fixedText(group.category) }}
      </p>
      <div class="flex flex-wrap gap-x-6">
        <div
          v-for="cell in group.cells"
          :key="cell.channel"
          class="flex min-h-11 items-center gap-2"
        >
          <Checkbox
            :id="`${idPrefix}-${group.category}-${cell.channel}`"
            :model-value="values[cellKey(cell)]"
            :disabled="cell.optional === false"
            @update:model-value="
              (value: boolean | 'indeterminate') => emit('change', cellKey(cell), value === true)
            "
          />
          <Label :for="`${idPrefix}-${group.category}-${cell.channel}`">
            {{ t(`core.notificationPreferences.channel.${cell.channel}`) }}
          </Label>
        </div>
      </div>
    </fieldset>
  </div>
</template>
