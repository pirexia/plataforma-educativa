<script setup lang="ts">
/** Ánimo y observaciones del parte (`api.md §2`); la advertencia es la de `RN-INF-23`. */
import { computed } from 'vue'
import { useT } from '@/i18n'
import { Label } from '@/components/ui/label'
import { Textarea } from '@/components/ui/textarea'
import { MOODS } from '../types'
import ValueButtons from './ValueButtons.vue'

const NONE = 'sin_indicar'

defineProps<{
  prefix: string
  mood: string
  notes: string
  errors?: Record<string, string[]>
}>()

const emit = defineEmits<{ 'update:mood': [value: string]; 'update:notes': [value: string] }>()

const t = useT()

const options = computed(() => [
  { value: NONE, label: t('inf.mood.sin_indicar') },
  ...MOODS.map((value) => ({ value, label: t(`inf.mood.${value}`) })),
])
</script>

<template>
  <div class="flex flex-col gap-3">
    <ValueButtons
      :id="`${prefix}-mood`"
      :label="t('inf.daily.fields.mood')"
      :options="options"
      :model-value="mood || NONE"
      :invalid="Boolean(errors?.mood)"
      @update:model-value="(value) => emit('update:mood', value === NONE ? '' : value)"
    />
    <div class="flex flex-col gap-1">
      <Label :for="`${prefix}-notes`">{{ t('inf.daily.fields.day_notes') }}</Label>
      <Textarea
        :id="`${prefix}-notes`"
        maxlength="2000"
        :model-value="notes"
        :aria-describedby="`${prefix}-notes-warning`"
        @update:model-value="(value) => emit('update:notes', String(value))"
      />
      <p :id="`${prefix}-notes-warning`" class="text-muted-foreground text-sm">
        {{ t('inf.freeTextWarning') }}
      </p>
    </div>
  </div>
</template>
