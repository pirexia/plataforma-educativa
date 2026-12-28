<script setup lang="ts">
/**
 * `/infantil/agenda` (`funcional.md §10`, `§13.6.2` puntos 3 a 8, `REQ-INF-003`, `1.18-e1b`): día del grupo. Nada se pide al
 * montar ni al cambiar de grupo o fecha: la lectura del día es auditada y sale de un botón (`CA-INF-135`). Tras escribir se pinta
 * la respuesta; el masivo y la publicación del grupo releen el día una vez.
 */
import { computed, ref, shallowRef, watch } from 'vue'
import { TriangleAlert, CircleCheck, FilePen } from '@lucide/vue'
import { useAcademicYear } from '@/academic-year'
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
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import { useT } from '@/i18n'
import EmptyState from '@/layouts/components/EmptyState.vue'
import ErrorState from '@/layouts/components/ErrorState.vue'
import LoadingState from '@/layouts/components/LoadingState.vue'
import { createDailyLog, createEntry, getDailyDay, publishDailyGroup } from '../api'
import ActionMessage from '../components/ActionMessage.vue'
import BulkPanel from '../components/BulkPanel.vue'
import DailyLogGrid from '../components/DailyLogGrid.vue'
import EntryForm from '../components/EntryForm.vue'
import MoodForm from '../components/MoodForm.vue'
import { emptyEntry, inputOf } from '../composables/entryModel'
import { entryText } from '../composables/entryText'
import { readErrorText } from '../composables/problem404'
import { today } from '../composables/today'
import { useAction } from '../composables/useAction'
import { useAttempt } from '../composables/useAttempt'
import { useGroupOptions } from '../composables/useGroupOptions'
import { usePermissions } from '../composables/usePermissions'
import { useUnsaved } from '../composables/useUnsaved'
import { ENTRY_KINDS, type DayRow, type EntryKind, type Mood } from '../types'

const t = useT()
const { can } = usePermissions()
const { selectedId, noActive, writable, readOnly } = useAcademicYear()
const options = useGroupOptions()

const group = ref('')
const date = ref(today())
const rows = shallowRef<DayRow[] | null>(null)
const loading = ref(false)
const readError = ref('')
let sequence = 0

const canCreate = computed(() => can('agenda_infantil.crear') && writable.value)
const canPublish = computed(() => can('agenda_infantil.publicar') && writable.value)

const target = ref<DayRow | null>(null)
const entryOpen = ref(false)
const model = ref(emptyEntry())
const entryAction = useAction()
const entryAttempt = useAttempt()
let entryInitial = ''

const moodOpen = ref(false)
const mood = ref('')
const notes = ref('')
const moodAction = useAction()

const publish = useAction()
const bulkDirty = ref(false)

/** `CA-INF-139`: nada del grupo o fecha anterior queda, aunque su respuesta llegue tarde. */
function clear(): void {
  sequence++
  rows.value = null
  bulkDirty.value = false
  loading.value = false
  readError.value = ''
  publish.reset()
  entryAction.reset()
  moodAction.reset()
  entryOpen.value = false
  moodOpen.value = false
}

watch(
  selectedId,
  (year) => {
    group.value = ''
    clear()
    if (year) void options.load(year)
  },
  { immediate: true },
)
watch([group, date], clear)

async function consult(): Promise<void> {
  if (!group.value || !date.value) return

  const current = ++sequence

  loading.value = true
  readError.value = ''
  rows.value = null
  bulkDirty.value = false

  try {
    const next = (await getDailyDay(group.value, date.value)).data

    if (current === sequence) rows.value = next
  } catch (err) {
    if (current === sequence) readError.value = readErrorText(err, t, 'inf.daily.notFound')
  } finally {
    if (current === sequence) loading.value = false
  }
}

/** Una sola relectura tras el masivo o la publicación del grupo, sin vaciar la pantalla. */
async function reread(): Promise<void> {
  const current = sequence

  try {
    const next = (await getDailyDay(group.value, date.value)).data

    if (current === sequence) rows.value = next
  } catch (err) {
    if (current === sequence) {
      rows.value = null
      bulkDirty.value = false
      readError.value = readErrorText(err, t, 'inf.daily.notFound')
    }
  }
}

const gridRows = computed(() =>
  (rows.value ?? []).map((r) => ({ id: r.enrollment.public_id, name: r.student.display_name })),
)
const columns = computed(() => [
  ...ENTRY_KINDS.map((kind) => ({ id: kind, label: t(`inf.kind.${kind}`) })),
  { id: 'log', label: t('inf.daily.columns.log') },
])
const rowOf = (id: string): DayRow => rows.value!.find((r) => r.enrollment.public_id === id)!
const entriesOf = (id: string, kind: string) =>
  rowOf(id).daily_log?.entries.filter((e) => e.kind === kind) ?? []

// --- Anotar a un alumno ------------------------------------------------------------------------

function openEntry(row: DayRow, kind: EntryKind): void {
  target.value = row
  model.value = emptyEntry(kind)
  entryInitial = JSON.stringify(model.value)
  entryAction.reset()
  entryOpen.value = true
}

function patchRow(enrollment: string, change: (row: DayRow) => DayRow): void {
  rows.value = (rows.value ?? []).map((r) =>
    r.enrollment.public_id === enrollment ? change(r) : r,
  )
}

async function saveEntry(): Promise<void> {
  const row = target.value

  if (!row) return

  const content = {
    ...inputOf(model.value),
    enrollment: row.enrollment.public_id,
    date: date.value,
  }
  const current = sequence
  const ref_ = entryAttempt.keyFor(content)
  let created: Awaited<ReturnType<typeof createEntry>> | undefined

  const ok = await entryAction.run(async () => {
    created = await createEntry({ ...content, client_ref: ref_ })
  }, t('inf.daily.saved'))

  if (!ok || !created || current !== sequence) return

  const { daily_log: log, ...entry } = created

  patchRow(row.enrollment.public_id, (r) => ({
    ...r,
    daily_log: {
      ...(r.daily_log ?? {
        academic_year: selectedId.value,
        log_date: date.value,
        group: null,
        enrollment: r.enrollment,
        student: r.student,
        mood: null,
        day_notes: null,
        published_at: null,
        entries: [],
      }),
      public_id: log.public_id,
      status: log.status,
      entries: [...(r.daily_log?.entries ?? []), entry],
    },
  }))
  entryAttempt.reset()
  entryOpen.value = false
}

// --- Ánimo de un alumno sin parte --------------------------------------------------------------

function openMood(row: DayRow): void {
  target.value = row
  mood.value = ''
  notes.value = ''
  moodAction.reset()
  moodOpen.value = true
}

async function saveMood(): Promise<void> {
  const row = target.value

  if (!row) return

  const current = sequence

  await moodAction.run(async () => {
    const log = await createDailyLog({
      enrollment: row.enrollment.public_id,
      date: date.value,
      mood: (mood.value || null) as Mood | null,
      day_notes: notes.value.trim() || null,
    })

    if (current !== sequence) return

    patchRow(row.enrollment.public_id, (r) => ({ ...r, daily_log: log }))
    moodOpen.value = false
  }, t('inf.daily.saved'))
}

// --- Publicar ----------------------------------------------------------------------------------

const { confirm: leaveConfirm } = useUnsaved(
  () =>
    bulkDirty.value ||
    (entryOpen.value && JSON.stringify(model.value) !== entryInitial) ||
    (moodOpen.value && (mood.value !== '' || notes.value !== '')),
)
const publishConfirm = useConfirm()

const hasPublished = computed(() =>
  (rows.value ?? []).some((r) => r.daily_log?.status === 'publicado'),
)
const drafts = computed(
  () => (rows.value ?? []).filter((r) => r.daily_log?.status === 'borrador').length,
)

async function publishGroup(): Promise<void> {
  const ok = await publishConfirm.ask({
    title: t('inf.daily.publish.title'),
    description: t('inf.daily.publish.text'),
    confirmLabel: t('inf.daily.publish.confirm'),
  })

  if (!ok) return

  let published = 0

  if (
    await publish.run(async () => {
      published = (await publishDailyGroup(group.value, date.value)).published
      await reread()
    }, '')
  ) {
    publish.message.value = t('inf.daily.publish.done', { count: published })
  }
}
</script>

<template>
  <div class="mx-auto flex max-w-6xl flex-col gap-6 px-4 py-6">
    <h1 class="text-lg font-semibold">{{ t('inf.daily.title') }}</h1>

    <p
      v-if="readOnly"
      role="note"
      data-slot="inf-read-only"
      class="border-border bg-muted rounded-lg border px-3 py-2 text-sm"
    >
      {{ t('inf.readOnly') }}
    </p>

    <EmptyState
      v-if="!options.canPick.value"
      :icon="TriangleAlert"
      :title="t('inf.noGroupAccess.title')"
      :text="t('inf.noGroupAccess.text')"
    />
    <EmptyState v-else-if="noActive" :icon="TriangleAlert" :title="t('inf.noYear')" text="" />
    <template v-else>
      <LoadingState v-if="!selectedId || options.loading.value" />
      <ErrorState
        v-else-if="options.error.value"
        :state="options.error.value"
        @retry="selectedId && options.load(selectedId)"
      />
      <form v-else class="flex flex-wrap items-end gap-3" @submit.prevent="consult">
        <div class="flex flex-col gap-1">
          <Label for="inf-day-group">{{ t('inf.daily.group') }}</Label>
          <Select v-model="group">
            <SelectTrigger id="inf-day-group" class="min-w-40">
              <SelectValue :placeholder="t('inf.daily.groupPlaceholder')" />
            </SelectTrigger>
            <SelectContent>
              <SelectItem v-for="g in options.groups.value" :key="g.public_id" :value="g.public_id">
                {{ g.name }}
              </SelectItem>
            </SelectContent>
          </Select>
        </div>
        <div class="flex flex-col gap-1">
          <Label for="inf-day-date">{{ t('inf.daily.date') }}</Label>
          <Input id="inf-day-date" v-model="date" type="date" :max="today()" />
        </div>
        <Button type="submit" :disabled="!group || !date || loading">
          {{ t('inf.daily.consult') }}
        </Button>
      </form>

      <LoadingState v-if="loading" />
      <p v-if="readError" role="alert" data-testid="inf-day-error" class="text-destructive text-sm">
        {{ readError }}
      </p>

      <template v-if="rows !== null">
        <p v-if="rows.length === 0" class="text-muted-foreground text-sm">
          {{ t('inf.daily.empty') }}
        </p>
        <template v-else>
          <BulkPanel
            v-if="canCreate"
            :key="`${group}-${date}`"
            :group="group"
            :date="date"
            :rows="rows"
            @done="reread"
            @dirty="(v) => (bulkDirty = v)"
          />
          <p
            v-if="hasPublished"
            role="note"
            data-slot="inf-published-note"
            class="border-border bg-muted rounded-lg border px-3 py-2 text-sm"
          >
            {{ t('inf.daily.publishedNote') }}
          </p>
          <DailyLogGrid
            :caption="t('inf.daily.caption', { date })"
            :row-label="t('inf.daily.columns.student')"
            :columns="columns"
            :rows="gridRows"
          >
            <template #header="{ row }">
              <span class="block break-words">{{ row.name }}</span>
              <Badge
                v-if="rowOf(row.id).daily_log"
                :variant="rowOf(row.id).daily_log!.status === 'publicado' ? 'default' : 'secondary'"
              >
                <component
                  :is="rowOf(row.id).daily_log!.status === 'publicado' ? CircleCheck : FilePen"
                  aria-hidden="true"
                />
                {{ t(`inf.publication.${rowOf(row.id).daily_log!.status}`) }}
              </Badge>
            </template>
            <template #cell="{ row, column }">
              <template v-if="column.id !== 'log'">
                <ul class="flex flex-col gap-1 text-sm">
                  <li
                    v-for="entry in entriesOf(row.id, column.id)"
                    :key="entry.public_id"
                    class="break-words"
                  >
                    {{ entryText(entry, t) }}
                  </li>
                </ul>
                <Button
                  v-if="canCreate"
                  type="button"
                  size="sm"
                  variant="outline"
                  class="mt-1"
                  @click="openEntry(rowOf(row.id), column.id as EntryKind)"
                >
                  {{ t('inf.daily.add')
                  }}<span class="sr-only">: {{ column.label }}, {{ row.name }}</span>
                </Button>
              </template>
              <template v-else-if="rowOf(row.id).daily_log">
                <p v-if="rowOf(row.id).daily_log!.mood" class="text-sm">
                  {{ t(`inf.mood.${rowOf(row.id).daily_log!.mood}`) }}
                </p>
                <Button as-child size="sm" variant="outline">
                  <RouterLink
                    :to="{
                      name: 'infant-daily-log',
                      params: { id: rowOf(row.id).daily_log!.public_id },
                    }"
                  >
                    {{ t('inf.daily.open') }}<span class="sr-only">: {{ row.name }}</span>
                  </RouterLink>
                </Button>
              </template>
              <Button
                v-else-if="canCreate"
                type="button"
                size="sm"
                variant="outline"
                @click="openMood(rowOf(row.id))"
              >
                {{ t('inf.daily.addMood') }}<span class="sr-only">: {{ row.name }}</span>
              </Button>
            </template>
          </DailyLogGrid>
          <div v-if="canPublish" class="flex flex-wrap items-center gap-3">
            <Button
              type="button"
              :disabled="publish.busy.value || drafts === 0"
              @click="publishGroup"
            >
              {{ t('inf.daily.publish.group') }}
            </Button>
          </div>
          <ActionMessage
            testid="inf-saved-message"
            :message="
              entryOpen || moodOpen
                ? ''
                : entryAction.failed.value || moodAction.failed.value
                  ? ''
                  : entryAction.message.value || moodAction.message.value
            "
            :failed="false"
          />
          <ActionMessage
            testid="inf-publish-message"
            :message="publish.message.value"
            :failed="publish.failed.value"
            :errors="publish.errors.value"
          />
        </template>
      </template>
    </template>

    <Dialog :open="entryOpen" @update:open="entryOpen = $event">
      <DialogContent :close-label="t('inf.common.close')" class="max-h-[90vh] overflow-y-auto">
        <DialogHeader>
          <DialogTitle>
            {{ t('inf.daily.entryTitle', { name: target?.student.display_name ?? '' }) }}
          </DialogTitle>
          <DialogDescription>
            {{
              target?.daily_log?.status === 'publicado'
                ? t('inf.daily.publishedNote')
                : t('inf.daily.entryText')
            }}
          </DialogDescription>
        </DialogHeader>
        <form class="flex flex-col gap-3" @submit.prevent="saveEntry">
          <EntryForm v-model="model" prefix="inf-entry" :errors="entryAction.errors.value" />
          <ActionMessage
            testid="inf-entry-message"
            :message="entryAction.failed.value ? entryAction.message.value : ''"
            :failed="entryAction.failed.value"
            :errors="entryAction.errors.value"
          />
          <DialogFooter>
            <Button type="button" variant="outline" @click="entryOpen = false">
              {{ t('inf.common.cancel') }}
            </Button>
            <Button type="submit" :disabled="entryAction.busy.value">
              {{ t('inf.common.save') }}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>

    <Dialog :open="moodOpen" @update:open="moodOpen = $event">
      <DialogContent :close-label="t('inf.common.close')" class="max-h-[90vh] overflow-y-auto">
        <DialogHeader>
          <DialogTitle>
            {{ t('inf.daily.moodTitle', { name: target?.student.display_name ?? '' }) }}
          </DialogTitle>
          <DialogDescription>{{ t('inf.daily.entryText') }}</DialogDescription>
        </DialogHeader>
        <form class="flex flex-col gap-3" @submit.prevent="saveMood">
          <MoodForm
            v-model:mood="mood"
            v-model:notes="notes"
            prefix="inf-mood"
            :errors="moodAction.errors.value"
          />
          <ActionMessage
            testid="inf-mood-message"
            :message="moodAction.failed.value ? moodAction.message.value : ''"
            :failed="moodAction.failed.value"
            :errors="moodAction.errors.value"
          />
          <DialogFooter>
            <Button type="button" variant="outline" @click="moodOpen = false">
              {{ t('inf.common.cancel') }}
            </Button>
            <Button type="submit" :disabled="moodAction.busy.value">
              {{ t('inf.common.save') }}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>

    <ConfirmDialog
      :open="publishConfirm.open.value"
      :request="publishConfirm.request.value"
      @confirm="publishConfirm.confirm"
      @cancel="publishConfirm.cancel"
    />
    <ConfirmDialog
      :open="leaveConfirm.open.value"
      :request="leaveConfirm.request.value"
      @confirm="leaveConfirm.confirm"
      @cancel="leaveConfirm.cancel"
    />
  </div>
</template>
