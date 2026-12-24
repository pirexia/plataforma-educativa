<script setup lang="ts">
/**
 * `/evaluacion/grupos/:id` (`interfaz-1.16-d.md §6`, `REQ-CALIF-001`, `1.16-d2`): rejilla de calificación de **una**
 * asignatura cada vez. Lectura solo por acción del usuario (`IU-2`); nada de notas, comentarios ni nombres se guarda en el
 * navegador ni va en la URL (`IU-3`). El guardado es explícito, envía solo las filas cambiadas y cada una **completa**, en
 * lotes de 100. Editable solo con permiso, `writable`, evaluación abierta, curso escribible y escala (`§6.2`).
 */
import { computed, nextTick, onBeforeUnmount, ref, shallowRef, watch } from 'vue'
import { onBeforeRouteLeave, onBeforeRouteUpdate, useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { CircleCheck, Lock, MessageSquare } from '@lucide/vue'
import { usePinAcademicYear, useAcademicYear } from '@/academic-year'
import ConfirmDialog from '@/components/ConfirmDialog.vue'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { useDataTableFormatters } from '@/data-table'
import { useT } from '@/i18n'
import ErrorState from '@/layouts/components/ErrorState.vue'
import LoadingState from '@/layouts/components/LoadingState.vue'
import { resolveErrorState, type ShellErrorState } from '@/layouts/errorState'
import { useSession } from '@/session/useSession'
import { getGradeGrid, getGroupEvaluation, putGrades } from '../api'
import CommentSheet from '../components/CommentSheet.vue'
import ComponentsSection from '../components/ComponentsSection.vue'
import GradingGrid, { type GradingColumn } from '../components/GradingGrid.vue'
import ReopenDialog from '../components/ReopenDialog.vue'
import TransitionsPanel from '../components/TransitionsPanel.vue'
import { canonical, localized, sameValue, valueProblem } from '../composables/gradeValues'
import { actionErrorText, conflictCode, fieldErrors, problemStatus } from '../composables/problem'
import { useEvaluationActions } from '../composables/useEvaluationActions'
import { usePermissions } from '../composables/usePermissions'
import type {
  GradeGrid,
  GradeGridRow,
  GradeWrite,
  GroupEvaluation,
  GroupEvaluationDetail,
  PublicId,
} from '../types'

interface Draft {
  value: string
  scaleValue: string
  comment: string
}

type Cell = GradeGridRow['grades'][number]

const MAX_BATCH = 100

const t = useT()
const { locale } = useI18n()
const route = useRoute()
const router = useRouter()
const { can } = usePermissions()
const { user } = useSession()
const { formatDateTime } = useDataTableFormatters()

const evaluation = ref<GroupEvaluationDetail | null>(null)
const loadError = shallowRef<ShellErrorState | null>(null)
const loading = ref(false)
const grid = ref<GradeGrid | null>(null)
const gridError = shallowRef<ShellErrorState | null>(null)
const gridLoading = ref(false)
const drafts = ref<Record<string, Draft>>({})
const rowErrors = ref<Record<string, Record<string, string[]>>>({})
const formError = ref('')
const message = ref('')
const saving = ref(false)
const closedByOther = ref(false)
const componentsDirty = ref(0)
const components = ref<InstanceType<typeof ComponentsSection>>()
const summary = ref<HTMLElement>()
const commentOf = ref<string | null>(null)
const commentOpen = ref(false)
const reopenOpen = ref(false)
const logOpen = ref(false)

const actions = useEvaluationActions((updated: GroupEvaluation) => {
  if (evaluation.value?.public_id === updated.public_id) {
    evaluation.value = { ...evaluation.value, ...updated }
  }
})

usePinAcademicYear(computed(() => evaluation.value?.academic_year ?? null))
const { writable, readOnly } = useAcademicYear()

const evaluationId = computed(() => String(route.params.id ?? ''))
const readable = computed(() => evaluation.value?.subjects.filter((s) => s.readable) ?? [])
const subject = computed(() => {
  const requested = route.query.subject

  return (
    readable.value.find((s) => s.public_id === requested) ??
    readable.value.find((s) => s.writable) ??
    readable.value[0] ??
    null
  )
})
const subjectId = computed(() => subject.value?.public_id ?? null)
const scale = computed(
  () =>
    grid.value?.subjects.find((s) => s.public_id === subjectId.value)?.grading_scale ??
    subject.value?.grading_scale ??
    null,
)
const qualitative = computed(() => scale.value?.scale_type === 'cualitativa')

const reason = computed<string | null>(() => {
  if (!evaluation.value || !subject.value) return null
  if (evaluation.value.status !== 'abierta') return 'closed'
  if (readOnly.value) return 'year'
  if (!scale.value) return 'noScale'

  return subject.value.writable && can('calificacion.actualizar') ? null : 'consult'
})
const editable = computed(() => reason.value === null && writable.value)

const rows = computed(() => grid.value?.enrollments ?? [])
const rowById = computed(() => new Map(rows.value.map((row) => [row.enrollment, row])))
/** La rejilla se pide con `?subject=`: cada fila trae una sola celda. */
const cellOf = (row: GradeGridRow): Cell => row.grades[0]!

function fromCell(cell: Cell): Draft {
  return {
    value: localized(cell.value, locale.value),
    scaleValue: cell.scale_value ?? '',
    comment: cell.comment ?? '',
  }
}

const draftOf = (row: GradeGridRow): Draft => drafts.value[row.enrollment] ?? fromCell(cellOf(row))

function edit(row: GradeGridRow, patch: Partial<Draft>): void {
  drafts.value[row.enrollment] = { ...draftOf(row), ...patch }
  delete rowErrors.value[row.enrollment]
}

function isDirty(row: GradeGridRow): boolean {
  const draft = drafts.value[row.enrollment]

  if (!draft || !row.enrollment_active) return false

  const cell = cellOf(row)

  return (
    (qualitative.value
      ? draft.scaleValue !== (cell.scale_value ?? '')
      : !sameValue(draft.value, cell.value)) || draft.comment.trim() !== (cell.comment ?? '').trim()
  )
}

const dirtyRows = computed(() => rows.value.filter(isDirty))
const dirtyCount = computed(() => dirtyRows.value.length)
const totalDirty = computed(() => dirtyCount.value + componentsDirty.value)

function status(row: GradeGridRow): string {
  if (rowErrors.value[row.enrollment]) return 'error'
  if (isDirty(row)) return closedByOther.value ? 'notSaved' : 'unsaved'

  return cellOf(row).public_id ? 'saved' : 'ungraded'
}

const hasProposals = computed(() => rows.value.some((row) => cellOf(row).calculated_value != null))

const columns = computed<GradingColumn[]>(() =>
  ['value', 'result', ...(hasProposals.value ? ['proposal'] : []), 'comment', 'status'].map(
    (id) => ({ id, label: t(`calif.grading.columns.${id}`) }),
  ),
)
const gridRows = computed(() =>
  rows.value.map((row) => ({ id: row.enrollment, name: row.student_name })),
)

let evaluationSequence = 0

async function loadEvaluation(): Promise<void> {
  const current = ++evaluationSequence

  loading.value = true
  loadError.value = null
  evaluation.value = null
  grid.value = null

  try {
    const next = await getGroupEvaluation(evaluationId.value)

    if (current === evaluationSequence) evaluation.value = next
  } catch (err) {
    if (current === evaluationSequence) loadError.value = resolveErrorState(err)
  } finally {
    if (current === evaluationSequence) loading.value = false
  }
}

let gridSequence = 0

function resetDrafts(): void {
  drafts.value = {}
  rowErrors.value = {}
  formError.value = ''
}

async function loadGrid(): Promise<void> {
  const current = ++gridSequence
  const id = subjectId.value

  grid.value = null
  gridError.value = null
  closedByOther.value = false
  message.value = ''
  resetDrafts()

  if (!id || !can('calificacion.leer')) return

  gridLoading.value = true

  try {
    const next = await getGradeGrid(evaluationId.value, id)

    if (current === gridSequence) grid.value = next
  } catch (err) {
    if (current === gridSequence) gridError.value = resolveErrorState(err)
  } finally {
    if (current === gridSequence) gridLoading.value = false
  }
}

watch(evaluationId, (id) => id && void loadEvaluation(), { immediate: true })
watch(subjectId, () => void loadGrid())

async function selectSubject(event: Event): Promise<void> {
  const select = event.target as HTMLSelectElement

  await router.push({ query: { ...route.query, subject: select.value } })
  // Si la guarda canceló el cambio, el control vuelve a la asignatura que se ve.
  select.value = subjectId.value ?? ''
}

// --- Guardado (§6.4) ---------------------------------------------------------

function writeOf(row: GradeGridRow): GradeWrite {
  const draft = draftOf(row)
  const comment = draft.comment.trim() === '' ? null : draft.comment

  return qualitative.value
    ? { enrollment: row.enrollment, scale_value: draft.scaleValue || null, comment }
    : { enrollment: row.enrollment, value: canonical(draft.value), comment }
}

const isEmptyWrite = (write: GradeWrite): boolean =>
  !write.value && !write.scale_value && write.comment === null

async function save(): Promise<void> {
  const id = subjectId.value
  const group = evaluationId.value
  // Si la rejilla se recarga (otra asignatura o evaluación), la respuesta ya no es de las filas en pantalla (#1056).
  const gridAtStart = gridSequence
  const stale = (): boolean => gridAtStart !== gridSequence
  const sent = dirtyRows.value.map(writeOf)

  if (!id || sent.length === 0 || saving.value) return

  const deletions = sent.filter(
    (write) => isEmptyWrite(write) && cellOf(rowById.value.get(write.enrollment)!).public_id,
  ).length

  if (deletions > 0) {
    const confirmed = await actions.confirmation.ask({
      title: t('calif.grading.delete.title'),
      description: t('calif.grading.delete.description', { count: deletions }),
      confirmLabel: t('calif.grading.delete.confirm'),
      destructive: true,
    })

    if (!confirmed || stale()) return
  }

  saving.value = true
  formError.value = ''
  message.value = ''
  rowErrors.value = {}

  let saved = 0

  for (let start = 0; start < sent.length; start += MAX_BATCH) {
    const batch = sent.slice(start, start + MAX_BATCH)

    try {
      const result = await putGrades(group, id, batch)

      // Lo que quedaba por enviar se descartó al cambiar de rejilla.
      if (stale()) break

      for (const item of result.grades) {
        const row = rowById.value.get(item.enrollment)

        if (!row) continue

        const written = batch.find((write) => write.enrollment === item.enrollment)
        const untouched = JSON.stringify(writeOf(row)) === JSON.stringify(written)
        const { enrollment, ...cell } = item

        row.grades = [{ ...cellOf(row), ...cell }]

        if (untouched) delete drafts.value[enrollment]
      }

      saved += batch.length
    } catch (err) {
      if (stale()) break

      await handleSaveError(err, batch)

      if (saved > 0) {
        message.value = t('calif.grading.partial', { saved, total: sent.length })
      }

      saving.value = false

      return
    }
  }

  if (!stale()) message.value = t('calif.grading.saved', { count: saved })
  saving.value = false
}

async function handleSaveError(err: unknown, batch: GradeWrite[]): Promise<void> {
  if (conflictCode(err) === 'calif.conflict.evaluation_closed') {
    closeByOther()
    formError.value = actionErrorText(err, t)

    return
  }

  if (problemStatus(err) !== 422) {
    formError.value = actionErrorText(err, t)

    return
  }

  const mapped: Record<string, Record<string, string[]>> = {}
  const rest: string[] = []

  for (const [field, messages] of Object.entries(fieldErrors(err))) {
    const match = /^grades\.(\d+)\.(.+)$/.exec(field)
    const item = match ? batch[Number(match[1])] : undefined

    if (item) (mapped[item.enrollment] ??= {})[match![2]!] = messages
    else rest.push(...messages)
  }

  rowErrors.value = mapped
  formError.value = rest.join(' ')
  await nextTick()
  summary.value?.focus()
}

/** `409 evaluation_closed`: la rejilla pasa a lectura y lo no guardado sigue visible (`CA-CALIF-093`). */
function closeByOther(): void {
  closedByOther.value = true

  if (evaluation.value) evaluation.value = { ...evaluation.value, status: 'cerrada' }
}

const controlId = (enrollment: string, field: string): string => `calif-g-${enrollment}-${field}`

const errorList = computed(() =>
  Object.entries(rowErrors.value).flatMap(([enrollment, fields]) =>
    Object.entries(fields).map(([field, messages]) => ({
      enrollment,
      target: controlId(enrollment, field === 'comment' ? 'comment' : 'value'),
      text: t('calif.grading.errorFor', {
        student: rowById.value.get(enrollment)?.student_name ?? '',
        message: messages.join(' '),
      }),
    })),
  ),
)

const valueErrors = (enrollment: string): string[] =>
  Object.entries(rowErrors.value[enrollment] ?? {})
    .filter(([field]) => field !== 'comment')
    .flatMap(([, messages]) => messages)

function focusControl(id: string): void {
  document.getElementById(id)?.focus()
}

function restore(enrollment: string): void {
  const row = rowById.value.get(enrollment)

  if (!row) return

  const { value, scaleValue } = fromCell(cellOf(row))

  edit(row, { value, scaleValue })
}

// --- Propuesta (§6.5) --------------------------------------------------------

const canUseProposal = (row: GradeGridRow): boolean =>
  editable.value && row.enrollment_active && cellOf(row).calculated_value != null

function useProposal(row: GradeGridRow): void {
  edit(row, { value: localized(cellOf(row).calculated_value, locale.value) })
}

const emptyWithProposal = computed(() =>
  rows.value.filter((row) => canUseProposal(row) && draftOf(row).value.trim() === ''),
)

function useProposals(): void {
  for (const row of emptyWithProposal.value) useProposal(row)
}

function updateProposals(
  values: { enrollment: PublicId; calculated_value: string | null }[],
): void {
  for (const value of values) {
    const row = rowById.value.get(value.enrollment)

    if (row) row.grades = [{ ...cellOf(row), calculated_value: value.calculated_value }]
  }
}

// --- Comentario --------------------------------------------------------------

const commentRow = computed(() =>
  commentOf.value ? rowById.value.get(commentOf.value) : undefined,
)

function openComment(row: GradeGridRow): void {
  commentOf.value = row.enrollment
  commentOpen.value = true
}

// --- Salir con cambios sin guardar -------------------------------------------

async function confirmDiscard(): Promise<boolean> {
  if (totalDirty.value === 0 || user.value === null) return true

  return actions.confirmation.ask({
    title: t('calif.grading.leave.title'),
    description: t('calif.grading.leave.description', { count: totalDirty.value }),
    confirmLabel: t('calif.grading.leave.confirm'),
    cancelLabel: t('calif.grading.leave.stay'),
    destructive: true,
  })
}

onBeforeRouteLeave(() => confirmDiscard())
onBeforeRouteUpdate(() => confirmDiscard())

function onBeforeUnload(event: BeforeUnloadEvent): void {
  event.preventDefault()
  event.returnValue = ''
}

watch(totalDirty, (count) => {
  if (count > 0) window.addEventListener('beforeunload', onBeforeUnload)
  else window.removeEventListener('beforeunload', onBeforeUnload)
})

onBeforeUnmount(() => window.removeEventListener('beforeunload', onBeforeUnload))

// --- Acciones de la evaluación (§5) -------------------------------------------

/**
 * Cerrar y reabrir avisan de lo pendiente, pero solo se descarta si la acción sale bien: cancelar o fallar lo conserva
 * (#1057).
 */
function discardPending(): void {
  resetDrafts()
  components.value?.discard()
}

async function closeEvaluation(): Promise<void> {
  if (!(await confirmDiscard())) return

  if (await actions.close(evaluation.value!)) discardPending()
}

async function openReopen(): Promise<void> {
  if (!(await confirmDiscard())) return

  actions.start()
  reopenOpen.value = true
}

async function reopen(why: string): Promise<void> {
  if (evaluation.value && (await actions.reopen(evaluation.value, why))) discardPending()
}

const canApprove = computed(
  () => can('evaluacion.aprobar') && evaluation.value?.can_approve === true && writable.value,
)
const canPublish = computed(
  () =>
    can('evaluacion.publicar') &&
    evaluation.value?.status === 'cerrada' &&
    evaluation.value.published_at === null &&
    writable.value,
)

function names(): { name: string; group: string } {
  return {
    name: evaluation.value?.evaluation_period_name ?? '',
    group: evaluation.value?.group_name ?? '',
  }
}

const selectClass =
  'border-input bg-background focus-visible:ring-ring/50 rounded-lg border px-2 text-sm focus-visible:ring-3 h-8 [@media(any-pointer:coarse)]:min-h-11'
const touch = '[@media(any-pointer:coarse)]:min-h-11'
</script>

<template>
  <div class="mx-auto flex max-w-6xl flex-col gap-4 px-4 py-6">
    <LoadingState v-if="loading" />
    <ErrorState v-else-if="loadError" :state="loadError" @retry="loadEvaluation" />
    <template v-else-if="evaluation">
      <header class="flex flex-col gap-2">
        <h1 class="text-lg font-semibold wrap-anywhere">
          {{ t('calif.grading.heading', names()) }}
        </h1>
        <div class="flex flex-wrap items-center gap-2">
          <Badge :variant="evaluation.status === 'abierta' ? 'outline' : 'secondary'" class="gap-1">
            <Lock v-if="evaluation.status === 'cerrada'" class="size-3.5" aria-hidden="true" />
            <CircleCheck v-else class="size-3.5" aria-hidden="true" />
            {{ t(`calif.evaluations.status.${evaluation.status}`) }}
          </Badge>
          <span class="text-muted-foreground text-sm">
            {{
              evaluation.published_at
                ? t('calif.evaluations.publishedOn', {
                    date: formatDateTime(evaluation.published_at),
                  })
                : t('calif.evaluations.unpublished')
            }}
          </span>
          <Button
            v-if="canApprove && evaluation.status === 'abierta'"
            type="button"
            variant="outline"
            size="sm"
            :class="touch"
            :disabled="actions.busy.value"
            @click="closeEvaluation"
          >
            {{ t('calif.evaluations.action.close') }}
          </Button>
          <Button
            v-if="canApprove && evaluation.status === 'cerrada'"
            type="button"
            variant="outline"
            size="sm"
            :class="touch"
            :disabled="actions.busy.value"
            @click="openReopen"
          >
            {{ t('calif.evaluations.action.reopen') }}
          </Button>
          <Button
            v-if="canPublish"
            type="button"
            variant="outline"
            size="sm"
            :class="touch"
            :disabled="actions.busy.value"
            @click="actions.publish(evaluation)"
          >
            {{ t('calif.evaluations.action.publish') }}
          </Button>
          <Button
            v-if="evaluation.competencies_available && can('evaluacion_competencias.leer')"
            as-child
            variant="ghost"
            size="sm"
            :class="touch"
          >
            <RouterLink
              :to="{ name: 'calif-competency-results', params: { id: evaluation.public_id } }"
            >
              {{ t('calif.evaluations.action.competencies') }}
            </RouterLink>
          </Button>
          <Button type="button" variant="ghost" size="sm" :class="touch" @click="logOpen = true">
            {{ t('calif.evaluations.action.log') }}
          </Button>
        </div>
      </header>

      <p role="status" class="text-sm">{{ actions.message.value }}</p>
      <p v-if="actions.error.value" role="alert" class="text-destructive text-sm">
        {{ actions.error.value }}
      </p>

      <p v-if="readable.length === 0" data-slot="calif-no-subjects" class="text-sm">
        {{ t('calif.grading.noSubjects') }}
      </p>

      <template v-else-if="subject">
        <div class="flex flex-wrap items-center gap-2">
          <template v-if="readable.length > 1">
            <label for="calif-subject" class="text-sm font-medium">
              {{ t('calif.grading.subject') }}
            </label>
            <select
              id="calif-subject"
              :value="subjectId"
              :class="selectClass"
              :disabled="saving"
              @change="selectSubject"
            >
              <option v-for="item in readable" :key="item.public_id" :value="item.public_id">
                {{ item.name }}
              </option>
            </select>
          </template>
          <p v-else class="text-sm font-medium" data-slot="calif-subject-name">
            {{ t('calif.grading.subjectName', { name: subject.name }) }}
          </p>
        </div>

        <p
          v-if="reason"
          role="note"
          data-slot="calif-grading-reason"
          class="border-border bg-muted rounded-lg border px-3 py-2 text-sm"
        >
          {{ t(`calif.grading.reason.${reason}`) }}
        </p>

        <div
          v-if="errorList.length > 0"
          ref="summary"
          role="alert"
          tabindex="-1"
          data-slot="calif-error-summary"
          class="border-destructive text-destructive focus-visible:ring-ring/50 rounded-lg border px-3 py-2 text-sm focus-visible:ring-3"
        >
          <p class="font-medium">{{ t('calif.grading.errorSummary') }}</p>
          <ul class="list-disc pl-5">
            <li v-for="item in errorList" :key="item.target">
              <a
                :href="`#${item.target}`"
                class="underline underline-offset-4"
                @click.prevent="focusControl(item.target)"
              >
                {{ item.text }}
              </a>
            </li>
          </ul>
        </div>
        <p v-if="formError" role="alert" class="text-destructive text-sm">{{ formError }}</p>

        <LoadingState v-if="gridLoading" />
        <ErrorState v-else-if="gridError" :state="gridError" @retry="loadGrid" />
        <template v-else-if="grid">
          <p v-if="rows.length === 0" data-slot="calif-no-students" class="text-sm">
            {{ t('calif.grading.noStudents') }}
          </p>
          <template v-else>
            <p v-if="editable && !qualitative" class="text-muted-foreground text-sm">
              {{ t('calif.grading.shortcuts') }}
            </p>
            <Button
              v-if="emptyWithProposal.length > 0"
              type="button"
              variant="outline"
              class="self-start"
              :class="touch"
              @click="useProposals"
            >
              {{ t('calif.grading.useProposals') }}
            </Button>

            <GradingGrid
              :caption="t('calif.grading.caption', { subject: subject.name })"
              :row-label="t('calif.grading.columns.student')"
              :columns="columns"
              :rows="gridRows"
              @restore="restore"
            >
              <template #cell="{ row, column }">
                <template v-if="rowById.get(row.id)">
                  <!-- Calificación -->
                  <template v-if="column.id === 'value'">
                    <template v-if="editable && rowById.get(row.id)!.enrollment_active">
                      <select
                        v-if="qualitative"
                        :id="controlId(row.id, 'value')"
                        :value="draftOf(rowById.get(row.id)!).scaleValue"
                        :class="selectClass"
                        :data-grid-row="row.id"
                        data-grid-column="value"
                        :aria-label="t('calif.grading.a11y.value', { student: row.name })"
                        :aria-invalid="valueErrors(row.id).length ? 'true' : undefined"
                        :aria-describedby="
                          valueErrors(row.id).length ? controlId(row.id, 'value-error') : undefined
                        "
                        @change="
                          edit(rowById.get(row.id)!, {
                            scaleValue: ($event.target as HTMLSelectElement).value,
                          })
                        "
                      >
                        <option value="">{{ t('calif.grading.ungraded') }}</option>
                        <option
                          v-for="value in scale!.values"
                          :key="value.public_id"
                          :value="value.public_id"
                        >
                          {{ value.label }}
                        </option>
                      </select>
                      <Input
                        v-else
                        :id="controlId(row.id, 'value')"
                        :model-value="draftOf(rowById.get(row.id)!).value"
                        inputmode="decimal"
                        autocomplete="off"
                        class="w-24 [@media(any-pointer:coarse)]:min-h-11"
                        :data-grid-row="row.id"
                        data-grid-column="value"
                        :aria-label="t('calif.grading.a11y.value', { student: row.name })"
                        :aria-invalid="valueErrors(row.id).length ? 'true' : undefined"
                        :aria-describedby="
                          valueErrors(row.id).length ? controlId(row.id, 'value-error') : undefined
                        "
                        @update:model-value="
                          (value) => edit(rowById.get(row.id)!, { value: String(value) })
                        "
                      />
                      <p
                        v-if="valueErrors(row.id).length"
                        :id="controlId(row.id, 'value-error')"
                        class="text-destructive text-xs"
                      >
                        {{ valueErrors(row.id).join(' ') }}
                      </p>
                      <p
                        v-else-if="
                          !qualitative && valueProblem(draftOf(rowById.get(row.id)!).value, scale)
                        "
                        class="text-muted-foreground text-xs"
                      >
                        {{
                          t(
                            `calif.grading.hint.${valueProblem(draftOf(rowById.get(row.id)!).value, scale)}`,
                            {
                              min: localized(scale?.min_value, locale),
                              max: localized(scale?.max_value, locale),
                              decimals: scale?.decimals ?? 2,
                            },
                          )
                        }}
                      </p>
                    </template>
                    <template v-else>
                      <span v-if="isDirty(rowById.get(row.id)!)">
                        {{
                          qualitative
                            ? (scale?.values.find(
                                (v) => v.public_id === draftOf(rowById.get(row.id)!).scaleValue,
                              )?.label ?? '—')
                            : draftOf(rowById.get(row.id)!).value || '—'
                        }}
                      </span>
                      <span v-else>
                        {{
                          localized(cellOf(rowById.get(row.id)!).value, locale) ||
                          cellOf(rowById.get(row.id)!).label ||
                          '—'
                        }}
                      </span>
                      <span
                        v-if="!rowById.get(row.id)!.enrollment_active"
                        class="text-muted-foreground block text-xs"
                      >
                        {{ t('calif.grading.inactive') }}
                      </span>
                    </template>
                  </template>

                  <!-- Resultado -->
                  <template v-else-if="column.id === 'result'">
                    <span v-if="isDirty(rowById.get(row.id)!)">{{
                      t('calif.grading.pending')
                    }}</span>
                    <span v-else>
                      {{ cellOf(rowById.get(row.id)!).label ?? '' }}
                      <span v-if="cellOf(rowById.get(row.id)!).is_passing !== null" class="block">
                        {{
                          t(
                            cellOf(rowById.get(row.id)!).is_passing
                              ? 'calif.grading.passing'
                              : 'calif.grading.failing',
                          )
                        }}
                      </span>
                      <span v-else-if="!cellOf(rowById.get(row.id)!).label">—</span>
                    </span>
                  </template>

                  <!-- Propuesta -->
                  <template v-else-if="column.id === 'proposal'">
                    <span v-if="cellOf(rowById.get(row.id)!).calculated_value != null">
                      {{ localized(cellOf(rowById.get(row.id)!).calculated_value, locale) }}
                    </span>
                    <span v-else>—</span>
                    <Button
                      v-if="canUseProposal(rowById.get(row.id)!)"
                      type="button"
                      variant="ghost"
                      size="sm"
                      :class="touch"
                      :aria-label="t('calif.grading.useProposalFor', { student: row.name })"
                      @click="useProposal(rowById.get(row.id)!)"
                    >
                      {{ t('calif.grading.useProposal') }}
                    </Button>
                  </template>

                  <!-- Comentario -->
                  <template v-else-if="column.id === 'comment'">
                    <Button
                      v-if="editable && rowById.get(row.id)!.enrollment_active"
                      :id="controlId(row.id, 'comment')"
                      type="button"
                      variant="ghost"
                      size="sm"
                      :class="touch"
                      :aria-label="
                        t(
                          draftOf(rowById.get(row.id)!).comment
                            ? 'calif.grading.comment.editFor'
                            : 'calif.grading.comment.addFor',
                          { student: row.name },
                        )
                      "
                      :aria-invalid="rowErrors[row.id]?.comment ? 'true' : undefined"
                      :aria-describedby="
                        rowErrors[row.id]?.comment ? controlId(row.id, 'comment-error') : undefined
                      "
                      @click="openComment(rowById.get(row.id)!)"
                    >
                      <MessageSquare class="size-4" aria-hidden="true" />
                      {{
                        t(
                          draftOf(rowById.get(row.id)!).comment
                            ? 'calif.grading.comment.edit'
                            : 'calif.grading.comment.add',
                        )
                      }}
                    </Button>
                    <p v-else class="max-w-xs text-xs wrap-anywhere whitespace-pre-line">
                      {{ draftOf(rowById.get(row.id)!).comment || '—' }}
                    </p>
                    <p
                      v-if="rowErrors[row.id]?.comment"
                      :id="controlId(row.id, 'comment-error')"
                      class="text-destructive text-xs"
                    >
                      {{ rowErrors[row.id]!.comment!.join(' ') }}
                    </p>
                  </template>

                  <!-- Estado -->
                  <template v-else>
                    <span class="text-sm">{{
                      t(`calif.grading.state.${status(rowById.get(row.id)!)}`)
                    }}</span>
                    <span
                      v-if="cellOf(rowById.get(row.id)!).public_id"
                      class="text-muted-foreground block text-xs"
                    >
                      {{
                        t(
                          evaluation.status === 'cerrada'
                            ? 'calif.grading.definitive'
                            : 'calif.grading.provisional',
                        )
                      }}
                    </span>
                  </template>
                </template>
              </template>
            </GradingGrid>

            <div
              v-if="editable || dirtyCount > 0"
              data-slot="calif-grading-footer"
              class="bg-background border-border sticky bottom-0 z-10 flex flex-wrap items-center gap-3 border-t py-2"
            >
              <Button
                v-if="editable"
                type="button"
                :class="touch"
                :disabled="dirtyCount === 0 || saving"
                @click="save"
              >
                {{ t('calif.form.save') }}
              </Button>
              <p aria-live="polite" data-testid="calif-grading-pending" class="text-sm">
                {{ t('calif.grading.unsaved', { count: dirtyCount }) }}
              </p>
              <p role="status" data-testid="calif-grading-message" class="text-sm">
                {{ message }}
              </p>
            </div>
          </template>

          <ComponentsSection
            v-if="scale && !qualitative"
            :key="`${evaluation.public_id}:${subjectId}`"
            ref="components"
            :evaluation="evaluation.public_id"
            :subject="subjectId!"
            :scale="scale"
            :editable="editable"
            :confirm="actions.confirmation.ask"
            @dirty="(count) => (componentsDirty = count)"
            @proposals="updateProposals"
            @closed="closeByOther"
          />
        </template>
      </template>
    </template>

    <CommentSheet
      v-model:open="commentOpen"
      :student="commentRow?.student_name ?? ''"
      :comment="commentRow ? draftOf(commentRow).comment : ''"
      @accept="(comment) => commentRow && edit(commentRow, { comment })"
    />
    <ReopenDialog v-model:open="reopenOpen" :evaluation="evaluation" @confirm="reopen" />
    <TransitionsPanel v-model:open="logOpen" :evaluation="evaluation" />
    <ConfirmDialog
      :open="actions.confirmation.open.value"
      :request="actions.confirmation.request.value"
      @confirm="actions.confirmation.confirm"
      @cancel="actions.confirmation.cancel"
    />
  </div>
</template>
