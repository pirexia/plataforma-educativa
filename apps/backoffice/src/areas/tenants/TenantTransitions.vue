<script setup lang="ts">
/**
 * P-15 (`CA-BOUI-020`, `CA-BOUI-021`, `REQ-BO-001`): solo las transiciones de la matriz para el estado actual y las capacidades.
 * Motivo obligatorio (`RN-BO-13`); el nombre exacto lo comprueba el servidor (`RN-BO-57`). La reautenticación de baja y
 * eliminación la dispara el `403` en el cliente HTTP.
 */
import { computed, nextTick, ref } from 'vue'

import { transitionTenant } from '@/api/tenants'
import type { Tenant, TransitionInput } from '@/api/types'
import { Alert, AlertDescription } from '@/components/ui/alert'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Textarea } from '@/components/ui/textarea'
import { useT } from '@/i18n'
import { byTestId, focusWhenRendered } from '@/layouts/focus'
import FormField from '@/layouts/FormField.vue'
import { can } from '@/session/session'
import { transitionsFrom, type Transition } from './transitions'
import { useFormSubmit } from './useFormSubmit'

const props = defineProps<{ tenant: Tenant }>()
const emit = defineEmits<{ changed: [] }>()

const t = useT()
const form = ref<HTMLFormElement | null>(null)
const available = computed(() => transitionsFrom(props.tenant.status, can))
const selected = ref<Transition | null>(null)
const reason = ref('')
const message = ref('')
const confirmationName = ref('')
const notice = ref<string | null>(null)
const pendingId = ref<string | null>(null)
const status = ref<HTMLElement | null>(null)
const { busy, errors, formError, focusInvalid, reset, run } = useFormSubmit()

async function select(transition: Transition): Promise<void> {
  selected.value = transition
  reason.value = ''
  message.value = ''
  confirmationName.value = ''
  notice.value = null
  pendingId.value = null
  reset()
  await nextTick()
  document.getElementById('transition-reason')?.focus()
}

async function cancel(): Promise<void> {
  const id = selected.value?.id

  selected.value = null
  await focusWhenRendered(byTestId(`transition-${id}`))
}

async function submit(): Promise<void> {
  const transition = selected.value

  if (transition === null) {
    return
  }

  if (reason.value.trim() === '') {
    reset()
    errors.value = { reason: [t('tenantDetail.reasonRequired')] }
    await focusInvalid(form.value)

    return
  }

  const input: TransitionInput = { to_status: transition.to, reason: reason.value }

  if (transition.id === 'suspend' && message.value !== '') {
    input.suspension_message = message.value
  }

  if (transition.id === 'delete') {
    input.confirmation_name = confirmationName.value
  }

  await run(
    form.value,
    async () => {
      const result = await transitionTenant(props.tenant.public_id, input)

      selected.value = null
      pendingId.value = result.authorizationId
      notice.value =
        result.authorizationId === null
          ? t('tenantTransitions.done')
          : t('tenantTransitions.pending')
      emit('changed')
      await focusWhenRendered(() => status.value)
    },
    // Con un `409` el estado que se ve ya no es el real.
    (cause) => {
      if ((cause as { status?: number }).status === 409) {
        emit('changed')
      }
    },
  )
}
</script>

<template>
  <section class="flex flex-col gap-3" aria-labelledby="tenant-transitions-title">
    <h2 id="tenant-transitions-title" class="font-semibold">{{ t('tenantTransitions.title') }}</h2>
    <p v-if="available.length === 0" class="text-muted-foreground text-sm">
      {{ t('tenantTransitions.none') }}
    </p>
    <div v-else class="flex flex-wrap gap-2">
      <Button
        v-for="transition in available"
        :key="transition.id"
        type="button"
        variant="outline"
        class="min-h-11"
        :aria-pressed="selected?.id === transition.id"
        :data-testid="`transition-${transition.id}`"
        @click="select(transition)"
      >
        {{ t(`tenantTransitions.actions.${transition.id}`) }}
      </Button>
    </div>
    <p
      ref="status"
      role="status"
      tabindex="-1"
      class="text-sm outline-none"
      :data-pending="pendingId !== null || undefined"
    >
      {{ notice }}
      <RouterLink
        v-if="pendingId !== null && can('autorizacion.leer')"
        :to="{ name: 'dual-authorization', params: { id: pendingId } }"
        class="text-primary-on-background underline"
        data-testid="transition-pending-link"
        >{{ t('tenantTransitions.pendingLink') }}</RouterLink
      >
    </p>
    <p v-if="formError" role="alert" class="text-destructive text-sm">{{ formError }}</p>

    <form
      v-if="selected"
      ref="form"
      class="flex flex-col gap-4"
      data-testid="transition-form"
      novalidate
      @submit.prevent="submit"
    >
      <Alert>
        <AlertDescription>{{ t(`tenantTransitions.effects.${selected.id}`) }}</AlertDescription>
      </Alert>
      <FormField
        v-slot="{ control }"
        id="transition-reason"
        :label="t('tenantDetail.fields.reason')"
        :hint="t('tenantNew.reasonHint')"
        :errors="errors.reason"
      >
        <Textarea v-bind="control" v-model="reason" required />
      </FormField>
      <FormField
        v-if="selected.id === 'suspend'"
        v-slot="{ control }"
        id="transition-message"
        :label="t('tenantDetail.fields.suspensionMessage')"
        :hint="t('tenantEdit.messageHint')"
        :errors="errors.suspension_message"
      >
        <Textarea v-bind="control" v-model="message" />
      </FormField>
      <FormField
        v-if="selected.id === 'delete'"
        v-slot="{ control }"
        id="transition-confirmation"
        :label="t('tenantTransitions.confirmationName')"
        :hint="t('tenantTransitions.confirmationHint', { name: tenant.name })"
        :errors="errors.confirmation_name"
      >
        <Input v-bind="control" v-model="confirmationName" autocomplete="off" class="min-h-11" />
      </FormField>
      <div class="flex flex-wrap gap-2">
        <Button type="submit" class="min-h-11" :aria-disabled="busy || undefined">
          {{ t(`tenantTransitions.actions.${selected.id}`) }}
        </Button>
        <Button type="button" variant="outline" class="min-h-11" @click="cancel">
          {{ t('common.cancel') }}
        </Button>
      </div>
    </form>
  </section>
</template>
