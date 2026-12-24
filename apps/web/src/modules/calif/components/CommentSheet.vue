<script setup lang="ts">
/**
 * `interfaz-1.16-d.md §6.3`, `OPEN-CALIF-27`: comentario de una calificación en un panel lateral, con el aviso de que no
 * incluya datos de salud ni de necesidades educativas. «Aceptar» solo cambia el borrador: se guarda con «Guardar».
 */
import { ref, watch } from 'vue'
import { TriangleAlert } from '@lucide/vue'
import { Button } from '@/components/ui/button'
import { Label } from '@/components/ui/label'
import {
  Sheet,
  SheetContent,
  SheetDescription,
  SheetFooter,
  SheetHeader,
  SheetTitle,
} from '@/components/ui/sheet'
import { Textarea } from '@/components/ui/textarea'
import { useT } from '@/i18n'

const props = defineProps<{ open: boolean; student: string; comment: string }>()
const emit = defineEmits<{ 'update:open': [value: boolean]; accept: [comment: string] }>()

const t = useT()
const text = ref('')

watch(
  () => [props.open, props.student],
  () => {
    text.value = props.comment
  },
  { immediate: true },
)

function accept(): void {
  emit('accept', text.value)
  emit('update:open', false)
}
</script>

<template>
  <Sheet :open="open" @update:open="emit('update:open', $event)">
    <SheetContent :close-label="t('calif.form.close')" data-slot="calif-comment">
      <SheetHeader>
        <SheetTitle>{{ t('calif.grading.comment.title', { student }) }}</SheetTitle>
        <SheetDescription>{{ t('calif.grading.comment.description') }}</SheetDescription>
      </SheetHeader>
      <form class="flex flex-col gap-3 overflow-y-auto px-4" @submit.prevent="accept">
        <p
          id="calif-comment-warning"
          data-slot="calif-health-warning"
          class="border-border bg-muted flex gap-2 rounded-lg border px-3 py-2 text-sm font-medium"
        >
          <TriangleAlert class="size-4 shrink-0" aria-hidden="true" />
          {{ t('calif.grading.comment.warning') }}
        </p>
        <div class="flex flex-col gap-1.5">
          <Label for="calif-comment-text">{{ t('calif.grading.comment.label') }}</Label>
          <Textarea
            id="calif-comment-text"
            v-model="text"
            rows="8"
            maxlength="2000"
            aria-describedby="calif-comment-warning"
          />
        </div>
        <SheetFooter class="px-0">
          <Button type="submit">{{ t('calif.grading.comment.accept') }}</Button>
          <Button type="button" variant="outline" @click="emit('update:open', false)">
            {{ t('calif.form.cancel') }}
          </Button>
        </SheetFooter>
      </form>
    </SheetContent>
  </Sheet>
</template>
