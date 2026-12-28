<script setup lang="ts">
/**
 * P-11 (`CA-BOUI-012`, `CA-BOUI-013`, `REQ-BO-001`): alta de centro. Una `Idempotency-Key` por intento de envío, conservada
 * mientras el resultado sea desconocido (sin red, pasarela, petición en curso) y el cuerpo no cambie: reintentar no crea dos.
 * Con una respuesta definitiva del servidor la siguiente vez es otro intento.
 */
import { computed, nextTick, onBeforeUnmount, reactive, ref } from 'vue'

import {
  ApiError,
  errorType,
  newIdempotencyKey,
  REAUTHENTICATION_REQUIRED_TYPE,
} from '@/api/client'
import { fieldErrors, genericErrorMessage } from '@/api/problem'
import { createTenant, getTenant } from '@/api/tenants'
import type { NewTenant, Tenant } from '@/api/types'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Textarea } from '@/components/ui/textarea'
import { useT } from '@/i18n'
import { focusWhenRendered } from '@/layouts/focus'
import FormField from '@/layouts/FormField.vue'
import { AUTONOMOUS_COMMUNITIES, DOMAIN_LOCALES } from './catalog'

const POLL_MS = 2000
const MAX_POLLS = 60
const UNKNOWN_OUTCOME = [0, 409, 502, 503, 504]

const t = useT()
const timezones = Intl.supportedValuesOf('timeZone')
const selectClass =
  'border-input bg-background focus-visible:ring-ring/50 aria-invalid:border-destructive min-h-11 w-full rounded-md border px-3 text-sm outline-none focus-visible:ring-3'

function emptyForm(): NewTenant {
  return {
    name: '',
    slug: '',
    reason: '',
    settings: {
      default_locale: 'es-ES',
      active_locales: ['es-ES'],
      timezone: 'Europe/Madrid',
      currency: 'EUR',
      autonomous_community: '',
    },
    administrator: { email: '', given_name: '', family_name: '' },
  }
}

const form = reactive(emptyForm())
const busy = ref(false)
const errors = ref<Record<string, string[]>>({})
const formError = ref<string | null>(null)
const created = ref<Tenant | null>(null)
const pollingStopped = ref(false)
const createdHeading = ref<HTMLElement | null>(null)

let attempt: { key: string; body: string } | null = null
let timer: ReturnType<typeof setTimeout> | undefined
let polls = 0

const languageErrors = computed(() =>
  Object.entries(errors.value)
    .filter(([field]) => field.startsWith('settings.active_locales'))
    .flatMap(([, messages]) => messages),
)

async function submit(): Promise<void> {
  if (busy.value) {
    return
  }

  busy.value = true
  errors.value = {}
  formError.value = null

  const body = JSON.stringify(form)

  if (attempt?.body !== body) {
    attempt = { key: newIdempotencyKey(), body }
  }

  try {
    created.value = await createTenant(JSON.parse(body) as NewTenant, attempt.key)
    attempt = null
    await nextTick()
    createdHeading.value?.focus()
    schedulePoll(true)
  } catch (cause) {
    if (cause instanceof ApiError && !UNKNOWN_OUTCOME.includes(cause.status)) {
      attempt = null
    }

    errors.value = fieldErrors(cause)

    if (cause instanceof ApiError && errorType(cause.body) === REAUTHENTICATION_REQUIRED_TYPE) {
      formError.value = t('tenantNew.reauthCancelled')
    } else if (Object.keys(errors.value).length > 0) {
      formError.value = t('errors.validation')
    } else {
      formError.value = genericErrorMessage(cause, t)
    }

    busy.value = false
    await nextTick()
    const invalid = document.querySelector<HTMLElement>('form [aria-invalid="true"]')

    ;(invalid ?? document.getElementById('tenant-submit'))?.focus()

    return
  }

  busy.value = false
}

function schedulePoll(reset = false): void {
  if (reset) {
    polls = 0
    pollingStopped.value = false
  }

  if (created.value?.provisioning.state !== 'en_curso') {
    return
  }

  if (polls >= MAX_POLLS) {
    pollingStopped.value = true

    return
  }

  timer = setTimeout(async () => {
    polls++

    try {
      if (created.value !== null) {
        created.value = await getTenant(created.value.public_id)
      }
    } catch (cause) {
      formError.value = genericErrorMessage(cause, t)
      pollingStopped.value = true

      return
    }

    schedulePoll()
  }, POLL_MS)
}

onBeforeUnmount(() => clearTimeout(timer))

function checkAgain(): void {
  formError.value = null
  schedulePoll(true)
  void focusWhenRendered(() => createdHeading.value)
}

function another(): void {
  clearTimeout(timer)
  Object.assign(form, emptyForm())
  created.value = null
  formError.value = null
  void focusWhenRendered(() => document.getElementById('tenant-name'))
}
</script>

<template>
  <div class="mx-auto flex max-w-2xl flex-col gap-4">
    <h1 class="text-xl font-semibold">{{ t('tenantNew.title') }}</h1>

    <section v-if="created" class="flex flex-col gap-3" data-testid="tenant-created">
      <h2 ref="createdHeading" tabindex="-1" class="font-semibold outline-none">
        {{ t('tenantNew.created', { name: created.name }) }}
      </h2>
      <p role="status" data-testid="provisioning-state" :data-state="created.provisioning.state">
        {{ t(`tenantNew.provisioning.${created.provisioning.state}`) }}
      </p>
      <p v-if="formError" role="alert" class="text-destructive text-sm">{{ formError }}</p>
      <Button v-if="pollingStopped" variant="outline" class="min-h-11" @click="checkAgain">
        {{ t('tenantNew.checkAgain') }}
      </Button>
      <div class="flex flex-wrap gap-3">
        <RouterLink :to="{ name: 'tenants' }" class="text-primary-on-background underline">
          {{ t('tenantNew.toList') }}
        </RouterLink>
        <Button variant="outline" class="min-h-11" @click="another">
          {{ t('tenantNew.another') }}
        </Button>
      </div>
    </section>

    <form v-else class="flex flex-col gap-6" novalidate @submit.prevent="submit">
      <fieldset class="flex flex-col gap-4">
        <legend class="mb-2 font-semibold">{{ t('tenantNew.sections.tenant') }}</legend>
        <FormField
          v-slot="{ control }"
          id="tenant-name"
          :label="t('tenantNew.fields.name')"
          :errors="errors.name"
        >
          <Input v-bind="control" v-model="form.name" class="min-h-11" required />
        </FormField>
        <FormField
          v-slot="{ control }"
          id="tenant-slug"
          :label="t('tenantNew.fields.slug')"
          :hint="t('tenantNew.slugHint')"
          :errors="errors.slug"
        >
          <Input
            v-bind="control"
            v-model="form.slug"
            autocapitalize="none"
            spellcheck="false"
            maxlength="63"
            class="min-h-11"
            required
          />
        </FormField>
        <FormField
          v-slot="{ control }"
          id="tenant-reason"
          :label="t('tenantNew.fields.reason')"
          :hint="t('tenantNew.reasonHint')"
          :errors="errors.reason"
        >
          <Textarea v-bind="control" v-model="form.reason" required />
        </FormField>
      </fieldset>

      <fieldset class="flex flex-col gap-4">
        <legend class="mb-2 font-semibold">{{ t('tenantNew.sections.settings') }}</legend>
        <FormField
          v-slot="{ control }"
          id="tenant-default-locale"
          :label="t('tenantNew.fields.defaultLocale')"
          :errors="errors['settings.default_locale']"
        >
          <select v-bind="control" v-model="form.settings.default_locale" :class="selectClass">
            <option v-for="value in DOMAIN_LOCALES" :key="value" :value="value">
              {{ t(`languages.${value}`) }}
            </option>
          </select>
        </FormField>
        <fieldset
          class="flex flex-col gap-1"
          :aria-describedby="languageErrors.length ? 'tenant-locales-error' : undefined"
        >
          <legend class="text-sm font-medium">{{ t('tenantNew.fields.activeLocales') }}</legend>
          <label
            v-for="value in DOMAIN_LOCALES"
            :key="value"
            class="flex min-h-11 items-center gap-2"
          >
            <input
              v-model="form.settings.active_locales"
              type="checkbox"
              :value="value"
              class="accent-primary size-5"
            />
            {{ t(`languages.${value}`) }}
          </label>
          <p
            v-if="languageErrors.length"
            id="tenant-locales-error"
            class="text-destructive text-sm"
          >
            {{ languageErrors.join(' ') }}
          </p>
        </fieldset>
        <FormField
          v-slot="{ control }"
          id="tenant-timezone"
          :label="t('tenantNew.fields.timezone')"
          :errors="errors['settings.timezone']"
        >
          <select v-bind="control" v-model="form.settings.timezone" :class="selectClass">
            <option v-for="value in timezones" :key="value" :value="value">{{ value }}</option>
          </select>
        </FormField>
        <FormField
          v-slot="{ control }"
          id="tenant-currency"
          :label="t('tenantNew.fields.currency')"
          :errors="errors['settings.currency']"
        >
          <Input
            v-bind="control"
            v-model="form.settings.currency"
            maxlength="3"
            class="min-h-11"
            required
          />
        </FormField>
        <FormField
          v-slot="{ control }"
          id="tenant-community"
          :label="t('tenantNew.fields.community')"
          :errors="errors['settings.autonomous_community']"
        >
          <select
            v-bind="control"
            v-model="form.settings.autonomous_community"
            :class="selectClass"
          >
            <option value="">{{ t('tenantNew.choose') }}</option>
            <option v-for="value in AUTONOMOUS_COMMUNITIES" :key="value" :value="value">
              {{ t(`communities.${value}`) }}
            </option>
          </select>
        </FormField>
      </fieldset>

      <fieldset class="flex flex-col gap-4">
        <legend class="mb-2 font-semibold">{{ t('tenantNew.sections.administrator') }}</legend>
        <FormField
          v-slot="{ control }"
          id="tenant-admin-email"
          :label="t('fields.email')"
          :errors="errors['administrator.email']"
        >
          <Input
            v-bind="control"
            v-model="form.administrator.email"
            type="email"
            autocomplete="off"
            class="min-h-11"
            required
          />
        </FormField>
        <FormField
          v-slot="{ control }"
          id="tenant-admin-given-name"
          :label="t('tenantNew.fields.givenName')"
          :errors="errors['administrator.given_name']"
        >
          <Input
            v-bind="control"
            v-model="form.administrator.given_name"
            autocomplete="off"
            class="min-h-11"
            required
          />
        </FormField>
        <FormField
          v-slot="{ control }"
          id="tenant-admin-family-name"
          :label="t('tenantNew.fields.familyName')"
          :errors="errors['administrator.family_name']"
        >
          <Input
            v-bind="control"
            v-model="form.administrator.family_name"
            autocomplete="off"
            class="min-h-11"
            required
          />
        </FormField>
      </fieldset>

      <p v-if="formError" role="alert" class="text-destructive text-sm">{{ formError }}</p>
      <Button id="tenant-submit" type="submit" class="min-h-11" :aria-disabled="busy || undefined">
        {{ busy ? t('tenantNew.submitting') : t('tenantNew.submit') }}
      </Button>
    </form>
  </div>
</template>
