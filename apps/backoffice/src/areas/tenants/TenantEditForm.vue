<script setup lang="ts">
/** P-13 (`REQ-BO-001`): nombre y `suspension_message`. Sin motivo; solo se envía lo que cambia. */
import { ref, watch } from 'vue'

import { updateTenant } from '@/api/tenants'
import type { Tenant } from '@/api/types'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Textarea } from '@/components/ui/textarea'
import { useT } from '@/i18n'
import FormField from '@/layouts/FormField.vue'
import { useFormSubmit } from './useFormSubmit'

const props = defineProps<{ tenant: Tenant }>()
const emit = defineEmits<{ updated: [tenant: Tenant] }>()

const t = useT()
const form = ref<HTMLFormElement | null>(null)
const name = ref('')
const message = ref('')
const notice = ref<string | null>(null)
const { busy, errors, formError, run } = useFormSubmit()

watch(
  () => [props.tenant.name, props.tenant.suspension_message],
  () => {
    name.value = props.tenant.name
    message.value = props.tenant.suspension_message ?? ''
  },
  { immediate: true },
)

async function submit(): Promise<void> {
  notice.value = null

  const changes: { name?: string; suspension_message?: string | null } = {}

  if (name.value !== props.tenant.name) {
    changes.name = name.value
  }

  if (message.value !== (props.tenant.suspension_message ?? '')) {
    changes.suspension_message = message.value === '' ? null : message.value
  }

  if (Object.keys(changes).length === 0) {
    notice.value = t('tenantEdit.unchanged')

    return
  }

  await run(form.value, async () => {
    emit('updated', await updateTenant(props.tenant.public_id, changes))
    notice.value = t('tenantEdit.saved')
  })
}
</script>

<template>
  <section class="flex flex-col gap-3" aria-labelledby="tenant-edit-title">
    <h2 id="tenant-edit-title" class="font-semibold">{{ t('tenantEdit.title') }}</h2>
    <form ref="form" class="flex flex-col gap-4" novalidate @submit.prevent="submit">
      <FormField
        v-slot="{ control }"
        id="edit-name"
        :label="t('tenantNew.fields.name')"
        :errors="errors.name"
      >
        <Input v-bind="control" v-model="name" class="min-h-11" required />
      </FormField>
      <FormField
        v-slot="{ control }"
        id="edit-suspension-message"
        :label="t('tenantDetail.fields.suspensionMessage')"
        :hint="t('tenantEdit.messageHint')"
        :errors="errors.suspension_message"
      >
        <Textarea v-bind="control" v-model="message" />
      </FormField>
      <p v-if="formError" role="alert" class="text-destructive text-sm">{{ formError }}</p>
      <p role="status" class="text-sm">{{ notice }}</p>
      <Button type="submit" class="min-h-11 self-start" :aria-disabled="busy || undefined">
        {{ t('tenantEdit.submit') }}
      </Button>
    </form>
  </section>
</template>
