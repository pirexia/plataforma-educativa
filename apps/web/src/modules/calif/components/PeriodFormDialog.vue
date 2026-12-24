<script setup lang="ts">
/**
 * `interfaz-1.16-d.md §4`, `CA-CALIF-081`: alta y edición de un período de evaluación. En la edición solo cambian nombre y
 * posición (`RN-CALIF-02`, `-10`); etapa, tipo y período lectivo se muestran como texto. La validación de cliente es solo
 * ayuda (`INV-010`); los `422` del servidor van junto a su campo, ya traducidos.
 */
import { computed, ref, watch } from 'vue'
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
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import { useT } from '@/i18n'
import { cleanTranslations, translationsPatch, type TranslationValues } from '@/lib/translatable'
import type { Locale } from '@/modules/core/types'
import type { AcademicPeriod, EducationLevel } from '@/modules/acad/types'
import { useTenantLocales } from '@/tenant/useTenantLocales'
import { createEvaluationPeriod, updateEvaluationPeriod } from '../api'
import { actionErrorText, fieldErrors } from '../composables/problem'
import type { EvaluationPeriod } from '../types'

const KINDS = ['parcial', 'final', 'extraordinaria']
const OWN_FIELDS = new Set([
  'education_level',
  'kind',
  'academic_period',
  'name_translations',
  'position',
])

const props = defineProps<{
  open: boolean
  /** `null` = alta. */
  period: EvaluationPeriod | null
  levels: readonly EducationLevel[]
  academicPeriods: readonly AcademicPeriod[]
}>()

const emit = defineEmits<{ 'update:open': [value: boolean]; saved: [] }>()

const t = useT()
const { defaultLocale, locales } = useTenantLocales()

const level = ref('')
const kind = ref('')
const academicPeriod = ref('')
const translations = ref<TranslationValues>({})
const position = ref('')
const busy = ref(false)
const errors = ref<Record<string, string[]>>({})
const formError = ref('')

watch(
  () => [props.open, props.period?.public_id],
  () => {
    if (!props.open) return

    level.value = props.period?.education_level ?? ''
    kind.value = props.period?.kind ?? ''
    academicPeriod.value = props.period?.academic_period ?? ''
    translations.value = props.period ? { ...props.period.name_translations } : {}
    position.value = props.period ? String(props.period.position) : ''
    errors.value = {}
    formError.value = ''
  },
  { immediate: true },
)

watch(level, () => {
  if (props.period === null) academicPeriod.value = ''
})

const levelPeriods = computed(() =>
  props.academicPeriods.filter((item) => item.education_level === level.value),
)

const localeErrors = computed(() => {
  const result: Partial<Record<Locale, string[]>> = {}

  for (const [field, messages] of Object.entries(errors.value)) {
    const match = /^name_translations\.(.+)$/.exec(field)

    if (match) result[match[1] as Locale] = messages
  }

  return result
})

const otherErrors = computed(() =>
  Object.entries(errors.value)
    .filter(([field]) => !OWN_FIELDS.has(field) && !field.startsWith('name_translations.'))
    .flatMap(([, messages]) => messages),
)

const levelName = computed(
  () =>
    props.levels.find((item) => item.public_id === props.period?.education_level)?.name ??
    t('calif.unavailableName'),
)
const academicPeriodName = computed(
  () =>
    props.academicPeriods.find((item) => item.public_id === props.period?.academic_period)?.name ??
    t('calif.unavailableName'),
)

async function submit(): Promise<void> {
  errors.value = {}
  formError.value = ''

  if ((translations.value[defaultLocale.value] ?? '').trim() === '') {
    errors.value = { name_translations: [t('calif.form.defaultLocaleRequired')] }

    return
  }

  const text = String(position.value ?? '').trim()
  const nextPosition = text === '' ? undefined : Number(text)

  busy.value = true

  try {
    if (props.period === null) {
      await createEvaluationPeriod({
        education_level: level.value,
        kind: kind.value,
        ...(kind.value === 'parcial' && academicPeriod.value !== ''
          ? { academic_period: academicPeriod.value }
          : {}),
        name_translations: cleanTranslations(translations.value, locales.value),
        ...(nextPosition === undefined ? {} : { position: nextPosition }),
      })
    } else {
      const patch = translationsPatch(
        props.period.name_translations,
        translations.value,
        locales.value,
      )
      const body = {
        ...(Object.keys(patch).length > 0 ? { name_translations: patch } : {}),
        ...(nextPosition !== undefined && nextPosition !== props.period.position
          ? { position: nextPosition }
          : {}),
      }

      if (Object.keys(body).length === 0) {
        emit('update:open', false)

        return
      }

      await updateEvaluationPeriod(props.period.public_id, body)
    }

    emit('saved')
    emit('update:open', false)
  } catch (err) {
    errors.value = fieldErrors(err)
    formError.value = Object.keys(errors.value).length === 0 ? actionErrorText(err, t) : ''
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <Dialog :open="open" @update:open="emit('update:open', $event)">
    <DialogContent :close-label="t('calif.form.close')" data-slot="calif-period-form">
      <DialogHeader>
        <DialogTitle>
          {{ t(period ? 'calif.periodForm.editTitle' : 'calif.periodForm.createTitle') }}
        </DialogTitle>
        <DialogDescription>{{ t('calif.periodForm.description') }}</DialogDescription>
      </DialogHeader>

      <form class="flex flex-col gap-4" @submit.prevent="submit">
        <dl v-if="period" class="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1 text-sm">
          <dt class="text-muted-foreground">{{ t('calif.periodForm.level') }}</dt>
          <dd>{{ levelName }}</dd>
          <dt class="text-muted-foreground">{{ t('calif.periodForm.kind') }}</dt>
          <dd>{{ t(`calif.kind.${period.kind}`) }}</dd>
          <template v-if="period.academic_period">
            <dt class="text-muted-foreground">{{ t('calif.periodForm.academicPeriod') }}</dt>
            <dd>{{ academicPeriodName }}</dd>
          </template>
        </dl>

        <template v-else>
          <div class="flex flex-col gap-1.5">
            <Label for="calif-period-level">{{ t('calif.periodForm.level') }}</Label>
            <Select v-model="level" name="education_level" required>
              <SelectTrigger
                id="calif-period-level"
                :aria-invalid="errors.education_level ? 'true' : undefined"
                :aria-describedby="errors.education_level ? 'calif-period-level-error' : undefined"
              >
                <SelectValue :placeholder="t('calif.periodForm.select')" />
              </SelectTrigger>
              <SelectContent>
                <SelectItem v-for="item in levels" :key="item.public_id" :value="item.public_id">
                  {{ item.name }}
                </SelectItem>
              </SelectContent>
            </Select>
            <p
              v-if="errors.education_level"
              id="calif-period-level-error"
              role="alert"
              class="text-destructive text-xs"
            >
              {{ errors.education_level.join(' ') }}
            </p>
          </div>

          <div class="flex flex-col gap-1.5">
            <Label for="calif-period-kind">{{ t('calif.periodForm.kind') }}</Label>
            <Select v-model="kind" name="kind" required>
              <SelectTrigger
                id="calif-period-kind"
                :aria-invalid="errors.kind ? 'true' : undefined"
                :aria-describedby="errors.kind ? 'calif-period-kind-error' : undefined"
              >
                <SelectValue :placeholder="t('calif.periodForm.select')" />
              </SelectTrigger>
              <SelectContent>
                <SelectItem v-for="value in KINDS" :key="value" :value="value">
                  {{ t(`calif.kind.${value}`) }}
                </SelectItem>
              </SelectContent>
            </Select>
            <p
              v-if="errors.kind"
              id="calif-period-kind-error"
              role="alert"
              class="text-destructive text-xs"
            >
              {{ errors.kind.join(' ') }}
            </p>
          </div>

          <div v-if="kind === 'parcial'" class="flex flex-col gap-1.5">
            <Label for="calif-period-academic">{{ t('calif.periodForm.academicPeriod') }}</Label>
            <Select v-model="academicPeriod" name="academic_period" required>
              <SelectTrigger
                id="calif-period-academic"
                :aria-invalid="errors.academic_period ? 'true' : undefined"
                :aria-describedby="
                  errors.academic_period ? 'calif-period-academic-error' : undefined
                "
              >
                <SelectValue :placeholder="t('calif.periodForm.select')" />
              </SelectTrigger>
              <SelectContent>
                <SelectItem
                  v-for="item in levelPeriods"
                  :key="item.public_id"
                  :value="item.public_id"
                >
                  {{ item.name }}
                </SelectItem>
              </SelectContent>
            </Select>
            <p
              v-if="errors.academic_period"
              id="calif-period-academic-error"
              role="alert"
              class="text-destructive text-xs"
            >
              {{ errors.academic_period.join(' ') }}
            </p>
          </div>
        </template>

        <TranslatableField
          v-model="translations"
          :label="t('calif.periodForm.name')"
          :locales="locales"
          :default-locale="defaultLocale"
          id-base="calif-period-name"
          :locale-errors="localeErrors"
          :field-errors="errors.name_translations ?? []"
          :max-length="255"
        />

        <div class="flex flex-col gap-1.5">
          <Label for="calif-period-position">{{ t('calif.periodForm.position') }}</Label>
          <Input
            id="calif-period-position"
            :model-value="position"
            type="number"
            min="1"
            step="1"
            inputmode="numeric"
            :aria-invalid="errors.position ? 'true' : undefined"
            :aria-describedby="errors.position ? 'calif-period-position-error' : undefined"
            @update:model-value="position = String($event ?? '')"
          />
          <p
            v-if="errors.position"
            id="calif-period-position-error"
            role="alert"
            class="text-destructive text-xs"
          >
            {{ errors.position.join(' ') }}
          </p>
        </div>

        <div
          v-if="formError || otherErrors.length > 0"
          role="alert"
          class="text-destructive text-sm"
        >
          <p v-if="formError">{{ formError }}</p>
          <p v-for="message in otherErrors" :key="message">{{ message }}</p>
        </div>

        <DialogFooter>
          <Button
            type="button"
            variant="outline"
            :disabled="busy"
            @click="emit('update:open', false)"
          >
            {{ t('calif.form.cancel') }}
          </Button>
          <Button type="submit" :disabled="busy">
            {{ period ? t('calif.form.save') : t('calif.form.create') }}
          </Button>
        </DialogFooter>
      </form>
    </DialogContent>
  </Dialog>
</template>
