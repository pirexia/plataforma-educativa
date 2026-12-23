<script setup lang="ts">
/**
 * P-50 (`REQ-BO-005`): catálogo de *flags*, paginado en servidor, filtros en la URL y `q` fuera de ella (`RN-CORE-54`). La API
 * no admite ordenar.
 */
import { onMounted, ref, shallowRef } from 'vue'

import { listFlags } from '@/api/flags'
import { listModuleCodes } from '@/api/tenants'
import type { FeatureFlagSummary } from '@/api/types'
import {
  DataTable,
  type DataTableColumn,
  type DataTableFetcher,
  type DataTableFilter,
} from '@/data-table'
import { useT } from '@/i18n'
import LoadingState from '@/layouts/components/LoadingState.vue'
import { can } from '@/session/session'
import { useFlagTexts } from './names'

const t = useT()
const { text, moduleName } = useFlagTexts()

const columns: DataTableColumn<FeatureFlagSummary>[] = [
  { id: 'key', headerKey: 'flags.columns.key', rowHeader: true, hideable: false, card: 'title' },
  {
    id: 'name',
    headerKey: 'flags.columns.name',
    value: (flag) => text(flag.name_key),
    card: 'subtitle',
  },
  {
    id: 'module_code',
    headerKey: 'flags.fields.module',
    value: (flag) => moduleName(flag.module_code),
    card: 'field',
  },
  {
    id: 'status',
    headerKey: 'flags.fields.status',
    value: (flag) =>
      flag.retired_at === null ? t(`flags.status.${flag.status}`) : t('flags.status.retired'),
    card: 'field',
  },
  { id: 'rules_count', headerKey: 'flags.columns.rules', card: 'field' },
]

// Los módulos llegan antes de montar la tabla: la URL solo conserva valores de filtros declarados.
const filters = shallowRef<DataTableFilter<FeatureFlagSummary>[]>([])
const ready = ref(false)

onMounted(async () => {
  const modules = can('modulo.leer') ? await listModuleCodes().catch(() => []) : []

  filters.value = [
    ...(modules.length
      ? [
          {
            type: 'enum' as const,
            id: 'module_code',
            labelKey: 'flags.fields.module',
            multiple: false,
            options: modules.map((value) => ({ value, label: moduleName(value) })),
          },
        ]
      : []),
    {
      type: 'enum',
      id: 'status',
      labelKey: 'flags.fields.status',
      multiple: false,
      options: ['activo', 'forced_off'].map((value) => ({
        value,
        labelKey: `flags.status.${value}`,
      })),
    },
    { type: 'boolean', id: 'retired', labelKey: 'flags.filters.retired' },
  ]
  ready.value = true
})

const fetchFlags: DataTableFetcher<FeatureFlagSummary> = (query, { signal }) =>
  listFlags(query, signal)
</script>

<template>
  <div class="flex flex-col gap-4">
    <h1 class="text-xl font-semibold">{{ t('flags.title') }}</h1>
    <DataTable
      v-if="ready"
      table-id="backoffice.flags"
      :caption="t('flags.caption')"
      :columns="columns"
      mode="page"
      :fetcher="fetchFlags"
      :filters="filters"
      :row-key="(flag: FeatureFlagSummary) => flag.key"
      searchable
      url-state
      :empty-title="t('flags.empty')"
      :card-heading-level="2"
    >
      <template #cell-key="{ row }">
        <RouterLink
          :to="{ name: 'flag-detail', params: { key: row.key } }"
          class="text-primary-on-background focus-visible:ring-ring/50 inline-flex min-h-11 items-center rounded-md break-all underline outline-none focus-visible:ring-3"
          >{{ row.key }}</RouterLink
        >
      </template>
    </DataTable>
    <LoadingState v-else />
  </div>
</template>
