<script setup lang="ts">
/** Calendario del plan: fecha, entrada y salida de cada día (`api.md §4`, `RN-INF-60`). La validación es del servidor. */
import { useT } from '@/i18n'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import type { PlanDayInput } from '../types'

const props = defineProps<{
  prefix: string
  modelValue: PlanDayInput[]
  errors?: Record<string, string[]>
}>()

const emit = defineEmits<{ 'update:modelValue': [value: PlanDayInput[]] }>()

const t = useT()

const patch = (index: number, change: Partial<PlanDayInput>): void =>
  emit(
    'update:modelValue',
    props.modelValue.map((day, i) => (i === index ? { ...day, ...change } : day)),
  )

const add = (): void =>
  emit('update:modelValue', [
    ...props.modelValue,
    { date: '', planned_entry: '', planned_exit: '' },
  ])

const drop = (index: number): void =>
  emit(
    'update:modelValue',
    props.modelValue.filter((_, i) => i !== index),
  )

const invalid = (index: number, field: string): 'true' | undefined =>
  props.errors?.[`days.${index}.${field}`] ? 'true' : undefined
</script>

<template>
  <fieldset class="flex flex-col gap-2">
    <legend class="mb-1 text-sm font-medium">{{ t('inf.adaptation.calendar') }}</legend>
    <div
      v-for="(day, index) in modelValue"
      :key="index"
      data-slot="inf-day-row"
      class="border-border flex flex-wrap items-end gap-2 rounded-lg border p-2"
    >
      <div class="flex flex-col gap-1">
        <Label :for="`${prefix}-date-${index}`">{{ t('inf.adaptation.date') }}</Label>
        <Input
          :id="`${prefix}-date-${index}`"
          type="date"
          :model-value="day.date"
          :aria-invalid="invalid(index, 'date')"
          @update:model-value="(v) => patch(index, { date: String(v) })"
        />
      </div>
      <div class="flex flex-col gap-1">
        <Label :for="`${prefix}-entry-${index}`">{{ t('inf.adaptation.entry') }}</Label>
        <Input
          :id="`${prefix}-entry-${index}`"
          type="time"
          :model-value="day.planned_entry"
          :aria-invalid="invalid(index, 'planned_entry')"
          @update:model-value="(v) => patch(index, { planned_entry: String(v) })"
        />
      </div>
      <div class="flex flex-col gap-1">
        <Label :for="`${prefix}-exit-${index}`">{{ t('inf.adaptation.exit') }}</Label>
        <Input
          :id="`${prefix}-exit-${index}`"
          type="time"
          :model-value="day.planned_exit"
          :aria-invalid="invalid(index, 'planned_exit')"
          @update:model-value="(v) => patch(index, { planned_exit: String(v) })"
        />
      </div>
      <Button type="button" variant="outline" size="sm" @click="drop(index)">
        {{ t('inf.adaptation.removeDay')
        }}<span class="sr-only">: {{ day.date || index + 1 }}</span>
      </Button>
    </div>
    <div>
      <Button type="button" variant="outline" size="sm" @click="add">
        {{ t('inf.adaptation.addDay') }}
      </Button>
    </div>
  </fieldset>
</template>
