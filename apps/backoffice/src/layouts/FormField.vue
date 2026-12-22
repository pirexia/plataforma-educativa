<script setup lang="ts">
/** Etiqueta, control y error enlazado con `aria-describedby`/`aria-invalid` (WCAG 2.2 AA). */
import { computed } from 'vue'

import { Label } from '@/components/ui/label'

const props = defineProps<{ id: string; label: string; hint?: string; errors?: string[] }>()

const invalid = computed(() => (props.errors?.length ?? 0) > 0)
const describedBy = computed(
  () =>
    [props.hint ? `${props.id}-hint` : '', invalid.value ? `${props.id}-error` : '']
      .filter((id) => id !== '')
      .join(' ') || undefined,
)
</script>

<template>
  <div class="flex flex-col gap-1.5">
    <Label :for="id">{{ label }}</Label>
    <slot
      :control="{ id, 'aria-describedby': describedBy, 'aria-invalid': invalid || undefined }"
    />
    <p v-if="hint" :id="`${id}-hint`" class="text-muted-foreground text-sm">{{ hint }}</p>
    <p v-if="invalid" :id="`${id}-error`" class="text-destructive text-sm">
      {{ errors?.join(' ') }}
    </p>
  </div>
</template>
