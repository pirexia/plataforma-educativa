<script setup lang="ts">
/** P-20 (`REQ-BO-007`): bandeja de doble autorización, paginada en servidor, con filtros en la URL. */
import { useI18n } from 'vue-i18n'

import { getAdmin, listDualAuthorizations, searchAdmins } from '@/api/dualAuthorizations'
import type { DualAuthorization } from '@/api/types'
import {
  DataTable,
  type DataTableColumn,
  type DataTableFetcher,
  type DataTableFilter,
} from '@/data-table'
import { useT } from '@/i18n'
import { can, me } from '@/session/session'
import { formatDateTime } from '../tenants/format'
import { ACTIONS, STATUSES } from './catalog'

const t = useT()
const { locale } = useI18n()

const columns: DataTableColumn<DualAuthorization>[] = [
  {
    id: 'action',
    headerKey: 'dualAuth.columns.action',
    value: (item) => t(`dualAuth.actions.${item.action}`),
    rowHeader: true,
    hideable: false,
    card: 'title',
  },
  {
    id: 'status',
    headerKey: 'dualAuth.columns.status',
    value: (item) => t(`dualAuth.status.${item.status}`),
    card: 'subtitle',
  },
  { id: 'reason', headerKey: 'tenantDetail.fields.reason', card: 'field' },
  {
    id: 'requested_by',
    headerKey: 'dualAuth.columns.requestedBy',
    value: (item) =>
      item.requested_by !== null && item.requested_by === me.value?.public_id
        ? t('dualAuth.you')
        : item.requested_by,
    card: 'field',
  },
  {
    id: 'requested_at',
    headerKey: 'dualAuth.columns.requestedAt',
    value: (item) => formatDateTime(item.requested_at, locale.value),
    card: 'field',
  },
  {
    id: 'expires_at',
    headerKey: 'dualAuth.columns.expiresAt',
    value: (item) => formatDateTime(item.expires_at, locale.value),
    card: 'field',
  },
]

const filters: DataTableFilter<DualAuthorization>[] = [
  {
    type: 'enum',
    id: 'status',
    labelKey: 'dualAuth.filters.status',
    options: STATUSES.map((value) => ({ value, labelKey: `dualAuth.status.${value}` })),
  },
  {
    type: 'enum',
    id: 'action',
    labelKey: 'dualAuth.filters.action',
    options: ACTIONS.map((value) => ({ value, labelKey: `dualAuth.actions.${value}` })),
  },
  // Sin `admin.leer` no se puede buscar administradores: el filtro no se declara (`RN-CORE-62`).
  ...(can('admin.leer')
    ? [
        {
          type: 'entity' as const,
          id: 'requested_by',
          labelKey: 'dualAuth.filters.requestedBy',
          search: async (text: string, { signal }: { signal: AbortSignal }) =>
            (await searchAdmins(text, signal)).map((admin) => ({
              value: admin.public_id,
              label: `${admin.name} (${admin.email})`,
            })),
          resolve: (value: string) =>
            getAdmin(value).then(
              (admin) => `${admin.name} (${admin.email})`,
              () => null,
            ),
        },
      ]
    : []),
]

const fetchAll: DataTableFetcher<DualAuthorization> = (query, { signal }) =>
  listDualAuthorizations(query, signal)
</script>

<template>
  <div class="flex flex-col gap-4">
    <h1 class="text-xl font-semibold">{{ t('dualAuth.title') }}</h1>
    <DataTable
      table-id="backoffice.dual-authorizations"
      :caption="t('dualAuth.caption')"
      :columns="columns"
      mode="page"
      :fetcher="fetchAll"
      :filters="filters"
      url-state
      :empty-title="t('dualAuth.empty')"
      :card-heading-level="2"
    >
      <template #cell-action="{ row }">
        <RouterLink
          :to="{ name: 'dual-authorization', params: { id: row.public_id } }"
          class="text-primary-on-background focus-visible:ring-ring/50 inline-flex min-h-11 items-center rounded-md underline outline-none focus-visible:ring-3"
          >{{ t(`dualAuth.actions.${row.action}`) }}</RouterLink
        >
      </template>
    </DataTable>
  </div>
</template>
