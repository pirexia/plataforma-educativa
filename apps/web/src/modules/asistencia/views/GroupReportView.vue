<script setup lang="ts">
/**
 * `/asistencia/informes` (`asistencia.md §9.1`, `RN-ACAD-187`, `-189`; `REQ-ACAD-003`, `1.13-b` T3): resumen de un grupo en un
 * intervalo. Una fila por alumno con los contadores de pases **diarios** y de **sesión** por separado (no se suman) y el número de
 * pases en cuya lista guardada figura. Con el curso del selector de la barra superior (`academicYearScoped`); grupo y fechas en la
 * URL (ids y fechas, nunca nombres). Los períodos lectivos de la etapa son un atajo que rellena `from`/`to` (`RN-ACAD-189`) y solo
 * se ofrece si el usuario puede leer estructura y configuración académica. La lectura se hace al pulsar «Ver informe».
 */
import { computed, onMounted, ref, watch } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import { useT } from '@/i18n'
import { DataTable, type DataTableColumn, type DataTableLocalFetcher } from '@/data-table'
import { useAcademicYear } from '@/academic-year'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { getCourse, getGroup, listAcademicPeriods } from '@/modules/acad/api'
import ErrorState from '@/layouts/components/ErrorState.vue'
import LoadingState from '@/layouts/components/LoadingState.vue'
import { getSummary } from '../api'
import { defaultRange } from '../composables/dateRange'
import { localCivilDay } from '../composables/civilDay'
import { useKnownGroups } from '../composables/useKnownGroups'
import { useLoad } from '../composables/useLoad'
import { usePermissions } from '../composables/usePermissions'
import type { AttendanceSummary, SummaryRow } from '../types'

const t = useT()
const route = useRoute()
const router = useRouter()
const { can } = usePermissions()
const { selectedId, selected } = useAcademicYear()
const { options: groupOptions } = useKnownGroups(selectedId)

const today = localCivilDay()
const text = (key: string): string =>
  typeof route.query[key] === 'string' ? (route.query[key] as string) : ''

const group = ref(text('group'))
const from = ref(text('from'))
const to = ref(text('to'))
const requested = ref<{ group: string; from: string; to: string } | null>(null)
const tableKey = ref(0)

const {
  data: summary,
  loading,
  error,
  load,
} = useLoad<AttendanceSummary>(() => getSummary(requested.value!))

/** Períodos lectivos de la etapa del grupo (atajo, `RN-ACAD-189`); vacío si no se pueden leer. */
const periods = ref<{ id: string; name: string; from: string; to: string }[]>([])
const periodId = ref('')
const canPeriods = computed(
  () => can('estructura_academica.leer') && can('configuracion_academica.leer'),
)

async function loadPeriods(): Promise<void> {
  periods.value = []
  periodId.value = ''

  if (!canPeriods.value || !group.value || !selectedId.value) return

  try {
    const course = await getCourse((await getGroup(group.value)).course)
    const page = await listAcademicPeriods({
      academic_year: selectedId.value,
      education_level: [course.education_level],
      sort: 'starts_on',
      per_page: 100,
    })

    periods.value = page.data.map((p) => ({
      id: p.public_id,
      name: p.name,
      from: p.starts_on,
      to: p.ends_on,
    }))
  } catch {
    // Atajo opcional: sin él las fechas se escriben a mano.
  }
}

function applyPeriod(): void {
  const period = periods.value.find((p) => p.id === periodId.value)

  if (period) {
    from.value = period.from
    to.value = period.to
  }
}

async function run(): Promise<void> {
  if (!group.value || !from.value || !to.value) return

  requested.value = { group: group.value, from: from.value, to: to.value }
  await router.replace({ query: { ...route.query, ...requested.value } })
  await load()
  tableKey.value += 1
}

function onGroupChange(): void {
  void loadPeriods()
}

// El curso cambia (selector de la barra superior): el informe anterior ya no corresponde. La primera resolución del curso
// (`previous` nulo) no lo descarta: llega mientras se carga la pantalla.
watch(selectedId, (_, previous) => {
  void loadPeriods()

  if (previous) {
    summary.value = null
    requested.value = null
  }
})

onMounted(() => {
  if (!from.value || !to.value) {
    ;[from.value, to.value] = defaultRange(
      today,
      selected.value?.starts_on,
      selected.value?.ends_on,
    )
  }

  void loadPeriods()

  if (group.value && text('from') && text('to')) void run()
  else loading.value = false
})

const rows = computed<SummaryRow[]>(() => summary.value?.rows ?? [])

const fetchRows: DataTableLocalFetcher<SummaryRow> = () => Promise.resolve({ data: rows.value })

const columns = computed<DataTableColumn<SummaryRow>[]>(() => [
  {
    id: 'name',
    headerKey: 'asistencia.report.columns.student',
    rowHeader: true,
    hideable: false,
    card: 'title',
  },
  {
    id: 'daily_unjustified',
    headerKey: 'asistencia.report.columns.dailyUnjustified',
    value: (r) => r.daily.absences_unjustified,
    align: 'end',
    card: 'field',
  },
  {
    id: 'daily_justified',
    headerKey: 'asistencia.report.columns.dailyJustified',
    value: (r) => r.daily.absences_justified,
    align: 'end',
    card: 'field',
  },
  {
    id: 'daily_tardies',
    headerKey: 'asistencia.report.columns.dailyTardies',
    value: (r) => r.daily.tardies,
    align: 'end',
    card: 'field',
  },
  {
    id: 'daily_rolls',
    headerKey: 'asistencia.report.columns.dailyRolls',
    value: (r) => r.daily.rolls,
    align: 'end',
    card: 'field',
  },
  {
    id: 'session_unjustified',
    headerKey: 'asistencia.report.columns.sessionUnjustified',
    value: (r) => r.session.absences_unjustified,
    align: 'end',
    card: 'field',
  },
  {
    id: 'session_justified',
    headerKey: 'asistencia.report.columns.sessionJustified',
    value: (r) => r.session.absences_justified,
    align: 'end',
    card: 'field',
  },
  {
    id: 'session_tardies',
    headerKey: 'asistencia.report.columns.sessionTardies',
    value: (r) => r.session.tardies,
    align: 'end',
    card: 'field',
  },
  {
    id: 'session_rolls',
    headerKey: 'asistencia.report.columns.sessionRolls',
    value: (r) => r.session.rolls,
    align: 'end',
    card: 'field',
  },
])
</script>

<template>
  <div class="mx-auto flex max-w-6xl flex-col gap-4 px-4 py-6">
    <h1 class="text-lg font-semibold">{{ t('asistencia.report.title') }}</h1>

    <form class="flex flex-wrap items-end gap-3" @submit.prevent="run">
      <div class="flex min-w-48 flex-col gap-1">
        <Label for="asistencia-report-group">{{ t('asistencia.report.group') }}</Label>
        <select
          id="asistencia-report-group"
          v-model="group"
          required
          class="border-input bg-background flex h-8 w-full min-w-0 rounded-lg border px-2.5 py-1 text-sm outline-none focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-3 [@media(any-pointer:coarse)]:min-h-11"
          @change="onGroupChange"
        >
          <option value="" disabled>{{ t('asistencia.report.groupPlaceholder') }}</option>
          <option v-for="option in groupOptions" :key="option.id" :value="option.id">
            {{ option.name }}
          </option>
        </select>
      </div>
      <div v-if="periods.length > 0" class="flex min-w-48 flex-col gap-1">
        <Label for="asistencia-report-period">{{ t('asistencia.report.period') }}</Label>
        <select
          id="asistencia-report-period"
          v-model="periodId"
          class="border-input bg-background flex h-8 w-full min-w-0 rounded-lg border px-2.5 py-1 text-sm outline-none focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-3 [@media(any-pointer:coarse)]:min-h-11"
          @change="applyPeriod"
        >
          <option value="">{{ t('asistencia.report.periodNone') }}</option>
          <option v-for="period in periods" :key="period.id" :value="period.id">
            {{ period.name }}
          </option>
        </select>
      </div>
      <div class="flex flex-col gap-1">
        <Label for="asistencia-report-from">{{ t('asistencia.report.from') }}</Label>
        <Input id="asistencia-report-from" v-model="from" type="date" required class="w-44" />
      </div>
      <div class="flex flex-col gap-1">
        <Label for="asistencia-report-to">{{ t('asistencia.report.to') }}</Label>
        <Input id="asistencia-report-to" v-model="to" type="date" required class="w-44" />
      </div>
      <Button type="submit" class="[@media(any-pointer:coarse)]:min-h-11">
        {{ t('asistencia.report.run') }}
      </Button>
    </form>

    <LoadingState v-if="loading" />
    <ErrorState v-else-if="error" :state="error" @retry="load" />
    <p v-else-if="!summary" class="text-muted-foreground text-sm">
      {{ t('asistencia.report.hint') }}
    </p>
    <template v-else>
      <p class="text-sm" data-testid="attendance-report-totals" aria-live="polite">
        {{
          t('asistencia.report.totals', {
            group: summary.group.name,
            dailyRolls: summary.totals.daily.rolls,
            sessionRolls: summary.totals.session.rolls,
          })
        }}
      </p>
      <DataTable
        :key="tableKey"
        table-id="asistencia.summary"
        :caption="t('asistencia.report.caption')"
        :columns="columns"
        mode="local"
        :fetcher="fetchRows"
        :row-key="(row: SummaryRow) => row.enrollment"
        :empty-title="t('asistencia.report.empty')"
        :card-heading-level="2"
      >
        <template #cell-name="{ row }">
          <RouterLink
            :to="{
              name: 'attendance-student',
              params: { enrollment: row.enrollment },
              query: { group: summary.group.public_id, from: summary.from, to: summary.to },
            }"
            class="text-primary-on-background inline-flex min-h-11 items-center underline underline-offset-4"
          >
            {{ row.name }}
          </RouterLink>
        </template>
      </DataTable>
    </template>
  </div>
</template>
