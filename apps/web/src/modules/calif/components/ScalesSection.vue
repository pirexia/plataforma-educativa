<script setup lang="ts">
/**
 * `interfaz-1.16-d.md §4`, bloque «Escalas por etapa»: cada etapa muestra su escala y, debajo, sus excepciones por
 * asignatura. Sin escala, avisa de que no se pueden abrir evaluaciones.
 */
import { computed, ref } from 'vue'
import { TriangleAlert } from '@lucide/vue'
import ConfirmDialog from '@/components/ConfirmDialog.vue'
import { Button } from '@/components/ui/button'
import { useConfirm } from '@/components/useConfirm'
import { useT } from '@/i18n'
import type { EducationLevel, GradingScale, Subject } from '@/modules/acad/types'
import { deleteScaleAssignment } from '../api'
import { actionErrorText } from '../composables/problem'
import { usePermissions } from '../composables/usePermissions'
import type { GradingScaleAssignment } from '../types'
import AssignmentDialog, { type AssignmentTarget } from './AssignmentDialog.vue'

const props = defineProps<{
  year: string
  writable: boolean
  levels: readonly EducationLevel[]
  subjects: readonly Subject[]
  scales: readonly GradingScale[]
  assignments: readonly GradingScaleAssignment[]
  missingPermission: string | null
}>()

const emit = defineEmits<{ changed: [] }>()

const t = useT()
const { can } = usePermissions()
const confirmation = useConfirm()

const canCreate = computed(() => can('configuracion_evaluacion.crear') && props.writable)
const canUpdate = computed(() => can('configuracion_evaluacion.actualizar') && props.writable)
const canDelete = computed(() => can('configuracion_evaluacion.eliminar') && props.writable)

const target = ref<AssignmentTarget | null>(null)
const dialogOpen = ref(false)
const busy = ref(false)
const message = ref('')
const error = ref('')

function subjectName(id: string | null): string {
  return props.subjects.find((item) => item.public_id === id)?.name ?? t('calif.unavailableName')
}

function scaleName(id: string | null): string {
  return props.scales.find((item) => item.public_id === id)?.name ?? t('calif.unavailableName')
}

/** Las etapas del curso; sin permiso para listarlas, las que aparecen en las asignaciones. */
const rows = computed(() => {
  const known = props.levels.map((level) => ({ id: level.public_id, name: level.name }))
  const extra = [...new Set(props.assignments.map((item) => item.education_level))]
    .filter((id): id is string => id !== null && !known.some((level) => level.id === id))
    .map((id) => ({ id, name: t('calif.unavailableName') }))

  return [...known, ...extra].map((level) => ({
    ...level,
    assignment:
      props.assignments.find(
        (item) => item.education_level === level.id && item.subject === null,
      ) ?? null,
    exceptions: props.assignments.filter(
      (item) => item.education_level === level.id && item.subject !== null,
    ),
  }))
})

function openDialog(
  level: { id: string; name: string },
  exception: boolean,
  assignment: GradingScaleAssignment | null,
): void {
  message.value = ''
  error.value = ''
  target.value = { level: level.id, levelName: level.name, exception, assignment }
  dialogOpen.value = true
}

function saved(): void {
  message.value = t('calif.scales.flash.saved')
  emit('changed')
}

async function remove(assignment: GradingScaleAssignment, name: string): Promise<void> {
  message.value = ''
  error.value = ''

  const confirmed = await confirmation.ask({
    title: t('calif.scales.confirmRemove.title', { name }),
    description: t('calif.scales.confirmRemove.description'),
    confirmLabel: t('calif.scales.confirmRemove.confirm', { name }),
    destructive: true,
  })

  if (!confirmed) return

  busy.value = true

  try {
    await deleteScaleAssignment(assignment.public_id)
    message.value = t('calif.scales.flash.removed')
    emit('changed')
  } catch (err) {
    error.value = actionErrorText(err, t)
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <section class="flex flex-col gap-3" aria-labelledby="calif-scales-title">
    <h2 id="calif-scales-title" tabindex="-1" class="text-sm font-semibold">
      {{ t('calif.scales.title') }}
    </h2>
    <p v-if="canCreate && missingPermission" class="text-muted-foreground text-sm">
      {{ t('calif.config.missingPermission', { permission: missingPermission }) }}
    </p>
    <p role="status" data-testid="calif-scales-message" class="text-sm">{{ message }}</p>
    <p v-if="error" role="alert" class="text-destructive text-sm">{{ error }}</p>
    <p v-if="assignments.length === 0" class="text-muted-foreground text-sm">
      {{ t('calif.scales.none') }}
    </p>

    <ul class="flex flex-col gap-3">
      <li v-for="level in rows" :key="level.id" class="border-border rounded-lg border p-3">
        <h3 class="text-sm font-semibold">{{ level.name }}</h3>
        <div class="mt-1 flex flex-wrap items-center justify-between gap-2">
          <p v-if="level.assignment" class="text-sm">
            {{ t('calif.scales.levelScale', { scale: scaleName(level.assignment.grading_scale) }) }}
          </p>
          <p v-else class="flex items-center gap-1.5 text-sm">
            <TriangleAlert class="size-4 shrink-0" aria-hidden="true" />
            {{ t('calif.scales.levelNone') }}
          </p>
          <div class="flex flex-wrap gap-2">
            <Button
              v-if="canCreate && !level.assignment"
              type="button"
              variant="outline"
              size="sm"
              class="[@media(any-pointer:coarse)]:min-h-11"
              :disabled="missingPermission !== null"
              :aria-label="t('calif.scales.assignFor', { name: level.name })"
              @click="openDialog(level, false, null)"
            >
              {{ t('calif.scales.assign') }}
            </Button>
            <Button
              v-if="canUpdate && level.assignment"
              type="button"
              variant="outline"
              size="sm"
              class="[@media(any-pointer:coarse)]:min-h-11"
              :disabled="missingPermission !== null"
              :aria-label="t('calif.scales.changeFor', { name: level.name })"
              @click="openDialog(level, false, level.assignment)"
            >
              {{ t('calif.scales.change') }}
            </Button>
            <Button
              v-if="canDelete && level.assignment"
              type="button"
              variant="outline"
              size="sm"
              class="[@media(any-pointer:coarse)]:min-h-11"
              :disabled="busy"
              :aria-label="t('calif.scales.removeFor', { name: level.name })"
              @click="remove(level.assignment, level.name)"
            >
              {{ t('calif.scales.remove') }}
            </Button>
            <Button
              v-if="canCreate"
              type="button"
              variant="outline"
              size="sm"
              class="[@media(any-pointer:coarse)]:min-h-11"
              :disabled="missingPermission !== null"
              :aria-label="t('calif.scales.addExceptionFor', { name: level.name })"
              @click="openDialog(level, true, null)"
            >
              {{ t('calif.scales.addException') }}
            </Button>
          </div>
        </div>
        <ul v-if="level.exceptions.length > 0" class="mt-2 flex flex-col gap-2 pl-4">
          <li
            v-for="item in level.exceptions"
            :key="item.public_id"
            class="flex flex-wrap items-center justify-between gap-2"
          >
            <p class="text-sm">
              {{
                t('calif.scales.exception', {
                  subject: subjectName(item.subject),
                  scale: scaleName(item.grading_scale),
                })
              }}
            </p>
            <div class="flex flex-wrap gap-2">
              <Button
                v-if="canUpdate"
                type="button"
                variant="outline"
                size="sm"
                class="[@media(any-pointer:coarse)]:min-h-11"
                :disabled="missingPermission !== null"
                :aria-label="t('calif.scales.changeFor', { name: subjectName(item.subject) })"
                @click="openDialog(level, true, item)"
              >
                {{ t('calif.scales.change') }}
              </Button>
              <Button
                v-if="canDelete"
                type="button"
                variant="outline"
                size="sm"
                class="[@media(any-pointer:coarse)]:min-h-11"
                :disabled="busy"
                :aria-label="t('calif.scales.removeFor', { name: subjectName(item.subject) })"
                @click="remove(item, subjectName(item.subject))"
              >
                {{ t('calif.scales.remove') }}
              </Button>
            </div>
          </li>
        </ul>
      </li>
    </ul>

    <AssignmentDialog
      v-model:open="dialogOpen"
      :target="target"
      :scales="scales"
      :year="year"
      @saved="saved"
    />
    <ConfirmDialog
      :open="confirmation.open.value"
      :request="confirmation.request.value"
      @confirm="confirmation.confirm"
      @cancel="confirmation.cancel"
    />
  </section>
</template>
