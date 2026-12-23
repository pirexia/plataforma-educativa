<script setup lang="ts">
/**
 * P-03 y P-06 (`REQ-BO-007`, issue #931): código TOTP o, a elección, código de respaldo de un solo uso. Cambiar de modo vacía
 * el campo.
 */
import { nextTick } from 'vue'

import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { useT } from '@/i18n'
import FormField from '@/layouts/FormField.vue'

const props = defineProps<{ id: string; hint?: string }>()
const code = defineModel<string>({ required: true })
const recovery = defineModel<boolean>('recovery', { required: true })

const t = useT()

async function toggle(): Promise<void> {
  recovery.value = !recovery.value
  code.value = ''
  await nextTick()
  document.getElementById(props.id)?.focus()
}
</script>

<template>
  <div class="flex flex-col gap-1.5">
    <FormField
      v-slot="{ control }"
      :id="id"
      :label="t(recovery ? 'fields.recoveryCode' : 'fields.totp')"
      :hint="recovery ? t('secondFactor.recoveryHint') : hint"
    >
      <Input
        v-bind="control"
        :key="recovery ? 'recovery' : 'totp'"
        v-model="code"
        :inputmode="recovery ? 'text' : 'numeric'"
        :autocomplete="recovery ? 'off' : 'one-time-code'"
        :autocapitalize="recovery ? 'characters' : 'off'"
        spellcheck="false"
        :maxlength="recovery ? 20 : 6"
        class="min-h-11"
        required
      />
    </FormField>
    <Button
      type="button"
      variant="link"
      class="min-h-11 self-start px-0"
      data-testid="second-factor-toggle"
      @click="toggle"
    >
      {{ t(recovery ? 'secondFactor.useTotp' : 'secondFactor.useRecovery') }}
    </Button>
  </div>
</template>
