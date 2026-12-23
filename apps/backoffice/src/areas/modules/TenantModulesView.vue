<script setup lang="ts">
/**
 * P-30 y P-31 (`CA-BOUI-030` a `-032`, `REQ-BO-002`): matriz de módulos de un centro. Los esenciales están bloqueados en las
 * dos direcciones (`RN-BO-65`); una incoherencia es un módulo **contratado** al que le falta una dependencia.
 */
import { computed, nextTick, ref, shallowRef, watch } from 'vue'
import { useRoute } from 'vue-router'

import { listModules, listTenantModules } from '@/api/modules'
import { getTenant } from '@/api/tenants'
import type { ModuleChangeResult, ModuleDefinition, Tenant, TenantModule } from '@/api/types'
import { Alert, AlertDescription } from '@/components/ui/alert'
import { Button } from '@/components/ui/button'
import { DataTable, type DataTableColumn, type DataTableLocalFetcher } from '@/data-table'
import { useT } from '@/i18n'
import ErrorState from '@/layouts/components/ErrorState.vue'
import LoadingState from '@/layouts/components/LoadingState.vue'
import { resolveErrorState, type ShellErrorState } from '@/layouts/errorState'
import { can } from '@/session/session'
import ModuleChangeForm from './ModuleChangeForm.vue'
import { useModuleNames } from './names'

type Row = TenantModule & { retired: boolean }

/** Estados del centro que admiten escritura de módulos (`RN-BO-71`). */
const WRITABLE = ['activo', 'suspendido', 'en_baja']

const t = useT()
const { name, names } = useModuleNames()
const route = useRoute()
const publicId = computed(() => (route.name === 'tenant-modules' ? String(route.params.id) : null))
const tenant = shallowRef<Tenant | null>(null)
const error = shallowRef<ShellErrorState | null>(null)
const table = ref<{ refresh: () => Promise<void> } | null>(null)
const target = ref<{ code: string; enabled: boolean } | null>(null)
const result = shallowRef<ModuleChangeResult | null>(null)
const resultBox = ref<HTMLElement | null>(null)
let opener: HTMLElement | null = null

const writable = computed(
  () => can('modulo.contratar') && tenant.value !== null && WRITABLE.includes(tenant.value.status),
)

async function load(): Promise<void> {
  const id = publicId.value

  if (id === null) {
    return
  }

  error.value = null

  try {
    const value = await getTenant(id)

    if (publicId.value === id) {
      tenant.value = value
    }
  } catch (cause) {
    error.value = resolveErrorState(cause)
  }
}

watch(
  publicId,
  (id) => {
    if (id !== null) {
      tenant.value = null
      target.value = null
      result.value = null
      void load()
    }
  },
  { immediate: true },
)

const fetchModules: DataTableLocalFetcher<Row> = async ({ signal }) => {
  const id = publicId.value ?? tenant.value!.public_id
  const [catalog, rows] = await Promise.all([listModules(signal), listTenantModules(id, signal)])
  const retired = new Set(
    catalog.filter((module: ModuleDefinition) => module.retired_at !== null).map((m) => m.code),
  )

  return { data: rows.map((row) => ({ ...row, retired: retired.has(row.code) })) }
}

const columns: DataTableColumn<Row>[] = [
  {
    id: 'module',
    headerKey: 'tenantModules.columns.module',
    value: (row) => name(row.code),
    rowHeader: true,
    hideable: false,
    card: 'title',
  },
  { id: 'state', headerKey: 'tenantModules.columns.state', card: 'subtitle' },
  { id: 'dependencies', headerKey: 'tenantModules.columns.dependencies', card: 'field' },
  { id: 'reason', headerKey: 'tenantModules.columns.reason', card: 'field' },
  { id: 'actions', headerKey: 'tenantModules.columns.actions', hideable: false, card: 'actions' },
]

function open(row: Row, enabled: boolean, event: Event): void {
  opener = event.currentTarget as HTMLElement
  result.value = null
  target.value = { code: row.code, enabled }
}

async function cancel(): Promise<void> {
  target.value = null
  await nextTick()
  opener?.focus()
}

async function done(value: ModuleChangeResult): Promise<void> {
  target.value = null
  result.value = value
  await table.value?.refresh()
  await nextTick()
  resultBox.value?.focus()
}
</script>

<template>
  <div class="flex flex-col gap-4">
    <RouterLink
      v-if="publicId"
      :to="{ name: 'tenant-detail', params: { id: publicId } }"
      class="text-primary-on-background self-start underline"
    >
      {{ t('tenantModules.toTenant') }}
    </RouterLink>
    <ErrorState v-if="error" :state="error" @retry="load" />
    <LoadingState v-else-if="!tenant" />
    <template v-else>
      <h1 class="text-xl font-semibold break-words">
        {{ t('tenantModules.heading', { name: tenant.name }) }}
      </h1>
      <p v-if="can('modulo.contratar') && !writable" class="text-muted-foreground text-sm">
        {{ t('tenantModules.notWritable') }}
      </p>

      <div
        v-if="result"
        ref="resultBox"
        tabindex="-1"
        role="status"
        class="flex flex-col gap-2 text-sm outline-none"
        data-testid="module-result"
      >
        <p v-if="result.applied.length">{{ t('tenantModules.applied') }}</p>
        <ul v-if="result.applied.length" data-testid="module-applied">
          <li v-for="item in result.applied" :key="item.code">
            {{
              t(
                item.enabled ? 'tenantModules.appliedContract' : 'tenantModules.appliedDecontract',
                {
                  module: name(item.code),
                },
              )
            }}
            <template v-if="item.cascaded">{{ t('tenantModules.byCascade') }}</template>
          </li>
        </ul>
        <p v-if="result.unchanged.length" data-testid="module-unchanged">
          {{ t('tenantModules.unchanged', { modules: names(result.unchanged) }) }}
        </p>
        <Alert v-if="!result.cache_invalidated" data-testid="module-cache">
          <AlertDescription>{{ t('tenantModules.cacheNotInvalidated') }}</AlertDescription>
        </Alert>
      </div>

      <ModuleChangeForm
        v-if="target"
        :key="`${target.code}-${target.enabled}`"
        :tenant-id="tenant.public_id"
        :code="target.code"
        :enabled="target.enabled"
        @done="done"
        @cancel="cancel"
        @failed="table?.refresh()"
      />

      <DataTable
        :key="tenant.public_id"
        ref="table"
        table-id="backoffice.tenantModules"
        :caption="t('tenantModules.caption', { name: tenant.name })"
        :columns="columns"
        mode="local"
        :fetcher="fetchModules"
        :row-key="(row: Row) => row.code"
        :empty-title="t('tenantModules.empty')"
        :card-heading-level="2"
        hide-single-page-footer
      >
        <template #cell-module="{ row }">
          <span :data-testid="`module-name-${row.code}`">{{ name(row.code) }}</span>
        </template>
        <template #cell-state="{ row }">
          <span :data-testid="`module-state-${row.code}`" :data-state="row.state">
            {{ t(`tenantModules.state.${row.state}`) }}
          </span>
          <span v-if="row.retired" class="text-muted-foreground block">
            {{ t('tenantModules.retired') }}
          </span>
        </template>
        <template #cell-dependencies="{ row }">
          <div class="flex flex-col gap-1" :data-testid="`module-dependencies-${row.code}`">
            <span
              v-if="row.state === 'contratado' && row.missing_dependencies.length"
              class="text-destructive font-medium"
              data-incoherent
            >
              {{ t('tenantModules.incoherent', { modules: names(row.missing_dependencies) }) }}
            </span>
            <span v-else-if="row.missing_dependencies.length">
              {{ t('tenantModules.missing', { modules: names(row.missing_dependencies) }) }}
            </span>
            <span v-if="row.dependent_modules.length" class="text-muted-foreground">
              {{ t('tenantModules.dependents', { modules: names(row.dependent_modules) }) }}
            </span>
          </div>
        </template>
        <template #cell-reason="{ row }">
          <span class="break-words" :data-testid="`module-reason-${row.code}`">
            {{ row.reason ?? t('dataTable.emptyMark') }}
          </span>
        </template>
        <template #cell-actions="{ row }">
          <span
            v-if="row.state === 'esencial'"
            class="text-muted-foreground"
            :data-testid="`module-locked-${row.code}`"
          >
            {{ t('tenantModules.locked') }}
          </span>
          <Button
            v-else-if="writable && row.state === 'contratado'"
            type="button"
            variant="outline"
            class="min-h-11"
            :data-testid="`module-decontract-${row.code}`"
            :aria-label="t('tenantModules.decontractNamed', { module: name(row.code) })"
            @click="open(row, false, $event)"
          >
            {{ t('tenantModules.decontract') }}
          </Button>
          <Button
            v-else-if="writable && !row.retired"
            type="button"
            variant="outline"
            class="min-h-11"
            :data-testid="`module-contract-${row.code}`"
            :aria-label="t('tenantModules.contractNamed', { module: name(row.code) })"
            @click="open(row, true, $event)"
          >
            {{ t('tenantModules.contract') }}
          </Button>
        </template>
      </DataTable>
    </template>
  </div>
</template>
