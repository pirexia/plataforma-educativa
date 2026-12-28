<script setup lang="ts">
/** `api.md §1.6` (`RN-INF-09`): registro diario de ratio, de solo lectura, paginado en servidor. */
import { computed, ref } from 'vue'
import { useT } from '@/i18n'
import { DataTable, type DataTableColumn, type DataTableFetcher } from '@/data-table'
import { Badge } from '@/components/ui/badge'
import { Label } from '@/components/ui/label'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import { listRatioRecords } from '../api'
import { formatCivilDate } from '../composables/civilDate'
import type { CycleState } from '../composables/useCycle'
import type { RatioRecord } from '../types'

const ALL = '__all__'

const props = defineProps<{ year: string; cycle: CycleState }>()
const t = useT()

const group = ref(ALL)
const exceeded = ref(ALL)

const columns = computed<DataTableColumn<RatioRecord>[]>(() => [
  {
    id: 'record_date',
    headerKey: 'inf.records.columns.date',
    value: (r) => formatCivilDate(r.record_date),
    rowHeader: true,
    hideable: false,
    card: 'title',
  },
  {
    id: 'group',
    headerKey: 'inf.records.columns.group',
    value: (r) => r.group?.name,
    card: 'subtitle',
  },
  {
    id: 'active_enrollments',
    headerKey: 'inf.records.columns.enrolled',
    value: (r) => r.active_enrollments,
    card: 'field',
  },
  {
    id: 'max_allowed',
    headerKey: 'inf.records.columns.max',
    value: (r) => r.max_allowed,
    card: 'field',
  },
  {
    id: 'exception_places',
    headerKey: 'inf.records.columns.exceptions',
    value: (r) => r.exception_places,
    card: 'field',
  },
  { id: 'exceeded', headerKey: 'inf.records.columns.exceeded', card: 'field' },
])

const fetchRows: DataTableFetcher<RatioRecord> = (query) =>
  listRatioRecords({
    academic_year: props.year,
    group: group.value === ALL ? undefined : group.value,
    exceeded: exceeded.value === ALL ? undefined : exceeded.value,
    page: query.page,
    per_page: query.per_page,
  })
</script>

<template>
  <section aria-labelledby="inf-records-title" class="flex flex-col gap-3">
    <h2 id="inf-records-title" class="text-base font-semibold">{{ t('inf.records.title') }}</h2>
    <div class="flex flex-wrap gap-3">
      <div class="flex min-w-0 flex-col gap-1">
        <Label for="inf-records-group">{{ t('inf.records.group') }}</Label>
        <Select v-model="group">
          <SelectTrigger id="inf-records-group" class="max-w-full">
            <SelectValue />
          </SelectTrigger>
          <SelectContent>
            <SelectItem :value="ALL">{{ t('inf.records.allGroups') }}</SelectItem>
            <SelectItem
              v-for="r in cycle.status.value"
              :key="r.group.public_id"
              :value="r.group.public_id"
            >
              {{ r.group.name }}
            </SelectItem>
          </SelectContent>
        </Select>
      </div>
      <div class="flex min-w-0 flex-col gap-1">
        <Label for="inf-records-exceeded">{{ t('inf.records.filter') }}</Label>
        <Select v-model="exceeded">
          <SelectTrigger id="inf-records-exceeded" class="max-w-full">
            <SelectValue />
          </SelectTrigger>
          <SelectContent>
            <SelectItem :value="ALL">{{ t('inf.records.allDays') }}</SelectItem>
            <SelectItem value="true">{{ t('inf.records.onlyExceeded') }}</SelectItem>
            <SelectItem value="false">{{ t('inf.records.onlyWithin') }}</SelectItem>
          </SelectContent>
        </Select>
      </div>
    </div>
    <DataTable
      :key="`${year}:${group}:${exceeded}`"
      table-id="inf.ratio_records"
      :caption="t('inf.records.caption')"
      :columns="columns"
      mode="page"
      :fetcher="fetchRows"
      :row-key="(r: RatioRecord) => `${r.group?.public_id}:${r.record_date}`"
      :empty-title="t('inf.records.empty')"
      :card-heading-level="3"
      hide-single-page-footer
    >
      <template #cell-exceeded="{ row }">
        <Badge :variant="row.exceeded ? 'destructive' : 'secondary'">
          {{ row.exceeded ? t('inf.records.yes') : t('inf.records.no') }}
        </Badge>
      </template>
    </DataTable>
  </section>
</template>
