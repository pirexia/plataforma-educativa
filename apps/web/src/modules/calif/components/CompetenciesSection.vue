<script setup lang="ts">
/**
 * `interfaz-competencias-1.16.md §3` (`REQ-CALIF-001`, `1.16-e1`): un catálogo de competencias, opcional, por etapa.
 * Tiene su propia carga: si falla, los otros bloques de la configuración siguen funcionando.
 */
import { computed, ref, shallowRef } from 'vue'
import { useRouter } from 'vue-router'
import { Button } from '@/components/ui/button'
import { useT } from '@/i18n'
import ErrorState from '@/layouts/components/ErrorState.vue'
import LoadingState from '@/layouts/components/LoadingState.vue'
import { resolveErrorState, type ShellErrorState } from '@/layouts/errorState'
import type { EducationLevel, GradingScale } from '@/modules/acad/types'
import { listCompetencyCatalogs } from '../api'
import { allPages } from '../composables/allPages'
import { usePermissions } from '../composables/usePermissions'
import type { CompetencyCatalog } from '../types'
import CatalogScaleDialog from './CatalogScaleDialog.vue'

const props = defineProps<{
  year: string
  writable: boolean
  levels: readonly EducationLevel[]
  scales: readonly GradingScale[]
}>()

const t = useT()
const router = useRouter()
const { can } = usePermissions()

const canCreate = computed(() => can('configuracion_evaluacion.crear') && props.writable)
const catalogs = shallowRef<CompetencyCatalog[]>([])
const loading = ref(true)
const loadError = shallowRef<ShellErrorState | null>(null)
const notice = ref('')
const target = ref<{ id: string; name: string } | null>(null)
const dialogOpen = ref(false)

async function load(): Promise<void> {
  loadError.value = null

  try {
    catalogs.value = await allPages((page) =>
      listCompetencyCatalogs({ academic_year: props.year, per_page: 100, page }),
    )
  } catch (err) {
    loadError.value = resolveErrorState(err) ?? { kind: 'unexpected' }
  } finally {
    loading.value = false
  }
}

void load()

/** Las etapas del curso; sin permiso para listarlas, las que ya tienen catálogo. */
const rows = computed(() => {
  const known = props.levels.map((level) => ({ id: level.public_id, name: level.name }))
  const extra = catalogs.value
    .map((catalog) => catalog.education_level)
    .filter((id): id is string => id !== null && !known.some((level) => level.id === id))
    .map((id) => ({ id, name: t('calif.unavailableName') }))

  return [...known, ...extra].map((level) => ({
    ...level,
    catalog: catalogs.value.find((catalog) => catalog.education_level === level.id) ?? null,
  }))
})

function scaleName(id: string): string {
  return props.scales.find((item) => item.public_id === id)?.name ?? t('calif.unavailableName')
}

function openCreate(level: { id: string; name: string }): void {
  notice.value = ''
  target.value = level
  dialogOpen.value = true
}

function created(id: string): void {
  void router.push({ name: 'calif-competency-catalog', params: { id } })
}

/** `422 catalog_exists`: otra persona se adelantó. */
function alreadyExists(message: string): void {
  notice.value = message
  void load()
}
</script>

<template>
  <section class="flex flex-col gap-3" aria-labelledby="calif-competencies-title">
    <h2 id="calif-competencies-title" class="text-sm font-semibold">
      {{ t('calif.competencies.title') }}
    </h2>
    <p v-if="notice" role="alert" class="text-destructive text-sm">{{ notice }}</p>
    <LoadingState v-if="loading" />
    <ErrorState v-else-if="loadError" :state="loadError" @retry="load" />
    <ul v-else class="flex flex-col gap-3">
      <li
        v-for="level in rows"
        :key="level.id"
        data-slot="calif-competency-level"
        class="border-border rounded-lg border p-3"
      >
        <h3 class="text-sm font-semibold">{{ level.name }}</h3>
        <div class="mt-1 flex flex-wrap items-center justify-between gap-2">
          <p class="text-sm">
            <template v-if="!level.catalog">{{ t('calif.competencies.none') }}</template>
            <template v-else-if="!level.catalog.grading_scale">
              {{ t('calif.competencies.noScale') }}
            </template>
            <template v-else>
              {{ t('calif.scales.levelScale', { scale: scaleName(level.catalog.grading_scale) }) }}
            </template>
          </p>
          <Button v-if="level.catalog" as-child variant="outline" size="sm">
            <RouterLink
              :to="{ name: 'calif-competency-catalog', params: { id: level.catalog.public_id } }"
              :aria-label="t('calif.competencies.openFor', { name: level.name })"
            >
              {{ t('calif.competencies.open') }}
            </RouterLink>
          </Button>
          <Button
            v-else-if="canCreate"
            type="button"
            variant="outline"
            size="sm"
            :aria-label="t('calif.competencies.createFor', { name: level.name })"
            @click="openCreate(level)"
          >
            {{ t('calif.competencies.create') }}
          </Button>
        </div>
      </li>
    </ul>

    <CatalogScaleDialog
      v-model:open="dialogOpen"
      :catalog="null"
      :level="target"
      :scales="scales"
      @created="created"
      @exists="alreadyExists"
    />
  </section>
</template>
