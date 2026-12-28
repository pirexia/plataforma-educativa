<script setup lang="ts">
/**
 * `/infantil/agenda/:id` (`funcional.md §10`, `§13.6.2` puntos 4, 7, 8 y 12, `REQ-INF-003`, `1.18-e1b`): parte de un alumno e
 * histórico. También al abrirlo por su dirección hay que pulsar «Consultar» (`CA-INF-135`); el histórico, con otro botón.
 */
import { computed, ref, shallowRef, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { CircleCheck, FilePen, TriangleAlert } from '@lucide/vue'
import { useAcademicYear, usePinAcademicYear } from '@/academic-year'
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
import { useT } from '@/i18n'
import EmptyState from '@/layouts/components/EmptyState.vue'
import LoadingState from '@/layouts/components/LoadingState.vue'
import {
  createEntry,
  deleteDailyLog,
  deleteEntry,
  getDailyHistory,
  getDailyLog,
  publishDailyLog,
  updateDailyLog,
  updateEntry,
} from '../api'
import ActionMessage from '../components/ActionMessage.vue'
import EntryForm from '../components/EntryForm.vue'
import MoodForm from '../components/MoodForm.vue'
import { formatCivilDate } from '../composables/civilDate'
import { emptyEntry, fieldsOf, inputOf, modelOf } from '../composables/entryModel'
import { entryText } from '../composables/entryText'
import { readErrorText } from '../composables/problem404'
import { useAction } from '../composables/useAction'
import { useAttempt } from '../composables/useAttempt'
import { useGroupOptions } from '../composables/useGroupOptions'
import { usePermissions } from '../composables/usePermissions'
import { useUnsaved } from '../composables/useUnsaved'
import type { DailyEntry, DailyLog, Mood } from '../types'

const t = useT()
const route = useRoute()
const router = useRouter()
const { can } = usePermissions()
const { canPick } = useGroupOptions()
const { writable, readOnly } = useAcademicYear()

const publicId = computed(() => String(route.params.id))
const log = shallowRef<DailyLog | null>(null)
const loading = ref(false)
const readError = ref('')
const history = shallowRef<DailyLog[] | null>(null)
const cursor = ref<string | null>(null)
const historyError = ref('')
const historyLoading = ref(false)
const mood = ref('')
const notes = ref('')
let sequence = 0

usePinAcademicYear(computed(() => log.value?.academic_year ?? null))

const canUpdate = computed(() => can('agenda_infantil.actualizar') && writable.value)
const canCreate = computed(() => can('agenda_infantil.crear') && writable.value)
const canPublish = computed(() => can('agenda_infantil.publicar') && writable.value)
const canDelete = computed(() => can('agenda_infantil.eliminar') && writable.value)

const save = useAction()
const publish = useAction()
const removal = useAction()
const entryAction = useAction()

// --- Anotación (alta y corrección) --------------------------------------------------------------

const open = ref(false)
const editing = ref<DailyEntry | null>(null)
const model = ref(emptyEntry())
const attempt = useAttempt()
let initial = ''

function openEntry(entry: DailyEntry | null): void {
  editing.value = entry
  model.value = entry ? modelOf(entry) : emptyEntry()
  initial = JSON.stringify(model.value)
  entryAction.reset()
  open.value = true
}

/** `CA-INF-139`: otro parte descarta lo anterior. */
watch(publicId, () => {
  sequence++
  log.value = null
  history.value = null
  cursor.value = null
  readError.value = ''
  historyError.value = ''
  loading.value = false
  historyLoading.value = false
  open.value = false
  save.reset()
  publish.reset()
  removal.reset()
  entryAction.reset()
})

function show(next: DailyLog): void {
  log.value = next
  mood.value = next.mood ?? ''
  notes.value = next.day_notes ?? ''
}

async function consult(): Promise<void> {
  const current = ++sequence

  loading.value = true
  readError.value = ''

  try {
    const next = await getDailyLog(publicId.value)

    if (current === sequence) show(next)
  } catch (err) {
    if (current === sequence) readError.value = readErrorText(err, t, 'inf.daily.logNotFound')
  } finally {
    if (current === sequence) loading.value = false
  }
}

async function loadHistory(): Promise<void> {
  const student = log.value?.student?.public_id

  if (!student || historyLoading.value) return

  const current = sequence

  historyLoading.value = true
  historyError.value = ''

  try {
    const page = await getDailyHistory({ student, cursor: cursor.value ?? undefined })

    if (current !== sequence) return

    history.value = [...(history.value ?? []), ...page.data]
    cursor.value = page.meta.next_cursor
  } catch (err) {
    if (current === sequence) historyError.value = readErrorText(err, t, 'inf.daily.logNotFound')
  } finally {
    if (current === sequence) historyLoading.value = false
  }
}

const moodDirty = computed(
  () =>
    log.value !== null &&
    (mood.value !== (log.value.mood ?? '') || notes.value !== (log.value.day_notes ?? '')),
)

const leaving = useUnsaved(
  () => moodDirty.value || (open.value && JSON.stringify(model.value) !== initial),
)
const confirm = useConfirm()

async function saveEntry(): Promise<void> {
  const current = log.value

  if (!current) return

  const at = sequence
  const entry = editing.value
  let next: DailyEntry | undefined

  const ok = await entryAction.run(async () => {
    if (entry) {
      next = await updateEntry(entry.public_id, fieldsOf(model.value))
    } else {
      const content = {
        ...inputOf(model.value),
        enrollment: current.enrollment!.public_id,
        date: current.log_date,
      }
      next = await createEntry({ ...content, client_ref: attempt.keyFor(content) })
    }
  }, t('inf.daily.saved'))

  if (!ok || !next || at !== sequence) return

  const saved = next

  log.value = {
    ...current,
    entries: entry
      ? current.entries.map((e) => (e.public_id === saved.public_id ? saved : e))
      : [...current.entries, saved],
  }
  attempt.reset()
  open.value = false
}

async function removeEntry(entry: DailyEntry): Promise<void> {
  const ok = await confirm.ask({
    title: t('inf.daily.deleteEntry.title'),
    description: entryText(entry, t),
    confirmLabel: t('inf.daily.deleteEntry.confirm'),
    destructive: true,
  })

  if (!ok) return

  const at = sequence

  if (
    (await removal.run(() => deleteEntry(entry.public_id), t('inf.daily.deleteEntry.done'))) &&
    at === sequence &&
    log.value
  ) {
    log.value = {
      ...log.value,
      entries: log.value.entries.filter((e) => e.public_id !== entry.public_id),
    }
  }
}

async function saveMood(): Promise<void> {
  const at = sequence
  let next: DailyLog | undefined

  if (
    (await save.run(async () => {
      next = await updateDailyLog(publicId.value, {
        mood: (mood.value || null) as Mood | null,
        day_notes: notes.value.trim() || null,
      })
    }, t('inf.daily.saved'))) &&
    next &&
    at === sequence
  ) {
    show(next)
  }
}

/** El parte que nombra el diálogo se fija antes de confirmar: si la ruta cambia entre tanto, no se actúa (#1159). */
async function publishLog(): Promise<void> {
  const id = publicId.value
  const at = sequence
  const ok = await confirm.ask({
    title: t('inf.daily.publish.oneTitle'),
    description: t('inf.daily.publish.text'),
    confirmLabel: t('inf.daily.publish.confirm'),
  })

  if (!ok || at !== sequence || id !== publicId.value) return

  let next: DailyLog | undefined

  if (
    (await publish.run(async () => {
      next = await publishDailyLog(id)
    }, t('inf.daily.publish.oneDone'))) &&
    next &&
    at === sequence
  ) {
    log.value = next
  }
}

async function removeLog(): Promise<void> {
  const id = publicId.value
  const at = sequence
  const ok = await confirm.ask({
    title: t('inf.daily.deleteLog.title', { name: log.value?.student?.display_name ?? '' }),
    description: t('inf.daily.deleteLog.text'),
    confirmLabel: t('inf.daily.deleteLog.confirm'),
    destructive: true,
  })

  if (!ok || at !== sequence || id !== publicId.value) return

  if (await removal.run(() => deleteDailyLog(id), t('inf.daily.deleteLog.done'))) {
    mood.value = log.value?.mood ?? ''
    notes.value = log.value?.day_notes ?? ''
    await router.push({ name: 'infant-daily' })
  }
}
</script>

<template>
  <div class="mx-auto flex max-w-3xl flex-col gap-6 px-4 py-6">
    <h1 class="text-lg font-semibold">{{ t('inf.daily.logTitle') }}</h1>

    <EmptyState
      v-if="!canPick"
      :icon="TriangleAlert"
      :title="t('inf.noGroupAccess.title')"
      :text="t('inf.noGroupAccess.text')"
    />
    <template v-else>
      <p
        v-if="log && readOnly"
        role="note"
        data-slot="inf-read-only"
        class="border-border bg-muted rounded-lg border px-3 py-2 text-sm"
      >
        {{ t('inf.readOnly') }}
      </p>
      <div v-if="!log">
        <Button type="button" :disabled="loading" @click="consult">
          {{ t('inf.daily.consultLog') }}
        </Button>
      </div>
      <LoadingState v-if="loading" />
      <p v-if="readError" role="alert" data-testid="inf-log-error" class="text-destructive text-sm">
        {{ readError }}
      </p>

      <template v-if="log">
        <header class="flex flex-col gap-1">
          <h2 class="text-base font-semibold break-words">{{ log.student?.display_name }}</h2>
          <p class="text-sm">
            {{ formatCivilDate(log.log_date) }}
            <template v-if="log.group">· {{ log.group.name }}</template>
          </p>
          <div>
            <Badge :variant="log.status === 'publicado' ? 'default' : 'secondary'">
              <component
                :is="log.status === 'publicado' ? CircleCheck : FilePen"
                aria-hidden="true"
              />
              {{ t(`inf.publication.${log.status}`) }}
            </Badge>
          </div>
        </header>
        <p
          v-if="log.status === 'publicado'"
          role="note"
          data-slot="inf-published-note"
          class="border-border bg-muted rounded-lg border px-3 py-2 text-sm"
        >
          {{ t('inf.daily.publishedNote') }}
        </p>

        <form v-if="canUpdate" class="flex flex-col gap-3" @submit.prevent="saveMood">
          <MoodForm
            v-model:mood="mood"
            v-model:notes="notes"
            prefix="inf-log"
            :errors="save.errors.value"
          />
          <div>
            <Button type="submit" :disabled="save.busy.value || !moodDirty">
              {{ t('inf.daily.saveMood') }}
            </Button>
          </div>
        </form>
        <dl v-else class="flex flex-col gap-1 text-sm">
          <dt class="font-medium">{{ t('inf.daily.fields.mood') }}</dt>
          <dd>{{ log.mood ? t(`inf.mood.${log.mood}`) : t('inf.mood.sin_indicar') }}</dd>
          <dt class="font-medium">{{ t('inf.daily.fields.day_notes') }}</dt>
          <dd class="break-words whitespace-pre-line">{{ log.day_notes || '—' }}</dd>
        </dl>
        <ActionMessage
          testid="inf-mood-message"
          :message="save.message.value"
          :failed="save.failed.value"
          :errors="save.errors.value"
        />

        <section aria-labelledby="inf-entries-title" class="flex flex-col gap-3">
          <h2 id="inf-entries-title" class="text-base font-semibold">
            {{ t('inf.daily.entries') }}
          </h2>
          <p v-if="log.entries.length === 0" class="text-muted-foreground text-sm">
            {{ t('inf.daily.noEntries') }}
          </p>
          <ul v-else class="flex flex-col gap-2">
            <li
              v-for="entry in log.entries"
              :key="entry.public_id"
              data-slot="inf-entry"
              class="border-border flex flex-col gap-2 rounded-lg border p-3"
            >
              <p class="text-sm break-words">
                <span class="font-medium">{{ t(`inf.kind.${entry.kind}`) }}:</span>
                {{ entryText(entry, t) }}
              </p>
              <div v-if="canUpdate" class="flex flex-wrap gap-2">
                <Button type="button" size="sm" variant="outline" @click="openEntry(entry)">
                  {{ t('inf.common.edit') }}<span class="sr-only">: {{ entryText(entry, t) }}</span>
                </Button>
                <Button type="button" size="sm" variant="outline" @click="removeEntry(entry)">
                  {{ t('inf.common.delete')
                  }}<span class="sr-only">: {{ entryText(entry, t) }}</span>
                </Button>
              </div>
            </li>
          </ul>
          <div v-if="canCreate && log.enrollment">
            <Button type="button" variant="outline" @click="openEntry(null)">
              {{ t('inf.daily.addEntry') }}
            </Button>
          </div>
          <ActionMessage
            testid="inf-entry-message"
            :message="open ? '' : entryAction.failed.value ? '' : entryAction.message.value"
            :failed="false"
          />
        </section>

        <div class="flex flex-wrap gap-2">
          <Button
            v-if="canPublish && log.status === 'borrador'"
            type="button"
            :disabled="publish.busy.value"
            @click="publishLog"
          >
            {{ t('inf.daily.publish.one') }}
          </Button>
          <Button v-if="canDelete" type="button" variant="destructive" @click="removeLog">
            {{ t('inf.daily.deleteLog.action') }}
          </Button>
        </div>
        <ActionMessage
          testid="inf-publish-message"
          :message="publish.message.value || removal.message.value"
          :failed="publish.failed.value || removal.failed.value"
        />

        <section aria-labelledby="inf-history-title" class="flex flex-col gap-3">
          <h2 id="inf-history-title" class="text-base font-semibold">
            {{ t('inf.daily.history.title') }}
          </h2>
          <div v-if="history === null">
            <Button type="button" variant="outline" :disabled="historyLoading" @click="loadHistory">
              {{ t('inf.daily.history.consult') }}
            </Button>
          </div>
          <p v-if="historyError" role="alert" class="text-destructive text-sm">
            {{ historyError }}
          </p>
          <template v-if="history !== null">
            <p v-if="history.length === 0" class="text-muted-foreground text-sm">
              {{ t('inf.daily.history.empty') }}
            </p>
            <ul v-else class="flex flex-col gap-2">
              <li
                v-for="item in history"
                :key="item.public_id"
                data-slot="inf-history-item"
                class="border-border flex flex-col gap-1 rounded-lg border p-3 text-sm"
              >
                <RouterLink
                  :to="{ name: 'infant-daily-log', params: { id: item.public_id } }"
                  class="font-medium underline underline-offset-4 min-h-6"
                >
                  {{ formatCivilDate(item.log_date) }} · {{ t(`inf.publication.${item.status}`) }}
                </RouterLink>
                <ul class="list-disc pl-5">
                  <li v-for="entry in item.entries" :key="entry.public_id" class="break-words">
                    {{ t(`inf.kind.${entry.kind}`) }}: {{ entryText(entry, t) }}
                  </li>
                </ul>
              </li>
            </ul>
            <div v-if="cursor">
              <Button
                type="button"
                variant="outline"
                :disabled="historyLoading"
                @click="loadHistory"
              >
                {{ t('inf.daily.history.more') }}
              </Button>
            </div>
          </template>
        </section>
      </template>
    </template>

    <Dialog :open="open" @update:open="open = $event">
      <DialogContent :close-label="t('inf.common.close')" class="max-h-[90vh] overflow-y-auto">
        <DialogHeader>
          <DialogTitle>
            {{ editing ? t('inf.daily.editEntry') : t('inf.daily.addEntry') }}
          </DialogTitle>
          <DialogDescription>
            {{
              log?.status === 'publicado' ? t('inf.daily.publishedNote') : t('inf.daily.entryText')
            }}
          </DialogDescription>
        </DialogHeader>
        <form class="flex flex-col gap-3" @submit.prevent="saveEntry">
          <EntryForm
            v-model="model"
            prefix="inf-edit"
            :fixed-kind="editing !== null"
            :errors="entryAction.errors.value"
          />
          <ActionMessage
            testid="inf-dialog-message"
            :message="entryAction.failed.value ? entryAction.message.value : ''"
            :failed="entryAction.failed.value"
            :errors="entryAction.errors.value"
          />
          <DialogFooter>
            <Button type="button" variant="outline" @click="open = false">
              {{ t('inf.common.cancel') }}
            </Button>
            <Button type="submit" :disabled="entryAction.busy.value">
              {{ t('inf.common.save') }}
            </Button>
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
    <ConfirmDialog
      :open="leaving.confirm.open.value"
      :request="leaving.confirm.request.value"
      @confirm="leaving.confirm.confirm"
      @cancel="leaving.confirm.cancel"
    />
  </div>
</template>
