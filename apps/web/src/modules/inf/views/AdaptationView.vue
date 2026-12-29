<script setup lang="ts">
/**
 * `/infantil/adaptacion` (`funcional.md §10`, `§13.6.2` puntos 3, 4, 10 y 12, `REQ-INF-004`, `1.18-e1b`): lista, alta, detalle,
 * calendario, evolución y publicación. La lista y el detalle son lecturas auditadas: salen de un botón (`CA-INF-135`).
 */
import { computed, ref, shallowRef, watch } from 'vue'
import { TriangleAlert } from '@lucide/vue'
import { useAcademicYear } from '@/academic-year'
import { listEnrollments } from '@/modules/alum/api'
import type { Enrollment } from '@/modules/alum/types'
import ConfirmDialog from '@/components/ConfirmDialog.vue'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog'
import { Label } from '@/components/ui/label'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import { Textarea } from '@/components/ui/textarea'
import { DataTable, type DataTableColumn, type DataTableFetcher } from '@/data-table'
import { useT } from '@/i18n'
import EmptyState from '@/layouts/components/EmptyState.vue'
import ErrorState from '@/layouts/components/ErrorState.vue'
import LoadingState from '@/layouts/components/LoadingState.vue'
import { createAdaptationPlan, getAdaptationPlan, listAdaptationPlans } from '../api'
import ActionMessage from '../components/ActionMessage.vue'
import DaysEditor from '../components/DaysEditor.vue'
import PlanDetail from '../components/PlanDetail.vue'
import { allPages } from '../composables/allPages'
import { formatCivilDate } from '../composables/civilDate'
import { readErrorText } from '../composables/problem404'
import { useAction } from '../composables/useAction'
import { useGroupOptions } from '../composables/useGroupOptions'
import { usePermissions } from '../composables/usePermissions'
import { useUnsaved } from '../composables/useUnsaved'
import type { AdaptationPlan, PlanDayInput, PlanSummary } from '../types'

const ALL = '__all__'

const t = useT()
const { can } = usePermissions()
const { selectedId, noActive, writable, readOnly } = useAcademicYear()
const options = useGroupOptions()

const group = ref(ALL)
const queried = ref(false)
const plan = shallowRef<AdaptationPlan | null>(null)
const detailError = ref('')
const detailLoading = ref(false)
const planDirty = ref(false)
const table = ref<{ refresh: () => Promise<void> } | null>(null)
let sequence = 0

const canCreate = computed(
  () => can('adaptacion_infantil.crear') && can('matricula.leer') && writable.value,
)
const canUpdate = computed(() => can('adaptacion_infantil.actualizar') && writable.value)
const canPublish = computed(() => can('adaptacion_infantil.publicar') && writable.value)
const canDelete = computed(() => can('adaptacion_infantil.eliminar') && writable.value)

const creating = ref(false)
const create = useAction()
const formGroup = ref('')
const enrollment = ref('')
const enrollments = shallowRef<Enrollment[]>([])
const enrollmentError = ref('')
const notes = ref('')
const days = ref<PlanDayInput[]>([])
let enrollmentSequence = 0

function closePlan(): void {
  sequence++
  plan.value = null
  detailError.value = ''
  detailLoading.value = false
  planDirty.value = false
}

watch(selectedId, (year) => {
  group.value = ALL
  queried.value = false
  closePlan()
  creating.value = false
  if (year) void options.load(year)
})
watch(group, () => {
  queried.value = false
  closePlan()
})
if (selectedId.value) void options.load(selectedId.value)

/** Cambiar de grupo o consultar cierra el plan abierto: con cambios sin guardar, antes se pregunta (#1159). */
async function changeGroup(value: unknown): Promise<void> {
  if (await leaving.mayLeave()) group.value = String(value)
}

async function consult(): Promise<void> {
  if (!(await leaving.mayLeave())) return

  closePlan()

  if (queried.value) void table.value?.refresh()
  else queried.value = true
}

const fetchRows: DataTableFetcher<PlanSummary> = (query) =>
  listAdaptationPlans({
    academic_year: selectedId.value!,
    group: group.value === ALL ? undefined : group.value,
    page: query.page,
    per_page: query.per_page,
  })

const columns = computed<DataTableColumn<PlanSummary>[]>(() => [
  {
    id: 'student',
    headerKey: 'inf.adaptation.columns.student',
    value: (r) => r.student?.display_name,
    rowHeader: true,
    hideable: false,
    card: 'title',
  },
  {
    id: 'group',
    headerKey: 'inf.adaptation.columns.group',
    value: (r) => r.group?.name,
    card: 'field',
  },
  { id: 'status', headerKey: 'inf.adaptation.columns.status', card: 'subtitle' },
  {
    id: 'first',
    headerKey: 'inf.adaptation.columns.first',
    value: (r) => (r.first_date ? formatCivilDate(r.first_date) : ''),
    card: 'field',
  },
  {
    id: 'last',
    headerKey: 'inf.adaptation.columns.last',
    value: (r) => (r.last_date ? formatCivilDate(r.last_date) : ''),
    card: 'field',
  },
  { id: 'actions', headerKey: 'inf.adaptation.columns.actions', hideable: false, card: 'actions' },
])

const leaving = useUnsaved(() => planDirty.value || (creating.value && formDirty()))

async function openPlan(row: PlanSummary): Promise<void> {
  if (!(await leaving.mayLeave())) return

  closePlan()

  const current = sequence

  detailLoading.value = true

  try {
    const next = await getAdaptationPlan(row.public_id)

    if (current === sequence) plan.value = next
  } catch (err) {
    if (current === sequence) detailError.value = readErrorText(err, t, 'inf.adaptation.notFound')
  } finally {
    if (current === sequence) detailLoading.value = false
  }
}

async function afterDelete(): Promise<void> {
  closePlan()
  await table.value?.refresh()
}

// --- Alta --------------------------------------------------------------------------------------

const emptyDay = (): PlanDayInput => ({ date: '', planned_entry: '', planned_exit: '' })
const formDirty = (): boolean =>
  notes.value !== '' || days.value.some((d) => d.date || d.planned_entry || d.planned_exit)

/** El alta sustituye al plan abierto al guardar: con cambios sin guardar, antes se pregunta (#1166). */
async function openCreate(): Promise<void> {
  if (planDirty.value) {
    if (!(await leaving.mayLeave())) return

    closePlan()
  }

  create.reset()
  formGroup.value = group.value === ALL ? '' : group.value
  enrollment.value = ''
  notes.value = ''
  days.value = [emptyDay()]
  creating.value = true
  void loadEnrollments()
}

async function loadEnrollments(): Promise<void> {
  const current = ++enrollmentSequence

  enrollments.value = []
  enrollmentError.value = ''

  if (!formGroup.value || !selectedId.value) return

  try {
    const next = await allPages((page) =>
      listEnrollments({
        academic_year: selectedId.value!,
        group: formGroup.value,
        status: 'activa',
        page,
        per_page: 100,
      }),
    )

    if (current === enrollmentSequence) enrollments.value = next
  } catch (err) {
    if (current === enrollmentSequence) {
      enrollmentError.value = readErrorText(err, t, 'inf.daily.notFound')
    }
  }
}

watch(formGroup, () => {
  enrollment.value = ''
  if (creating.value) void loadEnrollments()
})

async function submit(): Promise<void> {
  let next: AdaptationPlan | undefined

  if (
    (await create.run(async () => {
      next = await createAdaptationPlan({
        enrollment: enrollment.value,
        notes: notes.value.trim() || null,
        days: days.value,
      })
    }, t('inf.adaptation.created'))) &&
    next
  ) {
    creating.value = false
    closePlan()
    plan.value = next
    if (queried.value) await table.value?.refresh()
  }
}
</script>

<template>
  <div class="mx-auto flex max-w-5xl flex-col gap-6 px-4 py-6">
    <h1 class="text-lg font-semibold">{{ t('inf.adaptation.title') }}</h1>

    <p
      v-if="readOnly"
      role="note"
      data-slot="inf-read-only"
      class="border-border bg-muted rounded-lg border px-3 py-2 text-sm"
    >
      {{ t('inf.readOnly') }}
    </p>

    <EmptyState
      v-if="!options.canPick.value"
      :icon="TriangleAlert"
      :title="t('inf.noGroupAccess.title')"
      :text="t('inf.noGroupAccess.text')"
    />
    <EmptyState v-else-if="noActive" :icon="TriangleAlert" :title="t('inf.noYear')" text="" />
    <template v-else>
      <LoadingState v-if="!selectedId || options.loading.value" />
      <ErrorState
        v-else-if="options.error.value"
        :state="options.error.value"
        @retry="selectedId && options.load(selectedId)"
      />
      <form v-else class="flex flex-wrap items-end gap-3" @submit.prevent="consult">
        <div class="flex flex-col gap-1">
          <Label for="inf-plan-group">{{ t('inf.adaptation.group') }}</Label>
          <Select :model-value="group" @update:model-value="changeGroup">
            <SelectTrigger id="inf-plan-group" class="min-w-40">
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem :value="ALL">{{ t('inf.adaptation.allGroups') }}</SelectItem>
              <SelectItem v-for="g in options.groups.value" :key="g.public_id" :value="g.public_id">
                {{ g.name }}
              </SelectItem>
            </SelectContent>
          </Select>
        </div>
        <Button type="submit">{{ t('inf.adaptation.consult') }}</Button>
        <Button v-if="canCreate" type="button" variant="outline" @click="openCreate">
          {{ t('inf.adaptation.new') }}
        </Button>
      </form>

      <DataTable
        v-if="queried && selectedId"
        :key="`${selectedId}-${group}`"
        ref="table"
        table-id="inf.adaptation_plans"
        :caption="t('inf.adaptation.caption')"
        :columns="columns"
        mode="page"
        :fetcher="fetchRows"
        :empty-title="t('inf.adaptation.empty')"
        :card-heading-level="2"
        hide-single-page-footer
      >
        <template #cell-status="{ row }">
          <Badge :variant="row.status === 'publicado' ? 'default' : 'secondary'">
            {{ t(`inf.publication.${row.status}`) }}
          </Badge>
        </template>
        <template #cell-actions="{ row }">
          <Button type="button" size="sm" variant="outline" @click="openPlan(row)">
            {{ t('inf.adaptation.open')
            }}<span class="sr-only">: {{ row.student?.display_name }}</span>
          </Button>
        </template>
      </DataTable>

      <LoadingState v-if="detailLoading" />
      <p v-if="detailError" role="alert" class="text-destructive text-sm">{{ detailError }}</p>
      <ActionMessage
        testid="inf-create-done"
        :message="creating || create.failed.value ? '' : create.message.value"
        :failed="false"
      />
      <PlanDetail
        v-if="plan"
        :key="plan.public_id"
        :plan="plan"
        :can-update="canUpdate"
        :can-publish="canPublish"
        :can-delete="canDelete"
        @change="(next) => (plan = next)"
        @deleted="afterDelete"
        @dirty="(v) => (planDirty = v)"
      />
    </template>

    <Dialog :open="creating" @update:open="creating = $event">
      <DialogContent :close-label="t('inf.common.close')" class="max-h-[90vh] overflow-y-auto">
        <DialogHeader>
          <DialogTitle>{{ t('inf.adaptation.new') }}</DialogTitle>
          <DialogDescription>{{ t('inf.adaptation.newText') }}</DialogDescription>
        </DialogHeader>
        <form class="flex flex-col gap-3" @submit.prevent="submit">
          <div class="flex flex-col gap-1">
            <Label for="inf-new-group">{{ t('inf.adaptation.group') }}</Label>
            <Select v-model="formGroup">
              <SelectTrigger id="inf-new-group" class="max-w-full">
                <SelectValue :placeholder="t('inf.daily.groupPlaceholder')" />
              </SelectTrigger>
              <SelectContent>
                <SelectItem
                  v-for="g in options.groups.value"
                  :key="g.public_id"
                  :value="g.public_id"
                >
                  {{ g.name }}
                </SelectItem>
              </SelectContent>
            </Select>
          </div>
          <div class="flex flex-col gap-1">
            <Label for="inf-new-enrollment">{{ t('inf.adaptation.enrollment') }}</Label>
            <Select v-model="enrollment" :disabled="enrollments.length === 0">
              <SelectTrigger
                id="inf-new-enrollment"
                class="max-w-full"
                :aria-invalid="create.errors.value.enrollment ? 'true' : undefined"
              >
                <SelectValue :placeholder="t('inf.adaptation.enrollmentPlaceholder')" />
              </SelectTrigger>
              <SelectContent>
                <SelectItem v-for="e in enrollments" :key="e.public_id" :value="e.public_id">
                  {{ e.student.display_name }}
                </SelectItem>
              </SelectContent>
            </Select>
            <p v-if="enrollmentError" role="alert" class="text-destructive text-sm">
              {{ enrollmentError }}
            </p>
          </div>
          <div class="flex flex-col gap-1">
            <Label for="inf-new-notes">{{ t('inf.adaptation.notes') }}</Label>
            <Textarea
              id="inf-new-notes"
              v-model="notes"
              maxlength="2000"
              aria-describedby="inf-new-notes-warning"
            />
            <p id="inf-new-notes-warning" class="text-muted-foreground text-sm">
              {{ t('inf.freeTextWarning') }}
            </p>
          </div>
          <DaysEditor v-model="days" prefix="inf-new" :errors="create.errors.value" />
          <ActionMessage
            testid="inf-create-message"
            :message="create.failed.value ? create.message.value : ''"
            :failed="create.failed.value"
            :errors="create.errors.value"
          />
          <DialogFooter>
            <Button type="button" variant="outline" @click="creating = false">
              {{ t('inf.common.cancel') }}
            </Button>
            <Button type="submit" :disabled="create.busy.value || !enrollment">
              {{ t('inf.common.save') }}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>

    <ConfirmDialog
      :open="leaving.confirm.open.value"
      :request="leaving.confirm.request.value"
      @confirm="leaving.confirm.confirm"
      @cancel="leaving.confirm.cancel"
    />
  </div>
</template>
