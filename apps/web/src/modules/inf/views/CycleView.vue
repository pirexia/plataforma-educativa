<script setup lang="ts">
/**
 * `/infantil/ciclo` (`funcional.md §10`, `§13.6.2` punto 9, `REQ-INF-001`, `1.18-e1a`): etapas, tramos, máximos, escala, estado de
 * ratio, excepciones, registro diario y autorización. Se muestra con `ciclo_infantil.leer`; cada acción, con el permiso de su
 * *endpoint* y con el curso abierto (`CA-INF-137`). Ninguna lectura de esta pantalla es sensible: es configuración sin datos personales.
 */
import { computed, watch } from 'vue'
import { TriangleAlert } from '@lucide/vue'
import { useAcademicYear } from '@/academic-year'
import { useT } from '@/i18n'
import EmptyState from '@/layouts/components/EmptyState.vue'
import ErrorState from '@/layouts/components/ErrorState.vue'
import LoadingState from '@/layouts/components/LoadingState.vue'
import AuthorizationSection from '../components/AuthorizationSection.vue'
import ExceptionsSection from '../components/ExceptionsSection.vue'
import GroupsSection from '../components/GroupsSection.vue'
import LevelsSection from '../components/LevelsSection.vue'
import RatioRulesSection from '../components/RatioRulesSection.vue'
import RatioStatusSection from '../components/RatioStatusSection.vue'
import RecordsSection from '../components/RecordsSection.vue'
import { useCycle } from '../composables/useCycle'
import { usePermissions } from '../composables/usePermissions'

const t = useT()
const { can } = usePermissions()
const { selectedId, noActive, writable, readOnly } = useAcademicYear()
const cycle = useCycle()

const canUpdate = computed(() => can('ciclo_infantil.actualizar'))
const canEdit = computed(() => canUpdate.value && writable.value)
const canApprove = computed(() => can('ciclo_infantil.aprobar') && writable.value)

watch(
  selectedId,
  (year) => {
    if (year) void cycle.load(year)
  },
  { immediate: true },
)

function reload(): void {
  if (selectedId.value) void cycle.load(selectedId.value)
}

function refresh(): void {
  if (selectedId.value) void cycle.refresh(selectedId.value)
}
</script>

<template>
  <div class="mx-auto flex max-w-5xl flex-col gap-8 px-4 py-6">
    <h1 class="text-lg font-semibold">{{ t('inf.cycle.title') }}</h1>

    <p
      v-if="readOnly"
      role="note"
      data-slot="inf-read-only"
      class="border-border bg-muted rounded-lg border px-3 py-2 text-sm"
    >
      {{ t('inf.readOnly') }}
    </p>

    <EmptyState v-if="noActive" :icon="TriangleAlert" :title="t('inf.noYear')" text="" />
    <template v-else-if="selectedId">
      <LoadingState v-if="cycle.loading.value" />
      <ErrorState v-else-if="cycle.error.value" :state="cycle.error.value" @retry="reload" />
      <div v-else :key="selectedId" class="flex flex-col gap-8">
        <LevelsSection :year="selectedId" :can-edit="canEdit" :cycle="cycle" @changed="refresh" />
        <GroupsSection :can-edit="canEdit" :cycle="cycle" @changed="refresh" />
        <RatioRulesSection
          :year="selectedId"
          :can-edit="canEdit"
          :cycle="cycle"
          @changed="refresh"
        />
        <RatioStatusSection :cycle="cycle" />
        <ExceptionsSection
          :year="selectedId"
          :can-approve="canApprove"
          :cycle="cycle"
          @changed="refresh"
        />
        <RecordsSection :year="selectedId" :cycle="cycle" />
        <AuthorizationSection :can-edit="canUpdate" @changed="refresh" />
      </div>
    </template>
  </div>
</template>
