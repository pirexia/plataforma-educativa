<script setup lang="ts">
/**
 * P-31 (`CA-BOUI-031`, `CA-BOUI-032`, `REQ-BO-002`): contratar o descontratar un módulo de un centro. La vista previa es
 * obligatoria antes de confirmar y `cascade` empieza desmarcado (`RN-BO-67`). La reautenticación de la descontratación la
 * dispara el `403` en el cliente HTTP.
 */
import { nextTick, onMounted, ref, shallowRef } from 'vue'

import { previewTenantModule, putTenantModule } from '@/api/modules'
import { genericErrorMessage } from '@/api/problem'
import type { ModuleChangeResult, ModulePreview } from '@/api/types'
import { Alert, AlertDescription } from '@/components/ui/alert'
import { Button } from '@/components/ui/button'
import { Textarea } from '@/components/ui/textarea'
import { useT } from '@/i18n'
import FormField from '@/layouts/FormField.vue'
import { useFormSubmit } from '../tenants/useFormSubmit'
import ModulePreviewPanel from './ModulePreviewPanel.vue'
import { useModuleNames } from './names'

const props = defineProps<{ tenantId: string; code: string; enabled: boolean }>()
const emit = defineEmits<{ done: [result: ModuleChangeResult]; cancel: []; failed: [] }>()

const t = useT()
const { name } = useModuleNames()
const form = ref<HTMLFormElement | null>(null)
const heading = ref<HTMLElement | null>(null)
const reason = ref('')
const cascade = ref(false)
const preview = shallowRef<ModulePreview | null>(null)
const previewError = ref<string | null>(null)
const { busy, errors, formError, focusInvalid, reset, run } = useFormSubmit()
let sequence = 0

async function loadPreview(): Promise<void> {
  const current = ++sequence

  preview.value = null
  previewError.value = null

  try {
    const value = await previewTenantModule(props.tenantId, {
      module_code: props.code,
      enabled: props.enabled,
      cascade: cascade.value,
    })

    if (current === sequence) {
      preview.value = value
    }
  } catch (cause) {
    if (current === sequence) {
      previewError.value = genericErrorMessage(cause, t)
    }
  }
}

onMounted(async () => {
  void loadPreview()
  await nextTick()
  heading.value?.focus()
})

/** El botón de reintento desaparece al pedir de nuevo la vista previa: el foco vuelve al título (WCAG 2.4.3). */
function retryPreview(): void {
  heading.value?.focus()
  void loadPreview()
}

async function submit(): Promise<void> {
  if (preview.value === null) {
    return
  }

  if (reason.value.trim() === '') {
    reset()
    errors.value = { reason: [t('tenantDetail.reasonRequired')] }
    await focusInvalid(form.value)

    return
  }

  await run(
    form.value,
    async () => {
      const result = await putTenantModule(props.tenantId, props.code, {
        enabled: props.enabled,
        reason: reason.value,
        cascade: cascade.value,
      })

      emit('done', result)
    },
    // Con un `409` la matriz que se ve puede no ser ya la real.
    (cause) => {
      if ((cause as { status?: number }).status === 409) {
        emit('failed')
      }
    },
  )
}
</script>

<template>
  <form
    ref="form"
    class="border-border flex flex-col gap-4 rounded-md border p-4"
    data-testid="module-form"
    aria-labelledby="module-form-title"
    novalidate
    @submit.prevent="submit"
  >
    <h2 id="module-form-title" ref="heading" tabindex="-1" class="font-semibold outline-none">
      {{
        t(enabled ? 'tenantModules.confirmContract' : 'tenantModules.confirmDecontract', {
          module: name(code),
        })
      }}
    </h2>
    <Alert v-if="!enabled">
      <AlertDescription>{{ t('tenantModules.decontractNotice') }}</AlertDescription>
    </Alert>
    <p v-if="previewError" role="alert" class="text-destructive text-sm">
      {{ previewError }}
      <Button type="button" variant="outline" class="min-h-11" @click="retryPreview">
        {{ t('shell.states.error.retry') }}
      </Button>
    </p>
    <ModulePreviewPanel v-if="preview" :preview="preview" />
    <p v-else-if="!previewError" role="status" class="text-sm">
      {{ t('modulePreview.loading') }}
    </p>
    <label
      v-if="cascade || preview?.cascaded_dependencies.length"
      class="flex min-h-11 items-center gap-2 text-sm"
    >
      <input
        v-model="cascade"
        type="checkbox"
        class="accent-primary size-5"
        data-testid="module-cascade"
        @change="loadPreview"
      />
      {{ t(enabled ? 'tenantModules.cascadeContract' : 'tenantModules.cascadeDecontract') }}
    </label>
    <FormField
      v-slot="{ control }"
      id="module-reason"
      :label="t('tenantDetail.fields.reason')"
      :hint="t('tenantNew.reasonHint')"
      :errors="errors.reason"
    >
      <Textarea v-bind="control" v-model="reason" required />
    </FormField>
    <p v-if="errors.module_code" class="text-destructive text-sm">
      {{ errors.module_code.join(' ') }}
    </p>
    <p v-if="formError" role="alert" class="text-destructive text-sm">{{ formError }}</p>
    <div class="flex flex-wrap gap-2">
      <Button type="submit" class="min-h-11" :aria-disabled="busy || !preview || undefined">
        {{ t(enabled ? 'tenantModules.contract' : 'tenantModules.decontract') }}
      </Button>
      <Button type="button" variant="outline" class="min-h-11" @click="emit('cancel')">
        {{ t('common.cancel') }}
      </Button>
    </div>
  </form>
</template>
