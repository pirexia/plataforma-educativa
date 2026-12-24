<script setup lang="ts">
/**
 * `interfaz-competencias-1.16.md §4.2` (`CA-CALIF-144`, `-147`): los descriptores de **una** competencia. Se envía
 * siempre el conjunto completo en el orden mostrado; el índice `<n>` de un error es la posición enviada.
 */
import { computed, nextTick, ref, watch } from 'vue'
import ConfirmDialog from '@/components/ConfirmDialog.vue'
import TranslatableField from '@/components/TranslatableField.vue'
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
import { useConfirm } from '@/components/useConfirm'
import { useT } from '@/i18n'
import { cleanTranslations, translationsPatch, type TranslationValues } from '@/lib/translatable'
import type { Locale } from '@/modules/core/types'
import { useTenantLocales } from '@/tenant/useTenantLocales'
import { putCompetencyDescriptors, type DescriptorWrite } from '../api'
import { actionErrorText, fieldErrors } from '../composables/problem'
import type { Competency, CompetencyDescriptor } from '../types'

interface Row {
  key: string
  saved: CompetencyDescriptor | null
  code: string
  translations: TranslationValues
}

const props = defineProps<{ open: boolean; competency: Competency | null }>()

const emit = defineEmits<{ 'update:open': [value: boolean]; saved: [] }>()

const t = useT()
const { defaultLocale, locales } = useTenantLocales()
const confirmation = useConfirm()

const rows = ref<Row[]>([])
const original = ref('')
const busy = ref(false)
const errors = ref<Record<string, Record<string, string[]>>>({})
const formError = ref('')
const message = ref('')
let sequence = 0

const snapshot = (): string =>
  JSON.stringify(rows.value.map((row) => [row.key, row.code, row.translations]))

watch(
  () => [props.open, props.competency?.public_id],
  () => {
    if (!props.open || !props.competency) return

    rows.value = props.competency.descriptors.map((item) => ({
      key: item.public_id,
      saved: item,
      code: item.code,
      translations: { ...item.description_translations },
    }))
    original.value = snapshot()
    errors.value = {}
    formError.value = ''
    message.value = ''
  },
  { immediate: true },
)

const dirty = computed(() => props.open && snapshot() !== original.value)

defineExpose({ dirty })

function add(): void {
  const key = `new-${++sequence}`

  rows.value.push({ key, saved: null, code: '', translations: {} })
  void nextTick(() => document.getElementById(`calif-descriptor-code-${key}`)?.focus())
}

/** Con botones, sin arrastrar (2.5.7): se anuncia la posición nueva y el foco sigue en la fila. */
function move(index: number, delta: -1 | 1): void {
  const [row] = rows.value.splice(index, 1)

  rows.value.splice(index + delta, 0, row!)
  errors.value = {}

  const next = index + delta

  message.value = t('calif.competencies.descriptors.moved', {
    code: row!.code,
    position: next + 1,
    total: rows.value.length,
  })

  void nextTick(() => {
    const same = delta === -1 ? 'up' : 'down'
    const other = delta === -1 ? 'down' : 'up'
    const atEnd = next === 0 || next === rows.value.length - 1

    document.getElementById(`calif-descriptor-${atEnd ? other : same}-${row!.key}`)?.focus()
  })
}

function remove(index: number): void {
  rows.value.splice(index, 1)
  errors.value = {}

  void nextTick(() => {
    const next = rows.value[Math.min(index, rows.value.length - 1)]

    document
      .getElementById(next ? `calif-descriptor-code-${next.key}` : 'calif-descriptor-add')
      ?.focus()
  })
}

async function close(): Promise<void> {
  if (dirty.value) {
    const discard = await confirmation.ask({
      title: t('calif.competencies.descriptors.leave.title'),
      description: t('calif.competencies.descriptors.leave.description'),
      confirmLabel: t('calif.competencies.descriptors.leave.confirm'),
      cancelLabel: t('calif.competencies.descriptors.leave.cancel'),
      destructive: true,
    })

    if (!discard) return
  }

  emit('update:open', false)
}

function localeErrors(key: string): Partial<Record<Locale, string[]>> {
  const result: Partial<Record<Locale, string[]>> = {}

  for (const [field, messages] of Object.entries(errors.value[key] ?? {})) {
    const match = /^description_translations\.(.+)$/.exec(field)

    if (match) result[match[1] as Locale] = messages
  }

  return result
}

/** Errores de una fila que no son de un campo con sitio propio. */
function rowErrors(key: string): string[] {
  return Object.entries(errors.value[key] ?? {})
    .filter(([field]) => !/^(code|description_translations)(\.|$)/.test(field))
    .flatMap(([, messages]) => messages)
}

async function submit(): Promise<void> {
  const competency = props.competency

  if (!competency) return

  errors.value = {}
  formError.value = ''

  const removed = competency.descriptors.filter(
    (item) => !rows.value.some((row) => row.saved?.public_id === item.public_id),
  )

  if (removed.length > 0) {
    const confirmed = await confirmation.ask({
      title: t('calif.competencies.descriptors.confirmRemove.title', { count: removed.length }),
      description: t(
        removed.some((item) => item.template_key !== null)
          ? 'calif.competencies.templateDeleteWarning'
          : 'calif.competencies.descriptors.confirmRemove.description',
      ),
      confirmLabel: t('calif.competencies.descriptors.confirmRemove.confirm', {
        count: removed.length,
      }),
      destructive: true,
    })

    if (!confirmed) return
  }

  const sent = rows.value.map((row) => row.key)
  const payload: DescriptorWrite[] = rows.value.map((row) =>
    row.saved
      ? {
          public_id: row.saved.public_id,
          code: row.code.trim(),
          description_translations: translationsPatch(
            row.saved.description_translations,
            row.translations,
            locales.value,
          ),
        }
      : {
          code: row.code.trim(),
          description_translations: cleanTranslations(row.translations, locales.value),
        },
  )

  busy.value = true

  try {
    await putCompetencyDescriptors(competency.public_id, payload)
    emit('saved')
    emit('update:open', false)
  } catch (err) {
    const general: string[] = []
    const byRow: Record<string, Record<string, string[]>> = {}

    for (const [field, messages] of Object.entries(fieldErrors(err))) {
      const match = /^descriptors\.(\d+)\.(.+)$/.exec(field)
      const key = match ? sent[Number(match[1])] : undefined

      if (key) (byRow[key] ??= {})[match![2]!] = messages
      else general.push(...messages)
    }

    errors.value = byRow
    formError.value =
      general.length > 0
        ? general.join(' ')
        : Object.keys(byRow).length === 0
          ? actionErrorText(err, t)
          : ''
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <Dialog :open="open" @update:open="$event ? emit('update:open', true) : close()">
    <DialogContent
      :close-label="t('calif.form.close')"
      data-slot="calif-descriptors-form"
      class="max-h-[90vh] overflow-y-auto"
    >
      <DialogHeader>
        <DialogTitle>
          {{ t('calif.competencies.descriptors.title', { code: competency?.code ?? '' }) }}
        </DialogTitle>
        <DialogDescription>
          {{ t('calif.competencies.form.editNotice') }}
        </DialogDescription>
      </DialogHeader>

      <form class="flex flex-col gap-4" @submit.prevent="submit">
        <p role="status" class="sr-only">{{ message }}</p>
        <p v-if="rows.length === 0" class="text-muted-foreground text-sm">
          {{ t('calif.competencies.descriptors.empty') }}
        </p>
        <ol class="flex flex-col gap-3">
          <li
            v-for="(row, index) in rows"
            :key="row.key"
            data-slot="calif-descriptor"
            class="border-border flex flex-col gap-2 rounded-lg border p-3"
          >
            <div class="flex flex-col gap-1.5">
              <Label :for="`calif-descriptor-code-${row.key}`">
                {{ t('calif.competencies.descriptors.code', { position: index + 1 }) }}
              </Label>
              <Input
                :id="`calif-descriptor-code-${row.key}`"
                v-model="row.code"
                required
                maxlength="20"
                :aria-invalid="errors[row.key]?.code ? 'true' : undefined"
                :aria-describedby="
                  errors[row.key]?.code ? `calif-descriptor-code-error-${row.key}` : undefined
                "
              />
              <p
                v-if="errors[row.key]?.code"
                :id="`calif-descriptor-code-error-${row.key}`"
                role="alert"
                class="text-destructive text-xs"
              >
                {{ errors[row.key]!.code!.join(' ') }}
              </p>
            </div>

            <TranslatableField
              v-model="row.translations"
              :label="t('calif.competencies.descriptors.text', { position: index + 1 })"
              :locales="locales"
              :default-locale="defaultLocale"
              :id-base="`calif-descriptor-text-${row.key}`"
              :locale-errors="localeErrors(row.key)"
              :field-errors="errors[row.key]?.description_translations ?? []"
              :max-length="1000"
              multiline
            />
            <p
              v-for="error in rowErrors(row.key)"
              :key="error"
              role="alert"
              class="text-destructive text-xs"
            >
              {{ error }}
            </p>

            <div class="flex flex-wrap gap-2">
              <Button
                :id="`calif-descriptor-up-${row.key}`"
                type="button"
                variant="outline"
                size="sm"
                :disabled="index === 0"
                :aria-label="t('calif.competencies.descriptors.upFor', { position: index + 1 })"
                @click="move(index, -1)"
              >
                {{ t('calif.competencies.descriptors.up') }}
              </Button>
              <Button
                :id="`calif-descriptor-down-${row.key}`"
                type="button"
                variant="outline"
                size="sm"
                :disabled="index === rows.length - 1"
                :aria-label="t('calif.competencies.descriptors.downFor', { position: index + 1 })"
                @click="move(index, 1)"
              >
                {{ t('calif.competencies.descriptors.down') }}
              </Button>
              <Button
                type="button"
                variant="outline"
                size="sm"
                :aria-label="t('calif.competencies.descriptors.removeFor', { position: index + 1 })"
                @click="remove(index)"
              >
                {{ t('calif.competencies.descriptors.remove') }}
              </Button>
            </div>
          </li>
        </ol>

        <Button id="calif-descriptor-add" type="button" variant="outline" @click="add">
          {{ t('calif.competencies.descriptors.add') }}
        </Button>

        <p v-if="formError" role="alert" class="text-destructive text-sm">{{ formError }}</p>

        <DialogFooter>
          <Button type="button" variant="outline" :disabled="busy" @click="close">
            {{ t('calif.form.cancel') }}
          </Button>
          <Button type="submit" :disabled="busy">{{ t('calif.form.save') }}</Button>
        </DialogFooter>
      </form>

      <ConfirmDialog
        :open="confirmation.open.value"
        :request="confirmation.request.value"
        @confirm="confirmation.confirm"
        @cancel="confirmation.cancel"
      />
    </DialogContent>
  </Dialog>
</template>
