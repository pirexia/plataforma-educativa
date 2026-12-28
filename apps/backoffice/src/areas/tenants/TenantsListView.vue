<script setup lang="ts">
/**
 * P-10 (`CA-BOUI-011`, `REQ-BO-001`): inventario de centros, paginado en servidor, filtros en la URL y `q` fuera de ella
 * (`RN-CORE-54`). `autonomous_community` y `provisioning` no se ofrecen (issue #933): la API no filtra por comunidad, y con `provisioning`
 * filtra por que el parámetro esté presente, sin distinguir su valor (`TenantsController`).
 */
import { onMounted, ref, shallowRef } from 'vue'
import { useRouter } from 'vue-router'

import { listModuleCodes, listTenants } from '@/api/tenants'
import type { Tenant } from '@/api/types'
import { clearSelection, isSelected, selectedTenants, setSelected } from '../modules/selection'
import { Button } from '@/components/ui/button'
import {
  DataTable,
  type DataTableColumn,
  type DataTableFetcher,
  type DataTableFilter,
} from '@/data-table'
import { useT } from '@/i18n'
import LoadingState from '@/layouts/components/LoadingState.vue'
import { byTestId, focusWhenRendered } from '@/layouts/focus'
import { can } from '@/session/session'
import { useI18n } from 'vue-i18n'

const t = useT()
const { locale } = useI18n()
const router = useRouter()

const STATUSES = ['en_alta', 'activo', 'suspendido', 'en_baja', 'eliminado']

// P-32 (`RN-BO-81`): la operación masiva parte de una selección explícita hecha aquí.
const bulk = can('modulo.contratar_masivo')

const columns: DataTableColumn<Tenant>[] = [
  ...(bulk
    ? [
        {
          id: 'select',
          headerKey: 'tenants.columns.select',
          hideable: false,
          card: 'actions' as const,
        },
      ]
    : []),
  {
    id: 'name',
    headerKey: 'tenants.columns.name',
    sortable: true,
    rowHeader: true,
    hideable: false,
    card: 'title',
  },
  { id: 'slug', headerKey: 'tenants.columns.slug', card: 'field' },
  {
    id: 'status',
    headerKey: 'tenants.columns.status',
    value: (tenant) => t(`tenants.status.${tenant.status}`),
    sortable: true,
    card: 'subtitle',
  },
  {
    id: 'provisioning',
    headerKey: 'tenants.columns.provisioning',
    value: (tenant) => t(`tenants.provisioning.${tenant.provisioning.state}`),
    card: 'field',
  },
  {
    id: 'created_at',
    headerKey: 'tenants.columns.createdAt',
    value: (tenant) =>
      tenant.created_at === null
        ? null
        : new Intl.DateTimeFormat(locale.value, { dateStyle: 'medium' }).format(
            new Date(tenant.created_at),
          ),
    sortable: true,
    card: 'field',
  },
]

// Los módulos llegan antes de montar la tabla: la URL solo conserva valores de filtros declarados.
const filters = shallowRef<DataTableFilter<Tenant>[]>([])
const ready = ref(false)

onMounted(async () => {
  let modules: string[] = []

  if (can('modulo.leer')) {
    modules = await listModuleCodes().catch(() => [])
  }

  filters.value = [
    {
      type: 'enum',
      id: 'status',
      labelKey: 'tenants.filters.status',
      options: STATUSES.map((value) => ({ value, labelKey: `tenants.status.${value}` })),
    },
    ...(modules.length
      ? [
          {
            type: 'enum' as const,
            id: 'module_code',
            labelKey: 'tenants.filters.module',
            multiple: false,
            options: modules.map((value) => ({ value, label: value })),
          },
        ]
      : []),
    { type: 'boolean', id: 'grace_expired', labelKey: 'tenants.filters.graceExpired' },
  ]
  ready.value = true
})

const fetchTenants: DataTableFetcher<Tenant> = (query, { signal }) => listTenants(query, signal)

function goToRollout(): void {
  void router.push({ name: 'module-rollout' })
}

async function clearAll(): Promise<void> {
  clearSelection()
  await focusWhenRendered(byTestId('tenants-selected'))
}

function goToNew(): void {
  void router.push({ name: 'tenant-new' })
}
</script>

<template>
  <div class="flex flex-col gap-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <h1 class="text-xl font-semibold">{{ t('tenants.title') }}</h1>
      <Button v-if="can('tenant.crear')" class="min-h-11" @click="goToNew">
        {{ t('tenants.new') }}
      </Button>
    </div>

    <div v-if="bulk" class="flex flex-wrap items-center gap-3 text-sm">
      <p role="status" tabindex="-1" class="outline-none" data-testid="tenants-selected">
        {{ t('tenants.selected', { count: selectedTenants.length }) }}
      </p>
      <Button
        v-if="selectedTenants.length"
        class="min-h-11"
        data-testid="tenants-bulk"
        @click="goToRollout"
      >
        {{ t('tenants.bulk') }}
      </Button>
      <Button v-if="selectedTenants.length" variant="outline" class="min-h-11" @click="clearAll">
        {{ t('tenants.clearSelection') }}
      </Button>
    </div>

    <DataTable
      v-if="ready"
      table-id="backoffice.tenants"
      :caption="t('tenants.caption')"
      :columns="columns"
      mode="page"
      :fetcher="fetchTenants"
      :filters="filters"
      searchable
      url-state
      :empty-title="t('tenants.empty')"
      :card-heading-level="2"
    >
      <template #cell-select="{ row }">
        <label class="inline-flex min-h-11 min-w-11 items-center justify-center">
          <input
            type="checkbox"
            class="accent-primary size-5"
            :checked="isSelected(row.public_id)"
            :aria-label="t('tenants.selectNamed', { name: row.name })"
            @change="
              setSelected(
                { publicId: row.public_id, name: row.name },
                ($event.target as HTMLInputElement).checked,
              )
            "
          />
        </label>
      </template>
      <template #cell-name="{ row }">
        <RouterLink
          :to="{ name: 'tenant-detail', params: { id: row.public_id } }"
          class="text-primary-on-background focus-visible:ring-ring/50 inline-flex min-h-11 items-center rounded-md underline outline-none focus-visible:ring-3"
          >{{ row.name }}</RouterLink
        >
      </template>
    </DataTable>
    <LoadingState v-else />
  </div>
</template>
