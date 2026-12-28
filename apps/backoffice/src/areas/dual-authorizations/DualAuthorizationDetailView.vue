<script setup lang="ts">
/**
 * P-20 (`CA-BOUI-023`, `CA-BOUI-024`, `REQ-BO-007`): detalle con el `payload` congelado completo **antes** de los botones, para que
 * quien aprueba vea exactamente qué aprueba. Aprobar y rechazar (motivo obligatorio) solo con la capacidad de la acción
 * (`permisos.md §5.2`); el solicitante ve el botón y el servidor responde `409`. La reautenticación la dispara el `403`.
 */
import { computed, ref, shallowRef, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'

import {
  approveDualAuthorization,
  getDualAuthorization,
  rejectDualAuthorization,
} from '@/api/dualAuthorizations'
import { getTenant } from '@/api/tenants'
import type { DualAuthorization } from '@/api/types'
import { Button } from '@/components/ui/button'
import { Textarea } from '@/components/ui/textarea'
import { useT } from '@/i18n'
import ErrorState from '@/layouts/components/ErrorState.vue'
import LoadingState from '@/layouts/components/LoadingState.vue'
import { resolveErrorState, type ShellErrorState } from '@/layouts/errorState'
import { focusWhenRendered } from '@/layouts/focus'
import FormField from '@/layouts/FormField.vue'
import { can, me } from '@/session/session'
import { formatDateTime } from '../tenants/format'
import { useFormSubmit } from '../tenants/useFormSubmit'
import { ACTION_CAPABILITY } from './catalog'

const t = useT()
const { locale } = useI18n()
const route = useRoute()

const authorization = shallowRef<DualAuthorization | null>(null)
const error = shallowRef<ShellErrorState | null>(null)
const form = ref<HTMLFormElement | null>(null)
const resolutionReason = ref('')
// Issue #974: nombre y `slug` del centro que se va a eliminar; sin ellos queda el identificador del `payload`.
const tenantLabel = ref<string | null>(null)

async function loadTenant(value: DualAuthorization): Promise<void> {
  const id = value.payload.tenant_public_id

  if (value.action !== 'tenant.eliminar' || typeof id !== 'string') {
    return
  }

  try {
    const tenant = await getTenant(id)

    if (publicId.value === value.public_id) {
      tenantLabel.value = `${tenant.name} (${tenant.slug})`
    }
  } catch {
    // Centro ya eliminado o sin permiso de lectura: no se bloquea la pantalla.
  }
}
const notice = ref<string | null>(null)
const noticeBox = ref<HTMLElement | null>(null)
const errorBox = ref<HTMLElement | null>(null)
const { busy, errors, formError, focusInvalid, reset, run } = useFormSubmit()

const publicId = computed(() =>
  route.name === 'dual-authorization' ? String(route.params.id) : null,
)

async function load(): Promise<void> {
  const id = publicId.value

  if (id === null) {
    return
  }

  error.value = null

  try {
    const value = await getDualAuthorization(id)

    if (publicId.value === id) {
      authorization.value = value
      void loadTenant(value)
    }
  } catch (cause) {
    error.value = resolveErrorState(cause)
  }
}

watch(
  publicId,
  (id) => {
    if (id !== null) {
      authorization.value = null
      tenantLabel.value = null
      resolutionReason.value = ''
      notice.value = null
      reset()
      void load()
    }
  },
  { immediate: true },
)

const canResolve = computed(() => {
  const value = authorization.value

  return value !== null && value.status === 'pendiente' && can(ACTION_CAPABILITY[value.action])
})

const adminName = (id: string | null | undefined) =>
  id !== null && id !== undefined && id === me.value?.public_id ? t('dualAuth.you') : (id ?? null)

const rows = computed(() => {
  const value = authorization.value

  if (value === null) {
    return []
  }

  const date = (input: string | null) => formatDateTime(input, locale.value)

  return [
    { id: 'action', label: 'dualAuth.columns.action', text: t(`dualAuth.actions.${value.action}`) },
    { id: 'status', label: 'dualAuth.columns.status', text: t(`dualAuth.status.${value.status}`) },
    { id: 'tenant', label: 'dualAuth.fields.tenant', text: tenantLabel.value },
    { id: 'reason', label: 'tenantDetail.fields.reason', text: value.reason },
    {
      id: 'requested-by',
      label: 'dualAuth.columns.requestedBy',
      text: adminName(value.requested_by),
    },
    {
      id: 'requested-at',
      label: 'dualAuth.columns.requestedAt',
      text: date(value.requested_at),
    },
    { id: 'expires-at', label: 'dualAuth.columns.expiresAt', text: date(value.expires_at) },
    { id: 'approved-by', label: 'dualAuth.fields.approvedBy', text: adminName(value.approved_by) },
    { id: 'approved-at', label: 'dualAuth.fields.approvedAt', text: date(value.approved_at) },
    {
      id: 'resolution-reason',
      label: 'dualAuth.fields.resolutionReason',
      text: value.resolution_reason,
    },
    { id: 'executed-at', label: 'dualAuth.fields.executedAt', text: date(value.executed_at) },
    {
      id: 'execution-error',
      label: 'dualAuth.fields.executionError',
      text: value.execution_error === null ? null : t('dualAuth.executionFailed'),
    },
  ].filter((row) => row.text !== null && row.text !== '')
})

async function resolve(kind: 'approve' | 'reject'): Promise<void> {
  const value = authorization.value

  if (value === null) {
    return
  }

  const reason = resolutionReason.value.trim()
  notice.value = null

  if (kind === 'reject' && reason === '') {
    reset()
    errors.value = { resolution_reason: [t('tenantDetail.reasonRequired')] }
    await focusInvalid(form.value)

    return
  }

  await run(
    form.value,
    async () => {
      const call = kind === 'approve' ? approveDualAuthorization : rejectDualAuthorization

      authorization.value = await call(value.public_id, reason)
      resolutionReason.value = ''
      notice.value = t(kind === 'approve' ? 'dualAuth.approved' : 'dualAuth.rejected')
      await focusWhenRendered(() => noticeBox.value)
    },
    // Con un `409` el estado que se ve puede no ser ya el real (resuelta, caducada o fallida).
    (cause) => {
      if ((cause as { status?: number }).status === 409) {
        // Si al releer desaparecen los botones, el foco va al mensaje de error visible y no a `body`.
        void load().then(() => focusWhenRendered(() => (canResolve.value ? null : errorBox.value)))
      }
    },
  )
}
</script>

<template>
  <div class="mx-auto flex max-w-4xl flex-col gap-6">
    <RouterLink
      :to="{ name: 'dual-authorizations' }"
      class="text-primary-on-background self-start underline"
    >
      {{ t('dualAuth.toList') }}
    </RouterLink>
    <ErrorState v-if="error" :state="error" @retry="load" />
    <LoadingState v-else-if="!authorization" />
    <template v-else>
      <h1 class="text-xl font-semibold">{{ t('dualAuth.detailTitle') }}</h1>
      <dl class="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-[max-content_1fr]">
        <template v-for="row in rows" :key="row.id">
          <dt class="text-muted-foreground">{{ t(row.label) }}</dt>
          <dd class="break-words" :data-testid="`authorization-${row.id}`">{{ row.text }}</dd>
        </template>
      </dl>
      <section class="flex flex-col gap-2" aria-labelledby="authorization-payload-title">
        <h2 id="authorization-payload-title" class="font-semibold">
          {{ t('dualAuth.payload') }}
        </h2>
        <pre
          class="bg-muted focus-visible:ring-ring/50 overflow-x-auto rounded-md p-3 text-sm break-all whitespace-pre-wrap outline-none focus-visible:ring-3"
          tabindex="0"
          data-testid="authorization-payload"
          >{{ JSON.stringify(authorization.payload, null, 2) }}</pre>
      </section>
      <p ref="noticeBox" role="status" tabindex="-1" class="text-sm outline-none">{{ notice }}</p>
      <p
        v-if="formError"
        ref="errorBox"
        role="alert"
        tabindex="-1"
        class="text-destructive text-sm"
      >
        {{ formError }}
      </p>
      <form
        v-if="canResolve"
        ref="form"
        class="flex flex-col gap-4"
        data-testid="resolution-form"
        novalidate
        @submit.prevent="resolve('approve')"
      >
        <FormField
          v-slot="{ control }"
          id="resolution-reason"
          :label="t('dualAuth.fields.resolutionReason')"
          :hint="t('dualAuth.reasonHint')"
          :errors="errors.resolution_reason"
        >
          <Textarea v-bind="control" v-model="resolutionReason" />
        </FormField>
        <div class="flex flex-wrap gap-2">
          <Button type="submit" class="min-h-11" :aria-disabled="busy || undefined">
            {{ t('dualAuth.approve') }}
          </Button>
          <Button
            type="button"
            variant="outline"
            class="min-h-11"
            data-testid="reject"
            :aria-disabled="busy || undefined"
            @click="resolve('reject')"
          >
            {{ t('dualAuth.reject') }}
          </Button>
        </div>
      </form>
    </template>
  </div>
</template>
