<script setup lang="ts">
/**
 * `/asistencia/alertas` (`asistencia.md §9.1`, `RN-ACAD-190`, `-192`; `REQ-ACAD-003`, `1.13-b` T3): bandeja de alertas de faltas sin
 * justificar del curso seleccionado (`academicYearScoped`). La ve quien alcanza la matrícula con ámbito `todos` o `grupo`: con
 * `clase` el servidor devuelve la lista vacía. «Atender» (`asistencia.actualizar`, curso escribible) es una acción explícita que
 * guarda quién y cuándo; no hay reabrir ni borrar. Estado en texto e icono (WCAG 1.4.1). Sin envío de avisos a familias (`1.19`).
 */
import { computed, ref, watch } from 'vue'
import { RouterLink } from 'vue-router'
import { CircleCheck, TriangleAlert } from '@lucide/vue'
import { useT } from '@/i18n'
import {
  DataTable,
  useDataTableFormatters,
  type DataTableColumn,
  type DataTableFetcher,
  type DataTableFilter,
} from '@/data-table'
import { useAcademicYear } from '@/academic-year'
import { Button } from '@/components/ui/button'
import { Badge } from '@/components/ui/badge'
import EmptyState from '@/layouts/components/EmptyState.vue'
import { attendAlert, listAlerts } from '../api'
import { problemDetail, isYearClosed } from '../composables/problem'
import { usePermissions } from '../composables/usePermissions'
import type { AttendanceAlert } from '../types'

const t = useT()
const { can } = usePermissions()
const { formatDateTime } = useDataTableFormatters()
const { selectedId, noActive, writable } = useAcademicYear()

const tableKey = ref(0)
const busy = ref(false)
const message = ref('')
const failed = ref(false)

const canAttend = computed(() => can('asistencia.actualizar') && writable.value)

watch(selectedId, () => {
  tableKey.value += 1
})

const filters: DataTableFilter[] = [
  {
    type: 'enum',
    id: 'status',
    labelKey: 'asistencia.alerts.columns.status',
    multiple: false,
    initial: 'abierta',
    options: ['abierta', 'atendida'].map((value) => ({
      value,
      labelKey: `asistencia.alerts.status.${value}`,
    })),
  },
]

const columns = computed<DataTableColumn<AttendanceAlert>[]>(() => [
  {
    id: 'student',
    headerKey: 'asistencia.alerts.columns.student',
    rowHeader: true,
    hideable: false,
    card: 'title',
  },
  {
    id: 'group',
    headerKey: 'asistencia.alerts.columns.group',
    value: (r) => r.group?.name,
    card: 'field',
  },
  {
    id: 'absence_count',
    headerKey: 'asistencia.alerts.columns.count',
    value: (r) =>
      t('asistencia.alerts.countOf', { count: r.absence_count, threshold: r.threshold }),
    card: 'field',
  },
  { id: 'status', headerKey: 'asistencia.alerts.columns.status', card: 'subtitle' },
  {
    id: 'created_at',
    headerKey: 'asistencia.alerts.columns.created',
    value: (r) => formatDateTime(r.created_at),
    card: 'field',
  },
  {
    id: 'attended_by',
    headerKey: 'asistencia.alerts.columns.attended',
    value: (r) => r.attended_by?.display_name,
    card: 'field',
  },
  ...(canAttend.value
    ? [
        {
          id: 'actions',
          headerKey: 'asistencia.alerts.columns.actions',
          hideable: false,
          card: 'field' as const,
        },
      ]
    : []),
])

const fetchAlerts: DataTableFetcher<AttendanceAlert> = (query) =>
  listAlerts({
    academic_year: selectedId.value ?? '',
    status: query.filters.status || undefined,
    page: query.page,
    per_page: query.per_page,
  })

async function attend(row: AttendanceAlert): Promise<void> {
  if (busy.value) return

  busy.value = true
  failed.value = false

  try {
    await attendAlert(row.public_id)
    message.value = t('asistencia.alerts.attended')
    tableKey.value += 1
  } catch (err) {
    failed.value = true
    message.value = isYearClosed(err)
      ? t('asistencia.alerts.yearClosed')
      : (problemDetail(err) ?? t('asistencia.alerts.attendError'))
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <div class="mx-auto flex max-w-6xl flex-col gap-4 px-4 py-6">
    <h1 class="text-lg font-semibold">{{ t('asistencia.alerts.title') }}</h1>
    <p
      data-testid="attendance-alerts-message"
      class="min-h-5 text-sm"
      :class="failed ? 'text-destructive' : ''"
      :role="failed ? 'alert' : 'status'"
      aria-live="polite"
    >
      {{ message }}
    </p>

    <EmptyState
      v-if="noActive"
      :icon="TriangleAlert"
      :title="t('asistencia.alerts.noYear')"
      text=""
    />
    <DataTable
      v-else-if="selectedId"
      :key="`${tableKey}:${selectedId}`"
      table-id="asistencia.alerts"
      :caption="t('asistencia.alerts.caption')"
      :columns="columns"
      mode="page"
      :fetcher="fetchAlerts"
      :filters="filters"
      :empty-title="t('asistencia.alerts.empty')"
      :card-heading-level="2"
    >
      <template #cell-student="{ row }">
        <RouterLink
          :to="{ name: 'attendance-student', params: { enrollment: row.enrollment } }"
          class="text-primary-on-background inline-flex min-h-11 items-center underline underline-offset-4"
        >
          {{ row.name }}
        </RouterLink>
      </template>
      <template #cell-status="{ row }">
        <Badge :variant="row.status === 'abierta' ? 'destructive' : 'secondary'" class="gap-1">
          <TriangleAlert v-if="row.status === 'abierta'" class="size-3.5" aria-hidden="true" />
          <CircleCheck v-else class="size-3.5" aria-hidden="true" />
          {{ t(`asistencia.alerts.status.${row.status}`) }}
        </Badge>
      </template>
      <template #cell-actions="{ row }">
        <Button
          v-if="row.status === 'abierta'"
          type="button"
          size="sm"
          variant="outline"
          :disabled="busy"
          class="[@media(any-pointer:coarse)]:min-h-11"
          @click="attend(row)"
        >
          {{ t('asistencia.alerts.attend') }}
          <span class="sr-only">{{ row.name }}</span>
        </Button>
      </template>
    </DataTable>
  </div>
</template>
