<script setup lang="ts">
/**
 * `interfaz-competencias-1.16.md §3`, `§4` (`CA-CALIF-140`): crear el catálogo de una etapa o cambiar su escala. Solo se
 * ofrecen escalas cualitativas; la escala es opcional.
 */
import { computed, ref, watch } from 'vue'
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
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import { useT } from '@/i18n'
import type { GradingScale } from '@/modules/acad/types'
import { createCompetencyCatalog, updateCompetencyCatalog } from '../api'
import { actionErrorText, fieldErrorCode, fieldErrors } from '../composables/problem'
import type { CompetencyCatalog } from '../types'

const NONE = 'none'

const props = defineProps<{
  open: boolean
  /** `null` = alta. */
  catalog: CompetencyCatalog | null
  level: { id: string; name: string } | null
  scales: readonly GradingScale[]
}>()

const emit = defineEmits<{
  'update:open': [value: boolean]
  created: [id: string]
  saved: []
  exists: [message: string]
}>()

const t = useT()
const scale = ref(NONE)
const busy = ref(false)
const scaleErrors = ref<string[]>([])
const formError = ref('')

const qualitative = computed(() => props.scales.filter((s) => s.scale_type === 'cualitativa'))

watch(
  () => props.open,
  (open) => {
    if (!open) return

    scale.value = props.catalog?.grading_scale ?? NONE
    scaleErrors.value = []
    formError.value = ''
  },
  { immediate: true },
)

async function submit(): Promise<void> {
  const gradingScale = scale.value === NONE ? null : scale.value

  scaleErrors.value = []
  formError.value = ''
  busy.value = true

  try {
    if (props.catalog) {
      await updateCompetencyCatalog(props.catalog.public_id, gradingScale)
      emit('saved')
    } else {
      const next = await createCompetencyCatalog({
        education_level: props.level!.id,
        grading_scale: gradingScale,
      })

      emit('created', next.public_id)
    }

    emit('update:open', false)
  } catch (err) {
    const errors = fieldErrors(err)

    if (fieldErrorCode(err, 'education_level') === 'calif.validation.catalog_exists') {
      emit('exists', errors.education_level?.join(' ') ?? '')
      emit('update:open', false)

      return
    }

    scaleErrors.value = errors.grading_scale ?? []
    formError.value =
      scaleErrors.value.length > 0
        ? ''
        : (errors.education_level?.join(' ') ?? actionErrorText(err, t))
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <Dialog :open="open" @update:open="emit('update:open', $event)">
    <DialogContent :close-label="t('calif.form.close')" data-slot="calif-catalog-form">
      <DialogHeader>
        <DialogTitle>
          {{
            t(
              catalog
                ? 'calif.competencies.scaleDialog.changeTitle'
                : 'calif.competencies.scaleDialog.createTitle',
              { name: level?.name ?? '' },
            )
          }}
        </DialogTitle>
        <DialogDescription>{{ t('calif.competencies.scaleDialog.description') }}</DialogDescription>
      </DialogHeader>

      <form class="flex flex-col gap-4" @submit.prevent="submit">
        <div class="flex flex-col gap-1.5">
          <Label for="calif-catalog-scale">{{ t('calif.competencies.scaleDialog.scale') }}</Label>
          <Select v-model="scale" name="grading_scale">
            <SelectTrigger
              id="calif-catalog-scale"
              :aria-invalid="scaleErrors.length > 0 ? 'true' : undefined"
              :aria-describedby="scaleErrors.length > 0 ? 'calif-catalog-scale-error' : undefined"
            >
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem :value="NONE">
                {{ t('calif.competencies.scaleDialog.none') }}
              </SelectItem>
              <SelectItem v-for="item in qualitative" :key="item.public_id" :value="item.public_id">
                {{ item.name }}
              </SelectItem>
            </SelectContent>
          </Select>
          <p v-if="qualitative.length === 0" class="text-muted-foreground text-xs">
            {{ t('calif.competencies.scaleDialog.noQualitative') }}
          </p>
          <p
            v-if="scaleErrors.length > 0"
            id="calif-catalog-scale-error"
            role="alert"
            class="text-destructive text-xs"
          >
            {{ scaleErrors.join(' ') }}
          </p>
        </div>

        <p v-if="formError" role="alert" class="text-destructive text-sm">{{ formError }}</p>

        <DialogFooter>
          <Button
            type="button"
            variant="outline"
            :disabled="busy"
            @click="emit('update:open', false)"
          >
            {{ t('calif.form.cancel') }}
          </Button>
          <Button type="submit" :disabled="busy">
            {{ catalog ? t('calif.form.save') : t('calif.form.create') }}
          </Button>
        </DialogFooter>
      </form>
    </DialogContent>
  </Dialog>
</template>
