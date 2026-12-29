<script setup lang="ts">
/**
 * `/infantil/informes` (`funcional.md §13.7.2` puntos 2, 5, 7 y 15, `REQ-INF-002`, `1.18-e2a`): lista con filtros y alta. La
 * lista es una lectura auditada: sale de un botón y cambiar un filtro no pide nada (`CA-INF-151`). La bandeja (punto 6) son
 * dos botones sobre todos los grupos, sin contador (sería una lectura que nadie ha pedido).
 */
import { computed, ref, shallowRef, watch } from 'vue'
import { useRouter } from 'vue-router'
import { TriangleAlert, Undo2 } from '@lucide/vue'
import { useAcademicYear } from '@/academic-year'
import { listEnrollments } from '@/modules/alum/api'
import type { Enrollment } from '@/modules/alum/types'
import ConfirmDialog from '@/components/ConfirmDialog.vue'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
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
import { DataTable, type DataTableColumn, type DataTableFetcher } from '@/data-table'
import { useT } from '@/i18n'
import EmptyState from '@/layouts/components/EmptyState.vue'
import ErrorState from '@/layouts/components/ErrorState.vue'
import LoadingState from '@/layouts/components/LoadingState.vue'
import { createReport, listReports } from '../api'
import ActionMessage from '../components/ActionMessage.vue'
import ReportStatusBadge from '../components/ReportStatusBadge.vue'
import { allPages } from '../composables/allPages'
import { handOffReport } from '../composables/reportHandoff'
import { readErrorText } from '../composables/problem404'
import { useAction } from '../composables/useAction'
import { useGroupOptions } from '../composables/useGroupOptions'
import { usePeriods } from '../composables/usePeriods'
import { usePermissions } from '../composables/usePermissions'
import { useUnsaved } from '../composables/useUnsaved'
import {
  REPORT_KINDS,
  REPORT_STATUSES,
  type Report,
  type ReportKind,
  type ReportStatus,
  type ReportSummary,
} from '../types'

const ALL = '__all__'

const t = useT()
const router = useRouter()
const { can } = usePermissions()
const { selectedId, noActive, writable, readOnly } = useAcademicYear()
const options = useGroupOptions()
const filterPeriods = usePeriods()

const group = ref(ALL)
const status = ref(ALL)
const period = ref(ALL)
const superseded = ref(false)
const queried = ref(false)
const table = ref<{ refresh: () => Promise<void> } | null>(null)
/** Bandeja activa: por validar, por publicar o ninguna. */
const tray = ref<'' | 'pendiente_validacion' | 'validado'>('')

const canCreate = computed(
  () => can('informe_desarrollo.crear') && can('matricula.leer') && writable.value,
)

watch(
  selectedId,
  (year) => {
    group.value = ALL
    status.value = ALL
    period.value = ALL
    queried.value = false
    tray.value = ''
    creating.value = false
    if (year) void options.load(year)
  },
  { flush: 'sync' },
)
watch(group, (value) => {
  period.value = ALL
  void filterPeriods.load(selectedId.value, value === ALL ? '' : value)
})
/** `CA-INF-155`: la tabla de otro filtro desaparece; nada se pide hasta «Consultar». */
watch([group, status, period, superseded], () => {
  queried.value = false
  tray.value = ''
})

function consult(next: typeof tray.value = ''): void {
  if (queried.value && tray.value === next) {
    void table.value?.refresh()

    return
  }

  tray.value = next
  queried.value = true
}

const fetchRows: DataTableFetcher<ReportSummary> = (query) => {
  if (tray.value) {
    return listReports({
      academic_year: selectedId.value!,
      status: tray.value,
      page: query.page,
      per_page: query.per_page,
    })
  }

  return listReports({
    academic_year: selectedId.value!,
    group: group.value === ALL ? undefined : group.value,
    status: status.value === ALL ? undefined : (status.value as ReportStatus),
    period: period.value === ALL ? undefined : period.value,
    include_superseded: superseded.value ? true : undefined,
    page: query.page,
    per_page: query.per_page,
  })
}

const caption = computed(() => {
  if (tray.value === 'pendiente_validacion') return t('inf.reports.trayPendingCaption')
  if (tray.value === 'validado') return t('inf.reports.trayValidatedCaption')

  return t('inf.reports.caption')
})

const periodName = (row: ReportSummary): string =>
  row.kind === 'final_ciclo' ? t('inf.reportKind.final_ciclo') : (row.period?.name ?? '')

const columns = computed<DataTableColumn<ReportSummary>[]>(() => [
  {
    id: 'student',
    headerKey: 'inf.reports.columns.student',
    value: (r) => r.student?.display_name,
    rowHeader: true,
    hideable: false,
    card: 'title',
  },
  {
    id: 'group',
    headerKey: 'inf.reports.columns.group',
    value: (r) => r.group?.name,
    card: 'field',
  },
  { id: 'period', headerKey: 'inf.reports.columns.period', value: periodName, card: 'field' },
  {
    id: 'version',
    headerKey: 'inf.reports.columns.version',
    value: (r) => r.version,
    card: 'field',
  },
  { id: 'status', headerKey: 'inf.reports.columns.status', card: 'subtitle' },
  { id: 'actions', headerKey: 'inf.reports.columns.actions', hideable: false, card: 'actions' },
])

// --- Alta --------------------------------------------------------------------------------------

const creating = ref(false)
const create = useAction()
const formGroup = ref('')
const enrollment = ref('')
const kind = ref<ReportKind>('periodo')
const formPeriod = ref('')
const enrollments = shallowRef<Enrollment[]>([])
const enrollmentError = ref('')
const formPeriods = usePeriods()
let enrollmentSequence = 0

const leaving = useUnsaved(() => creating.value && enrollment.value !== '')

function openCreate(): void {
  create.reset()
  const next = group.value === ALL ? '' : group.value
  // Si el grupo cambia, ya lo carga el `watch`: no pedirlo dos veces (#1180).
  const unchanged = next === formGroup.value

  formGroup.value = next
  enrollment.value = ''
  kind.value = 'periodo'
  formPeriod.value = ''
  creating.value = true
  if (unchanged) void loadGroup()
}

async function loadGroup(): Promise<void> {
  const current = ++enrollmentSequence

  enrollments.value = []
  enrollmentError.value = ''
  void formPeriods.load(selectedId.value, formGroup.value)

  if (!formGroup.value || !selectedId.value) return

  try {
    const next = await allPages((page) =>
      listEnrollments({
        academic_year: selectedId.value!,
        group: formGroup.value,
        page,
        per_page: 100,
      }),
    )

    if (current === enrollmentSequence) enrollments.value = next
  } catch (err) {
    if (current === enrollmentSequence) {
      enrollmentError.value = readErrorText(err, t, 'inf.daily.notFound')
    }
  }
}

watch(formGroup, () => {
  enrollment.value = ''
  formPeriod.value = ''
  if (creating.value) void loadGroup()
})

const enrollmentName = (item: Enrollment): string =>
  item.status === 'activa'
    ? item.student.display_name
    : t('inf.reports.withdrawn', { name: item.student.display_name })

const canSubmit = computed(
  () => enrollment.value !== '' && (kind.value === 'final_ciclo' || formPeriod.value !== ''),
)

async function submit(): Promise<void> {
  let next: Report | undefined
  const year = selectedId.value

  if (
    !(await create.run(async () => {
      next = await createReport({
        enrollment: enrollment.value,
        kind: kind.value,
        ...(kind.value === 'periodo' ? { period: formPeriod.value } : {}),
      })
    }, t('inf.reports.created'))) ||
    !next ||
    year !== selectedId.value
  ) {
    return
  }

  creating.value = false
  enrollment.value = ''
  handOffReport(next)
  await router.push({ name: 'infant-report', params: { id: next.public_id } })
}

if (selectedId.value) void options.load(selectedId.value)
</script>

<template>
  <div class="mx-auto flex max-w-5xl flex-col gap-6 px-4 py-6">
    <h1 class="text-lg font-semibold">{{ t('inf.reports.title') }}</h1>

    <p
      v-if="readOnly"
      role="note"
      data-slot="inf-read-only"
      class="border-border bg-muted rounded-lg border px-3 py-2 text-sm"
    >
      {{ t('inf.readOnly') }}
    </p>

    <EmptyState
      v-if="!options.canPick.value"
      :icon="TriangleAlert"
      :title="t('inf.noGroupAccess.title')"
      :text="t('inf.noGroupAccess.text')"
    />
    <EmptyState v-else-if="noActive" :icon="TriangleAlert" :title="t('inf.noYear')" text="" />
    <template v-else>
      <LoadingState v-if="!selectedId || options.loading.value" />
      <ErrorState
        v-else-if="options.error.value"
        :state="options.error.value"
        @retry="selectedId && options.load(selectedId)"
      />
      <form v-else class="flex flex-wrap items-end gap-3" @submit.prevent="consult()">
        <div class="flex flex-col gap-1">
          <Label for="inf-report-group">{{ t('inf.reports.group') }}</Label>
          <Select v-model="group">
            <SelectTrigger id="inf-report-group" class="min-w-40">
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem :value="ALL">{{ t('inf.reports.allGroups') }}</SelectItem>
              <SelectItem v-for="g in options.groups.value" :key="g.public_id" :value="g.public_id">
                {{ g.name }}
              </SelectItem>
            </SelectContent>
          </Select>
        </div>
        <div class="flex flex-col gap-1">
          <Label for="inf-report-status">{{ t('inf.reports.status') }}</Label>
          <Select v-model="status">
            <SelectTrigger id="inf-report-status" class="min-w-40">
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem :value="ALL">{{ t('inf.reports.allStatuses') }}</SelectItem>
              <SelectItem v-for="s in REPORT_STATUSES" :key="s" :value="s">
                {{ t(`inf.reportStatus.${s}`) }}
              </SelectItem>
            </SelectContent>
          </Select>
        </div>
        <div v-if="filterPeriods.periods.value.length > 0" class="flex flex-col gap-1">
          <Label for="inf-report-period">{{ t('inf.reports.period') }}</Label>
          <Select v-model="period">
            <SelectTrigger id="inf-report-period" class="min-w-40">
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem :value="ALL">{{ t('inf.reports.allPeriods') }}</SelectItem>
              <SelectItem
                v-for="p in filterPeriods.periods.value"
                :key="p.public_id"
                :value="p.public_id"
              >
                {{ p.name }}
              </SelectItem>
            </SelectContent>
          </Select>
        </div>
        <div class="flex min-h-9 items-center gap-2">
          <Checkbox
            id="inf-report-superseded"
            :model-value="superseded"
            @update:model-value="superseded = $event === true"
          />
          <Label for="inf-report-superseded">{{ t('inf.reports.includeSuperseded') }}</Label>
        </div>
        <Button type="submit">{{ t('inf.reports.consult') }}</Button>
        <Button
          v-if="can('informe_desarrollo.aprobar')"
          type="button"
          variant="secondary"
          :aria-pressed="queried && tray === 'pendiente_validacion'"
          @click="consult('pendiente_validacion')"
        >
          {{ t('inf.reports.trayPending') }}
        </Button>
        <Button
          v-if="can('informe_desarrollo.publicar')"
          type="button"
          variant="secondary"
          :aria-pressed="queried && tray === 'validado'"
          @click="consult('validado')"
        >
          {{ t('inf.reports.trayValidated') }}
        </Button>
        <Button v-if="canCreate" type="button" variant="outline" @click="openCreate">
          {{ t('inf.reports.new') }}
        </Button>
      </form>

      <DataTable
        v-if="queried && selectedId"
        :key="`${selectedId}-${group}-${status}-${period}-${superseded}-${tray}`"
        ref="table"
        table-id="inf.development_reports"
        :caption="caption"
        :columns="columns"
        mode="page"
        :fetcher="fetchRows"
        :empty-title="t('inf.reports.empty')"
        :card-heading-level="2"
        hide-single-page-footer
      >
        <template #cell-status="{ row }">
          <span class="flex flex-wrap gap-1">
            <ReportStatusBadge :status="row.status" />
            <Badge v-if="row.returned" variant="outline" data-slot="inf-returned">
              <Undo2 aria-hidden="true" />
              {{ t('inf.reports.returned') }}
            </Badge>
          </span>
        </template>
        <template #cell-actions="{ row }">
          <Button as-child size="sm" variant="outline">
            <RouterLink :to="{ name: 'infant-report', params: { id: row.public_id } }">
              {{ t('inf.reports.open')
              }}<span class="sr-only">: {{ row.student?.display_name }}</span>
            </RouterLink>
          </Button>
        </template>
      </DataTable>
    </template>

    <Dialog :open="creating" @update:open="creating = $event">
      <DialogContent :close-label="t('inf.common.close')" class="max-h-[90vh] overflow-y-auto">
        <DialogHeader>
          <DialogTitle>{{ t('inf.reports.new') }}</DialogTitle>
          <DialogDescription>{{ t('inf.reports.newText') }}</DialogDescription>
        </DialogHeader>
        <form class="flex flex-col gap-3" @submit.prevent="submit">
          <div class="flex flex-col gap-1">
            <Label for="inf-new-report-group">{{ t('inf.reports.group') }}</Label>
            <Select v-model="formGroup">
              <SelectTrigger id="inf-new-report-group" class="max-w-full">
                <SelectValue :placeholder="t('inf.daily.groupPlaceholder')" />
              </SelectTrigger>
              <SelectContent>
                <SelectItem
                  v-for="g in options.groups.value"
                  :key="g.public_id"
                  :value="g.public_id"
                >
                  {{ g.name }}
                </SelectItem>
              </SelectContent>
            </Select>
          </div>
          <div class="flex flex-col gap-1">
            <Label for="inf-new-report-enrollment">{{ t('inf.reports.enrollment') }}</Label>
            <Select v-model="enrollment" :disabled="enrollments.length === 0">
              <SelectTrigger
                id="inf-new-report-enrollment"
                class="max-w-full"
                :aria-invalid="create.errors.value.enrollment ? 'true' : undefined"
              >
                <SelectValue :placeholder="t('inf.reports.enrollmentPlaceholder')" />
              </SelectTrigger>
              <SelectContent>
                <SelectItem v-for="e in enrollments" :key="e.public_id" :value="e.public_id">
                  {{ enrollmentName(e) }}
                </SelectItem>
              </SelectContent>
            </Select>
            <p v-if="enrollmentError" role="alert" class="text-destructive text-sm">
              {{ enrollmentError }}
            </p>
          </div>
          <div class="flex flex-col gap-1">
            <Label for="inf-new-report-kind">{{ t('inf.reports.kind') }}</Label>
            <Select v-model="kind">
              <SelectTrigger id="inf-new-report-kind" class="max-w-full">
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                <SelectItem v-for="k in REPORT_KINDS" :key="k" :value="k">
                  {{ t(`inf.reportKind.${k}`) }}
                </SelectItem>
              </SelectContent>
            </Select>
          </div>
          <div v-if="kind === 'periodo'" class="flex flex-col gap-1">
            <Label for="inf-new-report-period">{{ t('inf.reports.period') }}</Label>
            <Select v-model="formPeriod" :disabled="formPeriods.periods.value.length === 0">
              <SelectTrigger
                id="inf-new-report-period"
                class="max-w-full"
                :aria-invalid="create.errors.value.period ? 'true' : undefined"
              >
                <SelectValue :placeholder="t('inf.reports.periodPlaceholder')" />
              </SelectTrigger>
              <SelectContent>
                <SelectItem
                  v-for="p in formPeriods.periods.value"
                  :key="p.public_id"
                  :value="p.public_id"
                >
                  {{ p.name }}
                </SelectItem>
              </SelectContent>
            </Select>
          </div>
          <ActionMessage
            testid="inf-report-create-message"
            :message="create.failed.value ? create.message.value : ''"
            :failed="create.failed.value"
            :errors="create.errors.value"
          />
          <DialogFooter>
            <Button type="button" variant="outline" @click="creating = false">
              {{ t('inf.common.cancel') }}
            </Button>
            <Button type="submit" :disabled="create.busy.value || !canSubmit">
              {{ t('inf.reports.create') }}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>

    <ConfirmDialog
      :open="leaving.confirm.open.value"
      :request="leaving.confirm.request.value"
      @confirm="leaving.confirm.confirm"
      @cancel="leaving.confirm.cancel"
    />
  </div>
</template>
