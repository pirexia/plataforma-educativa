<script setup lang="ts">
/** `api.md §1.7` (`RN-INF-10`, `-11`): autorización administrativa del ciclo. No depende del curso; el estado lo calcula el servidor. */
import { computed, onMounted, ref } from 'vue'
import { useT } from '@/i18n'
import ConfirmDialog from '@/components/ConfirmDialog.vue'
import { useConfirm } from '@/components/useConfirm'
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
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Textarea } from '@/components/ui/textarea'
import ErrorState from '@/layouts/components/ErrorState.vue'
import LoadingState from '@/layouts/components/LoadingState.vue'
import { resolveErrorState, type ShellErrorState } from '@/layouts/errorState'
import {
  createAuthorization,
  deleteAuthorization,
  listAuthorizations,
  updateAuthorization,
} from '../api'
import { formatCivilDate } from '../composables/civilDate'
import { useAction } from '../composables/useAction'
import type { CycleAuthorization } from '../types'
import ActionMessage from './ActionMessage.vue'

defineProps<{ canEdit: boolean }>()
const emit = defineEmits<{ changed: [] }>()

const t = useT()
const save = useAction()
const removal = useAction()
const confirm = useConfirm()

const rows = ref<CycleAuthorization[]>([])
const loading = ref(true)
const error = ref<ShellErrorState | null>(null)

async function load(): Promise<void> {
  try {
    rows.value = (await listAuthorizations()).data
    error.value = null
  } catch (err) {
    error.value = resolveErrorState(err) ?? { kind: 'unexpected' }
  } finally {
    loading.value = false
  }
}

onMounted(load)

const open = ref(false)
const editing = ref<CycleAuthorization | null>(null)
const form = ref({ reference: '', issuing_body: '', valid_from: '', valid_until: '', notes: '' })

function edit(row: CycleAuthorization | null): void {
  editing.value = row
  save.reset()
  form.value = {
    reference: row?.reference ?? '',
    issuing_body: row?.issuing_body ?? '',
    valid_from: row?.valid_from ?? '',
    valid_until: row?.valid_until ?? '',
    notes: row?.notes ?? '',
  }
  open.value = true
}

async function submit(): Promise<void> {
  const body = {
    ...form.value,
    valid_until: form.value.valid_until || null,
    notes: form.value.notes.trim() || null,
  }
  const current = editing.value
  const ok = await save.run(
    () => (current ? updateAuthorization(current.public_id, body) : createAuthorization(body)),
    t('inf.authorization.saved'),
  )

  if (ok) {
    open.value = false
    await load()
    emit('changed')
  }
}

async function remove(row: CycleAuthorization): Promise<void> {
  const confirmed = await confirm.ask({
    title: t('inf.authorization.deleteTitle', { reference: row.reference }),
    description: t('inf.authorization.deleteText'),
    confirmLabel: t('inf.authorization.delete', { reference: row.reference }),
    destructive: true,
  })

  if (!confirmed) return

  if (await removal.run(() => deleteAuthorization(row.public_id), t('inf.authorization.deleted'))) {
    await load()
    emit('changed')
  }
}

const message = computed(() => removal.message.value || (open.value ? '' : save.message.value))
const FIELDS = ['reference', 'issuing_body', 'valid_from', 'valid_until'] as const
const TYPES = { reference: 'text', issuing_body: 'text', valid_from: 'date', valid_until: 'date' }
</script>

<template>
  <section aria-labelledby="inf-authorization-title" class="flex flex-col gap-3">
    <h2 id="inf-authorization-title" class="text-base font-semibold">
      {{ t('inf.authorization.title') }}
    </h2>
    <LoadingState v-if="loading" />
    <ErrorState v-else-if="error" :state="error" @retry="load" />
    <template v-else>
      <p v-if="rows.length === 0" class="text-muted-foreground text-sm">
        {{ t('inf.authorization.empty') }}
      </p>
      <ul v-else class="flex flex-col gap-3">
        <li
          v-for="row in rows"
          :key="row.public_id"
          data-slot="inf-authorization"
          class="border-border flex flex-col gap-2 rounded-lg border p-3"
        >
          <h3 class="font-medium break-words">{{ row.reference }} · {{ row.issuing_body }}</h3>
          <p class="text-sm">
            {{ t('inf.authorization.from', { date: formatCivilDate(row.valid_from) }) }}
            <template v-if="row.valid_until">
              · {{ t('inf.authorization.until', { date: formatCivilDate(row.valid_until) }) }}
            </template>
          </p>
          <p v-if="row.notes" class="text-sm break-words whitespace-pre-line">{{ row.notes }}</p>
          <div class="flex flex-wrap items-center gap-2">
            <Badge :variant="row.state === 'caducada' ? 'destructive' : 'secondary'">
              {{ t(`inf.authorizationState.${row.state}`) }}
            </Badge>
            <template v-if="canEdit">
              <Button type="button" size="sm" variant="outline" @click="edit(row)">
                {{ t('inf.common.edit') }}<span class="sr-only">: {{ row.reference }}</span>
              </Button>
              <Button type="button" size="sm" variant="outline" @click="remove(row)">
                {{ t('inf.common.delete') }}<span class="sr-only">: {{ row.reference }}</span>
              </Button>
            </template>
          </div>
        </li>
      </ul>
      <div v-if="canEdit">
        <Button type="button" @click="edit(null)">{{ t('inf.authorization.add') }}</Button>
      </div>
    </template>
    <ActionMessage
      testid="inf-authorization-message"
      :message="message"
      :failed="removal.failed.value"
    />

    <Dialog v-model:open="open">
      <DialogContent :close-label="t('inf.common.close')">
        <DialogHeader>
          <DialogTitle>
            {{ editing ? t('inf.authorization.editTitle') : t('inf.authorization.add') }}
          </DialogTitle>
          <DialogDescription>{{ t('inf.authorization.description') }}</DialogDescription>
        </DialogHeader>
        <form class="flex max-h-[70vh] flex-col gap-3 overflow-y-auto" @submit.prevent="submit">
          <div v-for="field in FIELDS" :key="field" class="flex flex-col gap-1">
            <Label :for="`inf-authorization-${field}`">
              {{ t(`inf.authorization.fields.${field}`) }}
            </Label>
            <Input
              :id="`inf-authorization-${field}`"
              v-model="form[field]"
              :type="TYPES[field]"
              :aria-invalid="save.errors.value[field] ? 'true' : undefined"
            />
          </div>
          <div class="flex flex-col gap-1">
            <Label for="inf-authorization-notes">{{ t('inf.authorization.fields.notes') }}</Label>
            <Textarea id="inf-authorization-notes" v-model="form.notes" maxlength="2000" />
          </div>
          <ActionMessage
            testid="inf-authorization-form-message"
            :message="save.failed.value ? save.message.value : ''"
            :failed="save.failed.value"
            :errors="save.errors.value"
          />
          <DialogFooter>
            <Button type="button" variant="outline" @click="open = false">
              {{ t('inf.common.cancel') }}
            </Button>
            <Button type="submit" :disabled="save.busy.value">{{ t('inf.common.save') }}</Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
    <ConfirmDialog
      :open="confirm.open.value"
      :request="confirm.request.value"
      @confirm="confirm.confirm"
      @cancel="confirm.cancel"
    />
  </section>
</template>
