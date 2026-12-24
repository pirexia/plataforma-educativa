<script setup lang="ts">
/**
 * `/evaluacion/configuracion/competencias/:id` (`interfaz-competencias-1.16.md §4`, `REQ-CALIF-001`, `1.16-e1`): el
 * catálogo de competencias de una etapa. Sin datos personales. Cada acción se muestra solo con su permiso y con el curso
 * escribible; decide el servidor (`INV-002`).
 */
import { computed, nextTick, ref, shallowRef, watch } from 'vue'
import { onBeforeRouteLeave, useRoute, useRouter } from 'vue-router'
import { ChevronDown, ChevronRight } from '@lucide/vue'
import { useAcademicYear, usePinAcademicYear } from '@/academic-year'
import ConfirmDialog from '@/components/ConfirmDialog.vue'
import { Button } from '@/components/ui/button'
import { useConfirm } from '@/components/useConfirm'
import { useT } from '@/i18n'
import ErrorState from '@/layouts/components/ErrorState.vue'
import LoadingState from '@/layouts/components/LoadingState.vue'
import { resolveErrorState, type ShellErrorState } from '@/layouts/errorState'
import { listEducationLevels, listGradingScales } from '@/modules/acad/api'
import type { EducationLevel, GradingScale } from '@/modules/acad/types'
import { deleteCompetency, deleteCompetencyCatalog, getCompetencyCatalog } from '../api'
import CatalogScaleDialog from '../components/CatalogScaleDialog.vue'
import CompetencyDialog from '../components/CompetencyDialog.vue'
import DescriptorsDialog from '../components/DescriptorsDialog.vue'
import TemplateImportDialog from '../components/TemplateImportDialog.vue'
import { allPages } from '../composables/allPages'
import { actionErrorText } from '../composables/problem'
import { usePermissions } from '../composables/usePermissions'
import type { Competency, CompetencyCatalogDetail } from '../types'

const t = useT()
const route = useRoute()
const router = useRouter()
const { can } = usePermissions()
const confirmation = useConfirm()

const catalog = shallowRef<CompetencyCatalogDetail | null>(null)
const levels = shallowRef<EducationLevel[]>([])
const scales = shallowRef<GradingScale[]>([])
const loadError = shallowRef<ShellErrorState | null>(null)
const loading = ref(true)
const busy = ref(false)
const error = ref('')
const message = ref('')
const expanded = ref(new Set<string>())

const scaleOpen = ref(false)
const importOpen = ref(false)
const competencyOpen = ref(false)
const edited = shallowRef<Competency | null>(null)
const descriptorsOpen = ref(false)
const described = shallowRef<Competency | null>(null)
const descriptors = ref<InstanceType<typeof DescriptorsDialog>>()

usePinAcademicYear(computed(() => catalog.value?.academic_year ?? null))
const { writable, readOnly } = useAcademicYear()

const canCreate = computed(() => can('configuracion_evaluacion.crear') && writable.value)
const canUpdate = computed(() => can('configuracion_evaluacion.actualizar') && writable.value)
const canDelete = computed(() => can('configuracion_evaluacion.eliminar') && writable.value)
const canStructure = computed(() => can('estructura_academica.leer'))
const canAcademic = computed(() => can('configuracion_academica.leer'))

const level = computed(
  () => levels.value.find((item) => item.public_id === catalog.value?.education_level) ?? null,
)
const levelName = computed(() => level.value?.name ?? t('calif.unavailableName'))
const scaleName = computed(
  () =>
    scales.value.find((item) => item.public_id === catalog.value?.grading_scale)?.name ??
    t('calif.unavailableName'),
)

let sequence = 0

async function load(): Promise<void> {
  const current = ++sequence

  loading.value = true
  loadError.value = null
  catalog.value = null

  try {
    const next = await getCompetencyCatalog(String(route.params.id))
    const base = { academic_year: next.academic_year, per_page: 100 }
    const [nextLevels, nextScales] = await Promise.all([
      canStructure.value ? allPages((page) => listEducationLevels({ ...base, page })) : [],
      canAcademic.value ? allPages((page) => listGradingScales({ ...base, page })) : [],
    ])

    if (current !== sequence) return

    levels.value = nextLevels
    scales.value = nextScales
    catalog.value = next
  } catch (err) {
    if (current === sequence) loadError.value = resolveErrorState(err) ?? { kind: 'unexpected' }
  } finally {
    if (current === sequence) loading.value = false
  }
}

watch(
  () => route.params.id,
  (id) => {
    if (id) void load()
  },
  { immediate: true },
)

/** Relee el catálogo sin quitar lo que se ve. */
async function reload(): Promise<boolean> {
  if (!catalog.value) return false

  try {
    catalog.value = await getCompetencyCatalog(catalog.value.public_id)

    return true
  } catch (err) {
    error.value = actionErrorText(err, t)

    return false
  }
}

function start(): void {
  error.value = ''
  message.value = ''
}

async function saved(): Promise<void> {
  message.value = t('calif.competencies.flash.saved')
  await reload()
}

function toggle(id: string): void {
  const next = new Set(expanded.value)

  if (!next.delete(id)) next.add(id)

  expanded.value = next
}

function openCompetency(competency: Competency | null): void {
  start()
  edited.value = competency
  competencyOpen.value = true
}

/** `§2.1`: sin control de versión, se relee al abrir el editor. */
async function openDescriptors(competency: Competency): Promise<void> {
  start()

  if (!(await reload())) return

  described.value =
    catalog.value?.competencies.find((item) => item.public_id === competency.public_id) ?? null
  descriptorsOpen.value = described.value !== null
}

async function removeCompetency(competency: Competency, index: number): Promise<void> {
  start()

  const confirmed = await confirmation.ask({
    title: t('calif.competencies.confirmDelete.title', { code: competency.code }),
    description: t(
      competency.template_key !== null
        ? 'calif.competencies.templateDeleteWarning'
        : 'calif.competencies.confirmDelete.description',
    ),
    confirmLabel: t('calif.competencies.confirmDelete.confirm', { code: competency.code }),
    destructive: true,
  })

  if (!confirmed) return

  busy.value = true

  try {
    await deleteCompetency(competency.public_id)
    message.value = t('calif.competencies.flash.deleted')
    await reload()
    await nextTick()

    const items = catalog.value?.competencies ?? []
    const next = items[Math.min(index, items.length - 1)]

    document
      .getElementById(next ? `calif-competency-${next.public_id}` : 'calif-catalog-title')
      ?.focus()
  } catch (err) {
    error.value = actionErrorText(err, t)
  } finally {
    busy.value = false
  }
}

async function removeCatalog(): Promise<void> {
  if (!catalog.value) return

  start()

  const confirmed = await confirmation.ask({
    title: t('calif.competencies.catalog.confirmDelete.title', { name: levelName.value }),
    description: t('calif.competencies.catalog.confirmDelete.description', {
      count: catalog.value.competencies.length,
    }),
    confirmLabel: t('calif.competencies.catalog.confirmDelete.confirm', { name: levelName.value }),
    destructive: true,
  })

  if (!confirmed) return

  busy.value = true

  try {
    await deleteCompetencyCatalog(catalog.value.public_id)
    await router.push({ name: 'calif-config' })
  } catch (err) {
    error.value = actionErrorText(err, t)
  } finally {
    busy.value = false
  }
}

onBeforeRouteLeave(async () => {
  if (!descriptors.value?.dirty) return true

  return confirmation.ask({
    title: t('calif.competencies.descriptors.leave.title'),
    description: t('calif.competencies.descriptors.leave.description'),
    confirmLabel: t('calif.competencies.descriptors.leave.confirm'),
    cancelLabel: t('calif.competencies.descriptors.leave.cancel'),
    destructive: true,
  })
})
</script>

<template>
  <div class="mx-auto flex max-w-5xl flex-col gap-4 px-4 py-6 wrap-anywhere">
    <h1 class="text-lg font-semibold">{{ t('calif.competencies.catalog.title') }}</h1>

    <p
      v-if="readOnly"
      role="note"
      data-slot="calif-read-only"
      class="border-border bg-muted rounded-lg border px-3 py-2 text-sm"
    >
      {{ t('calif.readOnly') }}
    </p>

    <LoadingState v-if="loading" />
    <ErrorState v-else-if="loadError" :state="loadError" @retry="load" />
    <template v-else-if="catalog">
      <section class="flex flex-col gap-3" aria-labelledby="calif-catalog-title">
        <h2 id="calif-catalog-title" tabindex="-1" class="text-base font-semibold">
          {{ levelName }}
        </h2>
        <p class="text-sm">
          {{
            catalog.grading_scale
              ? t('calif.scales.levelScale', { scale: scaleName })
              : t('calif.competencies.noScale')
          }}
        </p>
        <div class="flex flex-wrap gap-2">
          <Button
            v-if="canUpdate"
            type="button"
            variant="outline"
            size="sm"
            :disabled="!canAcademic"
            @click="(start(), (scaleOpen = true))"
          >
            {{ t('calif.competencies.catalog.changeScale') }}
          </Button>
          <Button
            v-if="canCreate"
            type="button"
            variant="outline"
            size="sm"
            :disabled="!level"
            @click="(start(), (importOpen = true))"
          >
            {{ t('calif.competencies.catalog.importTemplate') }}
          </Button>
          <Button v-if="canCreate" type="button" size="sm" @click="openCompetency(null)">
            {{ t('calif.competencies.add') }}
          </Button>
          <Button
            v-if="canDelete"
            type="button"
            variant="outline"
            size="sm"
            :disabled="busy"
            @click="removeCatalog"
          >
            {{ t('calif.competencies.catalog.delete') }}
          </Button>
        </div>
        <p v-if="canUpdate && !canAcademic" class="text-muted-foreground text-sm">
          {{
            t('calif.competencies.catalog.missingPermission', {
              permission: 'configuracion_academica.leer',
            })
          }}
        </p>
        <p v-if="canCreate && !canStructure" class="text-muted-foreground text-sm">
          {{
            t('calif.competencies.catalog.missingPermission', {
              permission: 'estructura_academica.leer',
            })
          }}
        </p>
        <p role="status" data-testid="calif-competencies-message" class="text-sm">{{ message }}</p>
        <p v-if="error" role="alert" class="text-destructive text-sm">{{ error }}</p>

        <p v-if="catalog.competencies.length === 0" class="text-muted-foreground text-sm">
          {{ t('calif.competencies.catalog.empty') }}
        </p>
        <ul class="flex flex-col gap-2">
          <li
            v-for="(competency, index) in catalog.competencies"
            :key="competency.public_id"
            data-slot="calif-competency"
            class="border-border flex flex-col gap-2 rounded-lg border p-3"
          >
            <h3 class="text-sm font-semibold">
              <Button
                :id="`calif-competency-${competency.public_id}`"
                type="button"
                variant="ghost"
                class="h-auto max-w-full shrink justify-start text-left whitespace-normal"
                :aria-expanded="expanded.has(competency.public_id)"
                @click="toggle(competency.public_id)"
              >
                <ChevronDown
                  v-if="expanded.has(competency.public_id)"
                  class="size-4"
                  aria-hidden="true"
                />
                <ChevronRight v-else class="size-4" aria-hidden="true" />
                <span class="min-w-0">
                  {{ competency.code }} ·
                  <span :lang="competency.name_locale ?? undefined">{{ competency.name }}</span>
                </span>
              </Button>
            </h3>
            <p class="text-muted-foreground text-xs">
              {{
                competency.template_key !== null
                  ? t('calif.competencies.fromTemplate', { version: competency.template_version })
                  : t('calif.competencies.fromCentre')
              }}
            </p>
            <template v-if="expanded.has(competency.public_id)">
              <p v-if="competency.descriptors.length === 0" class="text-muted-foreground text-sm">
                {{ t('calif.competencies.descriptors.empty') }}
              </p>
              <ul v-else class="flex flex-col gap-1 pl-4 text-sm">
                <li v-for="item in competency.descriptors" :key="item.public_id">
                  <span class="font-medium">{{ item.code }}</span>
                  ·
                  <span :lang="item.description_locale ?? undefined">{{ item.description }}</span>
                </li>
              </ul>
            </template>
            <div class="flex flex-wrap gap-2">
              <Button
                v-if="canUpdate"
                type="button"
                variant="outline"
                size="sm"
                :aria-label="t('calif.competencies.editFor', { code: competency.code })"
                @click="openCompetency(competency)"
              >
                {{ t('calif.competencies.edit') }}
              </Button>
              <Button
                v-if="canUpdate"
                type="button"
                variant="outline"
                size="sm"
                :aria-label="t('calif.competencies.descriptors.editFor', { code: competency.code })"
                @click="openDescriptors(competency)"
              >
                {{ t('calif.competencies.descriptors.edit') }}
              </Button>
              <Button
                v-if="canDelete"
                type="button"
                variant="outline"
                size="sm"
                :disabled="busy"
                :aria-label="t('calif.competencies.deleteFor', { code: competency.code })"
                @click="removeCompetency(competency, index)"
              >
                {{ t('calif.competencies.delete') }}
              </Button>
            </div>
          </li>
        </ul>
      </section>

      <CatalogScaleDialog
        v-model:open="scaleOpen"
        :catalog="catalog"
        :level="{ id: catalog.education_level ?? '', name: levelName }"
        :scales="scales"
        @saved="saved"
      />
      <TemplateImportDialog
        v-if="level"
        v-model:open="importOpen"
        :catalog="catalog.public_id"
        :stage="level.stage"
        :can-add="canCreate"
        @imported="reload"
        @add="openCompetency(null)"
      />
      <CompetencyDialog
        v-model:open="competencyOpen"
        :catalog="catalog.public_id"
        :competency="edited"
        @saved="saved"
      />
      <DescriptorsDialog
        ref="descriptors"
        v-model:open="descriptorsOpen"
        :competency="described"
        @saved="saved"
      />
    </template>
    <ConfirmDialog
      :open="confirmation.open.value"
      :request="confirmation.request.value"
      @confirm="confirmation.confirm"
      @cancel="confirmation.cancel"
    />
  </div>
</template>
