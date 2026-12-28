<script setup lang="ts">
/** Vista previa y `impact` de una escritura (P-51, `CA-BOUI-040`, `api.md §2.13`): a cuántos centros expone el conjunto. */
import { computed } from 'vue'

import type { FlagImpact } from '@/api/types'
import { useT } from '@/i18n'

const props = defineProps<{ impact: FlagImpact; title: string }>()

const t = useT()

const byRule = computed(() => Object.entries(props.impact.by_rule))

// El servidor vacía la lista al superar el umbral: el total distingue «ninguno» de «demasiados» (#1030).
const listed = (ids: string[], total: number): string => {
  if (total === 0) return t('flags.impact.none')
  if (ids.length === 0) return t('flags.impact.tooMany', { count: total })
  return `${ids.length}: ${ids.join(', ')}`
}
</script>

<template>
  <section class="border-border flex flex-col gap-2 rounded-md border p-3 text-sm">
    <h3 class="font-medium">{{ title }}</h3>
    <dl class="grid gap-x-6 gap-y-1 sm:grid-cols-[max-content_1fr]">
      <dt class="text-muted-foreground">{{ t('flags.impact.exposed') }}</dt>
      <dd data-testid="impact-exposed">
        {{
          t('flags.impact.ofTotal', {
            count: impact.exposed_tenants,
            total: impact.total_tenants,
          })
        }}
      </dd>
      <dt class="text-muted-foreground">{{ t('flags.fields.rolloutUnit') }}</dt>
      <dd>{{ t(`flags.rolloutUnit.${impact.rollout_unit}`) }}</dd>
      <dt class="text-muted-foreground">{{ t('flags.impact.newlyExposed') }}</dt>
      <dd class="break-all" data-testid="impact-newly-exposed">
        {{ listed(impact.newly_exposed, impact.newly_exposed_total) }}
      </dd>
      <dt class="text-muted-foreground">{{ t('flags.impact.newlyHidden') }}</dt>
      <dd class="break-all" data-testid="impact-newly-hidden">
        {{ listed(impact.newly_hidden, impact.newly_hidden_total) }}
      </dd>
      <template v-for="[rule, count] in byRule" :key="rule">
        <dt class="text-muted-foreground">
          {{ t('flags.impact.byRule', { rule: t(`flags.scope.${rule}`) }) }}
        </dt>
        <dd :data-testid="`impact-rule-${rule}`">{{ count }}</dd>
      </template>
      <template v-if="impact.role_filter.length">
        <dt class="text-muted-foreground">{{ t('flags.impact.roleFilter') }}</dt>
        <dd data-testid="impact-roles">{{ impact.role_filter.join(', ') }}</dd>
      </template>
    </dl>
  </section>
</template>
