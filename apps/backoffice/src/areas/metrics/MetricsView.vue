<script setup lang="ts">
/**
 * P-42 (`CA-BOUI-036`, `REQ-BO-006`): centros por estado, altas, bajas y eliminaciones del período (tres series que **nunca** se
 * suman, `RN-BO-92`) y adopción por módulo con su denominador. Un esencial no trae recuento: no se pinta un cero (`RN-BO-93`).
 */
import { onMounted, reactive, ref, shallowRef } from 'vue'
import { useI18n } from 'vue-i18n'

import { getModuleAdoption, getPlatformMetrics } from '@/api/metrics'
import type { ModuleAdoption, PlatformMetrics, TenantStatus } from '@/api/types'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { DataTable, type DataTableColumn, type DataTableLocalFetcher } from '@/data-table'
import { useT } from '@/i18n'
import LoadingState from '@/layouts/components/LoadingState.vue'
import FormField from '@/layouts/FormField.vue'
import { useModuleNames } from '../modules/names'
import { useFormSubmit } from '../tenants/useFormSubmit'

type Row = ModuleAdoption['data'][number]

const STATUSES: TenantStatus[] = ['en_alta', 'activo', 'suspendido', 'en_baja', 'eliminado']
const SERIES = ['created', 'closed', 'deleted'] as const

const t = useT()
const { locale } = useI18n()
const { name } = useModuleNames()
const form = ref<HTMLFormElement | null>(null)
const period = reactive({ from: '', to: '' })
const metrics = shallowRef<PlatformMetrics | null>(null)
const ofTenants = ref<number | null>(null)
const loading = ref(true)
const { errors, formError, run } = useFormSubmit()

async function load(): Promise<void> {
  // Con un error no se dejan a la vista las cifras de otro período.
  metrics.value = null
  loading.value = true

  await run(form.value, async () => {
    metrics.value = await getPlatformMetrics(period.from, period.to)
  })

  loading.value = false
}

onMounted(load)

const formatDate = (value: string) =>
  new Intl.DateTimeFormat(locale.value, { dateStyle: 'medium', timeZone: 'UTC' }).format(
    new Date(value),
  )

const fetchAdoption: DataTableLocalFetcher<Row> = async ({ signal }) => {
  ofTenants.value = null

  const value = await getModuleAdoption(signal)

  ofTenants.value = value.of_tenants

  return { data: value.data }
}

const columns: DataTableColumn<Row>[] = [
  {
    id: 'module',
    headerKey: 'tenantModules.columns.module',
    value: (row) => name(row.module_code),
    rowHeader: true,
    hideable: false,
    card: 'title',
  },
  { id: 'phase', headerKey: 'metrics.adoption.phase', value: (row) => row.phase, card: 'field' },
  {
    id: 'kind',
    headerKey: 'metrics.adoption.kind',
    value: (row) =>
      t(
        row.retired
          ? 'metrics.adoption.retired'
          : row.essential
            ? 'metrics.adoption.essential'
            : 'metrics.adoption.optional',
      ),
    card: 'subtitle',
  },
  { id: 'contracted', headerKey: 'metrics.adoption.contracted', card: 'field' },
]
</script>

<template>
  <div class="mx-auto flex max-w-4xl flex-col gap-6">
    <h1 class="text-xl font-semibold">{{ t('metrics.title') }}</h1>

    <form
      ref="form"
      class="flex flex-wrap items-start gap-3"
      data-testid="metrics-period"
      novalidate
      @submit.prevent="load"
    >
      <FormField
        v-slot="{ control }"
        id="metrics-from"
        :label="t('dataTable.filters.from')"
        :errors="errors.occurred_at_from"
      >
        <Input v-bind="control" v-model="period.from" type="date" class="min-h-11" />
      </FormField>
      <FormField
        v-slot="{ control }"
        id="metrics-to"
        :label="t('dataTable.filters.to')"
        :errors="errors.occurred_at_to"
      >
        <Input v-bind="control" v-model="period.to" type="date" class="min-h-11" />
      </FormField>
      <Button type="submit" variant="outline" class="mt-5 min-h-11">
        {{ t('metrics.apply') }}
      </Button>
    </form>
    <p v-if="formError" role="alert" class="text-destructive text-sm">{{ formError }}</p>

    <LoadingState v-if="loading" />
    <template v-else-if="metrics">
      <section class="flex flex-col gap-2" aria-labelledby="metrics-period-title">
        <h2 id="metrics-period-title" class="font-semibold">
          {{
            t('metrics.periodHeading', {
              from: formatDate(metrics.period.from),
              to: formatDate(metrics.period.to),
            })
          }}
        </h2>
        <dl class="grid grid-cols-[max-content_1fr] gap-x-6 gap-y-2 text-sm">
          <template v-for="series in SERIES" :key="series">
            <dt class="text-muted-foreground">{{ t(`metrics.series.${series}`) }}</dt>
            <dd :data-testid="`metric-${series}`">{{ metrics[series] }}</dd>
          </template>
        </dl>
      </section>
      <section class="flex flex-col gap-2" aria-labelledby="metrics-status-title">
        <h2 id="metrics-status-title" class="font-semibold">{{ t('metrics.byStatus') }}</h2>
        <dl class="grid grid-cols-[max-content_1fr] gap-x-6 gap-y-2 text-sm">
          <template v-for="status in STATUSES" :key="status">
            <dt class="text-muted-foreground">{{ t(`tenants.status.${status}`) }}</dt>
            <dd :data-testid="`metric-status-${status}`">
              {{ metrics.tenants_by_status[status] }}
            </dd>
          </template>
        </dl>
      </section>
    </template>

    <section class="flex flex-col gap-2" aria-labelledby="metrics-adoption-title">
      <h2 id="metrics-adoption-title" class="font-semibold">{{ t('metrics.adoption.title') }}</h2>
      <p v-if="ofTenants !== null" class="text-sm" data-testid="adoption-of-tenants">
        {{ t('metrics.adoption.ofTenants', { total: ofTenants }) }}
      </p>
      <DataTable
        table-id="backoffice.module-adoption"
        :caption="t('metrics.adoption.title')"
        :columns="columns"
        mode="local"
        :fetcher="fetchAdoption"
        :row-key="(row: Row) => row.module_code"
        :empty-title="t('metrics.adoption.empty')"
        :card-heading-level="3"
        hide-single-page-footer
      >
        <template #cell-contracted="{ row }">
          <span :data-testid="`adoption-${row.module_code}`">
            {{
              row.contracted_tenants === undefined || ofTenants === null
                ? t('metrics.adoption.notApplicable')
                : t('metrics.adoption.share', {
                    count: row.contracted_tenants,
                    total: ofTenants,
                  })
            }}
          </span>
        </template>
      </DataTable>
    </section>
  </div>
</template>
