<script setup lang="ts">
/** P-60 (`REQ-BO-007`): administradores de plataforma, paginados en servidor. La API no filtra por rol ni ordena. */
import { useI18n } from 'vue-i18n'

import { listAdmins } from '@/api/admins'
import type { PlatformAdmin } from '@/api/types'
import { Button } from '@/components/ui/button'
import {
  DataTable,
  type DataTableColumn,
  type DataTableFetcher,
  type DataTableFilter,
} from '@/data-table'
import { useT } from '@/i18n'
import { can } from '@/session/session'
import { formatDateTime } from '../tenants/format'
import { activationPending } from './catalog'

const t = useT()
const { locale } = useI18n()

const columns: DataTableColumn<PlatformAdmin>[] = [
  { id: 'name', headerKey: 'admins.columns.name', rowHeader: true, hideable: false, card: 'title' },
  { id: 'email', headerKey: 'fields.email', card: 'subtitle' },
  {
    id: 'status',
    headerKey: 'admins.columns.status',
    value: (admin) => t(`admins.status.${admin.status}`),
    card: 'field',
  },
  {
    id: 'roles',
    headerKey: 'admins.columns.roles',
    value: (admin) => admin.roles.map((role) => t(`roles.${role}`)).join(', '),
    card: 'field',
  },
  {
    id: 'mfa',
    headerKey: 'admins.columns.mfa',
    value: (admin) => (admin.mfa_enrolled ? t('dataTable.filters.yes') : t('dataTable.filters.no')),
    card: 'field',
  },
  {
    id: 'last_login_at',
    headerKey: 'admins.columns.lastLogin',
    value: (admin) =>
      activationPending(admin)
        ? t('admins.pendingActivation')
        : formatDateTime(admin.last_login_at, locale.value),
    card: 'field',
  },
]

const filters: DataTableFilter<PlatformAdmin>[] = [
  {
    type: 'enum',
    id: 'status',
    labelKey: 'admins.columns.status',
    options: ['activo', 'suspendido'].map((value) => ({
      value,
      labelKey: `admins.status.${value}`,
    })),
  },
]

const fetchAdmins: DataTableFetcher<PlatformAdmin> = (query, { signal }) =>
  listAdmins(query, signal)
</script>

<template>
  <div class="flex flex-col gap-4">
    <div class="flex flex-wrap items-center gap-3">
      <h1 class="text-xl font-semibold">{{ t('admins.title') }}</h1>
      <Button v-if="can('admin.crear')" as-child class="min-h-11">
        <RouterLink :to="{ name: 'admin-new' }" data-testid="admin-new-link">
          {{ t('admins.new') }}
        </RouterLink>
      </Button>
    </div>
    <DataTable
      table-id="backoffice.admins"
      :caption="t('admins.caption')"
      :columns="columns"
      mode="page"
      :fetcher="fetchAdmins"
      :filters="filters"
      :row-key="(admin: PlatformAdmin) => admin.public_id"
      searchable
      url-state
      :empty-title="t('admins.empty')"
      :card-heading-level="2"
    >
      <template #cell-name="{ row }">
        <RouterLink
          :to="{ name: 'admin-detail', params: { id: row.public_id } }"
          class="text-primary-on-background focus-visible:ring-ring/50 inline-flex min-h-11 items-center rounded-md underline outline-none focus-visible:ring-3"
          >{{ row.name }}</RouterLink
        >
      </template>
    </DataTable>
  </div>
</template>
