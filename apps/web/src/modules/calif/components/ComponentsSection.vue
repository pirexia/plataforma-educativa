<script setup lang="ts">
/**
 * `interfaz-1.16-d.md §6.5` (`CA-CALIF-095`): elementos ponderados de una clase y sus notas. Se piden solo al desplegar
 * (`IU-2`). La definición se envía siempre **completa**; las notas, solo las cambiadas (vaciar = `value: null`). La
 * propuesta la calcula **solo el servidor** (`calculated_value`): tras guardar se pasa a la rejilla principal.
 */
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { ChevronDown, ChevronRight, Plus, Trash2 } from '@lucide/vue'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import type { ConfirmRequest } from '@/components/useConfirm'
import { useT } from '@/i18n'
import { useI18n } from 'vue-i18n'
import LoadingState from '@/layouts/components/LoadingState.vue'
import { getComponents, putComponentGrades, putComponents } from '../api'
import { canonical, localized, sameValue, valueProblem } from '../composables/gradeValues'
import { actionErrorText, conflictCode, fieldErrors, problemStatus } from '../composables/problem'
import type { ComponentRow, ComponentsView, GradingScaleInfo, PublicId } from '../types'
import GradingGrid, { type GradingColumn } from './GradingGrid.vue'

const props = defineProps<{
  evaluation: PublicId
  subject: PublicId
  scale: GradingScaleInfo
  editable: boolean
  confirm: (request: ConfirmRequest) => Promise<boolean>
}>()

const emit = defineEmits<{
  dirty: [count: number]
  proposals: [rows: { enrollment: PublicId; calculated_value: string | null }[]]
  closed: []
}>()

interface Draft {
  key: number
  public_id?: PublicId
  name: string
  weight: string
}

const MAX_BATCH = 1000

const t = useT()
const { locale } = useI18n()
const expanded = ref(false)
const loading = ref(false)
const busy = ref(false)
const data = ref<ComponentsView | null>(null)
const definition = ref<Draft[]>([])
const notes = ref<Record<string, string>>({})
const definitionErrors = ref<Record<string, string[]>>({})
const noteErrors = ref<Record<string, string[]>>({})
const error = ref('')
const message = ref('')
const active = ref('')
let sequence = 0

const key = (enrollment: string, component: string): string => `${enrollment}:${component}`

function savedValue(row: ComponentRow, component: string): string | null {
  return row.grades.find((grade) => grade.component === component)?.value ?? null
}

function toDrafts(view: ComponentsView): Draft[] {
  return view.components.map((component) => ({
    key: ++sequence,
    public_id: component.public_id,
    name: component.name,
    weight: String(component.weight),
  }))
}

const shape = (rows: Draft[]): string =>
  JSON.stringify(rows.map((row) => [row.public_id ?? null, row.name, row.weight.trim()]))

const definitionDirty = computed(
  () => data.value !== null && shape(definition.value) !== shape(toShape(data.value)),
)

function toShape(view: ComponentsView): Draft[] {
  return view.components.map((component) => ({
    key: 0,
    public_id: component.public_id,
    name: component.name,
    weight: String(component.weight),
  }))
}

const dirtyNotes = computed(() => {
  const rows = data.value?.rows ?? []
  const components = data.value?.components ?? []

  return rows
    .filter((row) => row.enrollment_active)
    .flatMap((row) =>
      components
        .filter((component) => {
          const draft = notes.value[key(row.enrollment, component.public_id)]

          return draft !== undefined && !sameValue(draft, savedValue(row, component.public_id))
        })
        .map((component) => ({ row, component })),
    )
})

const dirtyCount = computed(() => dirtyNotes.value.length + (definitionDirty.value ? 1 : 0))

watch(dirtyCount, (count) => emit('dirty', count), { immediate: true })
onBeforeUnmount(() => emit('dirty', 0))

const total = computed(() =>
  definition.value.reduce((sum, row) => sum + (Number(row.weight) || 0), 0),
)

const columns = computed<GradingColumn[]>(() =>
  (data.value?.components ?? []).map((component) => ({
    id: component.public_id,
    label: t('calif.grading.components.column', {
      name: component.name,
      weight: component.weight,
    }),
  })),
)

const gridRows = computed(() =>
  (data.value?.rows ?? []).map((row) => ({ id: row.enrollment, name: row.student })),
)

const rowOf = (enrollment: string): ComponentRow =>
  data.value!.rows.find((row) => row.enrollment === enrollment)!

const draftOf = (enrollment: string, component: string): string =>
  notes.value[key(enrollment, component)] ??
  localized(savedValue(rowOf(enrollment), component), locale.value)

async function load(): Promise<void> {
  loading.value = true
  error.value = ''

  try {
    const view = await getComponents(props.evaluation, props.subject)

    data.value = view
    definition.value = toDrafts(view)

    if (!view.components.some((component) => component.public_id === active.value)) {
      active.value = view.components[0]?.public_id ?? ''
    }
  } catch (err) {
    error.value = actionErrorText(err, t)
  } finally {
    loading.value = false
  }
}

async function toggle(): Promise<void> {
  expanded.value = !expanded.value

  if (expanded.value && data.value === null && !loading.value) await load()
}

function add(): void {
  definition.value.push({ key: ++sequence, name: '', weight: '' })
}

async function remove(row: Draft): Promise<void> {
  const count = row.public_id
    ? (data.value?.rows ?? []).filter((entry) => savedValue(entry, row.public_id!) !== null).length
    : 0

  if (count > 0) {
    const confirmed = await props.confirm({
      title: t('calif.grading.components.removeTitle', { name: row.name }),
      description: t('calif.grading.components.removeDescription', { count }),
      confirmLabel: t('calif.grading.components.removeConfirm', { name: row.name }),
      destructive: true,
    })

    if (!confirmed) return
  }

  definition.value = definition.value.filter((entry) => entry.key !== row.key)
}

function fail(err: unknown): void {
  if (conflictCode(err) === 'calif.conflict.evaluation_closed') emit('closed')

  error.value = actionErrorText(err, t)
}

function publishProposals(rows: ComponentRow[]): void {
  emit(
    'proposals',
    rows.map((row) => ({ enrollment: row.enrollment, calculated_value: row.calculated_value })),
  )
}

async function saveDefinition(): Promise<void> {
  busy.value = true
  error.value = ''
  message.value = ''
  definitionErrors.value = {}

  try {
    await putComponents(
      props.evaluation,
      props.subject,
      definition.value.map((row) => ({
        ...(row.public_id ? { public_id: row.public_id } : {}),
        name: row.name,
        weight: Number(row.weight),
      })),
    )
  } catch (err) {
    if (problemStatus(err) === 422) definitionErrors.value = fieldErrors(err)
    else fail(err)

    busy.value = false

    return
  }

  message.value = t('calif.grading.components.saved')
  await load()
  publishProposals(data.value?.rows ?? [])
  busy.value = false
}

async function saveNotes(): Promise<void> {
  const sent = dirtyNotes.value.map(({ row, component }) => ({
    component: component.public_id,
    enrollment: row.enrollment,
    value: canonical(draftOf(row.enrollment, component.public_id)),
  }))
  const deletions = sent.filter((note) => !note.value).length

  if (deletions > 0) {
    const confirmed = await props.confirm({
      title: t('calif.grading.components.deleteTitle'),
      description: t('calif.grading.components.deleteDescription', { count: deletions }),
      confirmLabel: t('calif.grading.delete.confirm'),
      destructive: true,
    })

    if (!confirmed) return
  }

  busy.value = true
  error.value = ''
  message.value = ''
  noteErrors.value = {}

  for (let start = 0; start < sent.length; start += MAX_BATCH) {
    const batch = sent.slice(start, start + MAX_BATCH)

    try {
      const result = await putComponentGrades(props.evaluation, props.subject, batch)

      for (const saved of result.rows) {
        const row = rowOf(saved.enrollment)

        for (const grade of saved.grades) {
          const cell = key(saved.enrollment, grade.component)
          const draft = notes.value[cell]
          const written = batch.find(
            (note) => note.enrollment === saved.enrollment && note.component === grade.component,
          )

          // Lo tecleado mientras el envío estaba en vuelo se conserva (#1058).
          if (
            draft !== undefined &&
            (written
              ? canonical(draft) === written.value
              : sameValue(draft, savedValue(row, grade.component)))
          ) {
            delete notes.value[cell]
          }

          row.grades = [...row.grades.filter((entry) => entry.component !== grade.component), grade]
        }

        row.calculated_value = saved.calculated_value
      }

      publishProposals(result.rows)
      message.value = t('calif.grading.components.notesSaved')
    } catch (err) {
      if (problemStatus(err) === 422) {
        const mapped: Record<string, string[]> = {}

        for (const [field, messages] of Object.entries(fieldErrors(err))) {
          const match = /^grades\.(\d+)\./.exec(field)
          const item = match ? batch[Number(match[1])] : undefined

          if (item) mapped[key(item.enrollment, item.component)] = messages
          else error.value = messages.join(' ')
        }

        noteErrors.value = mapped
      } else {
        fail(err)
      }

      break
    }
  }

  busy.value = false
}

const isDirtyNote = (enrollment: string, component: string): boolean =>
  dirtyNotes.value.some(
    (note) => note.row.enrollment === enrollment && note.component.public_id === component,
  )

function restore(row: string, column: string): void {
  delete notes.value[key(row, column)]
}

/** Descarta lo escrito (tras confirmar la salida). */
function discard(): void {
  notes.value = {}
  definition.value = data.value ? toDrafts(data.value) : []
  definitionErrors.value = {}
  noteErrors.value = {}
}

defineExpose({ discard })

const inputClass = 'w-24 [@media(any-pointer:coarse)]:min-h-11'
</script>

<template>
  <section data-slot="calif-components" class="border-border flex flex-col gap-3 border-t pt-3">
    <h2 class="text-base font-semibold">
      <Button
        type="button"
        variant="ghost"
        class="[@media(any-pointer:coarse)]:min-h-11"
        :aria-expanded="expanded"
        @click="toggle"
      >
        <ChevronDown v-if="expanded" class="size-4" aria-hidden="true" />
        <ChevronRight v-else class="size-4" aria-hidden="true" />
        {{ t('calif.grading.components.title') }}
      </Button>
    </h2>

    <template v-if="expanded">
      <LoadingState v-if="loading && !data" />
      <p v-if="error" role="alert" class="text-destructive text-sm">{{ error }}</p>
      <p role="status" data-testid="calif-components-message" class="text-sm">{{ message }}</p>

      <template v-if="data">
        <p class="text-muted-foreground text-sm">
          {{ t('calif.grading.components.proposalHint') }}
        </p>

        <ul class="flex flex-col gap-2">
          <li
            v-for="(row, index) in definition"
            :key="row.key"
            class="flex flex-wrap items-start gap-2"
          >
            <div class="flex min-w-0 flex-col gap-1">
              <Label :for="`calif-component-name-${row.key}`">
                {{ t('calif.grading.components.name', { position: index + 1 }) }}
              </Label>
              <Input
                :id="`calif-component-name-${row.key}`"
                v-model="row.name"
                maxlength="120"
                class="[@media(any-pointer:coarse)]:min-h-11"
                :readonly="!editable"
                :aria-invalid="definitionErrors[`components.${index}.name`] ? 'true' : undefined"
                :aria-describedby="
                  definitionErrors[`components.${index}.name`]
                    ? `calif-component-name-error-${row.key}`
                    : undefined
                "
              />
              <p
                v-if="definitionErrors[`components.${index}.name`]"
                :id="`calif-component-name-error-${row.key}`"
                class="text-destructive text-xs"
              >
                {{ definitionErrors[`components.${index}.name`]!.join(' ') }}
              </p>
            </div>
            <div class="flex flex-col gap-1">
              <Label :for="`calif-component-weight-${row.key}`">
                {{ t('calif.grading.components.weight', { position: index + 1 }) }}
              </Label>
              <Input
                :id="`calif-component-weight-${row.key}`"
                v-model="row.weight"
                inputmode="numeric"
                :class="inputClass"
                :readonly="!editable"
                :aria-invalid="definitionErrors[`components.${index}.weight`] ? 'true' : undefined"
                :aria-describedby="
                  definitionErrors[`components.${index}.weight`]
                    ? `calif-component-weight-error-${row.key}`
                    : undefined
                "
              />
              <p
                v-if="definitionErrors[`components.${index}.weight`]"
                :id="`calif-component-weight-error-${row.key}`"
                class="text-destructive text-xs"
              >
                {{ definitionErrors[`components.${index}.weight`]!.join(' ') }}
              </p>
            </div>
            <Button
              v-if="editable"
              type="button"
              variant="ghost"
              class="self-end [@media(any-pointer:coarse)]:min-h-11"
              :aria-label="t('calif.grading.components.removeFor', { position: index + 1 })"
              @click="remove(row)"
            >
              <Trash2 class="size-4" aria-hidden="true" />
            </Button>
          </li>
        </ul>
        <p data-testid="calif-components-total" aria-live="polite" class="text-sm font-medium">
          {{ t('calif.grading.components.total', { total }) }}
        </p>
        <p v-if="definitionErrors.components" role="alert" class="text-destructive text-sm">
          {{ definitionErrors.components.join(' ') }}
        </p>
        <div v-if="editable" class="flex flex-wrap gap-2">
          <Button
            type="button"
            variant="outline"
            class="[@media(any-pointer:coarse)]:min-h-11"
            @click="add"
          >
            <Plus class="size-4" aria-hidden="true" />
            {{ t('calif.grading.components.add') }}
          </Button>
          <Button
            type="button"
            class="[@media(any-pointer:coarse)]:min-h-11"
            :disabled="busy || !definitionDirty"
            @click="saveDefinition"
          >
            {{ t('calif.grading.components.save') }}
          </Button>
        </div>

        <template v-if="columns.length > 0 && gridRows.length > 0">
          <p v-if="definitionDirty" class="text-muted-foreground text-sm">
            {{ t('calif.grading.components.saveFirst') }}
          </p>
          <div class="flex flex-col gap-1 md:hidden">
            <Label for="calif-component-active">{{ t('calif.grading.components.shown') }}</Label>
            <select
              id="calif-component-active"
              v-model="active"
              class="border-input bg-background min-h-11 rounded-lg border px-2 text-sm"
            >
              <option v-for="column in columns" :key="column.id" :value="column.id">
                {{ column.label }}
              </option>
            </select>
          </div>
          <GradingGrid
            :caption="t('calif.grading.components.caption')"
            :row-label="t('calif.grading.columns.student')"
            :columns="columns"
            :rows="gridRows"
            :active-column="active"
            @restore="restore"
          >
            <template #cell="{ row, column }">
              <span v-if="!editable || definitionDirty || !rowOf(row.id).enrollment_active">
                <!-- Lo no guardado sigue visible y marcado, para poder copiarlo (§6.4). -->
                <template v-if="isDirtyNote(row.id, column.id)">
                  {{ draftOf(row.id, column.id) || '—' }}
                  <span class="text-muted-foreground block text-xs">
                    {{ t(`calif.grading.state.${editable ? 'unsaved' : 'notSaved'}`) }}
                  </span>
                </template>
                <template v-else>
                  {{ localized(savedValue(rowOf(row.id), column.id), locale) || '—' }}
                </template>
                <span v-if="!rowOf(row.id).enrollment_active" class="text-muted-foreground block">
                  {{ t('calif.grading.inactive') }}
                </span>
              </span>
              <template v-else>
                <Input
                  :model-value="draftOf(row.id, column.id)"
                  inputmode="decimal"
                  autocomplete="off"
                  :class="inputClass"
                  :data-grid-row="row.id"
                  :data-grid-column="column.id"
                  :aria-label="
                    t('calif.grading.components.valueFor', {
                      column: column.label,
                      student: row.name,
                    })
                  "
                  :aria-invalid="noteErrors[key(row.id, column.id)] ? 'true' : undefined"
                  :aria-describedby="
                    noteErrors[key(row.id, column.id)]
                      ? `calif-note-error-${row.id}-${column.id}`
                      : undefined
                  "
                  @update:model-value="(value) => (notes[key(row.id, column.id)] = String(value))"
                />
                <p
                  v-if="noteErrors[key(row.id, column.id)]"
                  :id="`calif-note-error-${row.id}-${column.id}`"
                  class="text-destructive text-xs"
                >
                  {{ noteErrors[key(row.id, column.id)]!.join(' ') }}
                </p>
                <p
                  v-else-if="valueProblem(draftOf(row.id, column.id), scale)"
                  class="text-muted-foreground text-xs"
                >
                  {{
                    t(`calif.grading.hint.${valueProblem(draftOf(row.id, column.id), scale)}`, {
                      min: localized(scale.min_value, locale),
                      max: localized(scale.max_value, locale),
                      decimals: scale.decimals ?? 2,
                    })
                  }}
                </p>
              </template>
            </template>
          </GradingGrid>
          <Button
            v-if="editable"
            type="button"
            class="self-start [@media(any-pointer:coarse)]:min-h-11"
            :disabled="busy || definitionDirty || dirtyNotes.length === 0"
            @click="saveNotes"
          >
            {{ t('calif.grading.components.saveNotes') }}
          </Button>
        </template>
      </template>
    </template>
  </section>
</template>
