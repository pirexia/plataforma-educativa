<script setup lang="ts">
/**
 * P-51 (`CA-BOUI-040`, `REQ-BO-005`): editor del **conjunto completo** de reglas, con vista previa. Guardar envía todas las
 * reglas en un `PUT` (`RN-BO-104`); la reautenticación la dispara el `403` en el cliente HTTP. Sin `flag.gestionar` solo se
 * puede probar el efecto con la vista previa.
 */
import { computed, nextTick, ref, shallowRef, watch } from 'vue'

import { previewFlagRules, putFlagRules } from '@/api/flags'
import type { FeatureFlagDetail, FlagImpact, FlagScopeType } from '@/api/types'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Textarea } from '@/components/ui/textarea'
import { useT } from '@/i18n'
import { byTestId, focusWhenRendered } from '@/layouts/focus'
import FormField from '@/layouts/FormField.vue'
import { can } from '@/session/session'
import { useFormSubmit } from '../tenants/useFormSubmit'
import FlagImpactPanel from './FlagImpactPanel.vue'
import { draftFrom, missingField, newDraft, SCOPE_TYPES, toInput, type RuleDraft } from './rules'

const props = defineProps<{ flag: FeatureFlagDetail }>()
const emit = defineEmits<{ saved: [] }>()

const t = useT()
const form = ref<HTMLFormElement | null>(null)
const drafts = ref<RuleDraft[]>(props.flag.rules.map(draftFrom))
const added = ref<FlagScopeType>('global')
const reason = ref('')
const preview = shallowRef<FlagImpact | null>(null)
const saved = shallowRef<FlagImpact | null>(null)
const { busy, errors, formError, focusInvalid, reset, run } = useFormSubmit()
let sequence = 0

/** `errors` del servidor sobre `rules`, `rules.N.campo` o `key` (p. ej. `bo.flag.duplicate_rule`, `bo.flag.retired`). */
const ruleErrors = computed(() =>
  Object.entries(errors.value)
    .filter(([field]) => field === 'key' || field === 'rules' || field.startsWith('rules.'))
    .flatMap(([, messages]) => messages),
)

// Un cambio en el borrador deja la vista previa y el último resultado sin vigencia.
watch(
  drafts,
  () => {
    sequence++
    preview.value = null
    saved.value = null
  },
  { deep: true },
)

async function add(): Promise<void> {
  const draft = newDraft(added.value)

  drafts.value.push(draft)
  await nextTick()
  document.getElementById(`rule-${draft.id}-enabled`)?.focus()
}

async function remove(id: number): Promise<void> {
  drafts.value = drafts.value.filter((draft) => draft.id !== id)
  await focusWhenRendered(byTestId('rule-new-scope'))
}

/** Marca los campos vacíos del eje antes de llamar; devuelve `false` si falta alguno. */
async function checkDrafts(): Promise<boolean> {
  const missing: Record<string, string[]> = {}

  for (const draft of drafts.value) {
    const field = missingField(draft)

    if (field !== null) {
      missing[`rule-${draft.id}-${field}`] = [t(`flags.editor.invalid.${field}`)]
    }
  }

  if (Object.keys(missing).length === 0) {
    return true
  }

  errors.value = missing
  formError.value = t('errors.validation')
  await focusInvalid(form.value)

  return false
}

async function loadPreview(): Promise<void> {
  reset()

  if (!(await checkDrafts())) {
    return
  }

  const current = ++sequence

  await run(form.value, async () => {
    const value = await previewFlagRules(props.flag.key, drafts.value.map(toInput))

    if (current === sequence) {
      preview.value = value
    }
  })
}

async function save(): Promise<void> {
  if (!can('flag.gestionar')) {
    return
  }

  reset()

  if (!(await checkDrafts())) {
    return
  }

  if (reason.value.trim() === '') {
    errors.value = { reason: [t('tenantDetail.reasonRequired')] }
    await focusInvalid(form.value)

    return
  }

  await run(form.value, async () => {
    const result = await putFlagRules(
      props.flag.key,
      reason.value.trim(),
      drafts.value.map(toInput),
    )

    drafts.value = result.rules.map(draftFrom)
    reason.value = ''
    await nextTick()
    saved.value = result.impact
    emit('saved')
  })
}
</script>

<template>
  <form
    ref="form"
    class="flex flex-col gap-4"
    data-testid="flag-rules-form"
    aria-labelledby="flag-editor-title"
    novalidate
    @submit.prevent="save"
  >
    <h2 id="flag-editor-title" class="font-semibold">{{ t('flags.editor.title') }}</h2>
    <p class="text-muted-foreground text-sm">{{ t('flags.editor.hint') }}</p>

    <p v-if="drafts.length === 0" class="text-sm" data-testid="rules-empty">
      {{ t('flags.editor.empty') }}
    </p>
    <fieldset
      v-for="(draft, index) in drafts"
      :key="draft.id"
      class="border-border flex flex-col gap-3 rounded-md border p-3"
      :data-testid="`rule-${index}`"
      :data-scope="draft.scope_type"
    >
      <legend class="px-1 font-medium">
        {{ t('flags.editor.rule', { n: index + 1, scope: t(`flags.scope.${draft.scope_type}`) }) }}
      </legend>
      <FormField
        v-if="draft.scope_type === 'percentage'"
        v-slot="{ control }"
        :id="`rule-${draft.id}-percentage`"
        :label="t('flags.editor.percentage')"
        :errors="errors[`rule-${draft.id}-percentage`]"
      >
        <Input
          v-bind="control"
          v-model="draft.percentage"
          inputmode="numeric"
          autocomplete="off"
          class="min-h-11 max-w-32"
        />
      </FormField>
      <FormField
        v-if="draft.scope_type === 'tenant'"
        v-slot="{ control }"
        :id="`rule-${draft.id}-tenant_public_id`"
        :label="t('flags.editor.tenant')"
        :hint="t('flags.editor.tenantHint')"
        :errors="errors[`rule-${draft.id}-tenant_public_id`]"
      >
        <Input
          v-bind="control"
          v-model="draft.tenant_public_id"
          autocomplete="off"
          class="min-h-11"
        />
      </FormField>
      <FormField
        v-if="draft.scope_type === 'role'"
        v-slot="{ control }"
        :id="`rule-${draft.id}-role_code`"
        :label="t('flags.editor.roleCode')"
        :hint="t('flags.editor.roleHint')"
        :errors="errors[`rule-${draft.id}-role_code`]"
      >
        <Input v-bind="control" v-model="draft.role_code" autocomplete="off" class="min-h-11" />
      </FormField>
      <label class="flex min-h-11 items-center gap-2 text-sm">
        <input
          :id="`rule-${draft.id}-enabled`"
          v-model="draft.enabled"
          type="checkbox"
          class="accent-primary size-5"
        />
        {{ t('flags.editor.enabled') }}
      </label>
      <Button type="button" variant="outline" class="min-h-11 self-start" @click="remove(draft.id)">
        {{ t('flags.editor.remove', { n: index + 1 }) }}
      </Button>
    </fieldset>

    <div class="flex flex-wrap items-end gap-2">
      <label class="flex flex-col gap-1.5 text-sm">
        {{ t('flags.editor.newScope') }}
        <select
          v-model="added"
          class="border-input bg-background focus-visible:ring-ring/50 min-h-11 rounded-md border px-3 outline-none focus-visible:ring-3"
          data-testid="rule-new-scope"
        >
          <option v-for="scope in SCOPE_TYPES" :key="scope" :value="scope">
            {{ t(`flags.scope.${scope}`) }}
          </option>
        </select>
      </label>
      <Button type="button" variant="outline" class="min-h-11" data-testid="rule-add" @click="add">
        {{ t('flags.editor.add') }}
      </Button>
    </div>

    <ul v-if="ruleErrors.length" role="alert" class="text-destructive text-sm">
      <li v-for="(message, index) in ruleErrors" :key="index">{{ message }}</li>
    </ul>
    <FlagImpactPanel v-if="preview" :impact="preview" :title="t('flags.impact.previewTitle')" />
    <FormField
      v-if="can('flag.gestionar')"
      v-slot="{ control }"
      id="flag-rules-reason"
      :label="t('tenantDetail.fields.reason')"
      :hint="t('tenantNew.reasonHint')"
      :errors="errors.reason"
    >
      <Textarea v-bind="control" v-model="reason" required />
    </FormField>
    <p v-if="formError" role="alert" class="text-destructive text-sm">{{ formError }}</p>
    <div class="flex flex-wrap gap-2">
      <Button
        type="button"
        variant="outline"
        class="min-h-11"
        data-testid="rules-preview"
        :aria-disabled="busy || undefined"
        @click="loadPreview"
      >
        {{ t('flags.editor.preview') }}
      </Button>
      <Button
        v-if="can('flag.gestionar')"
        type="submit"
        class="min-h-11"
        data-testid="rules-save"
        :aria-disabled="busy || undefined"
      >
        {{ t('flags.editor.save') }}
      </Button>
    </div>
    <div role="status" class="flex flex-col gap-2">
      <template v-if="saved">
        <p class="text-sm" data-testid="rules-saved">{{ t('flags.editor.saved') }}</p>
        <FlagImpactPanel :impact="saved" :title="t('flags.impact.resultTitle')" />
      </template>
    </div>
  </form>
</template>
