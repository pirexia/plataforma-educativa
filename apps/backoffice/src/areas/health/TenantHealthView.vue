<script setup lang="ts">
/**
 * P-40 (`CA-BOUI-034`, `REQ-BO-004`): ficha de salud de un centro. Solo se pintan los bloques y campos que la API devuelve:
 * un dato ausente no se ha medido y **no** es un cero (`RN-BO-83`); un cero medido sí se muestra. P-41 va debajo.
 */
import { computed, shallowRef, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'

import { getTenantHealth } from '@/api/health'
import { getTenant } from '@/api/tenants'
import type { Tenant, TenantHealth, TenantJobs } from '@/api/types'
import { useT } from '@/i18n'
import ErrorState from '@/layouts/components/ErrorState.vue'
import LoadingState from '@/layouts/components/LoadingState.vue'
import { resolveErrorState, type ShellErrorState } from '@/layouts/errorState'
import { useModuleNames } from '../modules/names'
import { formatDateTime } from '../tenants/format'
import FailedJobs from './FailedJobs.vue'

interface Entry {
  id: string
  label: string
  text: string | number
}

const t = useT()
const { locale, te } = useI18n()
const { name, names } = useModuleNames()
const route = useRoute()
const publicId = computed(() => (route.name === 'tenant-health' ? String(route.params.id) : null))
const tenant = shallowRef<Tenant | null>(null)
const health = shallowRef<TenantHealth | null>(null)
const error = shallowRef<ShellErrorState | null>(null)

async function load(): Promise<void> {
  const id = publicId.value

  if (id === null) {
    return
  }

  error.value = null

  try {
    const [value, report] = await Promise.all([getTenant(id), getTenantHealth(id)])

    if (publicId.value === id) {
      tenant.value = value
      health.value = report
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
      health.value = null
      void load()
    }
  },
  { immediate: true },
)

function onJobs(jobs: TenantJobs): void {
  if (health.value !== null) {
    health.value = { ...health.value, jobs }
  }
}

/** Solo lo presente: `null` y `undefined` no generan fila; `0` sí. */
function entries(rows: [string, string, string | number | null | undefined][]): Entry[] {
  return rows.flatMap(([id, label, text]) =>
    text === null || text === undefined || text === '' ? [] : [{ id, label, text }],
  )
}

const date = (value: string | null | undefined) => formatDateTime(value ?? null, locale.value)

const blocks = computed(() => {
  const report = health.value

  if (report === null) {
    return []
  }

  const list: { id: string; rows: Entry[] }[] = []

  if (report.tenant) {
    list.push({
      id: 'tenant',
      rows: entries([
        ['status', 'tenants.columns.status', t(`tenants.status.${report.tenant.status}`)],
        [
          'provisioning',
          'tenants.columns.provisioning',
          t(`tenants.provisioning.${report.tenant.provisioning.state}`),
        ],
        ['suspended-at', 'tenantDetail.fields.suspendedAt', date(report.tenant.suspended_at)],
        ['grace-ends', 'tenantDetail.fields.graceEndsAt', date(report.tenant.grace_period_ends_at)],
        [
          'grace-expired',
          'tenantDetail.fields.graceExpiredAt',
          date(report.tenant.grace_period_expired_at),
        ],
      ]),
    })
  }

  if (report.jobs) {
    list.push({
      id: 'jobs',
      rows: entries([
        ['queued', 'tenantHealth.jobs.queued', report.jobs.queued],
        ['failed', 'tenantHealth.jobs.failed', report.jobs.failed],
        ['failed-recent', 'tenantHealth.jobs.failedRecent', report.jobs.failed_recent],
        ['last-failed', 'tenantHealth.jobs.lastFailedAt', date(report.jobs.last_failed_at)],
      ]),
    })
  }

  if (report.platform_incident) {
    const { action, occurred_at: occurredAt } = report.platform_incident

    list.push({
      id: 'platform_incident',
      rows: entries([
        [
          'action',
          'tenantHealth.incident.action',
          te(`adminActions.${action}`) ? t(`adminActions.${action}`) : action,
        ],
        ['occurred-at', 'tenantHistory.columns.date', date(occurredAt)],
      ]),
    })
  }

  if (report.modules) {
    list.push({
      id: 'modules',
      rows: entries([['contracted', 'tenantHealth.modules.contracted', report.modules.contracted]]),
    })
  }

  if (report.platform) {
    list.push({
      id: 'platform',
      rows: entries([['version', 'tenantHealth.platform.version', report.platform.version]]),
    })
  }

  return list
})
</script>

<template>
  <div class="mx-auto flex max-w-4xl flex-col gap-6">
    <RouterLink
      v-if="publicId"
      :to="{ name: 'tenant-detail', params: { id: publicId } }"
      class="text-primary-on-background self-start underline"
    >
      {{ t('tenantModules.toTenant') }}
    </RouterLink>
    <ErrorState v-if="error" :state="error" @retry="load" />
    <LoadingState v-else-if="!tenant || !health" />
    <template v-else>
      <h1 class="text-xl font-semibold break-words">
        {{ t('tenantHealth.heading', { name: tenant.name }) }}
      </h1>

      <section
        v-for="block in blocks"
        :key="block.id"
        class="flex flex-col gap-2"
        :aria-labelledby="`health-${block.id}-title`"
        :data-testid="`health-${block.id}`"
      >
        <h2 :id="`health-${block.id}-title`" class="font-semibold">
          {{ t(`tenantHealth.blocks.${block.id}`) }}
        </h2>
        <dl class="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-[max-content_1fr]">
          <template v-for="row in block.rows" :key="row.id">
            <dt class="text-muted-foreground">
              {{ t(row.label, { hours: health.jobs?.failed_recent_hours }) }}
            </dt>
            <dd class="break-words" :data-testid="`health-${block.id}-${row.id}`">
              {{ row.text }}
            </dd>
          </template>
        </dl>
        <template v-if="block.id === 'modules' && health.modules">
          <p v-if="health.modules.dependency_inconsistencies.length === 0" class="text-sm">
            {{ t('tenantHealth.modules.consistent') }}
          </p>
          <ul v-else class="text-destructive text-sm" data-testid="health-inconsistencies">
            <li v-for="item in health.modules.dependency_inconsistencies" :key="item.module_code">
              {{
                t('tenantHealth.modules.inconsistent', {
                  module: name(item.module_code),
                  modules: names(item.missing_dependencies),
                })
              }}
            </li>
          </ul>
        </template>
        <template v-if="block.id === 'platform' && health.platform">
          <h3 class="text-muted-foreground text-sm">{{ t('tenantHealth.platform.migrations') }}</h3>
          <ul class="text-sm break-all">
            <li v-for="migration in health.platform.migrations" :key="migration.name">
              {{
                t('tenantHealth.platform.migration', {
                  name: migration.name,
                  batch: migration.batch,
                })
              }}
            </li>
          </ul>
        </template>
      </section>

      <FailedJobs :key="tenant.public_id" :public-id="tenant.public_id" @jobs="onJobs" />
    </template>
  </div>
</template>
