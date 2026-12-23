<script setup lang="ts">
/** Vista previa de impacto (`CA-BOUI-031`, `RN-BO-68`): qué cambiaría, qué se arrastra, qué lo bloquea y a quién afecta. */
import type { ModulePreview } from '@/api/types'
import { useT } from '@/i18n'
import { useModuleNames } from './names'

defineProps<{ preview: ModulePreview }>()

const t = useT()
const { name, names } = useModuleNames()
</script>

<template>
  <section class="border-border flex flex-col gap-2 rounded-md border p-3 text-sm">
    <h3 class="font-medium">{{ t('modulePreview.title') }}</h3>
    <dl class="grid gap-x-6 gap-y-1 sm:grid-cols-[max-content_1fr]">
      <template v-if="preview.modules_to_contract.length">
        <dt class="text-muted-foreground">{{ t('modulePreview.toContract') }}</dt>
        <dd data-testid="preview-contract">{{ names(preview.modules_to_contract) }}</dd>
      </template>
      <template v-if="preview.modules_to_decontract.length">
        <dt class="text-muted-foreground">{{ t('modulePreview.toDecontract') }}</dt>
        <dd data-testid="preview-decontract">{{ names(preview.modules_to_decontract) }}</dd>
      </template>
      <template v-if="preview.cascaded_dependencies.length">
        <dt class="text-muted-foreground">{{ t('modulePreview.cascaded') }}</dt>
        <dd data-testid="preview-cascaded">{{ names(preview.cascaded_dependencies) }}</dd>
      </template>
      <dt class="text-muted-foreground">{{ t('modulePreview.usersAffected') }}</dt>
      <dd data-testid="preview-users">{{ preview.impact.users_affected }}</dd>
      <dt class="text-muted-foreground">{{ t('modulePreview.screensRemoved') }}</dt>
      <dd data-testid="preview-screens">
        {{ preview.impact.screens_removed.join(', ') || t('modulePreview.none') }}
      </dd>
      <dt class="text-muted-foreground">{{ t('modulePreview.integrationsDisabled') }}</dt>
      <dd data-testid="preview-integrations">
        {{ preview.impact.integrations_disabled.join(', ') || t('modulePreview.none') }}
      </dd>
    </dl>
    <p
      v-if="!preview.modules_to_contract.length && !preview.modules_to_decontract.length"
      data-testid="preview-nothing"
    >
      {{ t('modulePreview.nothing') }}
    </p>
    <ul v-if="preview.blocked.length" class="text-destructive" data-testid="preview-blocked">
      <li v-for="item in preview.blocked" :key="`${item.module_code}-${item.reason_code}`">
        {{ t(item.reason_code, { module_code: name(item.module_code) }) }}
      </li>
    </ul>
  </section>
</template>
