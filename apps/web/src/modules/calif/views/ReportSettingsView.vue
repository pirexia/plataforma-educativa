<script setup lang="ts">
/**
 * `/evaluacion/boletines/ajustes` (`boletines-1.17-b.md §7`, `REQ-CALIF-002`, `1.17-b1`): pie del boletín por idioma y
 * validación por el tutor. Sin `configuracion_evaluacion.actualizar`, solo lectura; el servidor decide (`INV-002`,
 * `INV-010`). El pie es contenido del centro (`ADR-062`): se envía solo lo que cambia.
 */
import { computed, ref, shallowRef } from 'vue'
import TranslatableField from '@/components/TranslatableField.vue'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { Label } from '@/components/ui/label'
import { useT } from '@/i18n'
import ErrorState from '@/layouts/components/ErrorState.vue'
import LoadingState from '@/layouts/components/LoadingState.vue'
import { resolveErrorState, type ShellErrorState } from '@/layouts/errorState'
import { translationsPatch, type TranslationValues } from '@/lib/translatable'
import type { Locale } from '@/modules/core/types'
import { useTenantLocales } from '@/tenant/useTenantLocales'
import { getReportCardSettings, updateReportCardSettings } from '../api'
import { actionErrorText, fieldErrors } from '../composables/problem'
import { usePermissions } from '../composables/usePermissions'
import type { ReportCardSettings } from '../types'

const MAX_FOOTER = 500

const t = useT()
const { can } = usePermissions()
const { defaultLocale, locales } = useTenantLocales()

const settings = shallowRef<ReportCardSettings | null>(null)
const footer = ref<TranslationValues>({})
const required = ref(false)
const loading = ref(true)
const loadError = shallowRef<ShellErrorState | null>(null)
const busy = ref(false)
const message = ref('')
const formError = ref('')
const errors = ref<Record<string, string[]>>({})

const editable = computed(() => can('configuracion_evaluacion.actualizar'))
const localeErrors = computed(() => {
  const result: Partial<Record<Locale, string[]>> = {}

  for (const [field, messages] of Object.entries(errors.value)) {
    const match = /^footer_translations\.(.+)$/.exec(field)

    if (match) result[match[1] as Locale] = messages
  }

  return result
})

function apply(next: ReportCardSettings): void {
  settings.value = next
  footer.value = { ...next.footer_translations }
  required.value = next.tutor_validation_required
}

async function load(): Promise<void> {
  loading.value = true
  loadError.value = null

  try {
    apply(await getReportCardSettings())
  } catch (err) {
    loadError.value = resolveErrorState(err)
  } finally {
    loading.value = false
  }
}

async function submit(): Promise<void> {
  const current = settings.value

  if (!current || !editable.value) return

  message.value = ''
  formError.value = ''
  errors.value = {}

  const patch = translationsPatch(current.footer_translations, footer.value, locales.value)

  busy.value = true

  try {
    apply(
      await updateReportCardSettings({
        ...(Object.keys(patch).length > 0 ? { footer_translations: patch } : {}),
        tutor_validation_required: required.value,
      }),
    )
    message.value = t('calif.reportSettings.saved')
  } catch (err) {
    errors.value = fieldErrors(err)

    if (Object.keys(errors.value).length === 0) formError.value = actionErrorText(err, t)
  } finally {
    busy.value = false
  }
}

void load()
</script>

<template>
  <div class="mx-auto flex max-w-2xl flex-col gap-4 px-4 py-6">
    <h1 class="text-lg font-semibold">{{ t('calif.reportSettings.title') }}</h1>

    <LoadingState v-if="loading" />
    <ErrorState v-else-if="loadError" :state="loadError" @retry="load" />

    <form v-else class="flex flex-col gap-4" novalidate @submit.prevent="submit">
      <p v-if="!editable" role="note" class="bg-muted rounded-lg border px-3 py-2 text-sm">
        {{ t('calif.reportSettings.readOnly') }}
      </p>
      <p class="text-muted-foreground text-sm">{{ t('calif.reportSettings.footerHint') }}</p>
      <TranslatableField
        v-model="footer"
        :label="t('calif.reportSettings.footer')"
        :locales="locales"
        :default-locale="defaultLocale"
        id-base="calif-report-footer"
        :locale-errors="localeErrors"
        :field-errors="errors.footer_translations ?? []"
        :max-length="MAX_FOOTER"
        :disabled="!editable"
        multiline
      />

      <div class="flex items-start gap-2">
        <Checkbox
          id="calif-report-validation"
          v-model="required"
          :disabled="!editable"
          aria-describedby="calif-report-validation-hint"
        />
        <div class="flex flex-col gap-1">
          <Label for="calif-report-validation">{{ t('calif.reportSettings.validation') }}</Label>
          <p id="calif-report-validation-hint" class="text-muted-foreground text-sm">
            {{ t('calif.reportSettings.validationHint') }}
          </p>
        </div>
      </div>

      <p role="status" data-testid="calif-report-settings-message" class="text-sm">
        {{ message }}
      </p>
      <p v-if="formError" role="alert" class="text-destructive text-sm">{{ formError }}</p>
      <p v-if="errors.tutor_validation_required" role="alert" class="text-destructive text-sm">
        {{ errors.tutor_validation_required.join(' ') }}
      </p>

      <div v-if="editable">
        <Button type="submit" :disabled="busy">{{ t('calif.form.save') }}</Button>
      </div>
    </form>
  </div>
</template>
