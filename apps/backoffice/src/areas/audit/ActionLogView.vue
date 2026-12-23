<script setup lang="ts">
/**
 * P-62 (`CA-BOUI-046`, `REQ-BO-007`): registro de acciones de plataforma, por cursor y con los filtros de `api.md §3.3`.
 * Sin exportación, a propósito (`api.md §2.9`). Actor y centro se filtran por identificador público (`ADR-029`); sin la
 * capacidad de buscarlos, el filtro no se declara (`RN-CORE-62`).
 */
import { useI18n } from 'vue-i18n'

import { listAdminActionLogs } from '@/api/audit'
import { getAdmin, searchAdmins } from '@/api/dualAuthorizations'
import { getTenant, listTenants } from '@/api/tenants'
import type { AdminActionLogEntry } from '@/api/types'
import {
  DataTable,
  type DataTableColumn,
  type DataTableFetcher,
  type DataTableFilter,
} from '@/data-table'
import { useT } from '@/i18n'
import { can, me } from '@/session/session'
import { formatDateTime } from '../tenants/format'
import { ADMIN_ACTIONS } from './catalog'

const t = useT()
const { locale, te } = useI18n()

const actionText = (action: string) =>
  te(`adminActions.${action}`) ? t(`adminActions.${action}`) : action

const columns: DataTableColumn<AdminActionLogEntry>[] = [
  {
    id: 'occurred_at',
    headerKey: 'audit.columns.date',
    value: (entry) => formatDateTime(entry.occurred_at, locale.value),
    rowHeader: true,
    hideable: false,
    card: 'title',
  },
  {
    id: 'action',
    headerKey: 'audit.columns.action',
    value: (entry) => actionText(entry.action),
    card: 'subtitle',
  },
  {
    id: 'actor',
    headerKey: 'audit.columns.actor',
    value: (entry) =>
      entry.actor_platform_admin_public_id === null
        ? t(`tenantHistory.actorType.${entry.actor_type}`)
        : entry.actor_platform_admin_public_id === me.value?.public_id
          ? t('dualAuth.you')
          : entry.actor_platform_admin_public_id,
    card: 'field',
  },
  { id: 'affected_tenant', headerKey: 'audit.columns.tenant', card: 'field' },
  {
    id: 'subject',
    headerKey: 'audit.columns.subject',
    value: (entry) => entry.subject_public_id,
    card: 'field',
  },
  {
    id: 'reason',
    headerKey: 'tenantDetail.fields.reason',
    value: (entry) => entry.reason,
    card: 'field',
  },
]

const adminLabel = (admin: { name: string; email: string }) => `${admin.name} (${admin.email})`

const filters: DataTableFilter<AdminActionLogEntry>[] = [
  {
    type: 'enum',
    id: 'action',
    labelKey: 'audit.filters.action',
    options: ADMIN_ACTIONS.map((value) => ({ value, labelKey: `adminActions.${value}` })),
  },
  ...(can('admin.leer')
    ? [
        {
          type: 'entity' as const,
          id: 'actor_platform_admin_id',
          labelKey: 'audit.filters.actor',
          search: async (text: string, { signal }: { signal: AbortSignal }) =>
            (await searchAdmins(text, signal)).map((admin) => ({
              value: admin.public_id,
              label: adminLabel(admin),
            })),
          resolve: (value: string) => getAdmin(value).then(adminLabel, () => null),
        },
      ]
    : []),
  ...(can('tenant.leer')
    ? [
        {
          type: 'entity' as const,
          id: 'affected_tenant_id',
          labelKey: 'audit.filters.tenant',
          search: async (text: string, { signal }: { signal: AbortSignal }) =>
            (await listTenants({ q: text, per_page: 20, filters: {} }, signal)).data.map(
              (tenant) => ({ value: tenant.public_id, label: tenant.name }),
            ),
          resolve: (value: string) =>
            getTenant(value).then(
              (tenant) => tenant.name,
              () => null,
            ),
        },
      ]
    : []),
  { type: 'dateRange', id: 'occurred_at', labelKey: 'audit.filters.date' },
]

const fetchLogs: DataTableFetcher<AdminActionLogEntry> = (query, { signal }) =>
  listAdminActionLogs(query, signal)
</script>

<template>
  <div class="flex flex-col gap-4">
    <h1 class="text-xl font-semibold">{{ t('audit.title') }}</h1>
    <DataTable
      table-id="backoffice.admin-action-logs"
      :caption="t('audit.caption')"
      :columns="columns"
      :filters="filters"
      mode="cursor"
      :fetcher="fetchLogs"
      :row-key="(entry: AdminActionLogEntry) => entry.public_id"
      url-state
      :empty-title="t('audit.empty')"
      :card-heading-level="2"
    >
      <template #cell-affected_tenant="{ row }">
        <RouterLink
          v-if="row.affected_tenant_public_id !== null && can('tenant.leer')"
          :to="{ name: 'tenant-detail', params: { id: row.affected_tenant_public_id } }"
          class="text-primary-on-background focus-visible:ring-ring/50 inline-flex min-h-11 items-center rounded-md break-all underline outline-none focus-visible:ring-3"
          >{{ row.affected_tenant_public_id }}</RouterLink
        >
        <span v-else class="break-all">{{
          row.affected_tenant_public_id ?? t('dataTable.emptyMark')
        }}</span>
      </template>
    </DataTable>
  </div>
</template>
