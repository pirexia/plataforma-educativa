<script setup lang="ts">
/**
 * P-32 (`CA-BOUI-033`, `REQ-BO-002`, `RN-BO-79` a `-81`): operación masiva sobre la selección explícita del inventario, una
 * dirección por lote. La vista previa es obligatoria y caduca si cambia cualquier dato. Los dos `202` se distinguen: con
 * `dual_authorization` **nada** se ha aplicado. Una `Idempotency-Key` por intento (mismo criterio que el alta de centro).
 */
import { computed, nextTick, onMounted, ref, shallowRef, watch } from 'vue'

import { ApiError, newIdempotencyKey } from '@/api/client'
import { createRollout, listModules, previewRollout } from '@/api/modules'
import { genericErrorMessage } from '@/api/problem'
import type { ModuleDefinition, ModulePreview, ModuleRolloutResult } from '@/api/types'
import { Alert, AlertDescription } from '@/components/ui/alert'
import { Button } from '@/components/ui/button'
import { Textarea } from '@/components/ui/textarea'
import { useT } from '@/i18n'
import { byTestId, focusWhenRendered } from '@/layouts/focus'
import FormField from '@/layouts/FormField.vue'
import { can } from '@/session/session'
import { useFormSubmit } from '../tenants/useFormSubmit'
import ModulePreviewPanel from './ModulePreviewPanel.vue'
import { useModuleNames } from './names'
import { clearSelection, selectedTenants, setSelected } from './selection'

/** Sin resultado conocido: el reintento conserva la clave (`ADR-038 §8`). */
const UNKNOWN_OUTCOME = [0, 409, 502, 503, 504]

const t = useT()
const { name } = useModuleNames()
const form = ref<HTMLFormElement | null>(null)
const outcome = ref<HTMLElement | null>(null)
const modules = shallowRef<ModuleDefinition[]>([])
const moduleCode = ref('')
const direction = ref<'contract' | 'decontract'>('contract')
const cascade = ref(false)
const reason = ref('')
const preview = shallowRef<ModulePreview | null>(null)
const previewSize = ref(0)
const previewBusy = ref(false)
const result = shallowRef<ModuleRolloutResult | null>(null)
const { busy, errors, formError, focusInvalid, reset, run } = useFormSubmit()
let attempt: { key: string; body: string } | null = null
let sequence = 0

const ids = computed(() => selectedTenants.value.map((tenant) => tenant.publicId))
const options = computed(() => modules.value.filter((module) => !module.essential))
const selectClass =
  'border-input bg-background focus-visible:ring-ring/50 aria-invalid:border-destructive min-h-11 w-full rounded-md border px-3 text-sm outline-none focus-visible:ring-3'

onMounted(async () => {
  try {
    modules.value = await listModules()
  } catch (cause) {
    formError.value = genericErrorMessage(cause, t)
  }
})

// Cualquier cambio invalida la vista previa: hay que pedirla de nuevo.
watch([moduleCode, direction, cascade, () => ids.value.join(',')], () => {
  sequence++
  preview.value = null
  previewBusy.value = false
})

/** Quitar un centro retira su botón: el foco va al siguiente o, sin ninguno, al texto que lo explica. */
async function removeTenant(tenant: (typeof selectedTenants.value)[number]): Promise<void> {
  const index = selectedTenants.value.findIndex((item) => item.publicId === tenant.publicId)

  setSelected(tenant, false)
  await focusWhenRendered(() => {
    const buttons = document.querySelectorAll<HTMLElement>('[data-testid="rollout-tenants"] button')

    return buttons[Math.min(index, buttons.length - 1)] ?? byTestId('rollout-no-selection')()
  })
}

const input = () => ({
  module_code: moduleCode.value,
  enabled: direction.value === 'contract',
  cascade: cascade.value,
  tenant_public_ids: ids.value,
})

async function loadPreview(): Promise<void> {
  reset()

  if (moduleCode.value === '') {
    errors.value = { module_code: [t('moduleRollout.moduleRequired')] }
    await focusInvalid(form.value)

    return
  }

  const current = ++sequence
  const size = ids.value.length

  previewBusy.value = true

  try {
    const value = await previewRollout(input())

    if (current === sequence) {
      preview.value = value
      previewSize.value = size
    }
  } catch (cause) {
    if (current === sequence) {
      formError.value = genericErrorMessage(cause, t)
    }
  } finally {
    if (current === sequence) {
      previewBusy.value = false
    }
  }
}

async function submit(): Promise<void> {
  if (preview.value === null || ids.value.length === 0) {
    return
  }

  if (reason.value.trim() === '') {
    reset()
    errors.value = { reason: [t('tenantDetail.reasonRequired')] }
    await focusInvalid(form.value)

    return
  }

  const body = JSON.stringify({ ...input(), reason: reason.value })

  if (attempt?.body !== body) {
    attempt = { key: newIdempotencyKey(), body }
  }

  const { key } = attempt

  const sent = await run(
    form.value,
    async () => {
      result.value = await createRollout(JSON.parse(body), key)
    },
    (cause) => {
      if (cause instanceof ApiError && !UNKNOWN_OUTCOME.includes(cause.status)) {
        attempt = null
      }
    },
  )

  if (sent) {
    attempt = null
    clearSelection()
    await nextTick()
    outcome.value?.focus()
  }
}
</script>

<template>
  <div class="mx-auto flex max-w-2xl flex-col gap-4">
    <RouterLink :to="{ name: 'tenants' }" class="text-primary-on-background self-start underline">
      {{ t('tenantNew.toList') }}
    </RouterLink>
    <h1 class="text-xl font-semibold">{{ t('moduleRollout.title') }}</h1>

    <div
      v-if="result"
      ref="outcome"
      tabindex="-1"
      role="status"
      class="flex flex-col gap-2 outline-none"
      data-testid="rollout-result"
      :data-type="result.type"
    >
      <template v-if="result.type === 'module_rollout'">
        <p>{{ t('moduleRollout.queued', { count: result.tenants }) }}</p>
      </template>
      <template v-else>
        <p>{{ t('moduleRollout.pending') }}</p>
        <RouterLink
          v-if="can('autorizacion.leer')"
          :to="{ name: 'dual-authorization', params: { id: result.public_id } }"
          class="text-primary-on-background underline"
          data-testid="rollout-pending-link"
          >{{ t('tenantTransitions.pendingLink') }}</RouterLink
        >
      </template>
    </div>

    <p
      v-else-if="selectedTenants.length === 0"
      tabindex="-1"
      class="outline-none"
      data-testid="rollout-no-selection"
    >
      {{ t('moduleRollout.noSelection') }}
    </p>

    <form v-else ref="form" class="flex flex-col gap-4" novalidate @submit.prevent="submit">
      <section aria-labelledby="rollout-tenants-title" class="flex flex-col gap-2">
        <h2 id="rollout-tenants-title" class="font-semibold">
          {{ t('moduleRollout.selected', { count: selectedTenants.length }) }}
        </h2>
        <ul class="flex flex-col gap-1 text-sm" data-testid="rollout-tenants">
          <li
            v-for="tenant in selectedTenants"
            :key="tenant.publicId"
            class="flex flex-wrap items-center justify-between gap-2"
          >
            <span class="break-words">{{ tenant.name }}</span>
            <Button
              type="button"
              variant="outline"
              class="min-h-11"
              :aria-label="t('moduleRollout.removeNamed', { name: tenant.name })"
              @click="removeTenant(tenant)"
            >
              {{ t('moduleRollout.remove') }}
            </Button>
          </li>
        </ul>
      </section>

      <FormField
        v-slot="{ control }"
        id="rollout-module"
        :label="t('moduleRollout.module')"
        :errors="errors.module_code"
      >
        <select v-bind="control" v-model="moduleCode" :class="selectClass">
          <option value="">{{ t('tenantNew.choose') }}</option>
          <option v-for="module in options" :key="module.code" :value="module.code">
            {{ name(module.code) }}
          </option>
        </select>
      </FormField>
      <fieldset class="flex flex-col gap-1">
        <legend class="text-sm font-medium">{{ t('moduleRollout.direction') }}</legend>
        <label class="flex min-h-11 items-center gap-2 text-sm">
          <input
            v-model="direction"
            type="radio"
            name="rollout-direction"
            value="contract"
            class="accent-primary size-5"
          />
          {{ t('tenantModules.contract') }}
        </label>
        <label class="flex min-h-11 items-center gap-2 text-sm">
          <input
            v-model="direction"
            type="radio"
            name="rollout-direction"
            value="decontract"
            class="accent-primary size-5"
          />
          {{ t('tenantModules.decontract') }}
        </label>
      </fieldset>
      <label
        v-if="cascade || preview?.cascaded_dependencies.length"
        class="flex min-h-11 items-center gap-2 text-sm"
      >
        <input
          v-model="cascade"
          type="checkbox"
          class="accent-primary size-5"
          data-testid="rollout-cascade"
        />
        {{
          t(
            direction === 'contract'
              ? 'tenantModules.cascadeContract'
              : 'tenantModules.cascadeDecontract',
          )
        }}
      </label>
      <FormField
        v-slot="{ control }"
        id="rollout-reason"
        :label="t('tenantDetail.fields.reason')"
        :hint="t('tenantNew.reasonHint')"
        :errors="errors.reason"
      >
        <Textarea v-bind="control" v-model="reason" required />
      </FormField>

      <Button
        type="button"
        variant="outline"
        class="min-h-11 self-start"
        data-testid="rollout-preview"
        :aria-disabled="previewBusy || undefined"
        @click="loadPreview"
      >
        {{ t('moduleRollout.preview') }}
      </Button>
      <p v-if="previewBusy" role="status" class="text-sm">{{ t('modulePreview.loading') }}</p>
      <template v-if="preview">
        <ModulePreviewPanel :preview="preview" />
        <p class="text-sm" role="status" data-testid="rollout-affected">
          {{
            t('moduleRollout.affected', { affected: preview.affected_tenants, total: previewSize })
          }}
        </p>
        <Alert v-if="preview.affected_tenants < previewSize" data-testid="rollout-skipped">
          <AlertDescription>{{ t('moduleRollout.skipped') }}</AlertDescription>
        </Alert>
      </template>
      <Alert v-if="direction === 'decontract'">
        <AlertDescription>{{ t('moduleRollout.decontractNotice') }}</AlertDescription>
      </Alert>

      <p v-if="formError" role="alert" class="text-destructive text-sm">{{ formError }}</p>
      <p v-if="errors.tenant_public_ids" class="text-destructive text-sm">
        {{ errors.tenant_public_ids.join(' ') }}
      </p>
      <Button
        type="submit"
        class="min-h-11"
        data-testid="rollout-submit"
        :aria-disabled="busy || !preview || undefined"
        :aria-describedby="preview ? undefined : 'rollout-preview-required'"
      >
        {{ t('moduleRollout.submit') }}
      </Button>
      <p v-if="!preview" id="rollout-preview-required" class="text-muted-foreground text-sm">
        {{ t('moduleRollout.previewRequired') }}
      </p>
    </form>
  </div>
</template>
