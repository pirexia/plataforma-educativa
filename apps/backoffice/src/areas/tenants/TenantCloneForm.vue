<script setup lang="ts">
/**
 * P-16 (`CA-BOUI-025`, `REQ-BO-001`): clonar. La misma regla de `Idempotency-Key` que el alta: se conserva mientras el resultado
 * sea desconocido y el cuerpo no cambie. Muestra `copied` y `not_copied` de la respuesta (`CA-BO-123`).
 */
import { nextTick, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import { ApiError, newIdempotencyKey } from '@/api/client'
import { cloneTenant } from '@/api/tenants'
import type { ClonedTenant, NewClone, Tenant } from '@/api/types'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Textarea } from '@/components/ui/textarea'
import { useT } from '@/i18n'
import { byTestId, focusWhenRendered } from '@/layouts/focus'
import FormField from '@/layouts/FormField.vue'
import { useFormSubmit } from './useFormSubmit'

const UNKNOWN_OUTCOME = [0, 409, 502, 503, 504]

const props = defineProps<{ tenant: Tenant }>()
const emit = defineEmits<{ cloned: [] }>()

const t = useT()
const { te } = useI18n()
const form = ref<HTMLFormElement | null>(null)
const open = ref(false)
const result = ref<ClonedTenant | null>(null)
const resultHeading = ref<HTMLElement | null>(null)
const values = reactive<NewClone>({
  name: '',
  slug: '',
  reason: '',
  administrator: { email: '', given_name: '', family_name: '' },
})
const { busy, errors, formError, run } = useFormSubmit()

let attempt: { key: string; body: string } | null = null

/** Los códigos con punto (`settings.fiscales`) son rutas anidadas del catálogo; uno desconocido se muestra en crudo. */
const itemLabel = (code: string) =>
  te(`tenantClone.items.${code}`) ? t(`tenantClone.items.${code}`) : code

async function start(): Promise<void> {
  open.value = true
  await focusWhenRendered(() => document.getElementById('clone-name'))
}

async function cancel(): Promise<void> {
  open.value = false
  await focusWhenRendered(byTestId('clone-open'))
}

async function submit(): Promise<void> {
  const body = JSON.stringify(values)

  if (attempt?.body !== body) {
    attempt = { key: newIdempotencyKey(), body }
  }

  const { key } = attempt
  const done = await run(
    form.value,
    async () => {
      result.value = await cloneTenant(props.tenant.public_id, JSON.parse(body) as NewClone, key)
    },
    (cause) => {
      if (cause instanceof ApiError && !UNKNOWN_OUTCOME.includes(cause.status)) {
        attempt = null
      }
    },
  )

  if (done) {
    attempt = null
    emit('cloned')
    await nextTick()
    resultHeading.value?.focus()
  }
}
</script>

<template>
  <section class="flex flex-col gap-3" aria-labelledby="tenant-clone-title">
    <h2 id="tenant-clone-title" class="font-semibold">{{ t('tenantClone.title') }}</h2>

    <div v-if="result" class="flex flex-col gap-3" data-testid="tenant-cloned">
      <h3 ref="resultHeading" tabindex="-1" class="font-medium outline-none">
        {{ t('tenantNew.created', { name: result.name }) }}
      </h3>
      <div>
        <p class="text-sm font-medium">{{ t('tenantClone.copied') }}</p>
        <ul class="list-disc pl-5 text-sm" data-testid="clone-copied">
          <li v-for="code in result.cloned_from.copied" :key="code">{{ itemLabel(code) }}</li>
        </ul>
      </div>
      <div>
        <p class="text-sm font-medium">{{ t('tenantClone.notCopied') }}</p>
        <ul class="list-disc pl-5 text-sm" data-testid="clone-not-copied">
          <li v-for="code in result.cloned_from.not_copied" :key="code">{{ itemLabel(code) }}</li>
        </ul>
      </div>
      <RouterLink
        :to="{ name: 'tenant-detail', params: { id: result.public_id } }"
        class="text-primary-on-background underline"
      >
        {{ t('tenantClone.toClone') }}
      </RouterLink>
    </div>

    <Button
      v-else-if="!open"
      type="button"
      variant="outline"
      class="min-h-11 self-start"
      data-testid="clone-open"
      @click="start"
    >
      {{ t('tenantClone.open') }}
    </Button>

    <form
      v-else
      ref="form"
      class="flex flex-col gap-4"
      data-testid="clone-form"
      novalidate
      @submit.prevent="submit"
    >
      <p class="text-muted-foreground text-sm">{{ t('tenantClone.intro') }}</p>
      <FormField
        v-slot="{ control }"
        id="clone-name"
        :label="t('tenantNew.fields.name')"
        :errors="errors.name"
      >
        <Input v-bind="control" v-model="values.name" class="min-h-11" required />
      </FormField>
      <FormField
        v-slot="{ control }"
        id="clone-slug"
        :label="t('tenantNew.fields.slug')"
        :hint="t('tenantNew.slugHint')"
        :errors="errors.slug"
      >
        <Input
          v-bind="control"
          v-model="values.slug"
          autocapitalize="none"
          spellcheck="false"
          maxlength="63"
          class="min-h-11"
          required
        />
      </FormField>
      <FormField
        v-slot="{ control }"
        id="clone-reason"
        :label="t('tenantDetail.fields.reason')"
        :hint="t('tenantNew.reasonHint')"
        :errors="errors.reason"
      >
        <Textarea v-bind="control" v-model="values.reason" required />
      </FormField>
      <FormField
        v-slot="{ control }"
        id="clone-email"
        :label="t('fields.email')"
        :errors="errors['administrator.email']"
      >
        <Input
          v-bind="control"
          v-model="values.administrator.email"
          type="email"
          autocomplete="off"
          class="min-h-11"
          required
        />
      </FormField>
      <FormField
        v-slot="{ control }"
        id="clone-given-name"
        :label="t('tenantNew.fields.givenName')"
        :errors="errors['administrator.given_name']"
      >
        <Input
          v-bind="control"
          v-model="values.administrator.given_name"
          autocomplete="off"
          class="min-h-11"
          required
        />
      </FormField>
      <FormField
        v-slot="{ control }"
        id="clone-family-name"
        :label="t('tenantNew.fields.familyName')"
        :errors="errors['administrator.family_name']"
      >
        <Input
          v-bind="control"
          v-model="values.administrator.family_name"
          autocomplete="off"
          class="min-h-11"
          required
        />
      </FormField>
      <p v-if="errors.source" role="alert" class="text-destructive text-sm">
        {{ errors.source.join(' ') }}
      </p>
      <p v-if="formError" role="alert" class="text-destructive text-sm">{{ formError }}</p>
      <div class="flex flex-wrap gap-2">
        <Button type="submit" class="min-h-11" :aria-disabled="busy || undefined">
          {{ t('tenantClone.submit') }}
        </Button>
        <Button type="button" variant="outline" class="min-h-11" @click="cancel">
          {{ t('common.cancel') }}
        </Button>
      </div>
    </form>
  </section>
</template>
