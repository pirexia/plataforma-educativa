<script setup lang="ts">
/**
 * REQ-PRL-004 (`1.14c-b`, `CA-PRL-057`). Fija o cambia la edad mínima de salida autónoma de una etapa (`PUT
 * /autonomous-exit-age-rules`, `regla_salida_autonoma.actualizar`). La edad (1 a 18) la valida el servidor (`INV-010`); aquí
 * solo ayuda. Foco atrapado en el diálogo y devuelto al botón que lo abrió (shadcn-vue).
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
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { problemDetail, problemEntries, problemFieldErrors } from '../composables/problem'

const props = defineProps<{
  open: boolean
  stageLabel: string
  /** Edad actual de la etapa, o `null` si no tiene regla. */
  currentAge: number | null
  save: (minAgeYears: number) => Promise<unknown>
}>()
const emit = defineEmits<{ 'update:open': [value: boolean]; saved: [] }>()

const t = useT()

const age = ref('')
const busy = ref(false)
const fieldErrors = ref<Record<string, string[]>>({})
const formError = ref<string | null>(null)

watch(
  () => props.open,
  (open) => {
    if (open) {
      age.value = props.currentAge === null ? '' : String(props.currentAge)
      fieldErrors.value = {}
      formError.value = null
    }
  },
  { immediate: true },
)

const ageErrors = computed(() => fieldErrors.value.min_age_years ?? [])

async function submit(): Promise<void> {
  fieldErrors.value = {}
  formError.value = null

  const value = Number(age.value)

  if (age.value === '' || !Number.isInteger(value) || value < 1 || value > 18) {
    fieldErrors.value = { min_age_years: [t('famUnit.autonomousExitRules.errors.age')] }

    return
  }

  busy.value = true

  try {
    await props.save(value)
    emit('saved')
    emit('update:open', false)
  } catch (err) {
    if (
      problemEntries(err).some(
        (entry) => entry.code === 'fam_unit.autonomous_exit.stage_not_allowed',
      )
    ) {
      formError.value = t('famUnit.autonomousExitRules.errors.stage_not_allowed')

      return
    }

    fieldErrors.value = problemFieldErrors(err)
    formError.value =
      problemDetail(err) ??
      (Object.keys(fieldErrors.value).length === 0 ? t('famUnit.errors.unexpected') : null)
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <Dialog :open="open" @update:open="emit('update:open', $event)">
    <DialogContent :close-label="t('famUnit.form.close')" data-slot="fam-unit-autonomous-exit-rule">
      <DialogHeader>
        <DialogTitle>
          {{ t('famUnit.autonomousExitRules.dialog.title', { stage: stageLabel }) }}
        </DialogTitle>
        <DialogDescription>{{
          t('famUnit.autonomousExitRules.dialog.description')
        }}</DialogDescription>
      </DialogHeader>

      <form class="flex flex-col gap-4" novalidate @submit.prevent="submit">
        <div class="flex flex-col gap-1.5">
          <Label for="fam-unit-ae-rule-age">{{
            t('famUnit.autonomousExitRules.dialog.field')
          }}</Label>
          <Input
            id="fam-unit-ae-rule-age"
            v-model="age"
            type="number"
            inputmode="numeric"
            min="1"
            max="18"
            step="1"
            required
            :aria-invalid="ageErrors.length > 0 ? 'true' : undefined"
            :aria-describedby="ageErrors.length > 0 ? 'fam-unit-ae-rule-age-errors' : undefined"
          />
          <ul
            v-if="ageErrors.length > 0"
            id="fam-unit-ae-rule-age-errors"
            role="alert"
            class="text-destructive text-xs"
          >
            <li v-for="message in ageErrors" :key="message">{{ message }}</li>
          </ul>
        </div>

        <p v-if="formError" role="alert" class="text-destructive text-sm">{{ formError }}</p>

        <DialogFooter>
          <Button type="button" variant="outline" @click="emit('update:open', false)">
            {{ t('famUnit.form.cancel') }}
          </Button>
          <Button type="submit" :disabled="busy">
            {{ t('famUnit.autonomousExitRules.dialog.save') }}
          </Button>
        </DialogFooter>
      </form>
    </DialogContent>
  </Dialog>
</template>
