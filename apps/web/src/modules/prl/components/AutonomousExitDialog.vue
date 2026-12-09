<script setup lang="ts">
/**
 * `docs/modulos/REQ-PRL/funcional.md` «Paso `1.14c`» §8 (fila Conserjería), `RN-PRL-26`, `CA-PRL-058` (`1.14c-b` T2). Diálogo de
 * confirmación de la **salida autónoma**: `POST /student-movements` con `exit_mode = autonoma`, sin `picked_up_by` ni
 * `verification_method` (nadie recoge al alumno y no hay identidad que verificar). El botón que lo abre solo existe si la lista
 * de puerta dijo `autonomous_exit_allowed` y con `entrega_menor.crear`; el servidor decide igualmente al registrar (el
 * indicador es informativo, `RN-PRL-27`). `422 prl.movement.autonomous_exit_not_authorized`: un solo texto **sin motivo**
 * (la SPA lo traduce a partir del código), sin registrar nada y con «Volver a cargar la lista». Idempotencia (`RN-PRL-09`):
 * una `Idempotency-Key` por intento, descartada al cerrar. `prl` no importa de `fam-unit` (`AR-11`).
 */
import { computed, ref, watch } from 'vue'
import { useT } from '@/i18n'
import { Button } from '@/components/ui/button'
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog'
import { createStudentMovement } from '../api'
import { describeFailure, type SubmitFailure } from '../composables/submitError'
import { useIdempotencyKey } from '../composables/useIdempotencyKey'
import type { StudentMovement, StudentMovementCreate } from '../types'

const props = defineProps<{ open: boolean; studentPerson: string }>()
const emit = defineEmits<{
  'update:open': [value: boolean]
  recorded: [movement: StudentMovement]
  reload: []
}>()

const t = useT()
const idempotency = useIdempotencyKey()

const busy = ref(false)
const failure = ref<SubmitFailure | null>(null)
/** `422 autonomous_exit_not_authorized` o `409`: no se puede reintentar con este diálogo. */
const locked = ref<'rejected' | 'mismatch' | null>(null)

watch(
  () => props.open,
  (open) => {
    idempotency.reset()

    if (open) {
      failure.value = null
      locked.value = null
      busy.value = false
    }
  },
  { immediate: true },
)

const body = computed<StudentMovementCreate>(() => ({
  student_person: props.studentPerson,
  direction: 'salida',
  exit_mode: 'autonoma',
  delivered_by: null,
  off_schedule: false,
  off_schedule_reason: null,
  notes: null,
}))

const message = computed<string | null>(() => {
  const current = failure.value

  if (current === null) return null

  if (locked.value === 'rejected') return t('prl.autonomousExit.notAuthorized')

  if (current.status === 429) {
    const wait =
      current.retryAfter !== null
        ? ` ${t('prl.errors.retryAfter', { seconds: current.retryAfter })}`
        : ''

    return `${current.message ?? t('prl.errors.unexpected')}${wait}`
  }

  return current.message ?? t('prl.errors.unexpected')
})

async function submit(): Promise<void> {
  if (busy.value || locked.value !== null) return

  failure.value = null

  const payload = body.value

  busy.value = true

  try {
    const movement = await createStudentMovement(payload, idempotency.keyFor(payload))

    emit('recorded', movement)
    emit('update:open', false)
  } catch (err) {
    const described = describeFailure(err)

    failure.value = described

    if (described.codes.some((code) => code.endsWith('.autonomous_exit_not_authorized'))) {
      locked.value = 'rejected'
    } else if (described.status === 409) {
      locked.value = 'mismatch'
    }
  } finally {
    busy.value = false
  }
}

function reloadList(): void {
  emit('reload')
  emit('update:open', false)
}
</script>

<template>
  <Dialog :open="open" @update:open="emit('update:open', $event)">
    <DialogContent :close-label="t('prl.form.close')" data-slot="prl-autonomous-exit-dialog">
      <DialogHeader>
        <DialogTitle>{{ t('prl.autonomousExit.dialogTitle') }}</DialogTitle>
        <DialogDescription>{{ t('prl.autonomousExit.dialogDescription') }}</DialogDescription>
      </DialogHeader>

      <form class="flex flex-col gap-4" novalidate @submit.prevent="submit">
        <div v-if="message" role="alert" class="flex flex-col gap-2">
          <p class="text-destructive text-sm font-medium">{{ message }}</p>
          <div v-if="locked !== null">
            <Button type="button" variant="outline" class="min-h-11" @click="reloadList">
              {{ t('prl.door.reload') }}
            </Button>
          </div>
        </div>

        <DialogFooter>
          <Button
            type="button"
            variant="outline"
            class="min-h-11"
            @click="emit('update:open', false)"
          >
            {{ t('prl.movement.cancel') }}
          </Button>
          <Button type="submit" class="min-h-11" :disabled="busy || locked !== null">
            {{ t('prl.autonomousExit.confirm') }}
          </Button>
        </DialogFooter>
      </form>
    </DialogContent>
  </Dialog>
</template>
