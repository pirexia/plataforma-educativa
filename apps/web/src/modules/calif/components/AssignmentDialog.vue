<script setup lang="ts">
/**
 * `interfaz-1.16-d.md §4`: asignar o cambiar la escala de una etapa o de una asignatura. En el cambio solo viaja
 * `grading_scale` (`api.md §2`).
 */
import { ref, watch, computed } from 'vue'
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
import { listSubjects } from '@/modules/acad/api'
import type { GradingScale, Subject } from '@/modules/acad/types'
import { createScaleAssignment, updateScaleAssignment } from '../api'
import { actionErrorText, fieldErrors } from '../composables/problem'
import { allPages } from '../composables/allPages'
import type { GradingScaleAssignment } from '../types'

export interface AssignmentTarget {
  level: string
  levelName: string
  /** `true`: excepción por asignatura (se elige en el diálogo). */
  exception: boolean
  /** La asignación que se cambia, o `null` si es un alta. */
  assignment: GradingScaleAssignment | null
}

const props = defineProps<{
  open: boolean
  target: AssignmentTarget | null
  scales: readonly GradingScale[]
  year: string
}>()

const emit = defineEmits<{ 'update:open': [value: boolean]; saved: [] }>()

const t = useT()
const subject = ref('')
const scale = ref('')
const subjects = ref<Subject[]>([])
const busy = ref(false)
const errors = ref<Record<string, string[]>>({})
const formError = ref('')

const needsSubject = computed(
  () => props.target?.exception === true && props.target.assignment === null,
)

watch(
  () => [props.open, props.target],
  async () => {
    if (!props.open || !props.target) return

    subject.value = ''
    scale.value = props.target.assignment?.grading_scale ?? ''
    subjects.value = []
    errors.value = {}
    formError.value = ''

    if (needsSubject.value) {
      const level = props.target.level

      try {
        subjects.value = await allPages((page) =>
          listSubjects({
            academic_year: props.year,
            education_level: [level],
            per_page: 100,
            page,
          }),
        )
      } catch (err) {
        formError.value = actionErrorText(err, t)
      }
    }
  },
  { immediate: true },
)

async function submit(): Promise<void> {
  const target = props.target

  if (!target) return

  errors.value = {}
  formError.value = ''
  busy.value = true

  try {
    if (target.assignment === null) {
      await createScaleAssignment({
        education_level: target.level,
        ...(target.exception ? { subject: subject.value } : {}),
        grading_scale: scale.value,
      })
    } else {
      await updateScaleAssignment(target.assignment.public_id, scale.value)
    }

    emit('saved')
    emit('update:open', false)
  } catch (err) {
    errors.value = fieldErrors(err)
    delete errors.value.conflict
    const shown = new Set(['subject', 'grading_scale'])

    formError.value = Object.keys(errors.value).some((field) => shown.has(field))
      ? ''
      : actionErrorText(err, t)
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <Dialog :open="open" @update:open="emit('update:open', $event)">
    <DialogContent :close-label="t('calif.form.close')" data-slot="calif-assignment-form">
      <DialogHeader>
        <DialogTitle>
          {{
            t(
              target?.exception
                ? 'calif.assignmentForm.exceptionTitle'
                : 'calif.assignmentForm.assignTitle',
              { name: target?.levelName ?? '' },
            )
          }}
        </DialogTitle>
        <DialogDescription>{{ t('calif.assignmentForm.description') }}</DialogDescription>
      </DialogHeader>

      <form class="flex flex-col gap-4" @submit.prevent="submit">
        <div v-if="needsSubject" class="flex flex-col gap-1.5">
          <Label for="calif-assignment-subject">{{ t('calif.assignmentForm.subject') }}</Label>
          <Select v-model="subject" name="subject" required>
            <SelectTrigger
              id="calif-assignment-subject"
              :aria-invalid="errors.subject ? 'true' : undefined"
              :aria-describedby="errors.subject ? 'calif-assignment-subject-error' : undefined"
            >
              <SelectValue :placeholder="t('calif.periodForm.select')" />
            </SelectTrigger>
            <SelectContent>
              <SelectItem v-for="item in subjects" :key="item.public_id" :value="item.public_id">
                {{ item.name }}
              </SelectItem>
            </SelectContent>
          </Select>
          <p
            v-if="errors.subject"
            id="calif-assignment-subject-error"
            role="alert"
            class="text-destructive text-xs"
          >
            {{ errors.subject.join(' ') }}
          </p>
        </div>

        <div class="flex flex-col gap-1.5">
          <Label for="calif-assignment-scale">{{ t('calif.assignmentForm.scale') }}</Label>
          <Select v-model="scale" name="grading_scale" required>
            <SelectTrigger
              id="calif-assignment-scale"
              :aria-invalid="errors.grading_scale ? 'true' : undefined"
              :aria-describedby="errors.grading_scale ? 'calif-assignment-scale-error' : undefined"
            >
              <SelectValue :placeholder="t('calif.periodForm.select')" />
            </SelectTrigger>
            <SelectContent>
              <SelectItem v-for="item in scales" :key="item.public_id" :value="item.public_id">
                {{ item.name }}
              </SelectItem>
            </SelectContent>
          </Select>
          <p
            v-if="errors.grading_scale"
            id="calif-assignment-scale-error"
            role="alert"
            class="text-destructive text-xs"
          >
            {{ errors.grading_scale.join(' ') }}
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
          <Button
            type="submit"
            :disabled="busy || scale === '' || (needsSubject && subject === '')"
          >
            {{ t('calif.form.save') }}
          </Button>
        </DialogFooter>
      </form>
    </DialogContent>
  </Dialog>
</template>
