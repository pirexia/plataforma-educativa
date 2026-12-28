<script setup lang="ts">
/**
 * P-02 y P-03 (`CA-BOUI-005`, `REQ-BO-007`): credenciales y código TOTP o de respaldo. La plataforma responde `200` con `mfa_required` o
 * `mfa_enrollment_required`. El mensaje de credenciales es el mismo exista o no la cuenta.
 */
import { nextTick, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'

import { login, verifyMfa } from '@/api/auth'
import { fieldErrors, genericErrorMessage, problemStatus } from '@/api/problem'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { useT } from '@/i18n'
import FormField from '@/layouts/FormField.vue'
import SecondFactorField from '@/layouts/SecondFactorField.vue'
import { safeRedirect } from '@/router/redirect'

const t = useT()
const route = useRoute()
const router = useRouter()

const step = ref<'credentials' | 'code'>('credentials')
const email = ref('')
const password = ref('')
const code = ref('')
const recovery = ref(false)
const busy = ref(false)
const errors = ref<Record<string, string[]>>({})
const formError = ref<string | null>(null)

async function focus(id: string): Promise<void> {
  await nextTick()
  document.getElementById(id)?.focus()
}

async function submitCredentials(): Promise<void> {
  if (busy.value) {
    return
  }

  busy.value = true
  errors.value = {}
  formError.value = null

  try {
    const result = await login(email.value, password.value)

    password.value = ''

    if (result.mfa_required) {
      step.value = 'code'
      await focus('login-code')
    } else {
      // Sin factor confirmado la sesión solo alcanza el alta del segundo factor (`RN-BO-05`).
      await router.push(result.mfa_enrollment_required ? { name: 'enrol' } : '/')
    }
  } catch (cause) {
    errors.value = fieldErrors(cause)
    formError.value =
      problemStatus(cause) === 401
        ? t('login.invalidCredentials')
        : problemStatus(cause) === 422
          ? null
          : genericErrorMessage(cause, t)
  } finally {
    busy.value = false
  }
}

async function submitCode(): Promise<void> {
  if (busy.value) {
    return
  }

  busy.value = true
  formError.value = null

  try {
    const value = code.value.trim()
    await verifyMfa(recovery.value ? { recovery_code: value } : { code: value })
    await router.push(safeRedirect(route.query.redirect))
  } catch (cause) {
    code.value = ''
    formError.value =
      problemStatus(cause) === 401
        ? t(recovery.value ? 'login.invalidRecoveryCode' : 'login.invalidCode')
        : genericErrorMessage(cause, t)
  } finally {
    busy.value = false
  }
}

function back(): void {
  step.value = 'credentials'
  code.value = ''
  recovery.value = false
  formError.value = null
  void focus('login-email')
}
</script>

<template>
  <div class="mx-auto flex max-w-sm flex-col gap-4">
    <h1 class="text-xl font-semibold">
      {{ step === 'code' ? t('login.codeTitle') : t('login.title') }}
    </h1>
    <p
      v-if="route.query.expired || route.query.activated"
      role="status"
      class="border-border bg-muted rounded-md border px-3 py-2 text-sm"
    >
      {{ route.query.expired ? t('login.expired') : t('login.activated') }}
    </p>

    <form
      v-if="step === 'credentials'"
      class="flex flex-col gap-4"
      novalidate
      @submit.prevent="submitCredentials"
    >
      <FormField
        v-slot="{ control }"
        id="login-email"
        :label="t('fields.email')"
        :errors="errors.email"
      >
        <Input
          v-bind="control"
          v-model="email"
          type="email"
          autocomplete="username"
          class="min-h-11"
          required
        />
      </FormField>
      <FormField
        v-slot="{ control }"
        id="login-password"
        :label="t('fields.password')"
        :errors="errors.password"
      >
        <Input
          v-bind="control"
          v-model="password"
          type="password"
          autocomplete="current-password"
          class="min-h-11"
          required
        />
      </FormField>
      <p v-if="formError" role="alert" class="text-destructive text-sm">{{ formError }}</p>
      <Button type="submit" class="min-h-11" :aria-disabled="busy || undefined">{{
        t('login.submit')
      }}</Button>
    </form>

    <form v-else class="flex flex-col gap-4" novalidate @submit.prevent="submitCode">
      <p class="text-muted-foreground text-sm">
        {{ t(recovery ? 'login.recoveryIntro' : 'login.codeIntro') }}
      </p>
      <SecondFactorField id="login-code" v-model="code" v-model:recovery="recovery" />
      <p v-if="formError" role="alert" class="text-destructive text-sm">{{ formError }}</p>
      <Button type="submit" class="min-h-11" :aria-disabled="busy || undefined">{{
        t('login.verify')
      }}</Button>
      <Button type="button" variant="ghost" class="min-h-11" @click="back">
        {{ t('login.back') }}
      </Button>
    </form>
  </div>
</template>
