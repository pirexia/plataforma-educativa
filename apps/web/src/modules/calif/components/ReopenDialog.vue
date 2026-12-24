<script setup lang="ts">
/**
 * `interfaz-1.16-d.md §5`, `CA-CALIF-087`: reapertura con motivo obligatorio (1-500). Si la evaluación estaba publicada,
 * avisa de que se retira la publicación.
 */
import { ref, watch } from 'vue'
import { Button } from '@/components/ui/button'
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog'
import { Label } from '@/components/ui/label'
import { Textarea } from '@/components/ui/textarea'
import { useT } from '@/i18n'
import type { GroupEvaluation } from '../types'

const props = defineProps<{ open: boolean; evaluation: GroupEvaluation | null }>()
const emit = defineEmits<{
  'update:open': [value: boolean]
  confirm: [reason: string]
}>()

const t = useT()
const reason = ref('')
const invalid = ref(false)

watch(
  () => [props.open, props.evaluation?.public_id],
  () => {
    reason.value = ''
    invalid.value = false
  },
)

function submit(): void {
  const text = reason.value.trim()

  if (text === '' || text.length > 500) {
    invalid.value = true

    return
  }

  emit('update:open', false)
  emit('confirm', text)
}
</script>

<template>
  <Dialog :open="open" @update:open="emit('update:open', $event)">
    <DialogContent :close-label="t('calif.form.close')" data-slot="calif-reopen-form">
      <DialogHeader>
        <DialogTitle>
          {{
            t('calif.evaluations.reopen.title', {
              name: evaluation?.evaluation_period_name ?? '',
              group: evaluation?.group_name ?? '',
            })
          }}
        </DialogTitle>
        <DialogDescription>
          {{ t('calif.evaluations.reopen.description') }}
          <span v-if="evaluation?.published_at" data-slot="calif-reopen-published">
            {{ t('calif.evaluations.reopen.published') }}
          </span>
        </DialogDescription>
      </DialogHeader>

      <form class="flex flex-col gap-4" novalidate @submit.prevent="submit">
        <div class="flex flex-col gap-1.5">
          <Label for="calif-reopen-reason">{{ t('calif.evaluations.reopen.reason') }}</Label>
          <Textarea
            id="calif-reopen-reason"
            v-model="reason"
            required
            maxlength="500"
            :aria-invalid="invalid ? 'true' : undefined"
            :aria-describedby="invalid ? 'calif-reopen-error' : undefined"
          />
          <p v-if="invalid" id="calif-reopen-error" role="alert" class="text-destructive text-xs">
            {{ t('calif.evaluations.reopen.required') }}
          </p>
        </div>
        <DialogFooter>
          <Button type="button" variant="outline" @click="emit('update:open', false)">
            {{ t('calif.form.cancel') }}
          </Button>
          <Button type="submit">{{ t('calif.evaluations.reopen.submit') }}</Button>
        </DialogFooter>
      </form>
    </DialogContent>
  </Dialog>
</template>
