<script setup lang="ts">
/** P-14 (`CA-BOUI-026`, `REQ-BO-001`): cambio de `slug`, con aviso de efectos, motivo y reautenticación (`api.md §2.5`). */
import { ref } from 'vue'

import { changeSlug } from '@/api/tenants'
import type { Tenant } from '@/api/types'
import { Alert, AlertDescription } from '@/components/ui/alert'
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
const slug = ref('')
const reason = ref('')
const notice = ref<string | null>(null)
const { busy, errors, formError, focusInvalid, reset, run } = useFormSubmit()

async function submit(): Promise<void> {
  notice.value = null

  if (reason.value.trim() === '') {
    reset()
    errors.value = { reason: [t('tenantDetail.reasonRequired')] }
    await focusInvalid(form.value)

    return
  }

  await run(form.value, async () => {
    emit('updated', await changeSlug(props.tenant.public_id, slug.value, reason.value))
    notice.value = t('tenantSlug.saved', { slug: slug.value })
    slug.value = ''
    reason.value = ''
  })
}
</script>

<template>
  <section class="flex flex-col gap-3" aria-labelledby="tenant-slug-title">
    <h2 id="tenant-slug-title" class="font-semibold">{{ t('tenantSlug.title') }}</h2>
    <Alert data-testid="slug-warning">
      <AlertDescription>{{ t('tenantSlug.warning', { slug: tenant.slug }) }}</AlertDescription>
    </Alert>
    <form ref="form" class="flex flex-col gap-4" novalidate @submit.prevent="submit">
      <FormField
        v-slot="{ control }"
        id="slug-new"
        :label="t('tenantSlug.newSlug')"
        :hint="t('tenantNew.slugHint')"
        :errors="errors.slug"
      >
        <Input
          v-bind="control"
          v-model="slug"
          autocapitalize="none"
          spellcheck="false"
          maxlength="63"
          class="min-h-11"
          required
        />
      </FormField>
      <FormField
        v-slot="{ control }"
        id="slug-reason"
        :label="t('tenantDetail.fields.reason')"
        :hint="t('tenantNew.reasonHint')"
        :errors="errors.reason"
      >
        <Textarea v-bind="control" v-model="reason" required />
      </FormField>
      <p v-if="formError" role="alert" class="text-destructive text-sm">{{ formError }}</p>
      <p role="status" class="text-sm">{{ notice }}</p>
      <Button type="submit" class="min-h-11 self-start" :aria-disabled="busy || undefined">
        {{ t('tenantSlug.submit') }}
      </Button>
    </form>
  </section>
</template>
