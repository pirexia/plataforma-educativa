<script setup lang="ts">
/**
 * P-60 (`CA-BOUI-044`, `REQ-BO-007`): alta de administrador. No se pide contraseña: la cuenta nace sin una utilizable y se
 * invita por correo. La reautenticación la dispara el `403` en el cliente HTTP.
 */
import { nextTick, reactive, ref } from 'vue'

import { createAdmin } from '@/api/admins'
import type { NewPlatformAdmin, PlatformAdmin } from '@/api/types'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { useT } from '@/i18n'
import FormField from '@/layouts/FormField.vue'
import { DOMAIN_LOCALES } from '../tenants/catalog'
import { useFormSubmit } from '../tenants/useFormSubmit'
import { ROLES, selectClass } from './catalog'

const t = useT()
const element = ref<HTMLFormElement | null>(null)
const heading = ref<HTMLElement | null>(null)
const form = reactive<NewPlatformAdmin>({ email: '', name: '', locale: 'es-ES', role: 'soporte' })
const created = ref<PlatformAdmin | null>(null)
const { busy, errors, formError, run } = useFormSubmit()

async function submit(): Promise<void> {
  await run(element.value, async () => {
    created.value = await createAdmin({ ...form })
    await nextTick()
    heading.value?.focus()
  })
}
</script>

<template>
  <div class="mx-auto flex max-w-2xl flex-col gap-4">
    <h1 class="text-xl font-semibold">{{ t('admins.new') }}</h1>

    <section v-if="created" class="flex flex-col gap-3" data-testid="admin-created">
      <h2 ref="heading" tabindex="-1" class="font-semibold outline-none">
        {{ t('admins.created', { name: created.name }) }}
      </h2>
      <p role="status">{{ t('admins.createdNotice', { email: created.email }) }}</p>
      <div class="flex flex-wrap gap-4">
        <RouterLink
          :to="{ name: 'admin-detail', params: { id: created.public_id } }"
          class="text-primary-on-background underline"
          data-testid="admin-created-link"
          >{{ t('admins.toDetail') }}</RouterLink
        >
        <RouterLink :to="{ name: 'admins' }" class="text-primary-on-background underline">
          {{ t('admins.toList') }}
        </RouterLink>
      </div>
    </section>

    <form v-else ref="element" class="flex flex-col gap-4" novalidate @submit.prevent="submit">
      <FormField
        v-slot="{ control }"
        id="admin-email"
        :label="t('fields.email')"
        :errors="errors.email"
      >
        <Input
          v-bind="control"
          v-model="form.email"
          type="email"
          autocomplete="off"
          class="min-h-11"
          required
        />
      </FormField>
      <FormField
        v-slot="{ control }"
        id="admin-name"
        :label="t('admins.columns.name')"
        :errors="errors.name"
      >
        <Input v-bind="control" v-model="form.name" autocomplete="off" class="min-h-11" required />
      </FormField>
      <FormField
        v-slot="{ control }"
        id="admin-locale"
        :label="t('admins.locale')"
        :errors="errors.locale"
      >
        <select v-bind="control" v-model="form.locale" :class="selectClass">
          <option v-for="value in DOMAIN_LOCALES" :key="value" :value="value">
            {{ t(`languages.${value}`) }}
          </option>
        </select>
      </FormField>
      <FormField
        v-slot="{ control }"
        id="admin-role"
        :label="t('admins.role')"
        :errors="errors.role"
      >
        <select v-bind="control" v-model="form.role" :class="selectClass">
          <option v-for="value in ROLES" :key="value" :value="value">
            {{ t(`roles.${value}`) }}
          </option>
        </select>
      </FormField>
      <p v-if="formError" role="alert" class="text-destructive text-sm">{{ formError }}</p>
      <Button id="admin-submit" type="submit" class="min-h-11" :aria-disabled="busy || undefined">
        {{ t('admins.submit') }}
      </Button>
    </form>
  </div>
</template>
