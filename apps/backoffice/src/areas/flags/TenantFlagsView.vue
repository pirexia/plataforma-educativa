<script setup lang="ts">
/**
 * P-53 (`CA-BOUI-042`, `REQ-BO-005`): *flags* evaluados para un centro, con la causa (`matched_by`) traducida, y designación o
 * retirada del centro piloto (`tenant.actualizar`). La API no informa de si el centro ya lo es: se ofrecen las dos acciones.
 */
import { computed, nextTick, ref, shallowRef, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'

import { listTenantFlags, putEarlyAdopter } from '@/api/flags'
import { getTenant } from '@/api/tenants'
import type { Tenant, TenantFlag } from '@/api/types'
import { Button } from '@/components/ui/button'
import { Textarea } from '@/components/ui/textarea'
import { DataTable, type DataTableColumn, type DataTableLocalFetcher } from '@/data-table'
import { useT } from '@/i18n'
import ErrorState from '@/layouts/components/ErrorState.vue'
import LoadingState from '@/layouts/components/LoadingState.vue'
import { byTestId, focusWhenRendered } from '@/layouts/focus'
import FormField from '@/layouts/FormField.vue'
import { resolveErrorState, type ShellErrorState } from '@/layouts/errorState'
import { can } from '@/session/session'
import { formatDateTime } from '../tenants/format'
import { useFormSubmit } from '../tenants/useFormSubmit'

const t = useT()
const { te, locale } = useI18n()
const route = useRoute()

const publicId = computed(() => (route.name === 'tenant-flags' ? String(route.params.id) : null))
const tenant = shallowRef<Tenant | null>(null)
const error = shallowRef<ShellErrorState | null>(null)
const table = ref<{ refresh: () => Promise<void> } | null>(null)

const form = ref<HTMLFormElement | null>(null)
/** `true` designar, `false` retirar, `null` formulario cerrado. */
const action = ref<boolean | null>(null)
const reason = ref('')
const result = shallowRef<{ early_adopter_since: string | null } | null>(null)
const { busy, errors, formError, focusInvalid, reset, run } = useFormSubmit()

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
      action.value = null
      result.value = null
      void load()
    }
  },
  { immediate: true },
)

const fetchFlags: DataTableLocalFetcher<TenantFlag> = async ({ signal }) => ({
  data: await listTenantFlags(publicId.value ?? tenant.value!.public_id, signal),
})

const matchedBy = (value: string): string =>
  te(`flags.matchedBy.${value}`, locale.value) ? t(`flags.matchedBy.${value}`) : value

const columns: DataTableColumn<TenantFlag>[] = [
  { id: 'key', headerKey: 'flags.columns.key', rowHeader: true, hideable: false, card: 'title' },
  {
    id: 'enabled',
    headerKey: 'flags.columns.exposed',
    value: (row) => t(row.enabled ? 'flags.exposed.yes' : 'flags.exposed.no'),
    card: 'subtitle',
  },
  {
    id: 'matched_by',
    headerKey: 'flags.columns.matchedBy',
    value: (row) => matchedBy(row.matched_by),
    card: 'field',
  },
]

async function start(designate: boolean): Promise<void> {
  action.value = designate
  reason.value = ''
  result.value = null
  reset()
  await nextTick()
  document.getElementById('early-adopter-reason')?.focus()
}

async function cancel(): Promise<void> {
  const designate = action.value

  action.value = null
  await focusWhenRendered(byTestId(`early-adopter-${designate ? 'designate' : 'remove'}`))
}

async function submit(): Promise<void> {
  const designate = action.value

  if (designate === null) {
    return
  }

  if (reason.value.trim() === '') {
    reset()
    errors.value = { reason: [t('tenantDetail.reasonRequired')] }
    await focusInvalid(form.value)

    return
  }

  await run(form.value, async () => {
    result.value = await putEarlyAdopter(tenant.value!.public_id, designate, reason.value.trim())
    action.value = null
    await table.value?.refresh()
    await focusWhenRendered(byTestId('early-adopter-result'))
  })
}
</script>

<template>
  <div class="flex flex-col gap-4">
    <RouterLink
      v-if="publicId"
      :to="{ name: 'tenant-detail', params: { id: publicId } }"
      class="text-primary-on-background self-start underline"
    >
      {{ t('tenantModules.toTenant') }}
    </RouterLink>
    <ErrorState v-if="error" :state="error" @retry="load" />
    <LoadingState v-else-if="!tenant" />
    <template v-else>
      <h1 class="text-xl font-semibold break-words">
        {{ t('flags.tenant.heading', { name: tenant.name }) }}
      </h1>

      <section
        v-if="can('tenant.actualizar')"
        class="flex flex-col gap-3"
        aria-labelledby="early-adopter-title"
      >
        <h2 id="early-adopter-title" class="font-semibold">{{ t('flags.earlyAdopter.title') }}</h2>
        <p class="text-muted-foreground text-sm">{{ t('flags.earlyAdopter.intro') }}</p>
        <div v-if="action === null" class="flex flex-wrap gap-2">
          <Button
            type="button"
            variant="outline"
            class="min-h-11"
            data-testid="early-adopter-designate"
            @click="start(true)"
          >
            {{ t('flags.earlyAdopter.designate') }}
          </Button>
          <Button
            type="button"
            variant="outline"
            class="min-h-11"
            data-testid="early-adopter-remove"
            @click="start(false)"
          >
            {{ t('flags.earlyAdopter.remove') }}
          </Button>
        </div>
        <p
          role="status"
          tabindex="-1"
          class="text-sm outline-none"
          data-testid="early-adopter-result"
        >
          <template v-if="result">
            {{
              result.early_adopter_since
                ? t('flags.earlyAdopter.designated', {
                    date: formatDateTime(result.early_adopter_since, locale),
                  })
                : t('flags.earlyAdopter.removed')
            }}
          </template>
        </p>
        <form
          v-if="action !== null"
          ref="form"
          class="flex flex-col gap-3"
          data-testid="early-adopter-form"
          novalidate
          @submit.prevent="submit"
        >
          <FormField
            v-slot="{ control }"
            id="early-adopter-reason"
            :label="t('tenantDetail.fields.reason')"
            :hint="t('tenantNew.reasonHint')"
            :errors="errors.reason"
          >
            <Textarea v-bind="control" v-model="reason" required />
          </FormField>
          <p v-if="formError" role="alert" class="text-destructive text-sm">{{ formError }}</p>
          <div class="flex flex-wrap gap-2">
            <Button type="submit" class="min-h-11" :aria-disabled="busy || undefined">
              {{ t(action ? 'flags.earlyAdopter.designate' : 'flags.earlyAdopter.remove') }}
            </Button>
            <Button type="button" variant="outline" class="min-h-11" @click="cancel">
              {{ t('common.cancel') }}
            </Button>
          </div>
        </form>
      </section>

      <DataTable
        :key="tenant.public_id"
        ref="table"
        table-id="backoffice.tenantFlags"
        :caption="t('flags.tenant.caption', { name: tenant.name })"
        :columns="columns"
        mode="local"
        :fetcher="fetchFlags"
        :row-key="(row: TenantFlag) => row.key"
        :empty-title="t('flags.empty')"
        :card-heading-level="2"
        hide-single-page-footer
      >
        <template #cell-key="{ row }">
          <RouterLink
            :to="{ name: 'flag-detail', params: { key: row.key } }"
            class="text-primary-on-background inline-flex min-h-11 items-center break-all underline"
            >{{ row.key }}</RouterLink
          >
        </template>
        <template #cell-matched_by="{ row }">
          <span :data-testid="`matched-by-${row.key}`" :data-matched-by="row.matched_by">
            {{ matchedBy(row.matched_by) }}
          </span>
        </template>
      </DataTable>
    </template>
  </div>
</template>
