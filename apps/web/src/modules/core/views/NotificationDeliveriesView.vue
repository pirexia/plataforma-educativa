<script setup lang="ts">
/**
 * `/administracion/avisos/entregas` (`docs/modulos/REQ-COM/funcional.md §8`, REQ-CORE-007, 1.19a-2;
 * `entrega_aviso.leer`): traza de entregas por canal. El destino llega ya **enmascarado** del servidor; no hay cuerpo ni
 * dirección que mostrar. El filtro de destinatario solo existe con `usuario.leer` (`RN-CORE-62`).
 */
import { computed } from 'vue'
import { useT } from '@/i18n'
import {
  DataTable,
  useDataTableFormatters,
  type DataTableColumn,
  type DataTableFetcher,
  type DataTableFilter,
} from '@/data-table'
import { getUser, listNotificationDeliveries, listUsers } from '../api'
import { usePermissions } from '../composables/usePermissions'
import type { NotificationDelivery, User } from '../types'

const t = useT()
const { can } = usePermissions()
const { formatDateTime } = useDataTableFormatters()

const STATUSES = ['pendiente', 'enviado', 'entregado', 'rebotado', 'queja', 'fallido', 'omitido']
const CHANNELS = ['email', 'push']

/** `ADR-038 §7.3`: un valor no anticipado muestra su código. */
function translated(key: string, fallback: string): string {
  const label = t(key)

  return label === key ? fallback : label
}

function userLabel(user: User): string {
  return `${user.person.given_name} ${user.person.family_name_1} (${user.email})`
}

function reasonText(row: NotificationDelivery): string | null {
  if (row.skip_reason !== null) {
    return translated(`core.notificationDeliveries.skipReason.${row.skip_reason}`, row.skip_reason)
  }

  return row.failure_reason === null
    ? null
    : translated(
        `core.notificationDeliveries.failureReason.${row.failure_reason}`,
        row.failure_reason,
      )
}

const filters = computed<DataTableFilter[]>(() => {
  const list: DataTableFilter[] = [
    { type: 'dateRange', id: 'created', labelKey: 'core.notificationDeliveries.filters.created' },
    {
      type: 'enum',
      id: 'status',
      labelKey: 'core.notificationDeliveries.filters.status',
      options: STATUSES.map((value) => ({
        value,
        labelKey: `core.notificationDeliveries.status.${value}`,
      })),
    },
    {
      type: 'enum',
      id: 'channel',
      labelKey: 'core.notificationDeliveries.filters.channel',
      options: CHANNELS.map((value) => ({
        value,
        labelKey: `core.notificationPreferences.channel.${value}`,
      })),
    },
  ]

  if (can('usuario.leer')) {
    list.push({
      type: 'entity',
      id: 'recipient',
      labelKey: 'core.notificationDeliveries.filters.recipient',
      search: async (text) =>
        (await listUsers({ q: text, per_page: 10 })).data.map((user) => ({
          value: user.public_id,
          label: userLabel(user),
        })),
      resolve: async (value) => {
        try {
          return userLabel(await getUser(value))
        } catch {
          return null
        }
      },
    })
  }

  return list
})

const columns: DataTableColumn<NotificationDelivery>[] = [
  {
    id: 'recipient',
    headerKey: 'core.notificationDeliveries.columns.recipient',
    value: (row) =>
      row.recipient?.display_name || t('core.notificationDeliveries.deletedRecipient'),
    rowHeader: true,
    hideable: false,
    card: 'title',
  },
  {
    id: 'status',
    headerKey: 'core.notificationDeliveries.columns.status',
    value: (row) => translated(`core.notificationDeliveries.status.${row.status}`, row.status),
    card: 'subtitle',
  },
  {
    id: 'reason',
    headerKey: 'core.notificationDeliveries.columns.reason',
    value: reasonText,
    card: 'field',
  },
  {
    id: 'channel',
    headerKey: 'core.notificationDeliveries.columns.channel',
    value: (row) => translated(`core.notificationPreferences.channel.${row.channel}`, row.channel),
    card: 'field',
  },
  {
    id: 'destination_hint',
    headerKey: 'core.notificationDeliveries.columns.destination',
    card: 'field',
  },
  { id: 'type', headerKey: 'core.notificationDeliveries.columns.type', card: 'field' },
  {
    id: 'created_at',
    headerKey: 'core.notificationDeliveries.columns.createdAt',
    value: (row) => formatDateTime(row.created_at),
    card: 'field',
  },
  {
    id: 'sent_at',
    headerKey: 'core.notificationDeliveries.columns.sentAt',
    value: (row) => formatDateTime(row.sent_at),
    card: 'field',
  },
  {
    id: 'attempts',
    headerKey: 'core.notificationDeliveries.columns.attempts',
    defaultHidden: true,
    card: 'field',
  },
]

const fetchDeliveries: DataTableFetcher<NotificationDelivery> = (query) =>
  listNotificationDeliveries({
    page: query.page,
    per_page: query.per_page,
    status: query.filters.status,
    channel: query.filters.channel,
    recipient: query.filters.recipient,
    from: query.filters.created_from,
    to: query.filters.created_to,
  })
</script>

<template>
  <div class="mx-auto flex max-w-6xl flex-col gap-4 px-4 py-6">
    <div>
      <h1 class="text-lg font-semibold">{{ t('core.notificationDeliveries.title') }}</h1>
      <p class="text-muted-foreground text-sm">{{ t('core.notificationDeliveries.intro') }}</p>
    </div>

    <DataTable
      table-id="core.notification_deliveries"
      :caption="t('core.notificationDeliveries.caption')"
      :columns="columns"
      mode="page"
      :fetcher="fetchDeliveries"
      :filters="filters"
      url-state
      :empty-title="t('core.notificationDeliveries.empty.title')"
      :empty-text="t('core.notificationDeliveries.empty.text')"
      :card-heading-level="2"
    />
  </div>
</template>
