<script setup lang="ts">
/** P-06 (`RN-BO-08`): contraseña y código TOTP o de respaldo. Cerrar o cancelar no reintenta la operación original. */
import { ref, watch } from 'vue'

import { reauthenticate } from '@/api/auth'
import { genericErrorMessage, problemStatus } from '@/api/problem'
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
import { useT } from '@/i18n'
import FormField from '@/layouts/FormField.vue'
import SecondFactorField from '@/layouts/SecondFactorField.vue'
import { finishReauthentication, reauthenticationOpen } from './reauthentication'

const t = useT()
const password = ref('')
const code = ref('')
const recovery = ref(false)
const busy = ref(false)
const error = ref<string | null>(null)

watch(reauthenticationOpen, () => {
  password.value = ''
  code.value = ''
  recovery.value = false
  error.value = null
})

async function submit(): Promise<void> {
  if (busy.value) {
    return
  }

  busy.value = true
  error.value = null

  try {
    const value = code.value.trim()
    await reauthenticate(
      password.value,
      recovery.value ? { recovery_code: value } : { code: value },
    )
    finishReauthentication(true)
  } catch (cause) {
    code.value = ''
    error.value = problemStatus(cause) === 401 ? t('reauth.invalid') : genericErrorMessage(cause, t)
  } finally {
    busy.value = false
  }
}

function onOpenChange(open: boolean): void {
  if (!open) {
    finishReauthentication(false)
  }
}
</script>

<template>
  <Dialog :open="reauthenticationOpen" @update:open="onOpenChange">
    <DialogContent :close-label="t('common.close')" data-testid="reauth-dialog">
      <DialogHeader>
        <DialogTitle>{{ t('reauth.title') }}</DialogTitle>
        <DialogDescription>{{ t('reauth.intro') }}</DialogDescription>
      </DialogHeader>
      <form class="flex flex-col gap-4" novalidate @submit.prevent="submit">
        <FormField v-slot="{ control }" id="reauth-password" :label="t('fields.password')">
          <Input
            v-bind="control"
            v-model="password"
            type="password"
            autocomplete="current-password"
            class="min-h-11"
            required
          />
        </FormField>
        <SecondFactorField
          id="reauth-code"
          v-model="code"
          v-model:recovery="recovery"
          :hint="t('reauth.codeHint')"
        />
        <p v-if="error" role="alert" class="text-destructive text-sm">{{ error }}</p>
        <DialogFooter>
          <Button
            type="button"
            variant="outline"
            class="min-h-11"
            data-testid="reauth-cancel"
            @click="onOpenChange(false)"
          >
            {{ t('common.cancel') }}
          </Button>
          <Button type="submit" class="min-h-11" :aria-disabled="busy || undefined">{{
            t('reauth.submit')
          }}</Button>
        </DialogFooter>
      </form>
    </DialogContent>
  </Dialog>
</template>
