<script setup lang="ts">
/**
 * `funcional.md §10`, `§13.6.2` punto 6 (`CA-INF-144`, `-150`): un vocabulario cerrado como botones (grupo de opción), sin
 * teclado; cada opción mide al menos 44 px con puntero grueso y la elegida se marca con el círculo, además del color.
 */
import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group'

const props = defineProps<{
  id: string
  label: string
  options: readonly { value: string; label: string }[]
  modelValue: string
  disabled?: boolean
  invalid?: boolean
}>()

const emit = defineEmits<{ 'update:modelValue': [value: string] }>()
</script>

<template>
  <fieldset class="flex flex-col gap-1">
    <legend class="mb-1 text-sm font-medium">{{ props.label }}</legend>
    <RadioGroup
      :model-value="props.modelValue"
      :aria-label="props.label"
      :disabled="props.disabled"
      :aria-invalid="props.invalid ? 'true' : undefined"
      orientation="horizontal"
      class="flex flex-wrap gap-2"
      @update:model-value="(value: unknown) => emit('update:modelValue', String(value))"
    >
      <label
        v-for="option in props.options"
        :key="option.value"
        :for="`${props.id}-${option.value}`"
        class="border-border has-data-checked:border-primary-on-background has-data-checked:bg-secondary has-data-checked:font-semibold flex min-h-9 min-w-11 cursor-pointer items-center justify-center gap-1.5 rounded-md border px-3 text-sm [@media(any-pointer:coarse)]:min-h-11"
      >
        <RadioGroupItem :id="`${props.id}-${option.value}`" :value="option.value" />
        <span>{{ option.label }}</span>
      </label>
    </RadioGroup>
  </fieldset>
</template>
