<script setup lang="ts">
/**
 * `/evaluacion/grupos/:id/competencias` (`interfaz-competencias-1.16.md §6`, `REQ-CALIF-001`, `1.16-e2`): rejilla de
 * valoración por competencia de una evaluación de grupo. Guardado como `interfaz-1.16-d.md §6.4`, pero solo viajan las
 * celdas cambiadas (lotes de 1.000; `scale_value: null` borra). Nada de nombres ni valoraciones va al navegador, a la URL
 * ni al título (`IU-3`).
 */
import { computed, nextTick, onBeforeUnmount, ref, shallowRef, watch } from 'vue'
import { onBeforeRouteLeave, onBeforeRouteUpdate, useRoute } from 'vue-router'
import { CircleCheck, Lock } from '@lucide/vue'
import { useAcademicYear, usePinAcademicYear } from '@/academic-year'
import ConfirmDialog from '@/components/ConfirmDialog.vue'
import { useConfirm } from '@/components/useConfirm'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { useT } from '@/i18n'
import ErrorState from '@/layouts/components/ErrorState.vue'
import LoadingState from '@/layouts/components/LoadingState.vue'
import { resolveErrorState, type ShellErrorState } from '@/layouts/errorState'
import { useSession } from '@/session/useSession'
import { getCompetencyResults, getGroupEvaluation, putCompetencyResults } from '../api'
import GradingGrid from '../components/GradingGrid.vue'
import { actionErrorText, conflictCode, fieldErrors, problemStatus } from '../composables/problem'
import { usePermissions } from '../composables/usePermissions'
import type { CompetencyResultsGrid, CompetencyResultWrite, GroupEvaluationDetail } from '../types'

type Row = CompetencyResultsGrid['enrollments'][number]

const MAX_BATCH = 1000

const t = useT()
const route = useRoute()
const { can } = usePermissions()
const { user } = useSession()
const confirmation = useConfirm()

const evaluation = ref<GroupEvaluationDetail | null>(null)
const loadError = shallowRef<ShellErrorState | null>(null)
const loading = ref(false)
const grid = ref<CompetencyResultsGrid | null>(null)
const gridError = shallowRef<ShellErrorState | null>(null)
const notConfigured = ref(false)
const gridLoading = ref(false)
/** Celdas tocadas: `matrícula|competencia` → valor de la escala (`''` = sin valorar). */
const drafts = ref<Record<string, string>>({})
const cellErrors = ref<Record<string, string[]>>({})
const fillValues = ref<Record<string, string>>({})
const shownColumn = ref('')
const formError = ref('')
const message = ref('')
const fillMessage = ref('')
const saving = ref(false)
const closedByOther = ref(false)
const summary = ref<HTMLElement>()

usePinAcademicYear(computed(() => evaluation.value?.academic_year ?? null))
const { writable, readOnly } = useAcademicYear()

const evaluationId = computed(() => String(route.params.id ?? ''))
const canRead = computed(() => can('evaluacion_competencias.leer'))
const competencies = computed(() => grid.value?.competencies ?? [])
const scaleValues = computed(() => grid.value?.grading_scale.values ?? [])
const rows = computed(() => grid.value?.enrollments ?? [])
const rowById = computed(() => new Map(rows.value.map((row) => [row.enrollment, row])))
const competencyById = computed(() => new Map(competencies.value.map((c) => [c.public_id, c])))
const activeColumn = computed(() =>
  competencyById.value.has(shownColumn.value)
    ? shownColumn.value
    : competencies.value[0]?.public_id,
)

const reason = computed<'closed' | 'year' | 'consult' | null>(() => {
  if (!evaluation.value || !grid.value) return null
  if (evaluation.value.status !== 'abierta') return 'closed'
  if (readOnly.value) return 'year'

  return grid.value.writable && can('evaluacion_competencias.actualizar') ? null : 'consult'
})
const editable = computed(() => reason.value === null && writable.value)

const columns = computed(() => competencies.value.map((c) => ({ id: c.public_id, label: c.code })))
const gridRows = computed(() =>
  rows.value.map((row) => ({ id: row.enrollment, name: row.student_name })),
)

const key = (enrollment: string, competency: string): string => `${enrollment}|${competency}`
const resultOf = (row: Row, competency: string) =>
  row.results.find((result) => result.competency === competency)
const savedValue = (row: Row, competency: string): string =>
  resultOf(row, competency)?.scale_value ?? ''
const valueOf = (row: Row, competency: string): string =>
  drafts.value[key(row.enrollment, competency)] ?? savedValue(row, competency)
const isDirty = (row: Row, competency: string): boolean =>
  row.enrollment_active && valueOf(row, competency) !== savedValue(row, competency)

function textOf(row: Row, competency: string): string {
  if (!isDirty(row, competency)) return resultOf(row, competency)?.label ?? '—'

  return (
    scaleValues.value.find((v) => v.public_id === valueOf(row, competency))?.label ??
    t('calif.competencyResults.unrated')
  )
}

const changes = computed<CompetencyResultWrite[]>(() =>
  rows.value.flatMap((row) =>
    competencies.value
      .filter((c) => isDirty(row, c.public_id))
      .map((c) => ({
        enrollment: row.enrollment,
        competency: c.public_id,
        scale_value: valueOf(row, c.public_id) || null,
      })),
  ),
)
const dirtyCount = computed(() => changes.value.length)

function edit(enrollment: string, competency: string, value: string): void {
  drafts.value[key(enrollment, competency)] = value
  delete cellErrors.value[key(enrollment, competency)]
}

function restore(enrollment: string, competency: string): void {
  delete drafts.value[key(enrollment, competency)]
  delete cellErrors.value[key(enrollment, competency)]
}

/** `OPEN-CALIF-60` = B: solo las casillas sin valorar de matrículas activas; nada viaja hasta «Guardar». */
function fill(competency: string): void {
  const value = fillValues.value[competency]

  if (!value || !editable.value) return

  const empty = rows.value.filter((row) => row.enrollment_active && valueOf(row, competency) === '')

  for (const row of empty) edit(row.enrollment, competency, value)

  message.value = ''
  fillMessage.value = t('calif.competencyResults.filled', { count: empty.length })
}

let sequence = 0

function reset(): void {
  drafts.value = {}
  cellErrors.value = {}
  fillValues.value = {}
  formError.value = ''
  message.value = ''
  fillMessage.value = ''
  closedByOther.value = false
}

async function load(): Promise<void> {
  const current = ++sequence
  const id = evaluationId.value

  loading.value = true
  loadError.value = null
  evaluation.value = null
  grid.value = null
  reset()

  try {
    const next = await getGroupEvaluation(id)

    if (current !== sequence) return

    evaluation.value = next
  } catch (err) {
    if (current === sequence) loadError.value = resolveErrorState(err)

    return
  } finally {
    if (current === sequence) loading.value = false
  }

  await loadGrid()
}

async function loadGrid(): Promise<void> {
  const current = sequence

  grid.value = null
  gridError.value = null
  notConfigured.value = false

  if (!canRead.value) return

  gridLoading.value = true

  try {
    const next = await getCompetencyResults(evaluationId.value)

    if (current === sequence) grid.value = next
  } catch (err) {
    if (current !== sequence) return

    if (conflictCode(err) === 'calif.conflict.competencies_not_configured') {
      notConfigured.value = true
    } else {
      gridError.value = resolveErrorState(err)
    }
  } finally {
    if (current === sequence) gridLoading.value = false
  }
}

watch(evaluationId, (id) => id && void load(), { immediate: true })

async function save(): Promise<void> {
  const group = evaluationId.value
  const atStart = sequence
  const stale = (): boolean => atStart !== sequence
  const sent = changes.value

  if (sent.length === 0 || saving.value) return

  const deletions = sent.filter((write) => write.scale_value === null).length

  if (deletions > 0) {
    const confirmed = await confirmation.ask({
      title: t('calif.competencyResults.delete.title'),
      description: t('calif.competencyResults.delete.description', { count: deletions }),
      confirmLabel: t('calif.competencyResults.delete.confirm'),
      destructive: true,
    })

    if (!confirmed || stale()) return
  }

  saving.value = true
  formError.value = ''
  message.value = ''
  fillMessage.value = ''
  cellErrors.value = {}

  let saved = 0

  for (let start = 0; start < sent.length; start += MAX_BATCH) {
    const batch = sent.slice(start, start + MAX_BATCH)

    try {
      const response = await putCompetencyResults(group, batch)

      if (stale()) break

      for (const { enrollment, ...cell } of response.results) {
        const row = rowById.value.get(enrollment)

        if (!row) continue

        const cellKey = key(enrollment, cell.competency)

        // Lo que se cambió mientras se guardaba sigue pendiente.
        if ((drafts.value[cellKey] ?? '') === (cell.scale_value ?? '')) delete drafts.value[cellKey]

        row.results = [...row.results.filter((r) => r.competency !== cell.competency), cell]
      }

      saved += batch.length
    } catch (err) {
      if (stale()) break

      await handleSaveError(err, batch)

      if (saved > 0) message.value = t('calif.grading.partial', { saved, total: sent.length })

      saving.value = false

      return
    }
  }

  if (!stale()) message.value = t('calif.competencyResults.saved', { count: saved })
  saving.value = false
}

async function handleSaveError(err: unknown, batch: CompetencyResultWrite[]): Promise<void> {
  if (conflictCode(err) === 'calif.conflict.evaluation_closed') {
    // La rejilla pasa a lectura y lo no guardado sigue visible (`CA-CALIF-153`).
    closedByOther.value = true
    if (evaluation.value) evaluation.value = { ...evaluation.value, status: 'cerrada' }
    formError.value = actionErrorText(err, t)

    return
  }

  if (problemStatus(err) !== 422) {
    formError.value = actionErrorText(err, t)

    return
  }

  const mapped: Record<string, string[]> = {}
  const rest: string[] = []

  for (const [field, messages] of Object.entries(fieldErrors(err))) {
    const match = /^results\.(\d+)\./.exec(field)
    const item = match ? batch[Number(match[1])] : undefined

    if (item) (mapped[key(item.enrollment, item.competency)] ??= []).push(...messages)
    else rest.push(...messages)
  }

  cellErrors.value = mapped
  formError.value = rest.join(' ')
  await nextTick()
  summary.value?.focus()
}

const controlId = (enrollment: string, competency: string): string =>
  `calif-c-${enrollment}-${competency}`

const errorList = computed(() =>
  Object.entries(cellErrors.value).map(([cellKey, messages]) => {
    const [enrollment, competency] = cellKey.split('|') as [string, string]

    return {
      competency,
      target: controlId(enrollment, competency),
      text: t('calif.competencyResults.errorFor', {
        student: rowById.value.get(enrollment)?.student_name ?? '',
        code: competencyById.value.get(competency)?.code ?? '',
        message: messages.join(' '),
      }),
    }
  }),
)

/** En móvil la celda puede ser de otra competencia: primero se muestra su columna. */
async function focusCell(item: { competency: string; target: string }): Promise<void> {
  shownColumn.value = item.competency
  await nextTick()
  document.getElementById(item.target)?.focus()
}

async function confirmDiscard(): Promise<boolean> {
  if (dirtyCount.value === 0 || user.value === null) return true

  return confirmation.ask({
    title: t('calif.grading.leave.title'),
    description: t('calif.grading.leave.description', { count: dirtyCount.value }),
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

watch(dirtyCount, (count) => {
  if (count > 0) window.addEventListener('beforeunload', onBeforeUnload)
  else window.removeEventListener('beforeunload', onBeforeUnload)
})

onBeforeUnmount(() => window.removeEventListener('beforeunload', onBeforeUnload))

const selectClass =
  'border-input bg-background focus-visible:ring-ring/50 rounded-lg border px-2 text-sm focus-visible:ring-3 h-8 [@media(any-pointer:coarse)]:min-h-11'
const touch = '[@media(any-pointer:coarse)]:min-h-11'
/** Columna de alumno fija en escritorio, sin tapar el control enfocado (2.4.11); sin ampliar `GradingGrid`. */
const stickyClass =
  'md:[&_tbody_th]:bg-background md:[&_tbody_th]:sticky md:[&_tbody_th]:left-0 md:[&_thead_th:first-child]:bg-background md:[&_thead_th:first-child]:sticky md:[&_thead_th:first-child]:left-0 md:[&_select]:scroll-ml-56'
</script>

<template>
  <div class="mx-auto flex max-w-6xl flex-col gap-4 px-4 py-6">
    <LoadingState v-if="loading" />
    <ErrorState v-else-if="loadError" :state="loadError" @retry="load" />
    <template v-else-if="evaluation">
      <header class="flex flex-col gap-2">
        <h1 class="text-lg font-semibold wrap-anywhere">
          {{
            t('calif.competencyResults.heading', {
              name: evaluation.evaluation_period_name,
              group: evaluation.group_name ?? '',
            })
          }}
        </h1>
        <div class="flex flex-wrap items-center gap-2">
          <Badge :variant="evaluation.status === 'abierta' ? 'outline' : 'secondary'" class="gap-1">
            <Lock v-if="evaluation.status === 'cerrada'" class="size-3.5" aria-hidden="true" />
            <CircleCheck v-else class="size-3.5" aria-hidden="true" />
            {{ t(`calif.evaluations.status.${evaluation.status}`) }}
          </Badge>
        </div>
      </header>

      <p v-if="!canRead" data-slot="calif-no-permission" class="text-sm">
        {{
          t('calif.competencies.catalog.missingPermission', {
            permission: 'evaluacion_competencias.leer',
          })
        }}
      </p>
      <LoadingState v-else-if="gridLoading" />
      <ErrorState v-else-if="gridError" :state="gridError" @retry="loadGrid" />
      <div v-else-if="notConfigured" data-slot="calif-not-configured" class="text-sm">
        <p>{{ t('calif.competencyResults.notConfigured') }}</p>
        <RouterLink
          v-if="can('configuracion_evaluacion.leer')"
          :to="{ name: 'calif-config' }"
          class="text-primary-on-background inline-flex items-center underline underline-offset-4"
          :class="touch"
        >
          {{ t('calif.competencyResults.goToConfig') }}
        </RouterLink>
      </div>
      <template v-else-if="grid">
        <p
          v-if="reason"
          role="note"
          data-slot="calif-grading-reason"
          class="border-border bg-muted rounded-lg border px-3 py-2 text-sm"
        >
          {{
            reason === 'consult'
              ? t('calif.competencyResults.consult')
              : t(`calif.grading.reason.${reason}`)
          }}
        </p>

        <details v-if="competencies.length > 0" data-slot="calif-competency-guide">
          <summary class="cursor-pointer text-sm font-medium" :class="touch">
            {{ t('calif.competencyResults.guide') }}
          </summary>
          <div v-for="competency in competencies" :key="competency.public_id" class="mt-2 text-sm">
            <h2 class="font-medium">
              {{ competency.code }}
              <span :lang="competency.name_locale ?? undefined">{{ competency.name }}</span>
            </h2>
            <ul class="list-disc pl-5">
              <li v-for="descriptor in competency.descriptors" :key="descriptor.code">
                {{ descriptor.code }}
                <span :lang="descriptor.description_locale ?? undefined">
                  {{ descriptor.description }}
                </span>
              </li>
            </ul>
          </div>
        </details>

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
                @click.prevent="focusCell(item)"
              >
                {{ item.text }}
              </a>
            </li>
          </ul>
        </div>
        <p v-if="formError" role="alert" class="text-destructive text-sm">{{ formError }}</p>

        <p v-if="rows.length === 0" data-slot="calif-no-students" class="text-sm">
          {{ t('calif.grading.noStudents') }}
        </p>
        <p v-else-if="competencies.length === 0" data-slot="calif-no-competencies" class="text-sm">
          {{
            t(
              evaluation.status === 'cerrada'
                ? 'calif.competencyResults.closedEmpty'
                : 'calif.competencyResults.notConfigured',
            )
          }}
        </p>
        <template v-else>
          <div class="flex flex-wrap items-center gap-2 md:hidden">
            <label for="calif-competency" class="text-sm font-medium">
              {{ t('calif.competencyResults.shown') }}
            </label>
            <select
              id="calif-competency"
              :value="activeColumn"
              :class="selectClass"
              class="max-w-full"
              @change="shownColumn = ($event.target as HTMLSelectElement).value"
            >
              <option v-for="c in competencies" :key="c.public_id" :value="c.public_id">
                {{ c.code }} {{ c.name }}
              </option>
            </select>
          </div>

          <ul v-if="editable" data-slot="calif-fill" class="flex flex-wrap gap-3">
            <li
              v-for="c in competencies"
              :key="c.public_id"
              class="flex flex-wrap items-center gap-2"
              :class="{ 'max-md:hidden': c.public_id !== activeColumn }"
            >
              <span class="text-sm font-medium" aria-hidden="true">{{ c.code }}</span>
              <select
                v-model="fillValues[c.public_id]"
                :class="selectClass"
                :data-fill="c.public_id"
                :aria-label="t('calif.competencyResults.fillValue', { code: c.code })"
              >
                <option :value="undefined" disabled>
                  {{ t('calif.competencyResults.fillChoose') }}
                </option>
                <option v-for="v in scaleValues" :key="v.public_id" :value="v.public_id">
                  {{ v.label }}
                </option>
              </select>
              <Button
                type="button"
                variant="outline"
                size="sm"
                :class="touch"
                :disabled="!fillValues[c.public_id] || saving"
                :aria-label="t('calif.competencyResults.fillFor', { code: c.code })"
                @click="fill(c.public_id)"
              >
                {{ t('calif.competencyResults.fill') }}
              </Button>
            </li>
          </ul>
          <p role="status" data-testid="calif-fill-message" class="text-sm">{{ fillMessage }}</p>

          <GradingGrid
            :class="stickyClass"
            :caption="t('calif.competencyResults.caption')"
            :row-label="t('calif.grading.columns.student')"
            :columns="columns"
            :rows="gridRows"
            :active-column="activeColumn"
            @restore="restore"
          >
            <template #cell="{ row, column }">
              <template v-if="rowById.get(row.id)">
                <template v-if="editable && rowById.get(row.id)!.enrollment_active">
                  <select
                    :id="controlId(row.id, column.id)"
                    :value="valueOf(rowById.get(row.id)!, column.id)"
                    :class="selectClass"
                    :data-grid-row="row.id"
                    :data-grid-column="column.id"
                    :aria-label="
                      t('calif.competencyResults.a11y', {
                        student: row.name,
                        code: column.label,
                        name: competencyById.get(column.id)?.name ?? '',
                      })
                    "
                    :aria-invalid="cellErrors[`${row.id}|${column.id}`] ? 'true' : undefined"
                    :aria-describedby="
                      cellErrors[`${row.id}|${column.id}`]
                        ? `${controlId(row.id, column.id)}-error`
                        : undefined
                    "
                    @change="edit(row.id, column.id, ($event.target as HTMLSelectElement).value)"
                  >
                    <option value="">{{ t('calif.competencyResults.unrated') }}</option>
                    <option v-for="v in scaleValues" :key="v.public_id" :value="v.public_id">
                      {{ v.label }}
                    </option>
                  </select>
                  <p
                    v-if="cellErrors[`${row.id}|${column.id}`]"
                    :id="`${controlId(row.id, column.id)}-error`"
                    class="text-destructive text-xs"
                  >
                    {{ cellErrors[`${row.id}|${column.id}`]!.join(' ') }}
                  </p>
                </template>
                <template v-else>
                  <span>{{ textOf(rowById.get(row.id)!, column.id) }}</span>
                  <span
                    v-if="!rowById.get(row.id)!.enrollment_active"
                    class="text-muted-foreground block text-xs"
                  >
                    {{ t('calif.grading.inactive') }}
                  </span>
                </template>
                <span
                  v-if="isDirty(rowById.get(row.id)!, column.id)"
                  class="text-muted-foreground block text-xs"
                >
                  {{ t(`calif.grading.state.${closedByOther ? 'notSaved' : 'unsaved'}`) }}
                </span>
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
            <p role="status" data-testid="calif-grading-message" class="text-sm">{{ message }}</p>
          </div>
        </template>
      </template>
    </template>

    <ConfirmDialog
      :open="confirmation.open.value"
      :request="confirmation.request.value"
      @confirm="confirmation.confirm"
      @cancel="confirmation.cancel"
    />
  </div>
</template>
