<script setup lang="ts">
/**
 * `/infantil/indicadores` (`funcional.md §13.7.2` puntos 2 a 4, `REQ-INF-002`, `1.18-e2a`): indicadores por tramo y área. No son
 * datos personales: se cargan al entrar. Que la API entregue el texto en todos los idiomas decide si hay acciones; con la lista
 * vacía, tener `informe_desarrollo.eliminar`, que solo existe con ámbito `todos`.
 */
import { computed, ref, shallowRef, watch } from 'vue'
import { TriangleAlert } from '@lucide/vue'
import { useAcademicYear } from '@/academic-year'
import ConfirmDialog from '@/components/ConfirmDialog.vue'
import TranslatableField from '@/components/TranslatableField.vue'
import { useConfirm } from '@/components/useConfirm'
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
import { resolveErrorState, type ShellErrorState } from '@/layouts/errorState'
import { cleanTranslations, translationsPatch, type TranslationValues } from '@/lib/translatable'
import type { Locale } from '@/modules/core/types'
import { useTenantLocales } from '@/tenant/useTenantLocales'
import { createIndicator, deleteIndicator, listIndicators, updateIndicator } from '../api'
import ActionMessage from '../components/ActionMessage.vue'
import { localizedText } from '../composables/localizedText'
import { useAction } from '../composables/useAction'
import { usePermissions } from '../composables/usePermissions'
import { useUnsaved } from '../composables/useUnsaved'
import {
  AGE_BANDS,
  DEVELOPMENT_AREAS,
  type AgeBand,
  type DevelopmentArea,
  type Indicator,
} from '../types'

const t = useT()
const { can } = usePermissions()
const { selectedId, noActive, writable, readOnly } = useAcademicYear()
const { locales, defaultLocale } = useTenantLocales()

const rows = shallowRef<Indicator[]>([])
const loading = ref(false)
const error = ref<ShellErrorState | null>(null)
let sequence = 0

async function load(year: string): Promise<void> {
  const current = ++sequence

  loading.value = true
  error.value = null
  rows.value = []

  try {
    const next = (await listIndicators(year)).data

    if (current === sequence) rows.value = next
  } catch (err) {
    if (current === sequence) error.value = resolveErrorState(err) ?? { kind: 'unexpected' }
  } finally {
    if (current === sequence) loading.value = false
  }
}

watch(
  selectedId,
  (year) => {
    open.value = false
    removal.reset()
    done.value = ''
    if (year) void load(year)
  },
  { flush: 'sync' },
)

const editable = computed(() =>
  rows.value.length > 0
    ? typeof rows.value[0]!.text === 'object'
    : can('informe_desarrollo.eliminar'),
)
const canWrite = computed(
  () => editable.value && can('informe_desarrollo.actualizar') && writable.value,
)
const canDelete = computed(
  () => editable.value && can('informe_desarrollo.eliminar') && writable.value,
)

const sections = computed(() =>
  AGE_BANDS.map((band) => ({
    band,
    areas: DEVELOPMENT_AREAS.map((area) => ({
      area,
      rows: rows.value.filter((r) => r.age_band === band && r.area === area),
    })).filter((section) => section.rows.length > 0),
  })).filter((section) => section.areas.length > 0),
)

const textOf = (row: Indicator): string => localizedText(row.text, defaultLocale.value)

// --- Alta y corrección -------------------------------------------------------------------------

const open = ref(false)
const editing = shallowRef<Indicator | null>(null)
const band = ref<AgeBand>('0-1')
const area = ref<DevelopmentArea>('armonia')
const position = ref('1')
const text = ref<TranslationValues>({})
const save = useAction()
const removal = useAction()
const done = ref('')
let initial = ''

const snapshot = (): string => JSON.stringify([band.value, area.value, position.value, text.value])

function openForm(row: Indicator | null): void {
  editing.value = row
  band.value = row?.age_band ?? '0-1'
  area.value = row?.area ?? 'armonia'
  position.value = String(row?.position ?? 1)
  text.value = row && typeof row.text === 'object' ? { ...(row.text as TranslationValues) } : {}
  save.reset()
  done.value = ''
  initial = snapshot()
  open.value = true
}

const dirty = computed(() => open.value && snapshot() !== initial)
const leaving = useUnsaved(() => dirty.value)
const confirm = useConfirm()

const localeErrors = computed(() => {
  const result: Partial<Record<Locale, string[]>> = {}

  for (const locale of locales.value) {
    const list = save.errors.value[`text.${locale}`]

    if (list) result[locale] = list
  }

  return result
})

async function submit(): Promise<void> {
  const year = selectedId.value
  const row = editing.value

  if (!year) return

  const at = sequence
  const next = Number(position.value)
  let changes: { position?: number; text?: Record<string, string | null> } = {}

  if (row) {
    const patch = translationsPatch(row.text as TranslationValues, text.value, locales.value)

    changes = {
      ...(next === row.position ? {} : { position: next }),
      ...(Object.keys(patch).length === 0 ? {} : { text: patch }),
    }

    if (Object.keys(changes).length === 0) {
      open.value = false

      return
    }
  }

  const ok = await save.run(async () => {
    if (row) {
      await updateIndicator(row.public_id, changes)
    } else {
      await createIndicator({
        academic_year: year,
        area: area.value,
        age_band: band.value,
        position: next,
        text: cleanTranslations(text.value, locales.value) as Record<string, string>,
      })
    }
  }, t('inf.indicators.saved'))

  if (!ok || at !== sequence) return

  open.value = false
  done.value = save.message.value
  await load(year)
}

/** La confirmación nombra un indicador concreto: si cambia el curso entre tanto, no se actúa (#1159). */
async function remove(row: Indicator): Promise<void> {
  const year = selectedId.value
  const at = sequence
  const ok = await confirm.ask({
    title: t('inf.indicators.delete.title'),
    description: textOf(row),
    confirmLabel: t('inf.indicators.delete.confirm'),
    destructive: true,
  })

  if (!ok || at !== sequence || !year || year !== selectedId.value) return

  done.value = ''

  if (await removal.run(() => deleteIndicator(row.public_id), t('inf.indicators.delete.done'))) {
    if (year === selectedId.value) await load(year)
  }
}

if (selectedId.value) void load(selectedId.value)
</script>

<template>
  <div class="mx-auto flex max-w-4xl flex-col gap-6 px-4 py-6">
    <h1 class="text-lg font-semibold">{{ t('inf.indicators.title') }}</h1>

    <p
      v-if="readOnly"
      role="note"
      data-slot="inf-read-only"
      class="border-border bg-muted rounded-lg border px-3 py-2 text-sm"
    >
      {{ t('inf.readOnly') }}
    </p>

    <EmptyState v-if="noActive" :icon="TriangleAlert" :title="t('inf.noYear')" text="" />
    <template v-else>
      <LoadingState v-if="!selectedId || loading" />
      <ErrorState v-else-if="error" :state="error" @retry="selectedId && load(selectedId)" />
      <template v-else>
        <div v-if="canWrite">
          <Button type="button" @click="openForm(null)">{{ t('inf.indicators.new') }}</Button>
        </div>
        <ActionMessage
          testid="inf-indicators-message"
          :message="removal.message.value || done"
          :failed="removal.failed.value"
          :errors="removal.errors.value"
        />
        <p v-if="rows.length === 0" class="text-muted-foreground text-sm">
          {{ t('inf.indicators.empty') }}
        </p>
        <section
          v-for="section in sections"
          :key="section.band"
          :aria-labelledby="`inf-band-${section.band}`"
          class="flex flex-col gap-3"
        >
          <h2 :id="`inf-band-${section.band}`" class="text-base font-semibold">
            {{ t(`inf.band.${section.band}`) }}
          </h2>
          <div v-for="group in section.areas" :key="group.area" class="flex flex-col gap-2">
            <h3 class="text-sm font-medium">{{ t(`inf.area.${group.area}`) }}</h3>
            <ul class="flex flex-col gap-2">
              <li
                v-for="row in group.rows"
                :key="row.public_id"
                data-slot="inf-indicator"
                class="border-border flex flex-wrap items-center gap-3 rounded-lg border p-3 text-sm"
              >
                <span class="tabular-nums">
                  <span class="sr-only">{{ t('inf.indicators.position') }}: </span
                  >{{ row.position }}
                </span>
                <span class="min-w-0 flex-1 break-words">{{ textOf(row) }}</span>
                <Button
                  v-if="canWrite"
                  type="button"
                  size="sm"
                  variant="outline"
                  @click="openForm(row)"
                >
                  {{ t('inf.common.edit') }}<span class="sr-only">: {{ textOf(row) }}</span>
                </Button>
                <Button
                  v-if="canDelete"
                  type="button"
                  size="sm"
                  variant="outline"
                  @click="remove(row)"
                >
                  {{ t('inf.common.delete') }}<span class="sr-only">: {{ textOf(row) }}</span>
                </Button>
              </li>
            </ul>
          </div>
        </section>
      </template>
    </template>

    <Dialog :open="open" @update:open="open = $event">
      <DialogContent :close-label="t('inf.common.close')" class="max-h-[90vh] overflow-y-auto">
        <DialogHeader>
          <DialogTitle>
            {{ editing ? t('inf.indicators.editTitle') : t('inf.indicators.new') }}
          </DialogTitle>
          <DialogDescription>{{ t('inf.indicators.formText') }}</DialogDescription>
        </DialogHeader>
        <form class="flex flex-col gap-3" @submit.prevent="submit">
          <template v-if="!editing">
            <div class="flex flex-col gap-1">
              <Label for="inf-ind-band">{{ t('inf.indicators.band') }}</Label>
              <Select v-model="band">
                <SelectTrigger id="inf-ind-band" class="max-w-full">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem v-for="b in AGE_BANDS" :key="b" :value="b">
                    {{ t(`inf.band.${b}`) }}
                  </SelectItem>
                </SelectContent>
              </Select>
            </div>
            <div class="flex flex-col gap-1">
              <Label for="inf-ind-area">{{ t('inf.indicators.area') }}</Label>
              <Select v-model="area">
                <SelectTrigger id="inf-ind-area" class="max-w-full">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem v-for="a in DEVELOPMENT_AREAS" :key="a" :value="a">
                    {{ t(`inf.area.${a}`) }}
                  </SelectItem>
                </SelectContent>
              </Select>
            </div>
          </template>
          <TranslatableField
            v-model="text"
            :label="t('inf.indicators.text')"
            :locales="locales"
            :default-locale="defaultLocale"
            id-base="inf-ind-text"
            :locale-errors="localeErrors"
            :field-errors="save.errors.value.text"
            :max-length="500"
            multiline
          />
          <div class="flex flex-col gap-1">
            <Label for="inf-ind-position">{{ t('inf.indicators.position') }}</Label>
            <Input
              id="inf-ind-position"
              :model-value="position"
              @update:model-value="position = String($event)"
              type="number"
              min="1"
              step="1"
              required
              :aria-invalid="save.errors.value.position ? 'true' : undefined"
            />
          </div>
          <ActionMessage
            testid="inf-indicator-form-message"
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
    <ConfirmDialog
      :open="leaving.confirm.open.value"
      :request="leaving.confirm.request.value"
      @confirm="leaving.confirm.confirm"
      @cancel="leaving.confirm.cancel"
    />
  </div>
</template>
