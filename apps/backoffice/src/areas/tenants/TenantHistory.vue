<script setup lang="ts">
/** P-12 (`REQ-BO-001`, `REQ-BO-007`): historial de estados (por página) y acciones de plataforma sobre el centro (por cursor). */
import { useI18n } from 'vue-i18n'

import { listLifecycleEvents, listTenantActions } from '@/api/tenants'
import type { AdminActionLogEntry, LifecycleEvent } from '@/api/types'
import { DataTable, type DataTableColumn, type DataTableFetcher } from '@/data-table'
import { useT } from '@/i18n'
import { formatDateTime } from './format'

const SYSTEM_REASON = 'bo.tenant_lifecycle.reason.provisioned'

const props = defineProps<{ publicId: string }>()

const t = useT()
const { locale, te } = useI18n()

const eventColumns: DataTableColumn<LifecycleEvent>[] = [
  {
    id: 'occurred_at',
    headerKey: 'tenantHistory.columns.date',
    value: (event) => formatDateTime(event.occurred_at, locale.value),
    rowHeader: true,
    hideable: false,
    card: 'title',
  },
  {
    id: 'change',
    headerKey: 'tenantHistory.columns.change',
    value: (event) =>
      event.from_status === null
        ? t(`tenants.status.${event.to_status}`)
        : t('tenantHistory.change', {
            from: t(`tenants.status.${event.from_status}`),
            to: t(`tenants.status.${event.to_status}`),
          }),
    card: 'subtitle',
  },
  {
    id: 'reason',
    headerKey: 'tenantDetail.fields.reason',
    value: (event) =>
      event.reason === SYSTEM_REASON ? t('tenantHistory.provisioned') : event.reason,
    card: 'field',
  },
  {
    id: 'performed_by',
    headerKey: 'tenantHistory.columns.actor',
    value: (event) => event.performed_by ?? t('tenantHistory.actorType.system'),
    card: 'field',
  },
]

const actionColumns: DataTableColumn<AdminActionLogEntry>[] = [
  {
    id: 'occurred_at',
    headerKey: 'tenantHistory.columns.date',
    value: (entry) => formatDateTime(entry.occurred_at, locale.value),
    rowHeader: true,
    hideable: false,
    card: 'title',
  },
  {
    id: 'action',
    headerKey: 'tenantHistory.columns.action',
    value: (entry) =>
      te(`adminActions.${entry.action}`) ? t(`adminActions.${entry.action}`) : entry.action,
    card: 'subtitle',
  },
  {
    id: 'reason',
    headerKey: 'tenantDetail.fields.reason',
    value: (entry) => entry.reason,
    card: 'field',
  },
  {
    id: 'actor',
    headerKey: 'tenantHistory.columns.actor',
    value: (entry) =>
      entry.actor_platform_admin_public_id ?? t(`tenantHistory.actorType.${entry.actor_type}`),
    card: 'field',
  },
]

const fetchEvents: DataTableFetcher<LifecycleEvent> = (query, { signal }) =>
  listLifecycleEvents(props.publicId, query, signal)

const fetchActions: DataTableFetcher<AdminActionLogEntry> = (query, { signal }) =>
  listTenantActions(props.publicId, query, signal)
</script>

<template>
  <div class="flex flex-col gap-6">
    <section class="flex flex-col gap-3" data-testid="lifecycle-history">
      <h2 class="font-semibold">{{ t('tenantHistory.lifecycle') }}</h2>
      <DataTable
        table-id="backoffice.lifecycle"
        :caption="t('tenantHistory.lifecycle')"
        :columns="eventColumns"
        mode="page"
        :fetcher="fetchEvents"
        :empty-title="t('tenantHistory.emptyLifecycle')"
      />
    </section>
    <section class="flex flex-col gap-3" data-testid="action-history">
      <h2 class="font-semibold">{{ t('tenantHistory.actions') }}</h2>
      <DataTable
        table-id="backoffice.tenant-actions"
        :caption="t('tenantHistory.actions')"
        :columns="actionColumns"
        mode="cursor"
        :fetcher="fetchActions"
        :empty-title="t('tenantHistory.emptyActions')"
      />
    </section>
  </div>
</template>
