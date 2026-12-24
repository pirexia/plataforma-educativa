<script setup lang="ts">
/**
 * `docs/modulos/REQ-ALUM/funcional.md §10`, `RN-ALUM-28` (`ADR-071`, issue #621); `api.md §2` (`PATCH /enrollments/{id}`,
 * `matricula.actualizar`). Primer grupo de una matrícula que se dio de alta sin él: solo grupos de su curso y año. El
 * cambio posterior va por solicitud. La validación es del servidor (`INV-010`).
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
import { Label } from '@/components/ui/label'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import { listGroups } from '@/modules/acad/api'
import { updateEnrollment } from '../api'
import { problemDetail, problemFieldErrors } from '../composables/problem'
import type { Enrollment } from '../types'
import FieldErrors from './FieldErrors.vue'

/** `ADR-038 §4`: máximo del servidor; los grupos de un año caben de sobra (`ADR-005`). */
const OPTIONS_PER_PAGE = 100

const props = defineProps<{ open: boolean; enrollment: Enrollment | null }>()
const emit = defineEmits<{ 'update:open': [value: boolean]; saved: [] }>()

const t = useT()

const group = ref('')
const options = ref<{ value: string; label: string }[]>([])
const loading = ref(false)
const loadError = ref<string | null>(null)
const busy = ref(false)
const fieldErrors = ref<Record<string, string[]>>({})
const formError = ref<string | null>(null)

const courseName = computed(() => props.enrollment?.course.code ?? '')

async function loadOptions(enrollment: Enrollment): Promise<void> {
  loading.value = true
  loadError.value = null
  options.value = []

  try {
    const groups = await listGroups({
      academic_year: enrollment.academic_year.public_id,
      per_page: OPTIONS_PER_PAGE,
    })

    options.value = groups.data
      .filter((item) => item.course === enrollment.course.public_id)
      .map((item) => ({ value: item.public_id, label: item.name || item.code }))
  } catch (err) {
    loadError.value = problemDetail(err) ?? t('alum.enrollments.groupsLoadError')
  } finally {
    loading.value = false
  }
}

watch(
  () => props.open,
  (open) => {
    if (!open || props.enrollment === null) return

    group.value = ''
    fieldErrors.value = {}
    formError.value = null
    void loadOptions(props.enrollment)
  },
  { immediate: true },
)

const groupErrors = computed(() => fieldErrors.value.group ?? [])
const otherErrors = computed(() =>
  Object.entries(fieldErrors.value)
    .filter(([field]) => field !== 'group')
    .flatMap(([, messages]) => messages),
)

async function submit(): Promise<void> {
  if (props.enrollment === null || group.value === '') return

  fieldErrors.value = {}
  formError.value = null
  busy.value = true

  try {
    await updateEnrollment(props.enrollment.public_id, { group: group.value })
    emit('saved')
    emit('update:open', false)
  } catch (err) {
    fieldErrors.value = problemFieldErrors(err)
    formError.value =
      problemDetail(err) ??
      (Object.keys(fieldErrors.value).length === 0 ? t('alum.errors.unexpected') : null)
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <Dialog :open="open" @update:open="emit('update:open', $event)">
    <DialogContent :close-label="t('alum.form.close')" data-slot="alum-enrollment-group">
      <DialogHeader>
        <DialogTitle>{{ t('alum.enrollments.assignGroupTitle') }}</DialogTitle>
        <DialogDescription>
          {{ t('alum.enrollments.assignGroupDescription', { course: courseName }) }}
        </DialogDescription>
      </DialogHeader>

      <form class="flex flex-col gap-4" @submit.prevent="submit">
        <p v-if="loadError" role="alert" class="text-destructive text-sm">{{ loadError }}</p>

        <div class="flex flex-col gap-1.5">
          <Label for="alum-assign-group">{{ t('alum.enrollments.group') }}</Label>
          <Select v-model="group" :disabled="loading || options.length === 0">
            <SelectTrigger
              id="alum-assign-group"
              :aria-invalid="groupErrors.length > 0 ? 'true' : undefined"
              :aria-describedby="groupErrors.length > 0 ? 'alum-assign-group-errors' : undefined"
            >
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem v-for="option in options" :key="option.value" :value="option.value">
                {{ option.label }}
              </SelectItem>
            </SelectContent>
          </Select>
          <FieldErrors id="alum-assign-group-errors" :messages="groupErrors" />
        </div>

        <ul v-if="otherErrors.length > 0" role="alert" class="text-destructive text-sm">
          <li v-for="message in otherErrors" :key="message">{{ message }}</li>
        </ul>
        <p v-if="formError" role="alert" class="text-destructive text-sm">{{ formError }}</p>

        <DialogFooter>
          <Button type="button" variant="outline" @click="emit('update:open', false)">
            {{ t('alum.form.cancel') }}
          </Button>
          <Button type="submit" :disabled="busy || group === ''">
            {{ t('alum.enrollments.assignGroupConfirm') }}
          </Button>
        </DialogFooter>
      </form>
    </DialogContent>
  </Dialog>
</template>
