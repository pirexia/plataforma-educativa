<script setup lang="ts">
/**
 * `api.md §1.5` (`RN-INF-07`, `-27`): excepciones de ratio (solo anexar). Conceder y anular solo con `ciclo_infantil.aprobar`. La
 * `Idempotency-Key` se conserva al reintentar el mismo grupo y justificación. Aviso de privacidad del punto 9 de `§13.2.2`.
 */
import { computed, ref } from 'vue'
import { useT } from '@/i18n'
import {
  DataTable,
  useDataTableFormatters,
  type DataTableColumn,
  type DataTableFetcher,
} from '@/data-table'
import { ulid } from '@/lib/ulid'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog'
import { Label } from '@/components/ui/label'
import { Textarea } from '@/components/ui/textarea'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import { cancelRatioException, grantRatioException, listRatioExceptions } from '../api'
import type { CycleState } from '../composables/useCycle'
import { useAction } from '../composables/useAction'
import type { RatioException } from '../types'
import ActionMessage from './ActionMessage.vue'

const props = defineProps<{ year: string; canApprove: boolean; cycle: CycleState }>()
const emit = defineEmits<{ changed: [] }>()

const t = useT()
const { formatDateTime } = useDataTableFormatters()
const grant = useAction()
const cancel = useAction()

const group = ref('')
const justification = ref('')
const table = ref<{ refresh: () => Promise<void> } | null>(null)
let attempt: { content: string; key: string } | null = null

const banded = computed(() => props.cycle.status.value.filter((r) => r.age_band !== null))

async function submit(): Promise<void> {
  const body = { group: group.value, justification: justification.value }
  const content = JSON.stringify(body)

  if (attempt?.content !== content) attempt = { content, key: ulid() }

  const key = attempt.key

  if (await grant.run(() => grantRatioException(body, key), t('inf.exceptions.granted'))) {
    attempt = null
    group.value = ''
    justification.value = ''
    emit('changed')
    await table.value?.refresh()
  }
}

const cancelling = ref<RatioException | null>(null)
const reason = ref('')

function openCancel(row: RatioException): void {
  cancelling.value = row
  reason.value = ''
  cancel.reset()
}

async function confirmCancel(): Promise<void> {
  const row = cancelling.value

  if (!row) return

  if (
    await cancel.run(
      () => cancelRatioException(row.public_id, reason.value),
      t('inf.exceptions.cancelled'),
    )
  ) {
    cancelling.value = null
    emit('changed')
    await table.value?.refresh()
  }
}

const columns = computed<DataTableColumn<RatioException>[]>(() => [
  {
    id: 'group',
    headerKey: 'inf.exceptions.columns.group',
    value: (r) => r.group?.name,
    rowHeader: true,
    hideable: false,
    card: 'title',
  },
  { id: 'state', headerKey: 'inf.exceptions.columns.state', card: 'subtitle' },
  { id: 'justification', headerKey: 'inf.exceptions.columns.justification', card: 'field' },
  {
    id: 'granted_by',
    headerKey: 'inf.exceptions.columns.grantedBy',
    value: (r) => r.granted_by?.display_name,
    card: 'field',
  },
  {
    id: 'granted_at',
    headerKey: 'inf.exceptions.columns.grantedAt',
    value: (r) => formatDateTime(r.granted_at),
    card: 'field',
  },
  ...(props.canApprove
    ? [
        {
          id: 'actions',
          headerKey: 'inf.exceptions.columns.actions',
          hideable: false,
          card: 'actions' as const,
        },
      ]
    : []),
])

const fetchRows: DataTableFetcher<RatioException> = (query) =>
  listRatioExceptions({ academic_year: props.year, page: query.page, per_page: query.per_page })
</script>

<template>
  <section aria-labelledby="inf-exceptions-title" class="flex flex-col gap-3">
    <h2 id="inf-exceptions-title" class="text-base font-semibold">
      {{ t('inf.exceptions.title') }}
    </h2>
    <form v-if="canApprove" class="flex flex-col gap-3" @submit.prevent="submit">
      <div class="flex flex-col gap-1">
        <Label for="inf-exception-group">{{ t('inf.exceptions.group') }}</Label>
        <Select v-model="group" :disabled="banded.length === 0">
          <SelectTrigger id="inf-exception-group" class="max-w-full">
            <SelectValue :placeholder="t('inf.exceptions.groupPlaceholder')" />
          </SelectTrigger>
          <SelectContent>
            <SelectItem v-for="r in banded" :key="r.group.public_id" :value="r.group.public_id">
              {{ r.group.name }}
            </SelectItem>
          </SelectContent>
        </Select>
      </div>
      <div class="flex flex-col gap-1">
        <Label for="inf-exception-justification">{{ t('inf.exceptions.justification') }}</Label>
        <Textarea
          id="inf-exception-justification"
          v-model="justification"
          maxlength="1000"
          :aria-invalid="grant.errors.value.justification ? 'true' : undefined"
          aria-describedby="inf-exception-warning"
        />
        <p id="inf-exception-warning" class="text-muted-foreground text-sm">
          {{ t('inf.exceptions.privacyWarning') }}
        </p>
      </div>
      <div>
        <Button type="submit" :disabled="grant.busy.value || group === ''">
          {{ t('inf.exceptions.grant') }}
        </Button>
      </div>
    </form>
    <ActionMessage
      testid="inf-exceptions-message"
      :message="grant.message.value || cancel.message.value"
      :failed="grant.failed.value"
      :errors="grant.errors.value"
    />
    <DataTable
      ref="table"
      table-id="inf.ratio_exceptions"
      :caption="t('inf.exceptions.caption')"
      :columns="columns"
      mode="page"
      :fetcher="fetchRows"
      :empty-title="t('inf.exceptions.empty')"
      :card-heading-level="3"
      hide-single-page-footer
    >
      <template #cell-state="{ row }">
        <Badge variant="secondary">{{ t(`inf.exceptionState.${row.state}`) }}</Badge>
      </template>
      <template #cell-justification="{ row }">
        <span class="break-words whitespace-pre-line">{{ row.justification }}</span>
      </template>
      <template #cell-actions="{ row }">
        <Button
          v-if="row.state === 'vigente'"
          type="button"
          size="sm"
          variant="outline"
          @click="openCancel(row)"
        >
          {{ t('inf.exceptions.cancel') }}<span class="sr-only">: {{ row.group?.name }}</span>
        </Button>
      </template>
    </DataTable>

    <Dialog :open="cancelling !== null" @update:open="cancelling = null">
      <DialogContent :close-label="t('inf.common.close')">
        <DialogHeader>
          <DialogTitle>
            {{ t('inf.exceptions.cancelTitle', { name: cancelling?.group?.name ?? '' }) }}
          </DialogTitle>
          <DialogDescription>{{ t('inf.exceptions.cancelText') }}</DialogDescription>
        </DialogHeader>
        <form class="flex flex-col gap-3" @submit.prevent="confirmCancel">
          <div class="flex flex-col gap-1">
            <Label for="inf-cancel-reason">{{ t('inf.exceptions.reason') }}</Label>
            <Textarea
              id="inf-cancel-reason"
              v-model="reason"
              maxlength="1000"
              aria-describedby="inf-cancel-warning"
            />
            <p id="inf-cancel-warning" class="text-muted-foreground text-sm">
              {{ t('inf.exceptions.privacyWarning') }}
            </p>
          </div>
          <ActionMessage
            testid="inf-cancel-message"
            :message="cancel.failed.value ? cancel.message.value : ''"
            :failed="cancel.failed.value"
            :errors="cancel.errors.value"
          />
          <DialogFooter>
            <Button type="button" variant="outline" @click="cancelling = null">
              {{ t('inf.common.cancel') }}
            </Button>
            <Button type="submit" :disabled="cancel.busy.value">
              {{ t('inf.exceptions.confirmCancel') }}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  </section>
</template>
