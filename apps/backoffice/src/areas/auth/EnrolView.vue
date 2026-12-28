<script setup lang="ts">
/**
 * P-04 (`CA-BOUI-006`, `RN-BO-05`): alta obligatoria del segundo factor. Los códigos de respaldo se muestran una sola vez y no
 * se guardan en el cliente (`CA-BOUI-009`).
 */
import { computed, nextTick, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'

import { confirmMfaFactor, createMfaFactor, type MfaFactor } from '@/api/auth'
import { fieldErrors, genericErrorMessage } from '@/api/problem'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { useT } from '@/i18n'
import { byTestId, focusWhenRendered } from '@/layouts/focus'
import FormField from '@/layouts/FormField.vue'
import QrCode from './QrCode.vue'

const t = useT()
const router = useRouter()

const factor = ref<MfaFactor | null>(null)
const code = ref('')
const recoveryCodes = ref<string[] | null>(null)
const busy = ref(false)
const errors = ref<Record<string, string[]>>({})
const formError = ref<string | null>(null)
const codesHeading = ref<HTMLElement | null>(null)

const secret = computed(() =>
  factor.value === null ? '' : (new URL(factor.value.otpauth_uri).searchParams.get('secret') ?? ''),
)

async function retry(): Promise<void> {
  await start()
  // Si vuelve a fallar, el botón de reintento se ha vuelto a pintar: el foco vuelve a él.
  await focusWhenRendered(() => document.getElementById('enrol-code') ?? byTestId('enrol-retry')())
}

async function start(): Promise<void> {
  formError.value = null

  try {
    factor.value = await createMfaFactor()
  } catch (cause) {
    formError.value = genericErrorMessage(cause, t)
  }
}

onMounted(start)

async function confirm(): Promise<void> {
  if (factor.value === null || busy.value) {
    return
  }

  busy.value = true
  errors.value = {}
  formError.value = null

  try {
    recoveryCodes.value = (
      await confirmMfaFactor(factor.value.public_id, code.value.trim())
    ).recovery_codes
    factor.value = null
    code.value = ''
    await nextTick()
    codesHeading.value?.focus()
  } catch (cause) {
    errors.value = fieldErrors(cause)

    if (!errors.value.code) {
      formError.value = genericErrorMessage(cause, t)
    }
  } finally {
    busy.value = false
  }
}

async function finish(): Promise<void> {
  recoveryCodes.value = null
  await router.push('/')
}
</script>

<template>
  <div class="mx-auto flex max-w-md flex-col gap-4">
    <h1 class="text-xl font-semibold">{{ t('enrol.title') }}</h1>

    <section v-if="recoveryCodes" class="flex flex-col gap-3">
      <h2 ref="codesHeading" tabindex="-1" class="font-semibold outline-none">
        {{ t('enrol.codesTitle') }}
      </h2>
      <p class="text-sm">{{ t('enrol.codesWarning') }}</p>
      <ul class="border-border grid grid-cols-2 gap-2 rounded-md border p-3 font-mono text-sm">
        <li v-for="recoveryCode in recoveryCodes" :key="recoveryCode" data-testid="recovery-code">
          {{ recoveryCode }}
        </li>
      </ul>
      <Button class="min-h-11" @click="finish">{{ t('enrol.codesSaved') }}</Button>
    </section>

    <template v-else-if="factor">
      <p class="text-sm">{{ t('enrol.intro') }}</p>
      <QrCode :value="factor.otpauth_uri" :label="t('enrol.qrLabel')" />
      <p class="text-sm">{{ t('enrol.manualKey') }}</p>
      <p class="bg-muted rounded-md p-3 font-mono text-sm break-all" data-testid="totp-secret">
        {{ secret }}
      </p>
      <form class="flex flex-col gap-4" novalidate @submit.prevent="confirm">
        <FormField
          v-slot="{ control }"
          id="enrol-code"
          :label="t('fields.totp')"
          :errors="errors.code"
        >
          <Input
            v-bind="control"
            v-model="code"
            inputmode="numeric"
            autocomplete="one-time-code"
            maxlength="6"
            class="min-h-11"
            required
          />
        </FormField>
        <p v-if="formError" role="alert" class="text-destructive text-sm">{{ formError }}</p>
        <Button type="submit" class="min-h-11" :aria-disabled="busy || undefined">{{
          t('enrol.confirm')
        }}</Button>
      </form>
    </template>

    <template v-else>
      <p v-if="formError" role="alert" class="text-destructive text-sm">{{ formError }}</p>
      <Button
        v-if="formError"
        variant="outline"
        class="min-h-11"
        data-testid="enrol-retry"
        @click="retry"
      >
        {{ t('shell.states.error.retry') }}
      </Button>
      <p v-else role="status">{{ t('shell.states.loading') }}</p>
    </template>
  </div>
</template>
