<script setup lang="ts">
/**
 * P-12 (`REQ-BO-001`, `REQ-BO-007`): ficha del centro, con edición (P-13), cambio de identificador (P-14), transiciones (P-15),
 * clonado (P-16) e historiales. Cada acción solo se ofrece con su capacidad; el servidor la vuelve a comprobar.
 */
import { computed, ref, shallowRef, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'

import { getTenant } from '@/api/tenants'
import type { Tenant } from '@/api/types'
import { useT } from '@/i18n'
import ErrorState from '@/layouts/components/ErrorState.vue'
import LoadingState from '@/layouts/components/LoadingState.vue'
import { resolveErrorState, type ShellErrorState } from '@/layouts/errorState'
import { can } from '@/session/session'
import { formatDateTime } from './format'
import TenantCloneForm from './TenantCloneForm.vue'
import TenantEditForm from './TenantEditForm.vue'
import TenantHistory from './TenantHistory.vue'
import TenantSlugForm from './TenantSlugForm.vue'
import TenantTransitions from './TenantTransitions.vue'

const t = useT()
const { locale } = useI18n()
const route = useRoute()

const tenant = shallowRef<Tenant | null>(null)
const error = shallowRef<ShellErrorState | null>(null)
/** Recarga los historiales tras cada escritura. */
const revision = ref(0)

const publicId = computed(() => (route.name === 'tenant-detail' ? String(route.params.id) : null))

async function load(): Promise<void> {
  const id = publicId.value

  if (id === null) {
    return
  }

  error.value = null

  try {
    const value = await getTenant(id)

    if (publicId.value === id) {
      tenant.value = value
    }
  } catch (cause) {
    error.value = resolveErrorState(cause)
  }
}

watch(
  publicId,
  (id) => {
    if (id !== null) {
      tenant.value = null
      void load()
    }
  },
  { immediate: true },
)

function onUpdated(value: Tenant): void {
  tenant.value = value
  revision.value++
}

async function onChanged(): Promise<void> {
  await load()
  revision.value++
}

const rows = computed(() => {
  const value = tenant.value

  if (value === null) {
    return []
  }

  return [
    { id: 'slug', label: 'tenants.columns.slug', text: value.slug },
    { id: 'status', label: 'tenants.columns.status', text: t(`tenants.status.${value.status}`) },
    {
      id: 'provisioning',
      label: 'tenants.columns.provisioning',
      text: t(`tenants.provisioning.${value.provisioning.state}`),
    },
    {
      id: 'created',
      label: 'tenants.columns.createdAt',
      text: formatDateTime(value.created_at, locale.value),
    },
    {
      id: 'suspended',
      label: 'tenantDetail.fields.suspendedAt',
      text: formatDateTime(value.suspended_at, locale.value),
    },
    {
      id: 'suspension-message',
      label: 'tenantDetail.fields.suspensionMessage',
      text: value.suspension_message,
    },
    {
      id: 'grace-ends',
      label: 'tenantDetail.fields.graceEndsAt',
      text: formatDateTime(value.grace_period_ends_at, locale.value),
    },
    {
      id: 'grace-expired',
      label: 'tenantDetail.fields.graceExpiredAt',
      text: formatDateTime(value.grace_period_expired_at, locale.value),
    },
  ].filter((row) => row.text !== null && row.text !== '')
})
</script>

<template>
  <div class="mx-auto flex max-w-4xl flex-col gap-6">
    <RouterLink :to="{ name: 'tenants' }" class="text-primary-on-background self-start underline">
      {{ t('tenantNew.toList') }}
    </RouterLink>
    <ErrorState v-if="error" :state="error" @retry="load" />
    <LoadingState v-else-if="!tenant" />
    <template v-else>
      <h1 class="text-xl font-semibold break-words">{{ tenant.name }}</h1>
      <dl class="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-[max-content_1fr]">
        <template v-for="row in rows" :key="row.id">
          <dt class="text-muted-foreground">{{ t(row.label) }}</dt>
          <dd class="break-words" :data-testid="`tenant-${row.id}`">{{ row.text }}</dd>
        </template>
      </dl>
      <RouterLink
        v-if="can('modulo.leer')"
        :to="{ name: 'tenant-modules', params: { id: tenant.public_id } }"
        class="text-primary-on-background inline-flex min-h-11 items-center self-start underline"
        data-testid="tenant-modules-link"
        >{{ t('tenantDetail.modules') }}</RouterLink
      >
      <RouterLink
        v-if="can('flag.leer')"
        :to="{ name: 'tenant-flags', params: { id: tenant.public_id } }"
        class="text-primary-on-background inline-flex min-h-11 items-center self-start underline"
        data-testid="tenant-flags-link"
        >{{ t('tenantDetail.flags') }}</RouterLink
      >
      <RouterLink
        v-if="can('salud.leer')"
        :to="{ name: 'tenant-health', params: { id: tenant.public_id } }"
        class="text-primary-on-background inline-flex min-h-11 items-center self-start underline"
        data-testid="tenant-health-link"
        >{{ t('tenantDetail.health') }}</RouterLink
      >
      <div :key="tenant.public_id" class="flex flex-col gap-8">
        <TenantTransitions :tenant="tenant" @changed="onChanged" />
        <TenantEditForm
          v-if="can('tenant.actualizar') && tenant.status !== 'eliminado'"
          :tenant="tenant"
          @updated="onUpdated"
        />
        <TenantSlugForm
          v-if="can('tenant.actualizar') && tenant.status !== 'eliminado'"
          :tenant="tenant"
          @updated="onUpdated"
        />
        <TenantCloneForm
          v-if="can('tenant.crear') && tenant.status !== 'en_alta' && tenant.status !== 'eliminado'"
          :tenant="tenant"
          @cloned="revision++"
        />
        <TenantHistory :key="revision" :public-id="tenant.public_id" />
      </div>
    </template>
  </div>
</template>
