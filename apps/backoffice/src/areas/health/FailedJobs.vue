<script setup lang="ts">
/**
 * P-41 (`CA-BOUI-035`, `REQ-BO-004`): trabajos fallidos del centro (cursor; filtros sin búsqueda libre, `RN-BO-84`) y reintento
 * de uno en uno con motivo. El botón solo existe con `job.reintentar`; la reautenticación la dispara el `403` en el cliente.
 */
import { nextTick, reactive, ref, shallowRef } from 'vue'
import { useI18n } from 'vue-i18n'

import { listFailedJobs, retryFailedJob, type FailedJobFilters } from '@/api/health'
import { problemStatus } from '@/api/problem'
import type { FailedJob, TenantJobs } from '@/api/types'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Textarea } from '@/components/ui/textarea'
import {
  DataTable,
  type DataTableColumn,
  type DataTableFetcher,
  type DataTableFilter,
} from '@/data-table'
import { useT } from '@/i18n'
import { focusWhenRendered } from '@/layouts/focus'
import FormField from '@/layouts/FormField.vue'
import { can } from '@/session/session'
import { formatDateTime } from '../tenants/format'
import { useFormSubmit } from '../tenants/useFormSubmit'

const props = defineProps<{ publicId: string }>()
const emit = defineEmits<{ jobs: [jobs: TenantJobs] }>()

const t = useT()
const { locale } = useI18n()
const table = ref<{ refresh: () => Promise<void> } | null>(null)
const form = ref<HTMLFormElement | null>(null)
const draft = reactive({ queue: '', job_class: '' })
const applied = shallowRef<FailedJobFilters>({})
const target = shallowRef<FailedJob | null>(null)
const reason = ref('')
const notice = ref<string | null>(null)
const noticeBox = ref<HTMLElement | null>(null)
const { busy, errors, formError, focusInvalid, reset, run } = useFormSubmit()
let opener: HTMLElement | null = null

const filters: DataTableFilter<FailedJob>[] = [
  { type: 'dateRange', id: 'failed_at', labelKey: 'failedJobs.filters.failedAt' },
]

const columns: DataTableColumn<FailedJob>[] = [
  {
    id: 'failed_at',
    headerKey: 'failedJobs.columns.failedAt',
    value: (job) => formatDateTime(job.failed_at, locale.value),
    rowHeader: true,
    hideable: false,
    card: 'title',
  },
  {
    id: 'job_class',
    headerKey: 'failedJobs.columns.jobClass',
    value: (job) => job.job_class,
    card: 'subtitle',
  },
  {
    id: 'queue',
    headerKey: 'failedJobs.columns.queue',
    value: (job) => job.queue,
    card: 'field',
  },
  { id: 'exception', headerKey: 'failedJobs.columns.exception', card: 'field' },
  { id: 'actions', headerKey: 'failedJobs.columns.actions', hideable: false, card: 'actions' },
]

const fetchJobs: DataTableFetcher<FailedJob> = (query, { signal }) =>
  listFailedJobs(props.publicId, query, applied.value, signal)

async function applyFilters(): Promise<void> {
  applied.value = { queue: draft.queue.trim(), job_class: draft.job_class.trim() }
  await table.value?.refresh()
}

async function open(job: FailedJob, event: Event): Promise<void> {
  opener = event.currentTarget as HTMLElement
  target.value = job
  reason.value = ''
  notice.value = null
  reset()
  await nextTick()
  document.getElementById('retry-reason')?.focus()
}

async function cancel(): Promise<void> {
  target.value = null
  await nextTick()
  opener?.focus()
}

async function submit(): Promise<void> {
  const job = target.value

  if (job === null) {
    return
  }

  if (reason.value.trim() === '') {
    reset()
    errors.value = { reason: [t('tenantDetail.reasonRequired')] }
    await focusInvalid(form.value)

    return
  }

  await run(
    form.value,
    async () => {
      const jobs = await retryFailedJob(props.publicId, job.uuid, reason.value)

      target.value = null
      notice.value = t('failedJobs.retried')
      emit('jobs', jobs)
      await table.value?.refresh()
      await focusWhenRendered(() => noticeBox.value)
    },
    (cause) => {
      // `404`: ya no está (alguien lo reintentó antes). La lista que se ve no es la real.
      if (problemStatus(cause) === 404) {
        target.value = null
        notice.value = t('failedJobs.gone')
        formError.value = null
        void table.value?.refresh()
        void focusWhenRendered(() => noticeBox.value)
      }
    },
  )
}
</script>

<template>
  <section class="flex flex-col gap-3" aria-labelledby="failed-jobs-title">
    <h2 id="failed-jobs-title" class="font-semibold">{{ t('failedJobs.title') }}</h2>
    <p
      ref="noticeBox"
      role="status"
      tabindex="-1"
      class="text-sm outline-none"
      data-testid="retry-notice"
    >
      {{ notice }}
    </p>

    <form
      class="flex flex-wrap items-end gap-3"
      data-testid="failed-jobs-filters"
      @submit.prevent="applyFilters"
    >
      <FormField v-slot="{ control }" id="failed-queue" :label="t('failedJobs.columns.queue')">
        <Input v-bind="control" v-model="draft.queue" autocomplete="off" class="min-h-11" />
      </FormField>
      <FormField v-slot="{ control }" id="failed-class" :label="t('failedJobs.columns.jobClass')">
        <Input v-bind="control" v-model="draft.job_class" autocomplete="off" class="min-h-11" />
      </FormField>
      <Button type="submit" variant="outline" class="min-h-11">
        {{ t('failedJobs.filters.apply') }}
      </Button>
    </form>

    <form
      v-if="target"
      ref="form"
      class="border-border flex flex-col gap-4 rounded-md border p-4"
      data-testid="retry-form"
      aria-labelledby="retry-form-title"
      novalidate
      @submit.prevent="submit"
    >
      <h3 id="retry-form-title" class="font-semibold break-all">
        {{ t('failedJobs.confirm', { job: target.job_class ?? target.uuid }) }}
      </h3>
      <FormField
        v-slot="{ control }"
        id="retry-reason"
        :label="t('tenantDetail.fields.reason')"
        :hint="t('tenantNew.reasonHint')"
        :errors="errors.reason"
      >
        <Textarea v-bind="control" v-model="reason" required />
      </FormField>
      <p v-if="formError" role="alert" class="text-destructive text-sm">{{ formError }}</p>
      <div class="flex flex-wrap gap-2">
        <Button type="submit" class="min-h-11" :aria-disabled="busy || undefined">
          {{ t('failedJobs.retry') }}
        </Button>
        <Button type="button" variant="outline" class="min-h-11" @click="cancel">
          {{ t('common.cancel') }}
        </Button>
      </div>
    </form>

    <DataTable
      ref="table"
      table-id="backoffice.failed-jobs"
      :caption="t('failedJobs.title')"
      :columns="columns"
      :filters="filters"
      mode="cursor"
      :fetcher="fetchJobs"
      :row-key="(job: FailedJob) => job.uuid"
      :empty-title="t('failedJobs.empty')"
    >
      <template #cell-exception="{ row }">
        <span class="block break-all">{{ row.exception_class }}</span>
        <span class="text-muted-foreground block break-all">{{ row.exception_message }}</span>
      </template>
      <template #cell-actions="{ row }">
        <Button
          v-if="can('job.reintentar')"
          type="button"
          variant="outline"
          class="min-h-11"
          :data-testid="`retry-${row.uuid}`"
          :aria-label="t('failedJobs.retryNamed', { job: row.job_class ?? row.uuid })"
          @click="open(row, $event)"
        >
          {{ t('failedJobs.retry') }}
        </Button>
      </template>
    </DataTable>
  </section>
</template>
