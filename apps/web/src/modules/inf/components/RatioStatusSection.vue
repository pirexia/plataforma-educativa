<script setup lang="ts">
/** `api.md §1.4`, `RN-INF-05`/`-08`: estado de ratio de cada grupo. El estado va en texto e icono, nunca solo en color (WCAG 1.4.1). */
import { computed } from 'vue'
import { CircleCheck, CircleHelp, TriangleAlert, Users } from '@lucide/vue'
import { useT } from '@/i18n'
import { DataTable, type DataTableColumn, type DataTableLocalFetcher } from '@/data-table'
import { Badge } from '@/components/ui/badge'
import type { CycleState } from '../composables/useCycle'
import type { RatioState, RatioStatusRow } from '../types'

const props = defineProps<{ cycle: CycleState }>()
const t = useT()

const ICONS: Record<RatioState, typeof CircleCheck> = {
  sin_control: CircleHelp,
  con_plazas: CircleCheck,
  completo: Users,
  excedido: TriangleAlert,
}

const authorization = computed(() => props.cycle.status.value[0]?.authorization_state ?? null)

const columns: DataTableColumn<RatioStatusRow>[] = [
  {
    id: 'group',
    headerKey: 'inf.status.columns.group',
    value: (r) => r.group.name,
    rowHeader: true,
    hideable: false,
    card: 'title',
  },
  {
    id: 'age_band',
    headerKey: 'inf.status.columns.band',
    value: (r) => (r.age_band ? t(`inf.band.${r.age_band}`) : t('inf.groups.noBand')),
    card: 'field',
  },
  {
    id: 'occupancy',
    headerKey: 'inf.status.columns.occupancy',
    value: (r) => r.total_active_enrollments,
    card: 'field',
  },
  {
    id: 'capacity',
    headerKey: 'inf.status.columns.capacity',
    value: (r) => r.capacity,
    card: 'field',
  },
  {
    id: 'open_exceptions',
    headerKey: 'inf.status.columns.exceptions',
    value: (r) => r.open_exceptions,
    card: 'field',
  },
  { id: 'state', headerKey: 'inf.status.columns.state', card: 'subtitle' },
]

const fetchRows: DataTableLocalFetcher<RatioStatusRow> = async () => ({
  data: props.cycle.status.value,
})
</script>

<template>
  <section aria-labelledby="inf-status-title" class="flex flex-col gap-3">
    <h2 id="inf-status-title" class="text-base font-semibold">{{ t('inf.status.title') }}</h2>
    <p data-testid="inf-authorization-state" class="text-sm">
      {{
        t('inf.status.authorization', {
          state: authorization
            ? t(`inf.authorizationState.${authorization}`)
            : t('inf.status.noAuthorization'),
        })
      }}
    </p>
    <DataTable
      :key="cycle.version.value"
      table-id="inf.ratio_status"
      :caption="t('inf.status.caption')"
      :columns="columns"
      mode="local"
      :fetcher="fetchRows"
      :row-key="(r: RatioStatusRow) => r.group.public_id"
      searchable
      :search-text="(r: RatioStatusRow) => r.group.name"
      :empty-title="t('inf.status.empty')"
      :card-heading-level="3"
      hide-single-page-footer
    >
      <template #cell-state="{ row }">
        <Badge :variant="row.state === 'excedido' ? 'destructive' : 'secondary'" class="gap-1">
          <component :is="ICONS[row.state]" class="size-3.5" aria-hidden="true" />
          {{ t(`inf.ratioState.${row.state}`) }}
        </Badge>
      </template>
    </DataTable>
  </section>
</template>
