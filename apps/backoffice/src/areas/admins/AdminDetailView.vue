<script setup lang="ts">
/**
 * P-60 (`CA-BOUI-043`, `REQ-BO-007`): ficha de un administrador. Cada acción según su capacidad; el servidor decide (`INV-002`)
 * y sus `409` (`RN-BO-10`, `RN-BO-11`) se muestran tal cual. Baja y restablecimiento del segundo factor piden reautenticación
 * (la dispara el `403` en el cliente HTTP).
 */
import { computed, nextTick, onMounted, reactive, ref } from 'vue'
import { useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'

import {
  deleteAdmin,
  getPlatformAdmin,
  putAdminRoles,
  putAdminStatus,
  resetAdminMfa,
  updateAdmin,
} from '@/api/admins'
import { genericErrorMessage, problemStatus } from '@/api/problem'
import type { PlatformAdmin, PlatformRole } from '@/api/types'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Textarea } from '@/components/ui/textarea'
import { useT } from '@/i18n'
import { byTestId, focusWhenRendered } from '@/layouts/focus'
import FormField from '@/layouts/FormField.vue'
import LoadingState from '@/layouts/components/LoadingState.vue'
import { can } from '@/session/session'
import { DOMAIN_LOCALES } from '../tenants/catalog'
import { formatDateTime } from '../tenants/format'
import { useFormSubmit } from '../tenants/useFormSubmit'
import { activationPending, ROLES, selectClass } from './catalog'

type Action = 'suspend' | 'reactivate' | 'delete' | 'resetMfa'

const t = useT()
const { locale } = useI18n()
const route = useRoute()
const id = String(route.params.id)

const admin = ref<PlatformAdmin | null>(null)
const loadError = ref<string | null>(null)
const deleted = ref(false)
const notice = ref('')
const noticeBox = ref<HTMLElement | null>(null)

const edit = reactive({ name: '', locale: 'es-ES' })
const editForm = ref<HTMLFormElement | null>(null)
const editing = useFormSubmit()

const roles = ref<PlatformRole[]>([])
const rolesReason = ref('')
const rolesForm = ref<HTMLFormElement | null>(null)
const rolesSubmit = useFormSubmit()

const pending = ref<Action | null>(null)
const reason = ref('')
const actionForm = ref<HTMLFormElement | null>(null)
const acting = useFormSubmit()

const actions = computed<Action[]>(() => {
  if (admin.value === null) {
    return []
  }

  return [
    ...(can('admin.actualizar')
      ? [admin.value.status === 'activo' ? ('suspend' as const) : ('reactivate' as const)]
      : []),
    ...(can('admin.mfa.restablecer') ? ['resetMfa' as const] : []),
    ...(can('admin.eliminar') ? ['delete' as const] : []),
  ]
})

function show(value: PlatformAdmin): void {
  admin.value = value
  edit.name = value.name
  edit.locale = value.locale
  roles.value = [...value.roles]
}

async function load(): Promise<void> {
  try {
    show(await getPlatformAdmin(id))
  } catch (cause) {
    loadError.value =
      problemStatus(cause) === 404 ? t('admins.notFound') : genericErrorMessage(cause, t)
  }
}

onMounted(load)

async function save(): Promise<void> {
  notice.value = ''

  await editing.run(editForm.value, async () => {
    show(await updateAdmin(id, { name: edit.name, locale: edit.locale }))
    notice.value = t('admins.saved')
  })
}

async function saveRoles(): Promise<void> {
  notice.value = ''

  if (rolesReason.value.trim() === '' || roles.value.length === 0) {
    rolesSubmit.reset()
    rolesSubmit.errors.value = {
      ...(roles.value.length === 0 ? { roles: [t('admins.roleRequired')] } : {}),
      ...(rolesReason.value.trim() === '' ? { reason: [t('tenantDetail.reasonRequired')] } : {}),
    }
    await rolesSubmit.focusInvalid(rolesForm.value)

    return
  }

  await rolesSubmit.run(rolesForm.value, async () => {
    show(await putAdminRoles(id, roles.value, rolesReason.value.trim()))
    rolesReason.value = ''
    notice.value = t('admins.rolesSaved')
  })
}

async function choose(action: Action): Promise<void> {
  pending.value = action
  reason.value = ''
  notice.value = ''
  acting.reset()
  await nextTick()
  document
    .getElementById(action === 'resetMfa' ? 'admin-action-submit' : 'admin-action-reason')
    ?.focus()
}

async function cancelAction(): Promise<void> {
  const action = pending.value

  pending.value = null
  await focusWhenRendered(byTestId(`admin-action-${action}`))
}

async function confirm(): Promise<void> {
  const action = pending.value

  if (action === null) {
    return
  }

  if (action !== 'resetMfa' && reason.value.trim() === '') {
    acting.reset()
    acting.errors.value = { reason: [t('tenantDetail.reasonRequired')] }
    await acting.focusInvalid(actionForm.value)

    return
  }

  await acting.run(actionForm.value, async () => {
    if (action === 'delete') {
      await deleteAdmin(id, reason.value.trim())
      deleted.value = true
    } else if (action === 'resetMfa') {
      await resetAdminMfa(id)
      show(await getPlatformAdmin(id))
    } else {
      show(
        await putAdminStatus(
          id,
          action === 'suspend' ? 'suspendido' : 'activo',
          reason.value.trim(),
        ),
      )
    }

    pending.value = null
    notice.value = t(`admins.done.${action}`)
    await focusWhenRendered(() => noticeBox.value)
  })
}
</script>

<template>
  <div class="mx-auto flex max-w-2xl flex-col gap-6">
    <RouterLink :to="{ name: 'admins' }" class="text-primary-on-background underline">
      {{ t('admins.toList') }}
    </RouterLink>
    <p v-if="loadError" role="alert" class="text-destructive">{{ loadError }}</p>
    <LoadingState v-else-if="admin === null" />
    <template v-else>
      <h1 class="text-xl font-semibold break-words">{{ admin.name }}</h1>
      <p
        ref="noticeBox"
        role="status"
        tabindex="-1"
        class="text-sm outline-none"
        data-testid="admin-notice"
      >
        {{ notice }}
      </p>

      <template v-if="!deleted">
        <dl class="grid gap-x-4 gap-y-1 text-sm sm:grid-cols-[auto_1fr]" data-testid="admin-data">
          <dt class="font-medium">{{ t('fields.email') }}</dt>
          <dd class="break-all">{{ admin.email }}</dd>
          <dt class="font-medium">{{ t('admins.columns.status') }}</dt>
          <dd data-testid="admin-status" :data-status="admin.status">
            {{ t(`admins.status.${admin.status}`) }}
          </dd>
          <dt class="font-medium">{{ t('admins.columns.roles') }}</dt>
          <dd data-testid="admin-roles">
            {{ admin.roles.map((role) => t(`roles.${role}`)).join(', ') }}
          </dd>
          <dt class="font-medium">{{ t('admins.columns.mfa') }}</dt>
          <dd data-testid="admin-mfa">
            {{ admin.mfa_enrolled ? t('dataTable.filters.yes') : t('dataTable.filters.no') }}
          </dd>
          <dt class="font-medium">{{ t('admins.columns.lastLogin') }}</dt>
          <dd data-testid="admin-last-login">
            {{
              activationPending(admin)
                ? t('admins.pendingActivation')
                : (formatDateTime(admin.last_login_at, locale) ?? t('dataTable.emptyMark'))
            }}
          </dd>
        </dl>

        <form
          v-if="can('admin.actualizar')"
          ref="editForm"
          class="flex flex-col gap-3"
          data-testid="admin-edit-form"
          novalidate
          aria-labelledby="admin-edit-title"
          @submit.prevent="save"
        >
          <h2 id="admin-edit-title" class="font-semibold">{{ t('admins.edit') }}</h2>
          <FormField
            v-slot="{ control }"
            id="admin-edit-name"
            :label="t('admins.columns.name')"
            :errors="editing.errors.value.name"
          >
            <Input v-bind="control" v-model="edit.name" class="min-h-11" required />
          </FormField>
          <FormField
            v-slot="{ control }"
            id="admin-edit-locale"
            :label="t('admins.locale')"
            :errors="editing.errors.value.locale"
          >
            <select v-bind="control" v-model="edit.locale" :class="selectClass">
              <option v-for="value in DOMAIN_LOCALES" :key="value" :value="value">
                {{ t(`languages.${value}`) }}
              </option>
            </select>
          </FormField>
          <p v-if="editing.formError.value" role="alert" class="text-destructive text-sm">
            {{ editing.formError.value }}
          </p>
          <Button
            type="submit"
            class="min-h-11 self-start"
            :aria-disabled="editing.busy.value || undefined"
          >
            {{ t('admins.save') }}
          </Button>
        </form>

        <form
          v-if="can('admin.rol.gestionar')"
          ref="rolesForm"
          class="flex flex-col gap-3"
          data-testid="admin-roles-form"
          novalidate
          aria-labelledby="admin-roles-title"
          @submit.prevent="saveRoles"
        >
          <h2 id="admin-roles-title" class="font-semibold">{{ t('admins.rolesTitle') }}</h2>
          <fieldset
            class="flex flex-col gap-1"
            :aria-describedby="rolesSubmit.errors.value.roles ? 'admin-roles-error' : undefined"
          >
            <legend class="sr-only">{{ t('admins.columns.roles') }}</legend>
            <label v-for="value in ROLES" :key="value" class="flex min-h-11 items-center gap-2">
              <input v-model="roles" type="checkbox" :value="value" class="accent-primary size-5" />
              {{ t(`roles.${value}`) }}
            </label>
            <p
              v-if="rolesSubmit.errors.value.roles"
              id="admin-roles-error"
              class="text-destructive text-sm"
            >
              {{ rolesSubmit.errors.value.roles.join(' ') }}
            </p>
          </fieldset>
          <FormField
            v-slot="{ control }"
            id="admin-roles-reason"
            :label="t('tenantDetail.fields.reason')"
            :hint="t('tenantNew.reasonHint')"
            :errors="rolesSubmit.errors.value.reason"
          >
            <Textarea v-bind="control" v-model="rolesReason" required />
          </FormField>
          <p v-if="rolesSubmit.formError.value" role="alert" class="text-destructive text-sm">
            {{ rolesSubmit.formError.value }}
          </p>
          <Button
            type="submit"
            class="min-h-11 self-start"
            :aria-disabled="rolesSubmit.busy.value || undefined"
          >
            {{ t('admins.rolesSave') }}
          </Button>
        </form>

        <section
          v-if="actions.length"
          class="flex flex-col gap-3"
          aria-labelledby="admin-actions-title"
        >
          <h2 id="admin-actions-title" class="font-semibold">{{ t('admins.actionsTitle') }}</h2>
          <div class="flex flex-wrap gap-2">
            <Button
              v-for="action in actions"
              :key="action"
              type="button"
              variant="outline"
              class="min-h-11"
              :aria-pressed="pending === action"
              :data-testid="`admin-action-${action}`"
              @click="choose(action)"
            >
              {{ t(`admins.actions.${action}`) }}
            </Button>
          </div>
          <form
            v-if="pending"
            ref="actionForm"
            class="border-border flex flex-col gap-3 rounded-md border p-4"
            data-testid="admin-action-form"
            novalidate
            @submit.prevent="confirm"
          >
            <p class="text-sm">{{ t(`admins.effects.${pending}`) }}</p>
            <FormField
              v-if="pending !== 'resetMfa'"
              v-slot="{ control }"
              id="admin-action-reason"
              :label="t('tenantDetail.fields.reason')"
              :hint="t('tenantNew.reasonHint')"
              :errors="acting.errors.value.reason"
            >
              <Textarea v-bind="control" v-model="reason" required />
            </FormField>
            <p v-if="acting.formError.value" role="alert" class="text-destructive text-sm">
              {{ acting.formError.value }}
            </p>
            <div class="flex flex-wrap gap-2">
              <Button
                id="admin-action-submit"
                type="submit"
                class="min-h-11"
                :aria-disabled="acting.busy.value || undefined"
              >
                {{ t(`admins.actions.${pending}`) }}
              </Button>
              <Button type="button" variant="outline" class="min-h-11" @click="cancelAction">
                {{ t('common.cancel') }}
              </Button>
            </div>
          </form>
        </section>
      </template>
    </template>
  </div>
</template>
