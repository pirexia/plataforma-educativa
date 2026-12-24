<script setup lang="ts">
/**
 * `interfaz-1.16-d.md §5`, «Registro»: cierres, reaperturas y publicaciones de una evaluación. Motivo y autor solo si el
 * servidor los envía.
 */
import { ref, watch } from 'vue'
import {
  Sheet,
  SheetContent,
  SheetDescription,
  SheetHeader,
  SheetTitle,
} from '@/components/ui/sheet'
import { useDataTableFormatters } from '@/data-table'
import { useT } from '@/i18n'
import LoadingState from '@/layouts/components/LoadingState.vue'
import { listTransitions } from '../api'
import { actionErrorText } from '../composables/problem'
import type { GroupEvaluation, GroupEvaluationTransition } from '../types'

const props = defineProps<{ open: boolean; evaluation: GroupEvaluation | null }>()
const emit = defineEmits<{ 'update:open': [value: boolean] }>()

const t = useT()
const { formatDateTime } = useDataTableFormatters()
const entries = ref<GroupEvaluationTransition[]>([])
const loading = ref(false)
const error = ref('')

watch(
  () => [props.open, props.evaluation?.public_id],
  async () => {
    if (!props.open || !props.evaluation) return

    const id = props.evaluation.public_id

    entries.value = []
    error.value = ''
    loading.value = true

    try {
      const result = await listTransitions(id)

      if (props.evaluation?.public_id === id) entries.value = result.data
    } catch (err) {
      error.value = actionErrorText(err, t)
    } finally {
      loading.value = false
    }
  },
  { immediate: true },
)
</script>

<template>
  <Sheet :open="open" @update:open="emit('update:open', $event)">
    <SheetContent :close-label="t('calif.form.close')" data-slot="calif-transitions">
      <SheetHeader>
        <SheetTitle>
          {{
            t('calif.evaluations.log.title', {
              name: evaluation?.evaluation_period_name ?? '',
              group: evaluation?.group_name ?? '',
            })
          }}
        </SheetTitle>
        <SheetDescription>{{ t('calif.evaluations.log.description') }}</SheetDescription>
      </SheetHeader>
      <div class="flex flex-col gap-3 overflow-y-auto px-4 pb-4">
        <LoadingState v-if="loading" />
        <p v-else-if="error" role="alert" class="text-destructive text-sm">{{ error }}</p>
        <p v-else-if="entries.length === 0" class="text-muted-foreground text-sm">
          {{ t('calif.evaluations.log.empty') }}
        </p>
        <ol v-else class="flex flex-col gap-3">
          <li v-for="(entry, index) in entries" :key="index" class="border-border border-b pb-2">
            <p class="text-sm font-medium">
              {{ t(`calif.evaluations.log.kind.${entry.kind}`) }}
            </p>
            <p class="text-muted-foreground text-xs">{{ formatDateTime(entry.occurred_at) }}</p>
            <p v-if="entry.kind === 'cierre' && entry.missing_grades" class="text-sm">
              {{ t('calif.evaluations.log.missing', { count: entry.missing_grades }) }}
            </p>
            <p v-if="entry.reason" class="text-sm break-words">
              {{ t('calif.evaluations.log.reason', { reason: entry.reason }) }}
            </p>
            <p v-if="entry.actor" class="text-sm">
              {{ t('calif.evaluations.log.actor', { actor: entry.actor }) }}
            </p>
          </li>
        </ol>
      </div>
    </SheetContent>
  </Sheet>
</template>
