<script setup lang="ts">
/**
 * P-61 (`CA-BOUI-045`, `REQ-BO-007`): lista blanca de IP. Alta y baja reautenticadas (la pide el `403` en el cliente HTTP).
 * Antes de borrar se avisa de que **no** se comprueba el autobloqueo (`api.md §2.3`).
 */
import { nextTick, reactive, ref, shallowRef } from 'vue'
import { useI18n } from 'vue-i18n'

import { addIpEntry, listIpAllowlist, removeIpEntry } from '@/api/ipAllowlist'
import { problemStatus } from '@/api/problem'
import type { IpAllowlistEntry } from '@/api/types'
import { Alert, AlertDescription } from '@/components/ui/alert'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { DataTable, type DataTableColumn, type DataTableFetcher } from '@/data-table'
import { useT } from '@/i18n'
import { focusWhenRendered } from '@/layouts/focus'
import FormField from '@/layouts/FormField.vue'
import { can } from '@/session/session'
import { formatDateTime } from '../tenants/format'
import { useFormSubmit } from '../tenants/useFormSubmit'

const t = useT()
const { locale } = useI18n()
const manage = can('ip_allowlist.gestionar')

const table = ref<{ refresh: () => Promise<void> } | null>(null)
const addForm = ref<HTMLFormElement | null>(null)
const removeForm = ref<HTMLFormElement | null>(null)
const draft = reactive({ cidr: '', description: '' })
const target = shallowRef<IpAllowlistEntry | null>(null)
const notice = ref('')
const noticeBox = ref<HTMLElement | null>(null)
const adding = useFormSubmit()
const removing = useFormSubmit()
let opener: HTMLElement | null = null

const columns: DataTableColumn<IpAllowlistEntry>[] = [
  {
    id: 'cidr',
    headerKey: 'ipAllowlist.columns.cidr',
    rowHeader: true,
    hideable: false,
    card: 'title',
  },
  { id: 'description', headerKey: 'ipAllowlist.columns.description', card: 'subtitle' },
  {
    id: 'enabled',
    headerKey: 'ipAllowlist.columns.enabled',
    value: (entry) => (entry.enabled ? t('dataTable.filters.yes') : t('dataTable.filters.no')),
    card: 'field',
  },
  {
    id: 'created_at',
    headerKey: 'ipAllowlist.columns.createdAt',
    value: (entry) => formatDateTime(entry.created_at, locale.value),
    card: 'field',
  },
  ...(manage
    ? [
        {
          id: 'actions',
          headerKey: 'ipAllowlist.columns.actions',
          hideable: false,
          card: 'actions' as const,
        },
      ]
    : []),
]

const fetchEntries: DataTableFetcher<IpAllowlistEntry> = (query, { signal }) =>
  listIpAllowlist(query, signal)

async function add(): Promise<void> {
  notice.value = ''

  await adding.run(addForm.value, async () => {
    await addIpEntry(draft.cidr.trim(), draft.description.trim())
    draft.cidr = ''
    draft.description = ''
    notice.value = t('ipAllowlist.added')
    await table.value?.refresh()
  })
}

async function open(entry: IpAllowlistEntry, event: Event): Promise<void> {
  opener = event.currentTarget as HTMLElement
  target.value = entry
  notice.value = ''
  removing.reset()
  await nextTick()
  document.getElementById('ip-remove-confirm')?.focus()
}

async function cancel(): Promise<void> {
  target.value = null
  await nextTick()
  opener?.focus()
}

async function remove(): Promise<void> {
  const entry = target.value

  if (entry === null) {
    return
  }

  await removing.run(
    removeForm.value,
    async () => {
      await removeIpEntry(entry.public_id)
      target.value = null
      notice.value = t('ipAllowlist.removed')
      await table.value?.refresh()
      await focusWhenRendered(() => noticeBox.value)
    },
    (cause) => {
      // `404`: ya no está; la lista que se ve no es la real.
      if (problemStatus(cause) === 404) {
        target.value = null
        notice.value = t('ipAllowlist.gone')
        void table.value?.refresh()
        void focusWhenRendered(() => noticeBox.value)
      }
    },
  )
}
</script>

<template>
  <div class="flex flex-col gap-4">
    <h1 class="text-xl font-semibold">{{ t('ipAllowlist.title') }}</h1>
    <p
      ref="noticeBox"
      role="status"
      tabindex="-1"
      class="text-sm outline-none"
      data-testid="ip-notice"
    >
      {{ notice }}
    </p>

    <form
      v-if="manage"
      ref="addForm"
      class="flex flex-col gap-3"
      data-testid="ip-add-form"
      novalidate
      aria-labelledby="ip-add-title"
      @submit.prevent="add"
    >
      <h2 id="ip-add-title" class="font-semibold">{{ t('ipAllowlist.addTitle') }}</h2>
      <FormField
        v-slot="{ control }"
        id="ip-cidr"
        :label="t('ipAllowlist.columns.cidr')"
        :hint="t('ipAllowlist.cidrHint')"
        :errors="adding.errors.value.cidr"
      >
        <Input
          v-bind="control"
          v-model="draft.cidr"
          autocomplete="off"
          spellcheck="false"
          class="min-h-11"
          required
        />
      </FormField>
      <FormField
        v-slot="{ control }"
        id="ip-description"
        :label="t('ipAllowlist.columns.description')"
        :errors="adding.errors.value.description"
      >
        <Input
          v-bind="control"
          v-model="draft.description"
          autocomplete="off"
          class="min-h-11"
          required
        />
      </FormField>
      <p v-if="adding.formError.value" role="alert" class="text-destructive text-sm">
        {{ adding.formError.value }}
      </p>
      <Button
        type="submit"
        class="min-h-11 self-start"
        :aria-disabled="adding.busy.value || undefined"
      >
        {{ t('ipAllowlist.add') }}
      </Button>
    </form>

    <form
      v-if="target"
      ref="removeForm"
      class="border-border flex flex-col gap-3 rounded-md border p-4"
      data-testid="ip-remove-form"
      aria-labelledby="ip-remove-title"
      @submit.prevent="remove"
    >
      <h2 id="ip-remove-title" class="font-semibold break-all">
        {{ t('ipAllowlist.removeConfirm', { cidr: target.cidr }) }}
      </h2>
      <Alert data-testid="ip-remove-warning">
        <AlertDescription>{{ t('ipAllowlist.removeWarning') }}</AlertDescription>
      </Alert>
      <p v-if="removing.formError.value" role="alert" class="text-destructive text-sm">
        {{ removing.formError.value }}
      </p>
      <div class="flex flex-wrap gap-2">
        <Button
          id="ip-remove-confirm"
          type="submit"
          class="min-h-11"
          :aria-disabled="removing.busy.value || undefined"
        >
          {{ t('ipAllowlist.remove') }}
        </Button>
        <Button type="button" variant="outline" class="min-h-11" @click="cancel">
          {{ t('common.cancel') }}
        </Button>
      </div>
    </form>

    <DataTable
      ref="table"
      table-id="backoffice.ip-allowlist"
      :caption="t('ipAllowlist.caption')"
      :columns="columns"
      mode="page"
      :fetcher="fetchEntries"
      :row-key="(entry: IpAllowlistEntry) => entry.public_id"
      :empty-title="t('ipAllowlist.empty')"
      :card-heading-level="2"
    >
      <template #cell-actions="{ row }">
        <Button
          type="button"
          variant="outline"
          class="min-h-11"
          :data-testid="`ip-remove-${row.cidr}`"
          :aria-label="t('ipAllowlist.removeNamed', { cidr: row.cidr })"
          @click="open(row, $event)"
        >
          {{ t('ipAllowlist.remove') }}
        </Button>
      </template>
    </DataTable>
  </div>
</template>
