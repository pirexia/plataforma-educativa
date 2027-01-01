<script setup lang="ts">
/**
 * `/evaluacion/configuracion` (`interfaz-1.16-d.md §4`, `REQ-CALIF-001`, `1.16-d1`): períodos de evaluación, escalas por etapa
 * y catálogos de competencias (`interfaz-competencias-1.16.md §3`) del curso académico seleccionado.
 */
import { watch } from 'vue'
import { TriangleAlert } from '@lucide/vue'
import { useAcademicYear } from '@/academic-year'
import { useT } from '@/i18n'
import EmptyState from '@/layouts/components/EmptyState.vue'
import ErrorState from '@/layouts/components/ErrorState.vue'
import LoadingState from '@/layouts/components/LoadingState.vue'
import CompetenciesSection from '../components/CompetenciesSection.vue'
import PeriodsSection from '../components/PeriodsSection.vue'
import ScalesSection from '../components/ScalesSection.vue'
import { useConfigCatalog } from '../composables/useConfigCatalog'

const t = useT()
const { selectedId, noActive, writable, readOnly } = useAcademicYear()
const catalog = useConfigCatalog()

watch(
  selectedId,
  (year) => {
    if (year) void catalog.load(year)
  },
  { immediate: true },
)

function retry(): void {
  if (selectedId.value) void catalog.load(selectedId.value)
}

function goToScales(): void {
  const heading = document.getElementById('calif-scales-title')

  heading?.scrollIntoView?.({ block: 'start' })
  heading?.focus()
}
</script>

<template>
  <div class="mx-auto flex max-w-5xl flex-col gap-6 px-4 py-6">
    <h1 class="text-lg font-semibold">{{ t('calif.config.title') }}</h1>
    <RouterLink
      :to="{ name: 'calif-report-settings' }"
      class="text-primary-on-background self-start text-sm underline underline-offset-4"
    >
      {{ t('calif.config.reportSettings') }}
    </RouterLink>

    <p
      v-if="readOnly"
      role="note"
      data-slot="calif-read-only"
      class="border-border bg-muted rounded-lg border px-3 py-2 text-sm"
    >
      {{ t('calif.readOnly') }}
    </p>

    <EmptyState v-if="noActive" :icon="TriangleAlert" :title="t('calif.noYear')" text="" />
    <template v-else-if="selectedId">
      <LoadingState v-if="catalog.loading.value" />
      <ErrorState v-else-if="catalog.error.value" :state="catalog.error.value" @retry="retry" />
      <template v-else>
        <PeriodsSection
          :key="selectedId"
          :year="selectedId"
          :writable="writable"
          :levels="catalog.levels.value"
          :academic-periods="catalog.academicPeriods.value"
          :can-structure="catalog.canStructure.value"
          :missing-permission="catalog.missingPermission.value"
          @go-to-scales="goToScales"
        />
        <ScalesSection
          :year="selectedId"
          :writable="writable"
          :levels="catalog.levels.value"
          :subjects="catalog.subjects.value"
          :scales="catalog.scales.value"
          :assignments="catalog.assignments.value"
          :missing-permission="catalog.missingPermission.value"
          @changed="catalog.reloadAssignments(selectedId)"
        />
        <CompetenciesSection
          :key="`competencies-${selectedId}`"
          :year="selectedId"
          :writable="writable"
          :levels="catalog.levels.value"
          :scales="catalog.scales.value"
        />
      </template>
    </template>
  </div>
</template>
