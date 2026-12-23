<script setup lang="ts">
/** P-50 (detalle), P-51 y P-52 (`REQ-BO-005`): un *flag* con sus reglas vigentes, el interruptor y el editor. */
import { computed, shallowRef, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'

import { getFlag } from '@/api/flags'
import type { FeatureFlagDetail, FlagRule } from '@/api/types'
import { useT } from '@/i18n'
import ErrorState from '@/layouts/components/ErrorState.vue'
import LoadingState from '@/layouts/components/LoadingState.vue'
import { resolveErrorState, type ShellErrorState } from '@/layouts/errorState'
import { can } from '@/session/session'
import { formatDateTime } from '../tenants/format'
import FlagRulesEditor from './FlagRulesEditor.vue'
import FlagStateSwitch from './FlagStateSwitch.vue'
import { useFlagTexts } from './names'

const t = useT()
const { locale } = useI18n()
const { text, moduleName } = useFlagTexts()
const route = useRoute()

const flag = shallowRef<FeatureFlagDetail | null>(null)
const error = shallowRef<ShellErrorState | null>(null)
const flagKey = computed(() => (route.name === 'flag-detail' ? String(route.params.key) : null))

async function load(): Promise<void> {
  const key = flagKey.value

  if (key === null) {
    return
  }

  error.value = null

  try {
    const value = await getFlag(key)

    if (flagKey.value === key) {
      flag.value = value
    }
  } catch (cause) {
    error.value = resolveErrorState(cause)
  }
}

watch(
  flagKey,
  (key) => {
    if (key !== null) {
      flag.value = null
      void load()
    }
  },
  { immediate: true },
)

function ruleTarget(rule: FlagRule): string {
  if (rule.scope_type === 'percentage') {
    return `${rule.percentage}%`
  }

  return rule.tenant_public_id ?? rule.role_code ?? ''
}
</script>

<template>
  <div class="mx-auto flex max-w-4xl flex-col gap-6">
    <RouterLink :to="{ name: 'flags' }" class="text-primary-on-background self-start underline">
      {{ t('flags.toList') }}
    </RouterLink>
    <ErrorState v-if="error" :state="error" @retry="load" />
    <LoadingState v-else-if="!flag" />
    <template v-else>
      <div class="flex flex-col gap-1">
        <h1 class="text-xl font-semibold break-all">{{ flag.key }}</h1>
        <p class="text-sm">{{ text(flag.name_key) }}</p>
        <p class="text-muted-foreground text-sm">{{ text(flag.description_key) }}</p>
      </div>
      <dl class="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-[max-content_1fr]">
        <dt class="text-muted-foreground">{{ t('flags.fields.module') }}</dt>
        <dd>{{ moduleName(flag.module_code) }}</dd>
        <dt class="text-muted-foreground">{{ t('flags.fields.rolloutUnit') }}</dt>
        <dd>{{ t(`flags.rolloutUnit.${flag.rollout_unit}`) }}</dd>
        <dt class="text-muted-foreground">{{ t('flags.fields.status') }}</dt>
        <dd data-testid="flag-status" :data-status="flag.status">
          {{ t(`flags.status.${flag.status}`) }}
        </dd>
        <template v-if="flag.status_reason">
          <dt class="text-muted-foreground">{{ t('flags.fields.statusReason') }}</dt>
          <dd class="break-words">{{ flag.status_reason }}</dd>
        </template>
        <dt class="text-muted-foreground">{{ t('flags.fields.rulesVersion') }}</dt>
        <dd data-testid="flag-version">{{ flag.rules_version }}</dd>
        <template v-if="flag.retired_at">
          <dt class="text-muted-foreground">{{ t('flags.fields.retiredAt') }}</dt>
          <dd>{{ formatDateTime(flag.retired_at, locale) }}</dd>
        </template>
      </dl>
      <p v-if="flag.retired_at" class="text-sm" data-testid="flag-retired">
        {{ t('flags.retiredNotice') }}
      </p>

      <FlagStateSwitch
        v-if="can('flag.gestionar') && !flag.retired_at"
        :key="flag.key"
        :flag="flag"
        @changed="load"
      />

      <section class="flex flex-col gap-2" aria-labelledby="flag-rules-title">
        <h2 id="flag-rules-title" class="font-semibold">{{ t('flags.rules.title') }}</h2>
        <p v-if="flag.rules.length === 0" class="text-muted-foreground text-sm">
          {{ t('flags.rules.none') }}
        </p>
        <ul v-else class="flex flex-col gap-1 text-sm" data-testid="flag-current-rules">
          <li v-for="rule in flag.rules" :key="rule.public_id" class="break-words">
            <span class="font-medium">{{ t(`flags.scope.${rule.scope_type}`) }}</span>
            {{ ruleTarget(rule) }}
            · {{ t(rule.enabled ? 'flags.rules.on' : 'flags.rules.off') }}
          </li>
        </ul>
      </section>

      <FlagRulesEditor v-if="!flag.retired_at" :key="flag.key" :flag="flag" @saved="load" />
    </template>
  </div>
</template>
