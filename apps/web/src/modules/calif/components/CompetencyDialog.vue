<script setup lang="ts">
/**
 * `interfaz-competencias-1.16.md §4.2` (`CA-CALIF-141`, `-143`): alta y edición de una competencia. En la edición viaja
 * solo lo que cambia; la validación es del servidor (`INV-010`).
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
import { useT } from '@/i18n'
import { cleanTranslations, translationsPatch, type TranslationValues } from '@/lib/translatable'
import type { Locale } from '@/modules/core/types'
import { useTenantLocales } from '@/tenant/useTenantLocales'
import { createCompetency, updateCompetency } from '../api'
import { actionErrorText, fieldErrors } from '../composables/problem'
import type { Competency } from '../types'

const props = defineProps<{
  open: boolean
  catalog: string
  /** `null` = alta. */
  competency: Competency | null
}>()

const emit = defineEmits<{ 'update:open': [value: boolean]; saved: [] }>()

const t = useT()
const { defaultLocale, locales } = useTenantLocales()

const code = ref('')
const translations = ref<TranslationValues>({})
const position = ref('')
const busy = ref(false)
const errors = ref<Record<string, string[]>>({})
const formError = ref('')

watch(
  () => [props.open, props.competency?.public_id],
  () => {
    if (!props.open) return

    code.value = props.competency?.code ?? ''
    translations.value = { ...props.competency?.name_translations }
    position.value = props.competency ? String(props.competency.position) : ''
    errors.value = {}
    formError.value = ''
  },
  { immediate: true },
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
    .filter(([field]) => !/^(code|position|name_translations)(\.|$)/.test(field))
    .flatMap(([, messages]) => messages),
)

async function submit(): Promise<void> {
  errors.value = {}
  formError.value = ''

  const text = String(position.value ?? '').trim()
  const nextPosition = text === '' ? undefined : Number(text)

  busy.value = true

  try {
    const current = props.competency

    if (current === null) {
      await createCompetency(props.catalog, {
        code: code.value.trim(),
        name_translations: cleanTranslations(translations.value, locales.value),
        ...(nextPosition === undefined ? {} : { position: nextPosition }),
      })
    } else {
      // Aquí `code` es el de la competencia, no el de un rol (`roleLiterals.spec.ts`).
      const { code: previousCode } = current
      const patch = translationsPatch(current.name_translations, translations.value, locales.value)
      const body = {
        ...(code.value.trim() !== previousCode ? { code: code.value.trim() } : {}),
        ...(Object.keys(patch).length > 0 ? { name_translations: patch } : {}),
        ...(nextPosition !== undefined && nextPosition !== current.position
          ? { position: nextPosition }
          : {}),
      }

      if (Object.keys(body).length === 0) {
        emit('update:open', false)

        return
      }

      await updateCompetency(current.public_id, body)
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
    <DialogContent
      :close-label="t('calif.form.close')"
      data-slot="calif-competency-form"
      class="max-h-[90vh] overflow-y-auto"
    >
      <DialogHeader>
        <DialogTitle>
          {{
            competency
              ? t('calif.competencies.form.editTitle', { code: competency.code })
              : t('calif.competencies.form.createTitle')
          }}
        </DialogTitle>
        <DialogDescription>
          {{
            t(
              competency
                ? 'calif.competencies.form.editNotice'
                : 'calif.competencies.form.createNotice',
            )
          }}
        </DialogDescription>
      </DialogHeader>

      <form class="flex flex-col gap-4" @submit.prevent="submit">
        <div class="flex flex-col gap-1.5">
          <Label for="calif-competency-code">{{ t('calif.competencies.form.code') }}</Label>
          <Input
            id="calif-competency-code"
            v-model="code"
            required
            maxlength="20"
            :aria-invalid="errors.code ? 'true' : undefined"
            :aria-describedby="errors.code ? 'calif-competency-code-error' : undefined"
          />
          <p
            v-if="errors.code"
            id="calif-competency-code-error"
            role="alert"
            class="text-destructive text-xs"
          >
            {{ errors.code.join(' ') }}
          </p>
        </div>

        <TranslatableField
          v-model="translations"
          :label="t('calif.competencies.form.name')"
          :locales="locales"
          :default-locale="defaultLocale"
          id-base="calif-competency-name"
          :locale-errors="localeErrors"
          :field-errors="errors.name_translations ?? []"
          :max-length="200"
        />

        <div class="flex flex-col gap-1.5">
          <Label for="calif-competency-position">{{ t('calif.competencies.form.position') }}</Label>
          <Input
            id="calif-competency-position"
            :model-value="position"
            type="number"
            min="1"
            step="1"
            inputmode="numeric"
            :aria-invalid="errors.position ? 'true' : undefined"
            :aria-describedby="errors.position ? 'calif-competency-position-error' : undefined"
            @update:model-value="position = String($event ?? '')"
          />
          <p
            v-if="errors.position"
            id="calif-competency-position-error"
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
            {{ competency ? t('calif.form.save') : t('calif.form.create') }}
          </Button>
        </DialogFooter>
      </form>
    </DialogContent>
  </Dialog>
</template>
