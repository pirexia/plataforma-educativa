<script setup lang="ts">
/** P-01 (`CA-BOUI-004`, `REQ-BO-007`): canje de la invitación. No abre sesión; un `410` no revela más. */
import { computed, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'

import { redeemInvitation } from '@/api/auth'
import { fieldErrors, genericErrorMessage, problemStatus } from '@/api/problem'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { useT } from '@/i18n'
import FormField from '@/layouts/FormField.vue'

const t = useT()
const route = useRoute()
const router = useRouter()

const password = ref('')
const confirmation = ref('')
const busy = ref(false)
const gone = ref(false)
const errors = ref<Record<string, string[]>>({})
const formError = ref<string | null>(null)
const token = computed(() => String(route.params.token ?? ''))

async function submit(): Promise<void> {
  if (busy.value) {
    return
  }

  busy.value = true
  errors.value = {}
  formError.value = null

  try {
    await redeemInvitation(token.value, password.value, confirmation.value)
    // `replace`: el token no se queda en el historial.
    await router.replace({ name: 'login', query: { activated: '1' } })
  } catch (cause) {
    if (problemStatus(cause) === 410) {
      gone.value = true
    } else {
      errors.value = fieldErrors(cause)

      if (!errors.value.password) {
        formError.value = genericErrorMessage(cause, t)
      }
    }
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <div class="mx-auto flex max-w-sm flex-col gap-4">
    <h1 class="text-xl font-semibold">{{ t('activate.title') }}</h1>

    <template v-if="gone">
      <p role="alert">{{ t('activate.gone') }}</p>
      <RouterLink :to="{ name: 'login' }" class="text-primary-on-background underline">
        {{ t('activate.toLogin') }}
      </RouterLink>
    </template>

    <form v-else class="flex flex-col gap-4" novalidate @submit.prevent="submit">
      <p class="text-muted-foreground text-sm">{{ t('activate.intro') }}</p>
      <FormField
        v-slot="{ control }"
        id="activate-password"
        :label="t('fields.newPassword')"
        :errors="errors.password"
      >
        <Input
          v-bind="control"
          v-model="password"
          type="password"
          autocomplete="new-password"
          class="min-h-11"
          required
        />
      </FormField>
      <FormField
        v-slot="{ control }"
        id="activate-confirmation"
        :label="t('fields.passwordConfirmation')"
      >
        <Input
          v-bind="control"
          v-model="confirmation"
          type="password"
          autocomplete="new-password"
          class="min-h-11"
          required
        />
      </FormField>
      <p v-if="formError" role="alert" class="text-destructive text-sm">{{ formError }}</p>
      <Button type="submit" class="min-h-11" :aria-disabled="busy || undefined">{{
        t('activate.submit')
      }}</Button>
    </form>
  </div>
</template>
