<script setup lang="ts">
/**
 * `asistencia.md §9.2`, `CA-ACAD-177` (`REQ-ACAD-003`). Control de tres estados de un alumno: grupo de botones de opción
 * (`radiogroup`) con nombre accesible «Asistencia de {nombre}», objetivo táctil de al menos 44 × 44 px y estado comunicado con
 * **texto e icono**, nunca solo con color (WCAG 1.4.1, 2.5.1, 2.5.8). Sin gestos como única vía. Sin fotografía (`RN-ACAD-162`).
 */
import { Check, Clock, X } from '@lucide/vue'
import { useT } from '@/i18n'
import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group'
import type { MarkState } from '../composables/useRollForm'

const props = defineProps<{ id: string; name: string; modelValue: MarkState; disabled?: boolean }>()
const emit = defineEmits<{ 'update:modelValue': [value: MarkState] }>()
const t = useT()

const options = [
  { value: 'presente', icon: Check },
  { value: 'falta', icon: X },
  { value: 'retraso', icon: Clock },
] as const

function onUpdate(value: unknown): void {
  if (value === 'presente' || value === 'falta' || value === 'retraso') {
    emit('update:modelValue', value)
  }
}
</script>

<template>
  <RadioGroup
    :model-value="props.modelValue"
    :aria-label="t('asistencia.roll.markLabel', { name: props.name })"
    :disabled="props.disabled"
    class="grid-cols-3 gap-1"
    orientation="horizontal"
    @update:model-value="onUpdate"
  >
    <label
      v-for="option in options"
      :key="option.value"
      :for="`${props.id}-${option.value}`"
      class="border-border has-data-checked:border-primary-on-background has-data-checked:bg-secondary has-data-checked:font-semibold flex min-h-11 min-w-11 cursor-pointer items-center justify-center gap-1.5 rounded-md border px-2 text-sm"
    >
      <RadioGroupItem :id="`${props.id}-${option.value}`" :value="option.value" />
      <component :is="option.icon" class="size-4 shrink-0" aria-hidden="true" />
      <span>{{ t(`asistencia.roll.type.${option.value}`) }}</span>
    </label>
  </RadioGroup>
</template>
