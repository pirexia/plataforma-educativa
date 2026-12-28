<script setup lang="ts">
/**
 * P-52 (`CA-BOUI-041`, `REQ-BO-005`): interruptor `activo`/`forced_off` con motivo. Apagar es el freno de emergencia y va sin
 * reautenticación; encender la pide el servidor con un `403` que atiende el cliente HTTP (`api.md §2.12`).
 */
import { computed, nextTick, ref } from 'vue'

import { putFlagState } from '@/api/flags'
import type { FeatureFlagDetail, FlagStatus } from '@/api/types'
import { Button } from '@/components/ui/button'
import { Textarea } from '@/components/ui/textarea'
import { useT } from '@/i18n'
import { byTestId, focusWhenRendered } from '@/layouts/focus'
import FormField from '@/layouts/FormField.vue'
import { useFormSubmit } from '../tenants/useFormSubmit'

const props = defineProps<{ flag: FeatureFlagDetail }>()
const emit = defineEmits<{ changed: [] }>()

const t = useT()
const form = ref<HTMLFormElement | null>(null)
const open = ref(false)
const reason = ref('')
const notice = ref<FlagStatus | null>(null)
const noticeBox = ref<HTMLElement | null>(null)
const target = computed<FlagStatus>(() =>
  props.flag.status === 'activo' ? 'forced_off' : 'activo',
)
const { busy, errors, formError, focusInvalid, reset, run } = useFormSubmit()

async function start(): Promise<void> {
  open.value = true
  reason.value = ''
  notice.value = null
  reset()
  await nextTick()
  document.getElementById('flag-state-reason')?.focus()
}

async function cancel(): Promise<void> {
  open.value = false
  await focusWhenRendered(byTestId('flag-state-toggle'))
}

async function submit(): Promise<void> {
  if (reason.value.trim() === '') {
    reset()
    errors.value = { reason: [t('tenantDetail.reasonRequired')] }
    await focusInvalid(form.value)

    return
  }

  const status = target.value

  await run(form.value, async () => {
    await putFlagState(props.flag.key, status, reason.value.trim())
    open.value = false
    notice.value = status
    emit('changed')
    await focusWhenRendered(() => noticeBox.value)
  })
}
</script>

<template>
  <section class="flex flex-col gap-3" aria-labelledby="flag-state-title">
    <h2 id="flag-state-title" class="font-semibold">{{ t('flags.state.title') }}</h2>
    <Button
      v-if="!open"
      type="button"
      variant="outline"
      class="min-h-11 self-start"
      data-testid="flag-state-toggle"
      @click="start"
    >
      {{ t(`flags.state.actions.${target}`) }}
    </Button>
    <p
      ref="noticeBox"
      role="status"
      tabindex="-1"
      class="text-sm outline-none"
      data-testid="flag-state-notice"
    >
      {{ notice ? t(`flags.state.done.${notice}`) : '' }}
    </p>
    <form
      v-if="open"
      ref="form"
      class="flex flex-col gap-3"
      data-testid="flag-state-form"
      novalidate
      @submit.prevent="submit"
    >
      <p class="text-sm">{{ t(`flags.state.effects.${target}`) }}</p>
      <FormField
        v-slot="{ control }"
        id="flag-state-reason"
        :label="t('tenantDetail.fields.reason')"
        :hint="t('tenantNew.reasonHint')"
        :errors="errors.reason"
      >
        <Textarea v-bind="control" v-model="reason" required />
      </FormField>
      <p v-if="errors.key" role="alert" class="text-destructive text-sm">
        {{ errors.key.join(' ') }}
      </p>
      <p v-if="formError" role="alert" class="text-destructive text-sm">{{ formError }}</p>
      <div class="flex flex-wrap gap-2">
        <Button type="submit" class="min-h-11" :aria-disabled="busy || undefined">
          {{ t(`flags.state.actions.${target}`) }}
        </Button>
        <Button type="button" variant="outline" class="min-h-11" @click="cancel">
          {{ t('common.cancel') }}
        </Button>
      </div>
    </form>
  </section>
</template>
