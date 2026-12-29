<script setup lang="ts">
/**
 * `/evaluacion/boletines?evaluation=<id>` (`boletines-1.17-b.md §7`, `REQ-CALIF-002`, `1.17-b1`): emisión, progreso,
 * lista, descarga y validación de los boletines de una evaluación de grupo. Las acciones siguen a
 * `can_issue_report_cards` y `can_validate_report_cards` (P9, permiso y tutoría) **y** al estado; el servidor decide
 * (`INV-002`). Sin `boletin.leer` no se pide nada de boletines (P8). El progreso se consulta solo con una emisión
 * abierta y la pestaña visible (`CA-CALIF-191`). Ni nombres ni URL firmadas van al navegador ni a la URL (`IU-3`).
 */
import { computed, onBeforeUnmount, ref, shallowRef, watch } from 'vue'
import { useRoute } from 'vue-router'
import { CircleCheck, CircleX, Clock, History, ShieldAlert, TriangleAlert } from '@lucide/vue'
import { useAcademicYear, usePinAcademicYear } from '@/academic-year'
import ConfirmDialog from '@/components/ConfirmDialog.vue'
import { useConfirm } from '@/components/useConfirm'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import {
  DataTable,
  useDataTableFormatters,
  type DataTableColumn,
  type DataTableLocalFetcher,
} from '@/data-table'
import { useT } from '@/i18n'
import EmptyState from '@/layouts/components/EmptyState.vue'
import ErrorState from '@/layouts/components/ErrorState.vue'
import LoadingState from '@/layouts/components/LoadingState.vue'
import { resolveErrorState, type ShellErrorState } from '@/layouts/errorState'
import {
  createReportCardRun,
  getGroupEvaluation,
  getReportCardDownload,
  listReportCardRuns,
  listReportCards,
  REPORT_CARD_MAX_BATCH,
  validateReportCard,
  validateReportCards,
} from '../api'
import { allPages } from '../composables/allPages'
import { actionErrorText } from '../composables/problem'
import { usePermissions } from '../composables/usePermissions'
import type { GroupEvaluation, ReportCard, ReportCardRun } from '../types'

const POLL_MS = 2000
const POLL_ERROR_MS = 10000
const OPEN_RUN = ['pendiente', 'en_curso']
const FAILURES = [
  'module_disabled',
  'academic_year_closed',
  'evaluation_reopened',
  'enrollment_unavailable',
  'render_failed',
  'resource_missing',
  'renderer_unavailable',
  'enqueue_failed',
  'run_stale',
]

const t = useT()
const route = useRoute()
const { can } = usePermissions()
const { formatDateTime } = useDataTableFormatters()
const confirmation = useConfirm()

const evaluation = shallowRef<GroupEvaluation | null>(null)
const loadError = shallowRef<ShellErrorState | null>(null)
const loading = ref(false)
const cards = shallowRef<ReportCard[]>([])
const runs = shallowRef<ReportCardRun[]>([])
const selected = ref<Set<string>>(new Set())
const busy = ref(false)
const message = ref('')
const error = ref('')
const table = ref<{ refresh: () => Promise<void> } | null>(null)

usePinAcademicYear(computed(() => evaluation.value?.academic_year ?? null))
const { writable, readOnly } = useAcademicYear()

const evaluationId = computed(() => {
  const value = route.query.evaluation

  return typeof value === 'string' ? value : ''
})
const canSee = computed(() => can('boletin.leer'))
const openRun = computed(() => runs.value.find((run) => OPEN_RUN.includes(run.status)) ?? null)
const lastRun = computed(() => openRun.value ?? runs.value[0] ?? null)
const closed = computed(() => evaluation.value?.status === 'cerrada')
const mayIssue = computed(
  () => !!evaluation.value?.can_issue_report_cards && writable.value && closed.value,
)
const mayValidate = computed(
  () => !!evaluation.value?.can_validate_report_cards && writable.value && closed.value,
)
/** P3 y P6: vigente, exige validación y aún no la tiene. */
const pending = (card: ReportCard): boolean =>
  card.status === 'generado' && !!card.current && !!card.validation_required && !card.validated_at
const pendingCards = computed(() => cards.value.filter(pending))
const chosen = computed(() =>
  pendingCards.value.filter((card) => selected.value.has(card.public_id)),
)

// --- Carga -----------------------------------------------------------------

let sequence = 0

async function loadEvaluation(id: string): Promise<void> {
  const found = await getGroupEvaluation(id)

  if (id === evaluationId.value) evaluation.value = found
}

async function loadRuns(): Promise<void> {
  const current = evaluation.value

  if (!current) return

  const result = await listReportCardRuns({
    academic_year: current.academic_year,
    group_evaluation: [current.public_id],
    sort: '-created_at',
    per_page: 10,
  })

  if (evaluation.value?.public_id === current.public_id) runs.value = result.data
}

async function load(): Promise<void> {
  const id = evaluationId.value
  const current = ++sequence

  stopPolling()
  evaluation.value = null
  cards.value = []
  runs.value = []
  selected.value = new Set()
  loadError.value = null
  message.value = ''
  error.value = ''

  if (!id || !canSee.value) return

  loading.value = true

  try {
    await loadEvaluation(id)
    await loadRuns()
  } catch (err) {
    if (current === sequence) loadError.value = resolveErrorState(err)
  } finally {
    if (current === sequence) loading.value = false
  }

  schedulePoll()
}

const fetchCards: DataTableLocalFetcher<ReportCard> = async () => {
  const current = evaluation.value

  if (!current) return { data: [] }

  const rows = await allPages((page) =>
    listReportCards({
      academic_year: current.academic_year,
      group_evaluation: [current.public_id],
      per_page: 100,
      page,
    }),
  )

  cards.value = rows

  return { data: rows }
}

/** Tras una acción o el fin de una emisión: estado de la evaluación, emisiones y lista. */
async function reload(): Promise<void> {
  selected.value = new Set()

  try {
    await loadEvaluation(evaluationId.value)
    await loadRuns()
  } catch {
    /* la lista muestra su propio error */
  }

  await table.value?.refresh()
}

// --- Progreso (`CA-CALIF-191`) ----------------------------------------------

let timer: ReturnType<typeof setTimeout> | null = null
let disposed = false

function stopPolling(): void {
  if (timer !== null) clearTimeout(timer)

  timer = null
}

function schedulePoll(delay = POLL_MS): void {
  stopPolling()

  if (disposed || !openRun.value || document.visibilityState !== 'visible') return

  timer = setTimeout(() => void poll(), delay)
}

async function poll(): Promise<void> {
  stopPolling()

  const followed = openRun.value?.public_id

  try {
    await loadRuns()

    if (followed && openRun.value?.public_id !== followed) {
      await reload()
      message.value = t('calif.reportCards.flash.finished')
    }
  } catch {
    schedulePoll(POLL_ERROR_MS)

    return
  }

  schedulePoll()
}

function onVisibility(): void {
  if (document.visibilityState !== 'visible') {
    stopPolling()
  } else if (openRun.value) {
    void poll()
  }
}

document.addEventListener('visibilitychange', onVisibility)
onBeforeUnmount(() => {
  disposed = true
  stopPolling()
  document.removeEventListener('visibilitychange', onVisibility)
})

watch([evaluationId, canSee], () => void load(), { immediate: true })

// --- Acciones ----------------------------------------------------------------

async function run(action: () => Promise<string>): Promise<void> {
  busy.value = true
  message.value = ''
  error.value = ''

  try {
    message.value = await action()
  } catch (err) {
    error.value = actionErrorText(err, t)
  } finally {
    await reload()
    busy.value = false
    schedulePoll()
  }
}

async function issue(): Promise<void> {
  const current = evaluation.value

  if (!current) return

  const replaces = cards.value.some((card) => card.current && card.status === 'generado')
  const confirmed = await confirmation.ask({
    title: t('calif.reportCards.issue.title'),
    description: replaces
      ? t('calif.reportCards.issue.replaces')
      : t('calif.reportCards.issue.description'),
    confirmLabel: t('calif.reportCards.issue.confirm'),
  })

  if (!confirmed) return

  await run(async () => {
    runs.value = [...(await createReportCardRun(current.public_id)).data, ...runs.value]

    return t('calif.reportCards.flash.issued')
  })
}

async function validate(targets: ReportCard[]): Promise<void> {
  const current = evaluation.value

  if (!current || targets.length === 0) return

  const confirmed = await confirmation.ask({
    title: t('calif.reportCards.validate.title', { count: targets.length }, targets.length),
    description: t('calif.reportCards.validate.statement'),
    confirmLabel: t('calif.reportCards.validate.confirm'),
  })

  if (!confirmed) return

  await run(async () => {
    if (targets.length === 1) {
      await validateReportCard(targets[0]!.public_id)
    } else {
      await validateReportCards(
        current.public_id,
        targets.map((card) => card.public_id),
      )
    }

    return t('calif.reportCards.flash.validated')
  })
}

async function download(card: ReportCard): Promise<void> {
  message.value = ''
  error.value = ''

  try {
    const { url } = await getReportCardDownload(card.public_id)
    const link = document.createElement('a')

    if (!['http:', 'https:'].includes(new URL(url, window.location.origin).protocol)) return

    link.href = url
    link.target = '_blank'
    link.rel = 'noopener noreferrer'
    link.click()
  } catch (err) {
    error.value = actionErrorText(err, t)
  }
}

function toggle(card: ReportCard, checked: boolean): void {
  const next = new Set(selected.value)

  if (checked && next.size < REPORT_CARD_MAX_BATCH) next.add(card.public_id)
  else next.delete(card.public_id)

  selected.value = next
}

function selectAll(): void {
  selected.value = new Set(
    pendingCards.value.slice(0, REPORT_CARD_MAX_BATCH).map((card) => card.public_id),
  )
}

// --- Presentación ------------------------------------------------------------

const columns = computed<DataTableColumn<ReportCard>[]>(() => [
  ...(mayValidate.value
    ? [{ id: 'select', headerKey: 'calif.reportCards.columns.select', card: 'field' as const }]
    : []),
  {
    id: 'student_name',
    headerKey: 'calif.reportCards.columns.student',
    rowHeader: true,
    hideable: false,
    card: 'title',
  },
  { id: 'locale', headerKey: 'calif.reportCards.columns.locale', card: 'subtitle' },
  { id: 'status', headerKey: 'calif.reportCards.columns.status', card: 'field' },
  { id: 'current', headerKey: 'calif.reportCards.columns.current', card: 'field' },
  { id: 'validation', headerKey: 'calif.reportCards.columns.validation', card: 'field' },
  {
    id: 'actions',
    headerKey: 'calif.reportCards.columns.actions',
    hideable: false,
    card: 'actions',
  },
])

const language = (card: ReportCard): string => t(`translatable.locales.${card.locale}`)
const failureText = (card: ReportCard): string =>
  t(
    `calif.reportCards.failure.${FAILURES.includes(card.failure_code ?? '') ? card.failure_code : 'unknown'}`,
  )
const downloadable = (card: ReportCard): boolean =>
  card.status === 'generado' || card.status === 'sustituido'
const named = (key: string, card: ReportCard): string =>
  t(`calif.reportCards.action.${key}For`, {
    name: card.student_name ?? '',
    language: language(card),
  })
</script>

<template>
  <div class="mx-auto flex max-w-6xl flex-col gap-4 px-4 py-6">
    <h1 class="text-lg font-semibold">{{ t('calif.reportCards.title') }}</h1>

    <EmptyState
      v-if="!canSee"
      :icon="ShieldAlert"
      :title="t('calif.reportCards.noPermission.title')"
      :text="t('calif.reportCards.noPermission.text')"
    />
    <EmptyState
      v-else-if="!evaluationId"
      :icon="TriangleAlert"
      :title="t('calif.reportCards.noEvaluation.title')"
      :text="t('calif.reportCards.noEvaluation.text')"
    />
    <LoadingState v-else-if="loading" />
    <ErrorState v-else-if="loadError" :state="loadError" @retry="load" />

    <template v-else-if="evaluation">
      <p class="text-sm">
        {{
          t('calif.reportCards.context', {
            name: evaluation.evaluation_period_name,
            group: evaluation.group_name ?? '',
          })
        }}
      </p>
      <p
        v-if="readOnly"
        role="note"
        data-slot="calif-read-only"
        class="border-border bg-muted rounded-lg border px-3 py-2 text-sm"
      >
        {{ t('calif.readOnly') }}
      </p>
      <p v-if="!closed" role="note" class="text-muted-foreground text-sm">
        {{ t('calif.reportCards.notClosed') }}
      </p>
      <p
        v-if="!mayValidate && pendingCards.length > 0"
        role="note"
        data-slot="calif-who-validates"
        class="text-muted-foreground text-sm"
      >
        {{ t('calif.reportCards.whoValidates') }}
      </p>
      <p role="status" data-testid="calif-report-cards-message" class="text-sm">{{ message }}</p>
      <p v-if="error" role="alert" class="text-destructive text-sm">{{ error }}</p>

      <p
        v-if="lastRun"
        role="status"
        data-slot="calif-report-run"
        class="border-border rounded-lg border px-3 py-2 text-sm"
      >
        {{
          t('calif.reportCards.run', {
            status: t(`calif.reportCards.runStatus.${lastRun.status}`),
            generated: lastRun.generated,
            total: lastRun.total,
            failed: lastRun.failed,
          })
        }}
      </p>

      <div class="flex flex-wrap gap-2">
        <Button
          v-if="mayIssue"
          type="button"
          class="[@media(any-pointer:coarse)]:min-h-11"
          :disabled="busy || !!openRun"
          @click="issue"
        >
          {{ t('calif.reportCards.issue.action') }}
        </Button>
        <template v-if="mayValidate && pendingCards.length > 0">
          <Button
            type="button"
            variant="outline"
            class="[@media(any-pointer:coarse)]:min-h-11"
            :disabled="busy"
            @click="selectAll"
          >
            {{ t('calif.reportCards.selectAll') }}
          </Button>
          <Button
            type="button"
            variant="outline"
            class="[@media(any-pointer:coarse)]:min-h-11"
            :disabled="busy || chosen.length === 0"
            @click="validate(chosen)"
          >
            {{ t('calif.reportCards.validateSelected', { count: chosen.length }) }}
          </Button>
        </template>
      </div>

      <DataTable
        ref="table"
        :key="evaluation.public_id"
        table-id="calif.report_cards"
        :caption="t('calif.reportCards.caption')"
        :columns="columns"
        mode="local"
        :fetcher="fetchCards"
        :empty-title="t('calif.reportCards.empty')"
        :card-heading-level="2"
      >
        <template #cell-select="{ row }">
          <Checkbox
            v-if="pending(row)"
            :model-value="selected.has(row.public_id)"
            :aria-label="named('select', row)"
            @update:model-value="toggle(row, $event === true)"
          />
        </template>
        <template #cell-locale="{ row }">{{ language(row) }}</template>
        <template #cell-status="{ row }">
          <div class="flex flex-col items-start gap-1">
            <Badge :variant="row.status === 'fallido' ? 'destructive' : 'outline'" class="gap-1">
              <CircleX v-if="row.status === 'fallido'" class="size-3.5" aria-hidden="true" />
              <Clock v-else-if="row.status === 'pendiente'" class="size-3.5" aria-hidden="true" />
              <History
                v-else-if="row.status === 'sustituido'"
                class="size-3.5"
                aria-hidden="true"
              />
              <CircleCheck v-else class="size-3.5" aria-hidden="true" />
              {{ t(`calif.reportCards.status.${row.status}`) }}
            </Badge>
            <span v-if="row.status === 'fallido'" data-slot="calif-report-failure" class="text-xs">
              {{ failureText(row) }}
            </span>
          </div>
        </template>
        <template #cell-current="{ row }">
          {{ t(`calif.reportCards.current.${row.current ? 'yes' : 'no'}`) }}
        </template>
        <template #cell-validation="{ row }">
          <span v-if="row.validated_at">
            {{
              t('calif.reportCards.validatedBy', {
                name: row.validated_by_name ?? '',
                date: formatDateTime(row.validated_at),
              })
            }}
          </span>
          <span v-else-if="pending(row)">{{ t('calif.reportCards.pendingValidation') }}</span>
          <span v-else>{{ t('calif.reportCards.noValidation') }}</span>
        </template>
        <template #cell-actions="{ row }">
          <div class="flex flex-wrap justify-end gap-2">
            <Button
              v-if="downloadable(row)"
              type="button"
              variant="ghost"
              size="sm"
              class="[@media(any-pointer:coarse)]:min-h-11"
              :aria-label="named('download', row)"
              @click="download(row)"
            >
              {{ t('calif.reportCards.action.download') }}
            </Button>
            <Button
              v-if="mayValidate && pending(row)"
              type="button"
              variant="outline"
              size="sm"
              class="[@media(any-pointer:coarse)]:min-h-11"
              :disabled="busy"
              :aria-label="named('validate', row)"
              @click="validate([row])"
            >
              {{ t('calif.reportCards.action.validate') }}
            </Button>
          </div>
        </template>
      </DataTable>
    </template>

    <ConfirmDialog
      :open="confirmation.open.value"
      :request="confirmation.request.value"
      @confirm="confirmation.confirm"
      @cancel="confirmation.cancel"
    />
  </div>
</template>
